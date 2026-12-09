<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Repositories\DunnedInvoice;
use Z77\Module\Debtor\Repositories\DunnedSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Auftragswesen › Mahnungen as three lists, one per TAB (owner 2026-12-09, decisions F1–F11 in
 * debtor.md; the board «Mahnungen» on the developer canvas) — the tabs change columns AND actions
 * (table rule 6), so each has its own definition, its own id and its own «Spalten» choice:
 *
 *   - «Fällig» (`dunning-due`, the default — F8): the due list as of the Stichtag, computed in PHP
 *     by `DunningService::dueList()`. Sort and «Spalten», NO column search and no paging (F10 — a
 *     named exception in debtor.md: few rows, every one pre-ticked for the run). The leading cells:
 *     the selection of «Mahnlauf starten» and the lock that opens the invoice. The as-of day is the
 *     PATTERN extra `as_of` ('' = today);
 *   - «Gemahnt» (`dunning-dunned`): one row per dunned invoice with its LATEST notice and something
 *     open on the invoice or its fees (F5) — a full standard list (F10): column search in the
 *     database, sort, 50 a page, «Spalten». The leading cells: the selection of «Per E-Mail senden
 *     …» (F3, the head ticks all — `checkAll`) and the ⋮ of the notice. Filters «Mahnlauf» (`run`,
 *     a run id), «Versand» (`sent`), «Stufe» (`stage`, a level code);
 *   - «Erledigt» (`dunning-settled`, the LAST tab — D1, F2): the dunned invoices with nothing open,
 *     read only — a full standard list; the lock opens the invoice. Filters «Zeitraum» (`period`,
 *     starting on «letzte 90 Tage» — F7) and «Wie» (`how`, F6).
 *
 * The view (`?view=`) is an extra of every definition, «Fällig» first — so its plain `/list` is
 * the default and every link of another tab keeps its tab. «Rechnung» and «Debitor» identify the
 * row and are FIXED. The controller renders with `ColumnChoice::apply(…Definition())`; these
 * methods stay pure.
 */
final class DunningListing
{
    public const LIMIT = 50;

    public const VIEW_DUE     = 'due';
    public const VIEW_DUNNED  = 'dunned';
    public const VIEW_SETTLED = 'settled';

    /** View → tab label, in tab order; the first is the default (F8). */
    public const VIEWS = [self::VIEW_DUE => 'Fällig', self::VIEW_DUNNED => 'Gemahnt', self::VIEW_SETTLED => 'Erledigt'];

    /** «Versand» of «Gemahnt»: covered = a mail waits in the outbox or went out (`DocumentMailer::COVERING_STATES`). */
    public const SENT_FILTER = ['' => 'Alle', 'unsent' => 'nicht gesendet', 'sent' => 'gesendet'];

    /** «Zeitraum» of «Erledigt» (F7): settled within the last 90 days — the default —, this year, any time. */
    public const PERIOD_FILTER = ['last90' => 'letzte 90 Tage', 'year' => 'dieses Jahr', 'all' => 'alle'];

    /** «Wie» of «Erledigt» (F6). */
    public const HOW_FILTER = ['' => 'Alle'] + DunnedInvoice::SETTLEMENTS;

    private const DAY   = '/^\d{4}-\d{2}-\d{2}$/';
    private const RUN   = '/^[1-9]\d{0,9}$/';
    private const STAGE = '/^[a-z0-9][a-z0-9_.-]{0,39}$/';

