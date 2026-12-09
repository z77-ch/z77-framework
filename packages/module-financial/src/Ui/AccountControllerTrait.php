<?php
namespace Z77\Module\Financial\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Financial\Entities\Account,
    Z77\Module\Financial\Entities\AccountType,
    Z77\Module\Financial\Repositories\AccountRepository,
    Z77\Module\Financial\Services\AccountActiveLockedException,
    Z77\Module\Financial\Services\AccountNumberChangedException,
    Z77\Module\Financial\Services\AccountService,
    Z77\Module\Financial\Services\ChartNotEmptyException,
    Z77\Module\Financial\Services\InvalidAccountException,
    Z77\Module\Financial\Services\LedgerService,
    Z77\Module\Financial\Services\VatAccountMap,
    Z77\Module\Financial\Validators\AccountValidator,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListState
;

/**
 * Stammdaten › Finanzen › Kontenplan (plan §5.1; the screen of the board «Kontenplan», owner
 * 2026-12-09) — mounted by a thin host controller in the backend (ADR-018 pattern, like the tax
 * codes next to it): the host provides route + auth + shell, all logic and templates live here in
 * module-financial. Host side: `use AccountControllerTrait` + a one-line layout config delegating
 * to {@see AccountLayout::config()}.
 *
 *   - `list` — the chart as a HIERARCHY that searches like a list (backend-screen.md §4, the
 *     addendum of 2026-12-09): the toolbar (`toolbar`, hc2) carries the TABS first — «Alle» (the
 *     default) and one per class («1 Aktiven» … «9 Abschluss», {@see AccountLayout::classTab()}) —,
 *     then the filter «Aktive ▾», «Alle öffnen» / «Alle schliessen» and the help; NO search field:
 *     «Nr.» and «Bezeichnung» search per field through the standard list's column-search popup,
 *     within the open tab, the hits with their path ({@see AccountTree::search()} over the shared
 *     `TreeSearch`). The tree is a fetch region (`account-tree-list`); the groups open and close
 *     with CSS (LIST-TREE-001 — no script). Leading cells: switch «Aktiv» · pencil (the edit
 *     WINDOW) · chevron; then number and name with «Nur Modul» / «Nur MWST» / «Nicht auf
 *     Belegen» behind the name. An inactive account is muted and struck through
 *     (LIST-INACTIVE-STRIKE-001), no word «inaktiv»;
 *   - `toggle-active` — the row switch, at once (`data-fetch-toggle`); an account a module needs
 *     (`AccountService::activeLocks()`) is ON and DISABLED with the reason, and switching it off is
 *     refused here and in the service. There is NO delete: journal lines reference an account;
 *   - `add` / `edit` — the account WINDOW (ADR-047): «Konto anlegen», «Konto 1100 — …», «Gruppe
 *     110 — …»; «Hilfe» in its title bar (the list's help, field sections); the action row
 *     «Speichern» only — the × closes (ADR-049 addendum 2026-12-08); a dirty form
 *     (`data-dirty="clean"`). The NUMBER is fixed once the account exists; the TYPE once a line of
 *     it lies in a closed period, and «Bebuchbar» cannot be switched off once it carries lines
 *     (FIN-TYPE-001 — the form disables the select and says why; the service refuses
 *     regardless); on a revenue account also «Auf Belegen wählbar». A save answers with the ROW
 *     (replaceRow — tab, open groups and scroll stay); a new account, a move to another group or a
 *     change of «Bebuchbar» changes the tree's shape and reloads the tree region;
 *   - «KMU-Kontenrahmen übernehmen» — offered ONLY while the chart is empty (owner, 2026-09-22);
 *     the service refuses it otherwise;
 *   - the mandator's VAT accounts under the lock (ADR-042 addendum 2 of 2026-11-25, point 7): the
 *     badge «Nur MWST», and in the window a fixed line instead of the switch «Nur durch Module
 *     bebuchbar». READ FROM THE MANDATOR through {@see VatAccountMap} — no flag on the account.
 *
 * Every write goes through {@see AccountService}; a MANAGED account is never mutated here before
 * validation (ADR-039 decision 9) — the cleaned values go to the service, a refused change comes
 * back as the exception's draft. No JavaScript of its own (shared `core.js` wiring). The using
 * class MUST provide (via its host base): `html()`, `fetch()`, `fetchError()`, `redirect()`,
 * `em()`, `$layoutManager`, `$messageService`, `$help` (the list's help, ADR-048).
 */
