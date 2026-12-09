<?php

namespace Z77\Module\Financial\Services;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Z77\Core\DI;
use Z77\Module\Financial\Entities\Account;
use Z77\Module\Financial\Entities\JournalLine;
use Z77\Module\Financial\Ledger\RequiredAccounts;
use Z77\Module\Financial\Repositories\AccountRepository;
use Z77\Module\Financial\Repositories\JournalLineRepository;
use Z77\Module\Financial\Validators\AccountValidator;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The write side of the chart of accounts (plan §5.1) — the rules that hold
 * no matter which screen or script writes:
 *
 *   - an account is never deleted, only deactivated: there is no method for
 *     it — journal lines reference it (P2 part 2);
 *   - its number is fixed once it exists ({@see AccountNumberChangedException});
 *   - its type is fixed once a journal line of it lies in a `closed` period,
 *     and it cannot become a group once any journal line references it
 *     (FIN-TYPE-001, owner 2026-09-22 — {@see update()});
 *   - an account a module needs firmly cannot be switched off (owner
 *     decision 2026-12-09, «Weg 2» — {@see activeLocks()}, {@see update()});
 *   - every write runs {@see AccountValidator}, so an import is bound to the
 *     same rules as the backend;
 *   - the KMU chart is adopted only into an EMPTY chart
 *     ({@see adoptKmuChart()}, owner 2026-09-22).
 *
 * Validate BEFORE mutating a managed entity (ADR-039 decision 9, flush
 * scope — the `ContactService` model): a change to an existing account
 * arrives as VALUES ({@see update()}); they are applied to a detached
 * clone, the clone is validated, and only then are they applied to the
 * managed entity. A NEW account is not managed until `persist()`, so
 * {@see save()} validates it as it is. One `flush()` per operation is one
 * Doctrine transaction — the chart adoption included.
 */
final class AccountService
{
    /** The Swiss SME chart (KMU-Kontenrahmen) shipped with the package, UTF-8 without BOM. */
    public const KMU_CHART_FILE = __DIR__ . '/../../res/charts/kmu.json';

    /** Between the labels of several modules needing one account: «Debitoren · Bankkonten». */
    public const LOCK_LABEL_SEPARATOR = ' · ';

    /**
     * @param RequiredAccounts|null $requiredAccounts the modules' firm accounts; null = every
     *        registered module's (`RequiredAccounts::fromModules()`, read on first use) — the harness passes its own
     */
    public function __construct(private readonly UnifiedEntityManager $em, private ?RequiredAccounts $requiredAccounts = null) {}

    /**
     * Persist a NEW account. Nothing here is managed before `persist()`, so
     * a refusal leaves no trace in the EntityManager.
     *
     * @throws InvalidAccountException carries the validator and the account
     * @throws \LogicException the account already exists — use {@see update()}
     */
    public function save(Account $account): void
    {
        if ($account->getId() !== null) {
            throw new \LogicException('save() takes a NEW account — an existing one is changed through update($account, $values)');
        }
        $this->assertValid($account);

        $this->em->persist($account);
        $this->flushOrRefuse($account);
    }