    /** «Fällig» — sort and «Spalten», no column search (F10). */
    public static function dueDefinition(): ListDefinition
    {
        return new ListDefinition('dunning-due', [
            Column::slot('Auswahl', '2rem'),
            Column::slot('Rechnung öffnen', '2rem'),
            Column::plain('Rechnung', '6.5rem', 'number', numeric: true, descendingFirst: true, id: 'number', fixed: true),
            Column::plain('Debitor', 'minmax(10rem, 2fr)', 'name', id: 'name', fixed: true),
            Column::plain('fällig am', '6.5rem', 'due', priority: '3', id: 'due'),
            Column::plain('offen', '7.5rem', 'open', numeric: true, descendingFirst: true, id: 'open'),
            Column::plain('bisher', '10rem', 'current', priority: '2', id: 'current'),
            Column::plain('nächste Stufe', '10rem', 'next', id: 'next'),
            Column::plain('fällig seit', '7rem', 'since', id: 'since'),
            Column::plain('Gebühr', '5.5rem', 'fee', numeric: true, priority: '2', descendingFirst: true, id: 'fee'),
        ], 'since', self::LIMIT, self::views() + ['as_of' => self::DAY]);
    }

    /** «Gemahnt» — the full standard list (F10). */
    public static function dunnedDefinition(string $currency): ListDefinition
    {
        return new ListDefinition('dunning-dunned', [
            Column::checkAll('dunning-mail', 'Auswahl'),
            Column::slot('Aktionen', '2.5rem'),
            Column::search('f_nr', 'Rechnung', '7rem', 'number', Parsers::integer(10), numeric: true, descendingFirst: true, fixed: true),
            Column::search('f_name', 'Debitor', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('Stufe', '10rem', 'level', descendingFirst: true, id: 'level'),
            Column::search('f_date', 'gemahnt am', '8rem', 'date', Parsers::dateRange(), descendingFirst: true),
            Column::plain('Mahnlauf', '10rem', priority: '3', id: 'run_by'),
            Column::search('f_open', 'offen', '7.5rem', 'open', Parsers::amount($currency), numeric: true, descendingFirst: true, inputMode: 'decimal'),
            Column::plain('Gebühr offen', '7rem', 'fee', numeric: true, priority: '2', descendingFirst: true, id: 'fee'),
            Column::plain('Versand', '9.5rem', id: 'shipping'),
            Column::plain('E-Mail', 'minmax(9rem, 1.2fr)', priority: '3', id: 'email'),
            Column::plain('nächste Stufe', '10rem', id: 'next'),
        ], 'date', self::LIMIT, self::views() + ['run' => self::RUN, 'sent' => array_map('strval', array_keys(self::SENT_FILTER)), 'stage' => self::STAGE]);
    }

    /** «Erledigt» — the full standard list, read only (F10). */
    public static function settledDefinition(): ListDefinition
    {
        return new ListDefinition('dunning-settled', [
            Column::slot('Rechnung öffnen', '2rem'),
            Column::search('f_nr', 'Rechnung', '7rem', 'number', Parsers::integer(10), numeric: true, descendingFirst: true, fixed: true),
            Column::search('f_name', 'Debitor', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('höchste Stufe', '10rem', 'level', descendingFirst: true, id: 'level'),
            Column::search('f_date', 'zuletzt gemahnt', '8.5rem', 'date', Parsers::dateRange(), priority: '2', descendingFirst: true),
            Column::search('f_settled', 'erledigt am', '8rem', 'settled', Parsers::dateRange(), descendingFirst: true),
            Column::plain('wie', '8rem', id: 'settlement'),
            Column::plain('Gebühr', '6rem', 'fee', numeric: true, priority: '3', descendingFirst: true, id: 'fee'),
        ], 'settled', self::LIMIT, self::views() + ['period' => array_keys(self::PERIOD_FILTER), 'how' => array_map('strval', array_keys(self::HOW_FILTER))]);
    }

    /** The tab of a request value — «Fällig» for anything else (F8). */
    public static function viewOf(mixed $value): string
    {
        return is_string($value) && isset(self::VIEWS[$value]) ? $value : self::VIEW_DUE;
    }

    /**
     * What «Gemahnt» asks the repository for. $noticeIds: the notices the outbox covers when the
     * filter «Versand» is set (null = not set — or no outbox), kept for «gesendet», left out for
     * «nicht gesendet».
     *
     * @param list<int>|null $coveredNoticeIds
     */
    public static function dunnedSearch(ListState $state, ?array $coveredNoticeIds = null): DunnedSearch
    {
        $date = $state->parsed('f_date');
        $sent = $state->extra('sent');

        return new DunnedSearch(
            DunnedSearch::TAB_DUNNED,
            $state->parsed('f_nr'),
            self::text($state->parsed('f_name')),
            $date[0] ?? null,
            $date[1] ?? null,
            $state->parsed('f_open'),
            runId: $state->extra('run') !== '' ? (int) $state->extra('run') : null,
            levelCode: $state->extra('stage') !== '' ? $state->extra('stage') : null,
            noticeIds: $sent !== '' && $coveredNoticeIds !== null ? $coveredNoticeIds : null,
            excludeNotices: $sent === 'unsent',
            sort: $state->sort,
            descending: $state->descending,
        );
    }

    /** What «Erledigt» asks the repository for, the «Zeitraum» counted back from $today. */
    public static function settledSearch(ListState $state, \DateTimeImmutable $today): DunnedSearch
    {
        $date    = $state->parsed('f_date');
        $settled = $state->parsed('f_settled');
        $since   = match ($state->extra('period')) {
            'last90' => $today->modify('-90 days')->format('Y-m-d'),
            'year'   => $today->format('Y') . '-01-01',
            default  => null,
        };

        return new DunnedSearch(
            DunnedSearch::TAB_SETTLED,
            $state->parsed('f_nr'),
            self::text($state->parsed('f_name')),
            $date[0] ?? null,
            $date[1] ?? null,
            null,
            $settled[0] ?? null,
            $settled[1] ?? null,
            since: $since,
            settlement: $state->extra('how') !== '' ? $state->extra('how') : null,
            sort: $state->sort,
            descending: $state->descending,
        );
    }

    /**
     * The due list in the order of $state's sort — in PHP, the list is computed there (F10). Ties
     * by invoice number, so the order is stable.
     *
     * @param list<array{invoice: \Z77\Module\Debtor\Entities\Invoice, open: \Z77\Shared\Money\Money, current: ?\Z77\Module\Debtor\Entities\DunningLevel, next: \Z77\Module\Debtor\Entities\DunningLevel, dueSince: \DateTimeImmutable}> $due
     * @return list<array{invoice: \Z77\Module\Debtor\Entities\Invoice, open: \Z77\Shared\Money\Money, current: ?\Z77\Module\Debtor\Entities\DunningLevel, next: \Z77\Module\Debtor\Entities\DunningLevel, dueSince: \DateTimeImmutable}>
     */
    public static function sortDue(array $due, ListState $state): array
    {
        $key = static fn(array $i): mixed => match ($state->sort) {
            'number'  => (int) $i['invoice']->getNumber(),
            'name'    => mb_strtolower($i['invoice']->getAddress()->getName() . ' ' . $i['invoice']->getAddress()->getFirstName()),
            'due'     => $i['invoice']->getDueDate()->format('Y-m-d'),
            'open'    => $i['open']->minor,   // integer minor units — never a float (I14)
            'current' => $i['current']?->getLevel() ?? 0,
            'next'    => $i['next']->getLevel(),
            'fee'     => $i['next']->getFee(),
            default   => $i['dueSince']->format('Y-m-d'),
        };
        usort($due, static function (array $a, array $b) use ($key, $state): int {
            $order = $key($a) <=> $key($b);
            if ($order === 0) {
                $order = (int) $a['invoice']->getNumber() <=> (int) $b['invoice']->getNumber();
            }

            return $state->descending ? -$order : $order;
        });

        return $due;
    }

    /** @return array{view: list<string>} the tab as an extra — «Fällig» first, the default */
    private static function views(): array
    {
        return ['view' => array_keys(self::VIEWS)];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
