<?php

namespace Z77\Module\Article\Stock;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Z77\Module\Article\Entities\ProductGroup;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Repositories\ProductGroupRepository;
use Z77\Module\Article\Repositories\VariantRepository;
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\Entities\StocktakeLine;
use Z77\Module\Article\Stock\Repositories\StockMovementRepository;
use Z77\Module\Article\Stock\Repositories\StocktakeRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The ONE write path of a stocktake («Inventur», P7b stage 5, p7b-stock-plan.md §6.3, ADR-043
 * decision 17 and the addendum 2026-12-18 point 7): {@see open()} → {@see enter()} (as often as
 * needed) → {@see book()} or {@see discard()}.
 *
 *   - at most ONE stocktake is open (the database's unique index decides under a race);
 *   - a counted article: difference = counted − the stock at the count time, booked as one movement
 *     `stocktake` whose `effective_at` IS the count time. What moved after the count time (an order
 *     delivered at noon) is untouched by it. An article NOT counted is left alone — no movement;
 *   - closing FREEZES the list ({@see StocktakeLine::freeze()}), counted or not; nothing reopens it.
 *     A correction is a new stocktake with the SAME count time: the differences of the first are part
 *     of its expected quantity, and the first is marked «ersetzt durch Inventur n». It must cover at
 *     least what the first covered, so a closed list is valid as a whole or replaced as a whole. It
 *     STARTS with the quantities the first counted ({@see corrects()}, owner 2026-12-19): left as they
 *     are they give no difference, so only the wrong figure is typed;
 *   - an article a closed stocktake with a LATER count time counted already takes no difference at an
 *     earlier count time: the later count set its stock, a second correction before it would move
 *     today's stock away from what was counted. A quantity taken over and left as it is never stands
 *     in the way: it books nothing, also when a movement dated back since gives it a difference;
 *   - the count time may lie in the past or be planned ahead; it must be over before closing.
 *
 * Lock: the stocktake's row exclusively, first statement of the unit of work; then reads, then
 * inserts (§6.3). It never meets a lock of an order — the journal has no row to lock. Every step
 * after the opening names the VERSION its window was rendered from. Nothing reaches the books.
 */
final class StocktakeService
{
    /** What a movement of a stocktake says as its trigger, kind and source type. */
    public const SOURCE = 'stocktake';

    private readonly string $actor;

    public function __construct(private readonly UnifiedEntityManager $em, string $actor)
    {
        $actor = trim($actor);
        if ($actor === '') {
            throw new \LogicException('A stocktake is written by a named actor — pass the user name');
        }
        $this->actor = mb_substr($actor, 0, Stocktake::ACTOR_LENGTH);
    }

    /**
     * Opens one — as a correction ({@see corrects()}) with the counted quantities of those it corrects.
     *
     * @param int $groupId 0 = all stock articles, else the product group (with its sub-groups)
     * @throws StocktakeRefusedException one is open already
     * @throws InvalidStocktakeException an unknown or empty scope, one smaller than the stocktake it would correct,
     *                                   or a count time before «Lager in Betrieb nehmen»
     */
    public function open(\DateTimeImmutable $countTime, int $groupId = 0): Stocktake
    {
        $open = $this->stocktakes()->findOpen();
        if ($open !== null) {
            throw new StocktakeRefusedException(self::openMessage($open));
        }
        /** @var ProductGroupRepository $groups */
        $groups = $this->em->getRepository(ProductGroup::class);
        $tree   = $groups->tree();
        $group  = $groupId > 0 ? $tree->find($groupId) : null;
        if ($groupId > 0 && $group === null) {
            throw new InvalidStocktakeException(['group' => 'Diese Warengruppe gibt es nicht mehr.']);
        }
        $reader = new StocktakeReader($this->em);
        foreach ($this->stocktakes()->bookedAt($countTime) as $earlier) {
            if ($earlier->getReplacedById() === null && $this->covers($earlier, $group) && !$this->coversScope($group, $earlier)) {
                throw new InvalidStocktakeException(['group' => 'Inventur ' . $earlier->getId() . ' hat denselben Zählzeitpunkt und umfasst mehr (' . $earlier->scopeText()
                    . '). Eine Korrektur muss mindestens denselben Umfang haben.']);
            }
        }
        $takenOver = $this->countedIn($this->corrects($countTime, $group));
        $broughtIn = $this->movements()->broughtInAfter($countTime);
        $listed    = $takenOver === [] || $broughtIn !== []
            ? self::variantIds($reader->preview($group !== null ? $reader->groupIds($group) : null, $countTime)->rows) : [];
        if ($takenOver === [] && $listed === []) {
            throw new InvalidStocktakeException(['group' => 'Hier gibt es keinen Artikel, der Bestand führt.']);
        }
        $tooEarly = self::beforeGoLiveMessage($broughtIn, [...$listed, ...array_keys($takenOver)]);
        if ($tooEarly !== null) {
            throw new InvalidStocktakeException(['count_time' => $tooEarly]);
        }

        $stocktake = new Stocktake($countTime, $group, $group !== null ? $tree->path($groupId) : '', $this->actor, new \DateTimeImmutable());
        try {
            $this->em->getTransaction(Stocktake::class)->run(function () use ($stocktake, $takenOver): void {
                $this->em->persist($stocktake);
                if ($takenOver !== []) {
                    $this->variants()->findBy(['id' => array_keys($takenOver)]);   // one query; the finds below read the identity map
                }
                foreach ($takenOver as $variantId => $quantity) {
                    $line = new StocktakeLine($stocktake, $this->variant($variantId));
                    $line->count($quantity);
                    $this->em->persist($line);
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            // Somebody opened one between the check and the insert — the index keeps it at one.
            $open = $this->stocktakes()->findOpen();
            throw new StocktakeRefusedException($open !== null ? self::openMessage($open) : 'Eine andere Inventur ist noch offen.', previous: $e);
        }

        return $stocktake;
    }

    /**
     * The closed stocktakes one of this count time and scope (null = all) corrects: the same moment,
     * covered by the scope, not replaced yet — oldest first. Several when it spans groups counted
     * apart (Wein and Käse, then everything).
     *
     * @return list<Stocktake>
     */
    public function corrects(\DateTimeImmutable $countTime, ?ProductGroup $group): array
    {
        return array_values(array_filter(
            $this->stocktakes()->bookedAt($countTime),
            fn(Stocktake $earlier): bool => $earlier->getReplacedById() === null && $this->coversScope($group, $earlier)
        ));
    }

    /** @return list<Stocktake> the closed ones the OPEN one $open corrects — none when its group was deleted meanwhile */
    public function correctedBy(Stocktake $open): array
    {
        return $this->scopeIsGone($open) ? [] : $this->corrects($open->getCountTime(), $open->getScopeGroup());
    }

    /**
     * Writes the typed quantities of the articles NAMED in $typed and leaves every other article as
     * it is — a window shows one page of a long list. An empty text = not counted.
     *
     * @param array<int, string> $typed variant id → what was typed («14.25», «1'200», '')
     * @throws StocktakeConflictException
     * @throws InvalidStocktakeException per variant id; nothing was written
     */
    public function enter(int $stocktakeId, int $version, array $typed): Stocktake
    {
        return $this->locked($stocktakeId, $version, function (Stocktake $stocktake) use ($typed): void {
            $rows   = (new StocktakeReader($this->em))->sheet($stocktake)->byVariant();
            $later  = $this->stocktakes()->countedLater($stocktake->getCountTime());
            $kept   = $later !== [] ? $this->takenOver($stocktake) : [];
            $errors = $counted = [];
            foreach ($typed as $variantId => $text) {
                $row = $rows[$variantId] ?? null;
                if ($row === null) {
                    if (trim($text) !== '') {
                        $errors[$variantId] = 'Dieser Artikel gehört nicht mehr zur Inventur.';
                    }
                    continue;
                }
                $quantity = self::quantity($text);
                if ($quantity === false) {
                    $errors[$variantId] = 'Eine Zahl ab 0 mit höchstens drei Nachkommastellen — leer = nicht gezählt.';
                } elseif ($quantity !== null && $quantity !== $row->expected && isset($later[$variantId]) && $quantity !== ($kept[$variantId] ?? null)) {
                    $errors[$variantId] = self::laterMessage($later[$variantId]);
                } elseif ($quantity !== null && !Thousandths::fits($quantity - $row->expected)) {
                    $errors[$variantId] = 'Die Menge ist zu gross.';
                } else {
                    $counted[$variantId] = $quantity;
                }
            }
            if ($errors !== []) {
                throw new InvalidStocktakeException($errors);
            }
            $lines = $this->stocktakes()->linesOf((int) $stocktake->getId());
            foreach ($counted as $variantId => $quantity) {
                $line = $lines[$variantId] ?? null;
                if ($quantity === null) {
                    if ($line !== null) {
                        $this->em->remove($line);
                    }
                } elseif ($line === null) {
                    $line = new StocktakeLine($stocktake, $this->variant($variantId));
                    $line->count($quantity);
                    $this->em->persist($line);
                } else {
                    $line->count($quantity);
                }
            }
            $stocktake->touch($this->actor, new \DateTimeImmutable());
        });
    }

    /**
     * Why the open $stocktake cannot be closed now, whatever was counted: its count time is ahead, or
     * lies before «Lager in Betrieb nehmen» for a COUNTED article. Null = it can.
     */
    public function closingBlocked(Stocktake $stocktake, StocktakeSheet $sheet): ?string
    {
        if ($stocktake->getCountTime() > new \DateTimeImmutable()) {
            return self::aheadMessage($stocktake);
        }

        return self::beforeGoLiveMessage(
            $this->movements()->broughtInAfter($stocktake->getCountTime()),
            self::variantIds(array_values(array_filter($sheet->rows, static fn(StocktakeRow $r): bool => $r->counted !== null)))
        );
    }

    /**
     * Closes the stocktake: one movement per counted article with a difference, the list frozen, the
     * older stocktakes of the same count time it covers marked as replaced.
     *
     * @throws StocktakeConflictException
     * @throws StocktakeRefusedException {@see closingBlocked()}, or an article was counted later already
     */
    public function book(int $stocktakeId, int $version): Stocktake
    {
        return $this->locked($stocktakeId, $version, function (Stocktake $stocktake): void {
            $now     = new \DateTimeImmutable();
            $sheet   = (new StocktakeReader($this->em))->sheet($stocktake);
            $blocked = $this->closingBlocked($stocktake, $sheet);
            if ($blocked !== null) {
                throw new StocktakeRefusedException($blocked);
            }
            $later = $this->stocktakes()->countedLater($stocktake->getCountTime());
            $kept  = $later !== [] ? $this->takenOver($stocktake) : [];
            $twice = array_values(array_filter($sheet->rows, static fn(StocktakeRow $r): bool => ($r->difference() ?? 0) !== 0 && isset($later[$r->variantId]) && $r->counted !== ($kept[$r->variantId] ?? null)));
            if ($twice !== []) {
                throw new StocktakeRefusedException(implode(', ', array_map(static fn(StocktakeRow $r): string => $r->number, array_slice($twice, 0, 10)))
                    . (count($twice) > 10 ? ' und ' . (count($twice) - 10) . ' weitere' : '') . ': ' . self::laterMessage($later[$twice[0]->variantId]));
            }
            $lines = $this->freeze($stocktake, $sheet);

            $deltas = [];
            foreach ($sheet->rows as $row) {
                // Counted later and still here = a quantity taken over as it was: the later count stands.
                if (($row->difference() ?? 0) !== 0 && !isset($later[$row->variantId])) {
                    $deltas[] = new StockDelta((string) $lines[$row->variantId]->getId(), $row->variantId, StockPlace::MAIN, (int) $row->difference(), 0, false);
                }
            }
            (new MovementWriter($this->em))->forStocktake((int) $stocktake->getId(), $stocktake->getCountTime(), $this->actor, $deltas, $now);

            foreach ($this->stocktakes()->bookedAt($stocktake->getCountTime()) as $earlier) {
                if (!$this->scopeIsGone($stocktake) && $this->coversScope($stocktake->getScopeGroup(), $earlier)) {
                    $earlier->replaceBy((int) $stocktake->getId());   // always the newest correction
                }
            }
            $stocktake->settle(Stocktake::STATE_BOOKED, $this->actor, $now);
        });
    }

    /** Ends the stocktake without a movement; its list is kept as it stood. @throws StocktakeConflictException */
    public function discard(int $stocktakeId, int $version): Stocktake
    {
        return $this->locked($stocktakeId, $version, function (Stocktake $stocktake): void {
            $this->freeze($stocktake, (new StocktakeReader($this->em))->sheet($stocktake));
            $stocktake->settle(Stocktake::STATE_DISCARDED, $this->actor, new \DateTimeImmutable());
        });
    }

    // ── the rules ────────────────────────────────────────────────────────

    /** «14.25», «14,25», «1'200» → thousandths; '' → null (not counted); false = no quantity. */
    public static function quantity(string $typed): int|null|false
    {
        $text = str_replace(["'", '’', ' ', "\u{00A0}", "\u{202F}"], '', trim($typed));
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d{1,9})(?:[.,](\d{1,3}))?$/', $text, $m) !== 1) {
            return false;
        }

        return Thousandths::of($m[1] . (isset($m[2]) ? '.' . $m[2] : ''));
    }

    /** «Inventur 4», «Inventur 4 und 5», «Inventur 4, 5 und 6». @param non-empty-list<Stocktake> $stocktakes */
    public static function named(array $stocktakes): string
    {
        $numbers = array_map(static fn(Stocktake $s): string => (string) $s->getId(), $stocktakes);
        $last    = array_pop($numbers);

        return 'Inventur ' . ($numbers !== [] ? implode(', ', $numbers) . ' und ' : '') . $last;
    }

    public static function openMessage(Stocktake $open): string
    {
        return 'Inventur ' . $open->getId() . ' ist noch offen — erst abschliessen oder verwerfen.';
    }

    /** Why a stocktake cannot be closed yet. */
    public static function aheadMessage(Stocktake $stocktake): string
    {
        return 'Der Zählzeitpunkt ' . $stocktake->getCountTime()->format('d.m.Y H:i') . ' ist noch nicht erreicht — erst danach abschliessen.';
    }

    /** @param array{id: int, count_time: \DateTimeImmutable} $later */
    private static function laterMessage(array $later): string
    {
        return 'Schon gezählt in Inventur ' . $later['id'] . ' per ' . $later['count_time']->format('d.m.Y H:i') . ' — eine Differenz vorher würde den Bestand doppelt ändern.';
    }

    /** Whether the closed stocktake $earlier covers the scope of $group (null = all). */
    private function covers(Stocktake $earlier, ?ProductGroup $group): bool
    {
        if ($earlier->coversAll()) {
            return true;
        }

        return $group !== null && $earlier->getScopeGroup() !== null && $this->within($group, $earlier->getScopeGroup());
    }

    /** Whether the scope of $group (null = all) covers everything $earlier covered. */
    private function coversScope(?ProductGroup $group, Stocktake $earlier): bool
    {
        if ($group === null) {
            return true;
        }

        return !$earlier->coversAll() && $earlier->getScopeGroup() !== null && $this->within($earlier->getScopeGroup(), $group);
    }

    /** Whether the group it was opened for was deleted since — no group would otherwise read as «all». */
    private function scopeIsGone(Stocktake $stocktake): bool
    {
        return !$stocktake->coversAll() && $stocktake->getScopeGroup() === null;
    }

    /**
     * What closed stocktakes of $open's moment counted, whatever their scope: an untouched quantity
     * must pass also when the group was deleted or moved since the opening.
     *
     * @return array<int, int> variant id → thousandths
     */
    private function takenOver(Stocktake $open): array
    {
        return $this->countedIn($this->corrects($open->getCountTime(), null));
    }

    /**
     * @param list<Stocktake> $stocktakes oldest first — an article counted in several: the newest wins
     * @return array<int, int> variant id → thousandths
     */
    private function countedIn(array $stocktakes): array
    {
        $counted = [];
        foreach ($stocktakes as $stocktake) {
            $counted = array_replace($counted, $this->stocktakes()->countedIn((int) $stocktake->getId()));
        }

        return $counted;
    }

    /**
     * «Lager in Betrieb nehmen» books delivered orders with the moment of the run. Counted before it,
     * their goods are missing on the shelf already AND deducted afterwards — twice (owner 2026-12-19).
     *
     * @param array<int, \DateTimeImmutable> $broughtIn {@see StockMovementRepository::broughtInAfter()}
     * @param list<int> $variantIds the articles it concerns
     */
    private static function beforeGoLiveMessage(array $broughtIn, array $variantIds): ?string
    {
        $moments = array_intersect_key($broughtIn, array_flip($variantIds));

        return $moments === [] ? null : 'Der Zählzeitpunkt muss nach dem Schritt «Lager in Betrieb nehmen» liegen (' . max($moments)->format('d.m.Y H:i') . ').';
    }

    /** @param list<StocktakeRow> $rows @return list<int> */
    private static function variantIds(array $rows): array
    {
        return array_map(static fn(StocktakeRow $r): int => $r->variantId, $rows);
    }

    private function within(ProductGroup $group, ProductGroup $root): bool
    {
        /** @var ProductGroupRepository $groups */
        $groups = $this->em->getRepository(ProductGroup::class);

        return $groups->tree()->isWithin((int) $group->getId(), (int) $root->getId());
    }

    // ── the unit of work ─────────────────────────────────────────────────

    /**
     * Lock, version, open — then $work on the refreshed stocktake, all in one unit of work.
     *
     * @param callable(Stocktake): void $work
     */
    private function locked(int $stocktakeId, int $version, callable $work): Stocktake
    {
        return $this->em->getTransaction(Stocktake::class)->run(function () use ($stocktakeId, $version, $work): Stocktake {
            $current   = $this->stocktakes()->lockVersion($stocktakeId);
            $stocktake = $current === $version ? $this->stocktakes()->refreshed($stocktakeId) : null;
            if ($stocktake === null || !$stocktake->isOpen()) {
                throw new StocktakeConflictException($stocktakeId, $version);
            }
            $work($stocktake);

            return $stocktake;
        });
    }

    /**
     * A frozen line for EVERY article of the list — counted or not (board answer 8).
     *
     * @return array<int, StocktakeLine> variant id → line, with its id
     */
    private function freeze(Stocktake $stocktake, StocktakeSheet $sheet): array
    {
        $lines   = $this->stocktakes()->linesOf((int) $stocktake->getId());
        $missing = array_values(array_diff(array_map(static fn(StocktakeRow $r): int => $r->variantId, $sheet->rows), array_keys($lines)));
        if ($missing !== []) {
            $this->variants()->findBy(['id' => $missing]);   // one query; the finds below read the identity map
        }
        foreach ($sheet->rows as $row) {
            $line = $lines[$row->variantId] ?? null;
            if ($line === null) {
                $line = new StocktakeLine($stocktake, $this->variant($row->variantId));
                $this->em->persist($line);
                $lines[$row->variantId] = $line;
            }
            $line->freeze($row->expected, $row->costPrice, $row->number, $row->name, $row->unit);
        }
        $this->em->flush();

        return $lines;
    }

    private function variant(int $variantId): Variant
    {
        return $this->variants()->find($variantId) ?? throw new \LogicException("Variant {$variantId} does not exist");
    }

    private function variants(): VariantRepository
    {
        return $this->em->getRepository(Variant::class);
    }

    private function movements(): StockMovementRepository
    {
        return $this->em->getRepository(StockMovement::class);
    }

    private function stocktakes(): StocktakeRepository
    {
        return $this->em->getRepository(Stocktake::class);
    }
}
