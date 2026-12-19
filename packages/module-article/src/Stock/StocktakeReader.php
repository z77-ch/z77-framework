<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Entities\ProductGroup;
use Z77\Module\Article\Repositories\ProductGroupRepository;
use Z77\Module\Article\Services\ArticleService;
use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\Repositories\StocktakeRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Money\Money;

/**
 * THE list of a stocktake (P7b stage 5, p7b-stock-plan.md §6.3) — for the window, both prints, the
 * closing and the list screen.
 *
 *   - OPEN: read live. Listed are the active articles that keep stock in the scope, an INACTIVE one
 *     only while it had stock at the count time (it must be countable away), and everything counted
 *     already. So an article that starts keeping stock between opening and closing is on the list.
 *     The expected quantity is the journal's sum up to the count time — movements after it do not
 *     matter, the differences another stocktake booked at the SAME count time are part of it.
 *     A correction ({@see correctedBy()}) also lists every article that stood on a list it replaces,
 *     counted there or not, whatever became of the article since (stock no longer kept, moved to another
 *     group, inactive): it replaces that list as a whole, so nothing may drop out of it silently. And it
 *     values them with the cost price FROZEN there (owner 2026-12-19), not with today's — else every
 *     article nobody touched would be revalued. Only one that had none there takes the article's;
 *   - CLOSED or discarded: the frozen lines alone.
 */
final class StocktakeReader
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    public function sheet(Stocktake $stocktake): StocktakeSheet
    {
        $currency = ArticleService::currency();
        if (!$stocktake->isOpen()) {
            return new StocktakeSheet($this->stocktakes()->frozenRows((int) $stocktake->getId(), $currency), $currency);
        }

        return $this->live((int) $stocktake->getId(), $stocktake->coversAll() ? null : $this->groupIds($stocktake->getScopeGroup()), $stocktake->getCountTime(), $this->correctedBy($stocktake));
    }

    /**
     * The list a stocktake of this scope and count time would have — before it is opened.
     *
     * @param ProductGroup|null $group null = all stock articles
     */
    public function preview(?ProductGroup $group, \DateTimeImmutable $countTime): StocktakeSheet
    {
        return $this->live(0, $group !== null ? $this->groupIds($group) : null, $countTime, $this->corrects($countTime, $group));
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

    /** Whether the closed stocktake $earlier covers the scope of $group (null = all). */
    public function covers(Stocktake $earlier, ?ProductGroup $group): bool
    {
        if ($earlier->coversAll()) {
            return true;
        }

        return $group !== null && $earlier->getScopeGroup() !== null && $this->within($group, $earlier->getScopeGroup());
    }

    /** Whether the scope of $group (null = all) covers everything $earlier covered. */
    public function coversScope(?ProductGroup $group, Stocktake $earlier): bool
    {
        if ($group === null) {
            return true;
        }

        return !$earlier->coversAll() && $earlier->getScopeGroup() !== null && $this->within($earlier->getScopeGroup(), $group);
    }

    /** Whether the group it was opened for was deleted since — no group would otherwise read as «all». */
    public function scopeIsGone(Stocktake $stocktake): bool
    {
        return !$stocktake->coversAll() && $stocktake->getScopeGroup() === null;
    }

    /** @return list<int> the group and everything below it, as the tree stands today; a deleted group: none */
    private function groupIds(?ProductGroup $group): array
    {
        /** @var ProductGroupRepository $groups */
        $groups = $this->em->getRepository(ProductGroup::class);

        return $group === null ? [] : $groups->tree()->subtreeIds((int) $group->getId());
    }

    /**
     * @param list<int>|null $groupIds
     * @param list<Stocktake> $replaces the closed ones it corrects — their articles stay on the list
     */
    private function live(int $stocktakeId, ?array $groupIds, \DateTimeImmutable $countTime, array $replaces): StocktakeSheet
    {
        $currency = ArticleService::currency();
        $replaced = array_map(static fn(Stocktake $s): int => (int) $s->getId(), $replaces);
        $articles = $this->stocktakes()->liveArticles($stocktakeId, $groupIds, $replaced);
        $frozen   = $this->stocktakes()->frozenCostPrices($replaced);
        // All articles: one sum over the journal, no list of ids; a group: its variants only.
        $stock    = (new StockFigures($this->em))->onHandAt($countTime, $groupIds === null ? null : array_column($articles, 'variant_id'));
        $rows     = [];
        foreach ($articles as $article) {
            $expected = $stock[$article['variant_id']] ?? 0;
            if (!$article['active'] && $expected === 0 && $article['counted'] === null && !$article['listed_before']) {
                continue;
            }
            $costPrice = $frozen[$article['variant_id']] ?? $article['cost_price'];
            $rows[]    = new StocktakeRow(
                $article['variant_id'],
                $article['number'],
                $article['name'],
                $article['unit'],
                $expected,
                $article['counted'],
                $costPrice !== null ? Money::fromDecimal($costPrice, $currency) : null,
            );
        }

        return new StocktakeSheet($rows, $currency);
    }

    private function within(ProductGroup $group, ProductGroup $root): bool
    {
        /** @var ProductGroupRepository $groups */
        $groups = $this->em->getRepository(ProductGroup::class);

        return $groups->tree()->isWithin((int) $group->getId(), (int) $root->getId());
    }

    private function stocktakes(): StocktakeRepository
    {
        return $this->em->getRepository(Stocktake::class);
    }
}