    /**
     * Change an EXISTING account: $values (snake_case keys as the body
     * cleaner produces them; the parent as the entity under `parent`) go
     * onto a detached draft first; only a valid draft is applied to the
     * managed entity and flushed. `number` may be passed only unchanged.
     *
     * The journal locks (FIN-TYPE-001): a change of `type`, or `postable`
     * true → false, is validated twice. First lock-free against the managed
     * entity's state — the common refusal, nothing is touched. Then, in a
     * unit of work of its own, under the account's row lock taken as the
     * FIRST statement ({@see AccountRepository::lockForUpdate()}), against
     * the row's current state: a posting on this account that committed in
     * between is seen now; one in flight either holds the row shared
     * already (`PostingRules::lockAccounts()`, right after its number) and
     * this lock waits for its commit, or it reaches that lock later and
     * reads the account as the group it became. Only then is
     * the managed entity mutated; the unit of work's commit flushes it. A
     * refusal under the lock rolls that unit of work back, which replaces
     * the EntityManager (DOCTRINE-TX-004) — the account handed in is
     * detached then and serves the form only. The guarded path refuses to
     * run inside an open unit of work (`LogicException`): its re-check must
     * read AFTER the lock, not from a caller's older snapshot. Any other
     * change (name, active, group) takes the plain path.
     *
     * Switching a POSTABLE, active account OFF is refused while a module
     * needs it firmly ({@see activeLocks()}, owner decision 2026-12-09):
     * decided here, in the write, on a fresh read of the modules' answers —
     * every path that writes `active` (the switch, the edit form, an import)
     * passes this point; the screen's disabled switch is only the hint.
     * Lock-free like the answers themselves (configuration reads); nothing
     * is touched by a refusal. Switching ON is always allowed; a group is
     * never locked.
     *
     * @param array<string, mixed> $values
     * @throws InvalidAccountException carries the validator and the draft (for re-rendering the form)
     * @throws AccountNumberChangedException $values carry a different number
     * @throws AccountActiveLockedException $values switch off an account a module needs firmly
     */
    public function update(Account $account, array $values): void
    {
        if ($account->getId() === null) {
            throw new \LogicException('update() takes an existing account — a new one goes through save()');
        }
        if (array_key_exists('number', $values) && trim((string) $values['number']) !== $account->getNumber()) {
            throw new AccountNumberChangedException($account->getNumber(), trim((string) $values['number']));
        }
        $stored = ['type' => $account->getType(), 'postable' => $account->isPostable()];
        $draft  = clone $account;
        $draft->mapFromArray($values);
        if ($account->isActive() && !$draft->isActive() && $stored['postable']) {
            $label = $this->lockLabel($account->getNumber());
            if ($label !== null) {
                throw new AccountActiveLockedException($account->getNumber(), $label);
            }
        }
        $this->assertValid($draft, $stored);

        if ($draft->getType() === $stored['type'] && ($draft->isPostable() || !$stored['postable'])) {
            $account->mapFromArray($values);
            $this->em->persist($account);
            $this->flushOrRefuse($account);
            return;
        }

        $transaction = $this->em->getTransaction(Account::class);
        if ($transaction->isOpen()) {
            throw new \LogicException('update() of type or postable owns its unit of work — call it outside getTransaction()->run(), so the re-check reads after the account lock');
        }
        $transaction->run(function () use ($account, $draft, $values): void {
            $current = $this->accounts()->lockForUpdate((int) $account->getId());   // FIRST: the row lock
            if ($current === null) {
                throw new \LogicException('Account #' . $account->getId() . ' does not exist — accounts are never deleted');
            }
            $this->assertValid($draft, $current);

            $account->mapFromArray($values);
            $this->em->persist($account);
        });
    }

    /**
     * What the edit form must not offer (FIN-TYPE-001): `type` = the type is
     * locked (a line in a `closed` period), `postable` = the account is
     * postable and carries lines, so «Gruppe» is not an option. Lock-free
     * reads; {@see update()} decides on its own, under the row lock.
     *
     * @return array{type: bool, postable: bool}
     */
    public function postingLocks(Account $account): array
    {
        $id = $account->getId();
        if ($id === null || !$this->lines()->accountHasLines($id)) {
            return ['type' => false, 'postable' => false];
        }

        return ['type' => $this->lines()->accountHasLinesInClosedPeriod($id), 'postable' => $account->isPostable()];
    }

    /**
     * The «Aktiv» switch. Off is refused for an account a module needs
     * firmly ({@see update()}); on always passes.
     *
     * @throws AccountActiveLockedException
     */
    public function setActive(Account $account, bool $active): void
    {
        $this->update($account, ['active' => $active]);
    }

    /**
     * Which switches «Aktiv» the chart must not offer (owner decision
     * 2026-12-09, «Weg 2»): account id → the label of the module needing it
     * — several joined with {@see LOCK_LABEL_SEPARATOR} in registration
     * order, the first module first. Only POSTABLE, ACTIVE accounts are in
     * it: a group is never locked, and an inactive account may always be
     * switched on (a module naming it is exactly why). Lock-free reads —
     * the modules' configuration and one query on the chart;
     * {@see update()} decides again on its own.
     *
     * @return array<int, string>
     */
    public function activeLocks(): array
    {
        $labels = $this->requiredAccounts()->labelsByNumber($this->em);
        if ($labels === []) {
            return [];
        }
        $numbers = array_map(static fn(int|string $number): string => (string) $number, array_keys($labels));
        $locks   = [];
        foreach ($this->accounts()->findBy(['number' => $numbers]) as $account) {
            if ($account->isPostable() && $account->isActive()) {
                $locks[(int) $account->getId()] = implode(self::LOCK_LABEL_SEPARATOR, $labels[$account->getNumber()]);
            }
        }

        return $locks;
    }