trait AccountControllerTrait
{
    private const ACCOUNT_NS = 'Z77\\Module\\Financial';

    /** German display labels — PRESENTATION ONLY (the `ROLE_LABELS` pattern). The type SET is {@see AccountType}. */
    private const ACCOUNT_TYPE_LABELS = [
        'asset'     => 'Aktiven',
        'liability' => 'Fremdkapital',
        'equity'    => 'Eigenkapital',
        'expense'   => 'Aufwand',
        'revenue'   => 'Ertrag',
    ];

    /** URL root of THIS mount — every row button and window form is built from it. */
    protected function accountListBase(): string
    {
        return '/backend/finance/account';
    }

    private function accounts(): AccountRepository
    {
        return $this->em()->getRepository(Account::class);
    }

    private function accountService(): AccountService
    {
        return new AccountService($this->em());
    }

    private function accountTree(): AccountTree
    {
        return new AccountTree($this->accounts()->allInOrder());
    }

    /** @return array<string,string> type value → German label, for selects and the list */
    private function accountTypeLabels(): array
    {
        $labels = [];
        foreach (AccountType::cases() as $type) {
            $labels[$type->value] = self::ACCOUNT_TYPE_LABELS[$type->value] ?? $type->value;
        }

        return $labels;
    }

    /**
     * The accounts a module needs firmly (owner 2026-12-09, «Weg 2»): account id → the module's
     * label («Debitoren»). Read ONCE per answer, like the VAT lock — never per row. The service
     * decides again in `setActive()`.
     *
     * @return array<int, string>
     */
    private function accountActiveLocks(): array
    {
        return $this->accountService()->activeLocks();
    }

    /** The reason of a locked switch — only the reason on screen; what it means stands in the help (D7). */
    private static function accountLockText(string $module): string
    {
        return 'Wird von «' . $module . '» gebraucht — kann nicht ausgeschaltet werden.';
    }

    /**
     * The window's values, cleaned (`postable` comes from a select, `1` / `0`; a switch posts its
     * hidden `0` and, when on, `1`). `number` only for a new account (fixed afterwards), `active`
     * never (its own path, {@see accountWantsActive()}), and the group arrives as `parent_id` and is
     * resolved to the entity — a raw `parent` key from the body is dropped.
     *
     * @return array<string, mixed>|string the values, or an error message
     */
    private function accountValues(array $body, bool $isNew): array|string
    {
        $values = BodyCleaner::cleanFor(Account::class, $body);
        unset($values['id'], $values['active'], $values['parent']);
        if (!$isNew) {
            unset($values['number']);
        }

        $parentId = (int) ($body['parent_id'] ?? 0);
        if ($parentId === 0) {
            $values['parent'] = null;
        } else {
            $parent = $this->accounts()->find($parentId);
            if ($parent === null) {
                return 'Übergeordnete Gruppe nicht gefunden';
            }
            $values['parent'] = $parent;
        }

        return $values;
    }

    /**
     * The window's switch «Aktiv»: true / false as posted, null when it was not posted — a LOCKED
     * switch is rendered disabled and without its hidden `0`, so nothing arrives and nothing changes.
     */
    private static function accountWantsActive(array $body): ?bool
    {
        return array_key_exists('active', $body) ? (string) $body['active'] === '1' : null;
    }

    /**
     * The mandator's VAT accounts the lock guards on $day (default today) and «Abrechnung ab» — what
     * the badge «Nur MWST» and the window's fixed line show. Shown as soon as «Abrechnung ab» is SET,
     * also while that day lies in the future (owner 2026-11-25: the text names the date) — a day
     * before «Abrechnung ab» is asked as «Abrechnung ab» itself. Empty while the lock does not apply
     * ({@see VatAccountMap::lockedAccounts()}: not liable, no «Abrechnung ab», after «Abrechnung
     * bis», record unreadable). Read ONCE per answer — the list hands the result to every row, so the
     * chart costs one read of the mandator, not one per row.
     *
     * @return array{accounts: list<string>, from: ?\DateTimeImmutable} account numbers (as strings — the map's keys come back as int) and «Abrechnung ab»
     */
    private function accountVatLock(?\DateTimeImmutable $day = null): array
    {
        $ledger   = new LedgerService($this->em());
        $settings = $ledger->vatSettings();
        if ($settings === null) {
            return ['accounts' => [], 'from' => null];
        }
        $day ??= new \DateTimeImmutable('today');
        if ($settings->from !== null && $day < $settings->from) {
            $day = $settings->from;
        }
        $locked = (new VatAccountMap($this->em(), $ledger, $settings))->lockedAccounts($day);
        if ($locked === []) {
            return ['accounts' => [], 'from' => null];
        }

        return ['accounts' => array_map('strval', array_keys($locked)), 'from' => $settings->from];
    }

    /**
     * The list's state out of the request — the page's address, or the list query a row URL carries
     * along (`toggle-active?id=…&active=all&f_name=…`), so a row answer counts like the page it
     * stands on. Unknown tabs fall back to «Alle».
     *
     * @return array{0: ListState, 1: ?Account} the state and the open tab's class (null = «Alle»)
     */
    private function accountListState(AccountTree $tree): array
    {
        $state = AccountListing::definition($tree->classNumbers())->readRequest(DI::getRequest());

        return [$state, $tree->classByNumber($state->extra('class'))];
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request = DI::getRequest();
        $fetch   = ListDefinition::isFetch($request);
        $tree    = $this->accountTree();
        [$state, $class] = $this->accountListState($tree);
        if (!$fetch) {
            // The list's help (ADR-048, HELP-003: at the right end of the toolbar) — the page only; a
            // fetch of the region carries none. The window shows the same help in its title bar.
            $this->help->attach('Backend/AccountController/list.help', self::ACCOUNT_NS, [], 'Hilfe: Kontenplan', toolbar: true);
        }
        $vatLock  = $this->accountVatLock();
        $response = $this->html([
            'tree'        => $tree,
            'search'      => $tree->search($state, $class?->getId()),
            'class'       => $class,
            'definition'  => $state->definition,
            'state'       => $state,
            'locks'       => $tree->isEmpty() ? [] : $this->accountActiveLocks(),
            'typeLabels'  => $this->accountTypeLabels(),
            'actionBase'  => $this->accountListBase(),
            'vatAccounts' => $vatLock['accounts'],
            'vatFrom'     => $vatLock['from'],
        ]);
        // The fragment owns its header slots (financial.md, «fragment slots»): «+ Konto» is the
        // entry's most frequent action → the action cell (ADR-033 rev. 2026-10-08); the tabs and the
        // tools → the toolbar (backend-screen.md §0). A FETCH of the region wants the tree alone; an
        // EMPTY chart has no tabs and no tools (board 4g) — only the KMU offer in the body.
        if (!$fetch) {
            $this->layoutManager->addPartials('addButton', 'Backend/AccountController', self::ACCOUNT_NS, 'hc1');
            if (!$tree->isEmpty()) {
                $this->layoutManager->addPartials('toolbar', 'Backend/AccountController', self::ACCOUNT_NS, 'hc2');
            }
        }

        return $response;
    }

    // ── add / edit (window) ──────────────────────────────────────────────

    /**
     * «Konto anlegen» — nothing is managed before the service persists it, so the entity is built
     * from the body. A new account changes the tree's shape (its group's count, maybe a heading
     * becomes a block): the tree region reloads.
     *
     * `#[Csrf]`: the global check covers Fetch POSTs only, and a window form arrives the same
     * without the fetch header (security.md, page-mode POST) — it carries `csrf_token`.
     */
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $account   = new Account(['type' => AccountType::Asset->value]);
        $validator = null;

        if ($request->isPost()) {
            $values = $this->accountValues($request->getPostParameters(), true);
            if (is_string($values)) {
                return $this->accountRefuse($values);
            }
            $account->mapFromArray($values);

            try {
                $this->accountService()->save($account);

                return $this->accountSaved($account, 'Konto «' . $account->label() . '» angelegt', true);
            } catch (InvalidAccountException $e) {
                $validator = $e->validator;
            }
        }