    /**
     * «KMU-Kontenrahmen übernehmen»: every account of {@see KMU_CHART_FILE}
     * — classes, main groups, groups and the common postable accounts — in
     * ONE flush, only while the chart is empty. Every row passes the
     * validator before anything is persisted; a broken resource file is a
     * programming error and fails loudly. Two adoptions racing each other
     * collide on the unique number and the second writes nothing.
     *
     * Deliberately a button, not an installer seed or a migration (owner,
     * 2026-09-22): an installation that migrates its own chart (P5b) must
     * not get this one forced on it.
     *
     * @return int how many accounts were created
     * @throws ChartNotEmptyException the chart already has an account
     */
    public function adoptKmuChart(): int
    {
        $repository = $this->accounts();
        if (!$repository->isEmpty()) {
            throw new ChartNotEmptyException();
        }

        $byNumber = [];
        foreach (self::readChart(self::KMU_CHART_FILE) as $i => $row) {
            $number = (string) ($row['number'] ?? '');
            $parent = $row['parent'] ?? null;
            if (isset($byNumber[$number])) {
                throw new \UnexpectedValueException("KMU chart row {$i}: account {$number} appears twice");
            }
            if ($parent !== null && !isset($byNumber[(string) $parent])) {
                throw new \UnexpectedValueException("KMU chart row {$i}: parent {$parent} of {$number} must come before it");
            }
            $account = new Account([
                'number'   => $number,
                'name'     => (string) ($row['name'] ?? ''),
                'type'     => (string) ($row['type'] ?? ''),
                'postable' => (bool) ($row['postable'] ?? false),
                // Optional in the file: absent = the entity's default (ON); the revenue deductions say false.
                'selectable_on_documents' => (bool) ($row['selectable_on_documents'] ?? true),
                // Optional too: absent = OFF; the collective account 1100 says true (owner 2026-10-13).
                'module_posting_only'     => (bool) ($row['module_posting_only'] ?? false),
                'parent'   => $parent === null ? null : $byNumber[(string) $parent],
            ]);
            $this->assertValid($account);
            $byNumber[$number] = $account;
        }

        foreach ($byNumber as $account) {
            $this->em->persist($account);
        }
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), Account::UNIQUE_NUMBER)) {
                throw new ChartNotEmptyException();
            }
            throw $e;
        }

        return count($byNumber);
    }

    /** @return list<array<string, mixed>> the rows of a chart resource file, parents before children */
    private static function readChart(string $file): array
    {
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new \RuntimeException("Chart of accounts not readable: {$file}");
        }
        $rows = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new \UnexpectedValueException("Chart of accounts must be a JSON list of accounts: {$file}");
        }

        return $rows;
    }

    private function accounts(): AccountRepository
    {
        return $this->em->getRepository(Account::class);
    }

    private function lines(): JournalLineRepository
    {
        return $this->em->getRepository(JournalLine::class);
    }

    private function requiredAccounts(): RequiredAccounts
    {
        return $this->requiredAccounts ??= RequiredAccounts::fromModules(DI::getModuleManager());
    }

    /** The label(s) of the modules needing $number firmly, or null — asked fresh, never cached. */
    private function lockLabel(string $number): ?string
    {
        $labels = $this->requiredAccounts()->labelsByNumber($this->em)[$number] ?? [];

        return $labels === [] ? null : implode(self::LOCK_LABEL_SEPARATOR, $labels);
    }

    /**
     * @param array{type: string, postable: bool}|null $stored the stored state an update is checked against (journal locks)
     * @throws InvalidAccountException
     */
    private function assertValid(Account $account, ?array $stored = null): void
    {
        $validator = new AccountValidator($account, $this->accounts(), $stored === null ? null : $this->lines(), $stored);
        if (!$validator->isValid()) {
            throw new InvalidAccountException($validator, $account);
        }
    }

    /**
     * The flush, with the unique number turned into the field error the
     * validator would have given: two requests can pass the validator with
     * the same new number, and only the database sees the race. After a
     * failed flush the EntityManager has been replaced (DOCTRINE-TX-004);
     * the account handed in is detached and serves the form only.
     *
     * @throws InvalidAccountException
     */
    private function flushOrRefuse(Account $account): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), Account::UNIQUE_NUMBER)) {
                throw $e;
            }
            $validator = new AccountValidator($account);
            $validator->flagFieldError('number', 'Konto ' . $account->getNumber() . ' gibt es bereits.');
            throw new InvalidAccountException($validator, $account);
        }
    }
}