        return $this->renderAccountForm($account, $validator, null);
    }

    /**
     * «Konto bearbeiten»: the managed account is NOT mutated here — the cleaned values go to
     * `AccountService::update()`, which validates a detached draft first; the switch «Aktiv» goes
     * to `setActive()` (the one door that knows the module locks). On refusal the draft is what the
     * window shows.
     */
    #[Csrf]
    protected function editAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $id      = (int) $request->getGetParameter('id');
        $account = $id ? $this->accounts()->find($id) : null;
        if ($account === null) {
            return $this->accountRefuse('Konto nicht gefunden');
        }
        $shown     = $account;
        $validator = null;

        if ($request->isPost()) {
            $body = $request->getPostParameters();
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($body['entity_csrf'] ?? '')), 'account', $account->getId())) {
                return $this->accountRefuse('Invalid token');
            }
            $values = $this->accountValues($body, false);
            if (is_string($values)) {
                return $this->accountRefuse($values);
            }
            $active = self::accountWantsActive($body);
            if ($active === false && $account->isActive() && ($module = $this->accountActiveLocks()[$id] ?? null) !== null) {
                return $this->accountRefuse(self::accountLockText($module));
            }

            $parentBefore   = $account->getParent()?->getId();
            $postableBefore = $account->isPostable();
            try {
                $this->accountService()->update($account, $values);
                if ($active !== null && $active !== $account->isActive()) {
                    $this->accountService()->setActive($account, $active);
                }
                // Another group or «Bebuchbar» changes the tree's shape (the row moves, a group
                // becomes an account); everything else stays where it is and answers with its row.
                $moved = $account->getParent()?->getId() !== $parentBefore || $account->isPostable() !== $postableBefore;

                return $this->accountSaved($account, 'Konto «' . $account->label() . '» gespeichert', $moved);
            } catch (InvalidAccountException $e) {
                $validator = $e->validator;
                $shown     = $e->draft;
            } catch (AccountActiveLockedException $e) {
                return $this->accountRefuse($e->getMessage());
            } catch (AccountNumberChangedException) {
                return $this->accountRefuse('Die Kontonummer ist nach dem Anlegen fix — für eine andere Nummer ein neues Konto anlegen.');
            }
        }

        return $this->renderAccountForm($shown, $validator, $account);
    }

    /**
     * The window (ADR-047), or the page without the script. GET renders it; a refused POST renders
     * it again with the field errors and what was typed (`_dirty_base` echoed — «dirty forms»).
     *
     * @param Account|null $stored the account on edit — excluded from the group select. Compared
     *        BY ID: after a refusal under the account lock the unit of work rolled back and the
     *        EntityManager was replaced, so the objects of the first read are detached.
     */
    private function renderAccountForm(Account $shown, ?AccountValidator $validator, ?Account $stored): HtmlResponse
    {
        $request  = DI::getRequest();
        $isNew    = $shown->getId() === null;
        $storedId = $stored?->getId();
        $parentId = $shown->getParent()?->getId();
        $groups   = [];
        foreach ($this->accounts()->allInOrder() as $candidate) {
            if ($candidate->isPostable() || ($storedId !== null && $candidate->getId() === $storedId)) {
                continue;
            }
            // Active groups are offered; an inactive one only when it is the current group.
            if ($candidate->isActive() || $candidate->getId() === $parentId) {
                $groups[] = $candidate;
            }
        }
        // FIN-TYPE-001: what the journal locks, read from the STORED account (not the draft) —
        // re-read by id, the object handed in may be detached after a refusal under the lock.
        $current = $storedId === null ? null : ($this->accounts()->find($storedId) ?? $stored);
        $locks   = $current === null ? ['type' => false, 'postable' => false] : $this->accountService()->postingLocks($current);
        // S4-17: on a VAT account of the mandator the window shows a fixed line instead of the
        // switch «Nur durch Module bebuchbar» — decided by the STORED number (fixed once created).
        $vatLock = $current === null ? ['accounts' => [], 'from' => null] : $this->accountVatLock();
        $vatFrom = $current !== null && in_array((string) $current->getNumber(), $vatLock['accounts'], true) ? $vatLock['from'] : null;
        // A module needs the STORED account (owner 2026-12-09): its switch «Aktiv» is on and disabled.
        $module  = $current === null ? null : ($this->accountActiveLocks()[(int) $current->getId()] ?? null);
        $posted  = $request->isPost() ? (string) ($request->getPostParameters()['_dirty_base'] ?? '') : '';

        // The window's «Hilfe» (title bar): the list's help — it carries the field sections.
        // Attached BEFORE html(): the base controller renders the attached help into the answer.
        $this->help->attach('Backend/AccountController/list.help', self::ACCOUNT_NS, [], 'Hilfe: Kontenplan');
        $response = $this->html([
            'entry'      => $shown,
            'entityCsrf' => $isNew ? '' : DI::getCsrfService()->generateEntityToken('account', $shown->getId()),
            'validator'  => $validator ?? new AccountValidator($shown),
            'typeLabels' => $this->accountTypeLabels(),
            'groups'     => $groups,
            'locks'      => $locks,
            'storedType' => $current?->getType(),
            'actionBase' => $this->accountListBase(),
            'vatFrom'    => $vatFrom,
            'lockedBy'   => $current !== null && $current->isActive() ? $module : null,
            'listQuery'  => $this->accountListQuery(),
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'dirtyBase'  => preg_match('/^[0-9a-f]{8}$/', $posted) === 1 ? $posted : '',
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('edit', 'Backend/AccountController', self::ACCOUNT_NS);

        return $response;
    }

    /**
     * The list query the request carries along (the tab, the filter, the search of the page the
     * row stands on) — the window posts it back with its action, so the row answer counts like the
     * page. Rebuilt from the definition: only the list's own keys travel.
     */
    private function accountListQuery(): string
    {
        [$state] = $this->accountListState($this->accountTree());

        return $state->query(AccountListing::VIEW_ONLY);
    }

    // ── active switch ────────────────────────────────────────────────────

    /**
     * The row's switch «Aktiv», at once (`data-fetch-toggle`, session CSRF via header). An account
     * a module needs cannot be switched off (owner 2026-12-09): the switch is disabled, and a POST
     * that tries anyway is refused here before the service refuses it too.
     */
    #[Fetch, HttpMethod('POST')]
    protected function toggleActiveAction(): FetchResponse
    {
        $id      = (int) DI::getRequest()->getGetParameter('id');
        $account = $id ? $this->accounts()->find($id) : null;
        if ($account === null) {
            return $this->fetchError('Konto nicht gefunden');
        }

        $active = (bool) (DI::getRequest()->getJsonBody()['value'] ?? !$account->isActive());
        if (!$active && $account->isActive() && ($module = $this->accountActiveLocks()[$id] ?? null) !== null) {
            return $this->fetchError(self::accountLockText($module));
        }
        try {
            $this->accountService()->setActive($account, $active);
        } catch (InvalidAccountException) {
            return $this->fetchError('Konto ist unvollständig — zuerst bearbeiten.');
        } catch (AccountActiveLockedException $e) {
            // The server net under the disabled switch: a module needs the account (a race, a crafted POST).
            return $this->fetchError($e->getMessage());
        }

        return $this->accountRowAnswer($account);
    }

    // ── answers ──────────────────────────────────────────────────────────

    /**
     * A save from the window (ADR-047): close the window; the ROW answers in place (tab, open groups
     * and scroll stay — «closing returns to the exact place»), unless the tree changed its shape
     * ($reshaped: a new account, another group, «Bebuchbar»), then the tree region reloads from the
     * page's address. Without the script: flash and back to the list.
     */
    private function accountSaved(Account $account, string $flash, bool $reshaped): FetchResponse|RedirectResponse
    {
        // Back where the user was (owner 2026-12-09, «Schliessen bringt dich genau dorthin zurück»):
        // the list's state travels along, and the path to the saved row opens (`reveal`). The groups
        // opened by hand are page state — core.js sends them with the region reload
        // (`data-fetch-region-keep`); a plain page load (no script) cannot know them.
        $reveal = (string) $account->getId();
        if (!ListDefinition::isFetch(DI::getRequest())) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);
            [$state] = $this->accountListState($this->accountTree());

            return $this->redirect(rtrim($this->accountListBase() . '/list?' . $state->query([AccountListing::OPENED => '', AccountListing::REVEAL => $reveal]), '?'), 303);
        }
        $this->messageService->pushFlash('success', $flash);
        if ($reshaped) {
            return $this->fetch()
                ->setStatus('success')
                ->setData(['id' => $account->getId()])
                ->addCommand('close-window')
                ->addCommand('refresh-region', ['name' => AccountListing::definition()->region(), 'params' => [AccountListing::REVEAL => $reveal]]);
        }

        return $this->accountRowAnswer($account)->addCommand('close-window');
    }

    private function accountRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($this->accountListBase() . '/list', 303);
    }

    /**
     * A save that changed one account row answers with that row, not with `reload` (ADR-047
     * addendum 2026-10-10): `_row` — the partial the list renders — replaces the row in place.
     * Push the flash BEFORE calling: `fetch()` takes the in-place flash buffer when it is built.
     */
    private function accountRowAnswer(Account $account): FetchResponse
    {
        return $this->fetch()
            ->setStatus('success')
            ->setData(['id' => $account->getId()])
            ->replaceRow('account', (int) $account->getId(), $this->accountRowHtml($account));
    }

    /**
     * The account's row, rendered by the list's own partial — its kind, weight and count read from
     * the tree under the list state the request carries (the row URLs carry the page's list query),
     * the «Nur MWST» badge and the module lock read once.
     */
    private function accountRowHtml(Account $account): string
    {
        $tree            = $this->accountTree();
        [$state, $class] = $this->accountListState($tree);
        $search          = $tree->search($state, $class?->getId());
        $id              = (int) $account->getId();
        $vatLock         = $this->accountVatLock();
        if ($tree->find($id) === null) {
            return '';
        }

        return (new TemplateRenderer(self::ACCOUNT_NS))->partial('Backend/AccountController/_row', [
            'account'     => $tree->account($id),
            'kind'        => $tree->kind($id),
            'level'       => $tree->level($id),
            'count'       => $search->count($id),
            'searching'   => $search->isSearching(),
            'expandable'  => array_filter($tree->children($id), $search->shows(...)) !== [],
            'deviating'   => $tree->deviatingType($id),
            'definition'  => $state->definition,
            'listQuery'   => $state->query(),
            'lockedBy'    => $this->accountActiveLocks()[$id] ?? null,
            'typeLabels'  => $this->accountTypeLabels(),
            'actionBase'  => $this->accountListBase(),
            'vatAccounts' => $vatLock['accounts'],
            'vatFrom'     => $vatLock['from'],
        ]);
    }

    // ── KMU chart ────────────────────────────────────────────────────────

    /** Confirmation modal for «KMU-Kontenrahmen übernehmen» — only while the chart is empty. */
    protected function confirmAdoptKmuChartAction(): HtmlResponse|FetchResponse
    {
        if (!$this->accounts()->isEmpty()) {
            return $this->fetchError('Der Kontenplan ist nicht leer — der KMU-Kontenrahmen wird nur in einen leeren Kontenplan übernommen.');
        }

        $response = $this->html(['actionBase' => $this->accountListBase()]);
        $this->layoutManager->addPartials('confirmAdoptKmuChart', 'Backend/AccountController', self::ACCOUNT_NS);

        return $response;
    }

    #[Fetch, HttpMethod('POST')]
    protected function adoptKmuChartAction(): FetchResponse
    {
        try {
            $created = $this->accountService()->adoptKmuChart();
        } catch (ChartNotEmptyException) {
            return $this->fetchError('Der Kontenplan ist nicht leer — der KMU-Kontenrahmen wird nur in einen leeren Kontenplan übernommen.');
        }
        $this->messageService->pushFlashAfterRedirect('success', 'KMU-Kontenrahmen übernommen: ' . $created . ' Konten und Gruppen');

        // A bulk fill of the empty chart — the whole list is new, a reload is the honest answer.
        return $this->fetch()->setStatus('success')->addCommand('close-modal')->addCommand('reload');
    }
}
