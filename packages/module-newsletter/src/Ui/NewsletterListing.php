<?php
namespace Z77\Module\Newsletter\Ui;

use Z77\Module\Newsletter\Mail\Exclusions;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Repositories\NewsletterSearch;
use Z77\Module\Newsletter\Sending\RecipientStatus;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The five STANDARD LISTS of the newsletter screens (listing.md):
 *
 *   - {@see definition()} — Newsletter › Newsletter: one row per newsletter. Columns: the state icon
 *     (opens the window) · ⋮ · Titel ⌕ · Betreff ⌕ · Empfänger ⌕ (the source's label) · Status (in
 *     words) · Versand (the planned time, then the time it was sent) · Geändert ↓; the extra `view` is the toolbar's tabs ({@see NewsletterSearch::VIEWS}).
 *     Searched and sorted in the database, 50 per page;
 *   - {@see liveDefinition()} — the tab «Empfänger» of a draft: the LIVE list the source gives now.
 *     Columns: Senden (the selection checkbox, «Alle auswählen» in the head) · Name ⌕ · E-Mail ⌕ · Sprache · one column per
 *     placeholder of the source · Hinweis ⌕ (owner 2026-12-17). The source answers with the whole list, so search, sort
 *     and paging run in PHP ({@see filterCandidates()}); the excluded stand at the end;
 *   - {@see sentDefinition()} — the tab «Versand» once sent: the frozen recipients with their state.
 *     Columns: ⋮ (failed rows only) · Name ⌕ · E-Mail ⌕ · Status ⌕ · Zeit / Grund; the failed first.
 *     In PHP as well ({@see filterStatuses()}) — the state comes from the outbox, row by row;
 *   - {@see chooseDefinition()} — the selection window «Aus Vorlage …» / «Aus Newsletter …»
 *     (listing.md «The picker»): Übernehmen · Titel ⌕ · Betreff ⌕ · Empfänger ⌕ · Status ⌕ («Aus
 *     Newsletter …» only) · Geändert ↓, searched and sorted by the same repository query as the
 *     newsletter list ({@see search()}). No «Spalten»;
 *   - {@see previewDefinition()} — the selection window «Empfänger wählen» for «Mail anzeigen für»:
 *     Übernehmen · Name ⌕ · E-Mail ⌕ over the live list's recipients, in PHP ({@see filterCandidates()}).
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C4, 2026-12-09) — only on
 * the newsletter list: «Titel» identifies the newsletter — FIXED; the state icon and ⋮ are leading
 * cells; «Betreff», «Empfänger», «Status» (`status`), «Versand» (`send`) and «Geändert» (`updated`, the default sort —
 * it stays the sort while hidden) are choosable, one choice for every tab (Q4). The two lists IN
 * THE NEWSLETTER WINDOW offer none (exceptions, newsletter.md): the live list and the recipients of a send —
 * «Übernehmen» is a page load that would close the window (and lose a new, unsaved newsletter),
 * and the recipients of a send have two data columns beside the identifying name and e-mail. Every
 * column of theirs with an id is FIXED (a search column's id is its key), the others carry none —
 * nothing of them is choosable, so a hand-made POST cannot hide a cell their rows always render —
 * the same holds for the two selection windows; the trait still builds their definitions through `ColumnChoice::apply()` (the source scan,
 * tests/listing.php E9). This class stays pure.
 */
final class NewsletterListing
{
    public const ID = 'newsletter-find';

    public const LIVE_ID = 'newsletter-live';

    public const SENT_ID = 'newsletter-sent';

    public const CHOOSE_ID = 'newsletter-choose-find';

    public const PREVIEW_ID = 'newsletter-preview-find';

    public const LIMIT = 50;

    /** One page of the selection window — as the customer and the article picker. */
    public const CHOOSE_LIMIT = 25;

    /**
     * The Art of a newsletter, basis => label — the select «Art» on the tab «Empfänger» and the
     * send dialog's fact line (newsletter-sources-bauplan stage 1; wording R4, owner 2026-12-06).
     * «Werbung an Kunden» names a newsletter sent before ADR-063; a draft cannot choose it
     * ({@see basisLabels()}).
     */
    public const BASIS_LABELS = [
        NewsletterView::BASIS_OPT_IN   => 'Werbung mit Einwilligung',
        NewsletterView::BASIS_CUSTOMER => 'Werbung an Kunden',
        NewsletterView::BASIS_SERVICE  => 'Mitteilung (keine Werbung)',
    ];

    /**
     * What the select «Art» offers: the two Arten, and beside them the one a newsletter that is no draft has.
     *
     * @return array<string, string> basis => label
     */
    public static function basisLabels(string $stored = ''): array
    {
        return array_intersect_key(self::BASIS_LABELS, array_flip([...NewsletterView::SELECTABLE_BASES, $stored]));
    }

    /** The toolbar tabs, view => label (the keys are {@see NewsletterSearch::VIEWS}). */
    public const VIEWS = [
        'drafts'    => 'Entwürfe',
        'sending'   => 'Geplant / Versand',
        'sent'      => 'Gesendet',
        'templates' => 'Vorlagen',
    ];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Newsletter öffnen'),
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_title', 'Titel', 'minmax(8rem, 1.2fr)', 'title', Parsers::text(), fixed: true),
            Column::search('f_subject', 'Betreff', 'minmax(8rem, 1.2fr)', 'subject', Parsers::text(), priority: '3'),
            Column::search('f_source', 'Empfänger', '11rem', null, Parsers::text(), priority: '2'),
            Column::plain('Status', 'minmax(9rem, 1fr)', id: 'status'),
            Column::plain('Versand', '8.5rem', 'send', descendingFirst: true, id: 'send'),
            Column::plain('Geändert', '12rem', 'updated', descendingFirst: true, priority: '2', id: 'updated'),
        ], 'updated', self::LIMIT, ['view' => NewsletterSearch::VIEWS]);
    }

    /**
     * What the repository is asked for. The source column searches the sources' LABELS (what the
     * operator reads) — the matching keys go to the database.
     *
     * @param array<string, string> $sourceLabels key => label
     * @param string|null $view the view of a list without the tabs (the selection window), null = the state's
     * @param list<string>|null $states only these states of the view, null = all
     */
    public static function search(ListState $state, array $sourceLabels, ?string $view = null, ?array $states = null): NewsletterSearch
    {
        $source = $state->parsed('f_source');
        $keys   = null;
        if (is_string($source) && $source !== '') {
            $keys = array_values(array_map('strval', array_keys(array_filter(
                $sourceLabels,
                static fn(string $label, string $key): bool => mb_stripos($label, $source) !== false || mb_stripos($key, $source) !== false,
                ARRAY_FILTER_USE_BOTH
            ))));
        }

        return new NewsletterSearch(
            $view ?? $state->extra('view'),
            $state->parsed('f_title'),
            $state->parsed('f_subject'),
            $keys,
            $state->sort,
            $state->descending,
            $states,
        );
    }

    /**
     * The selection window «Aus Vorlage …» / «Aus Newsletter …»: the templates, or every newsletter that
     * went out with every draft ({@see NewsletterSearch::ORIGINALS}); the newest change first, so the last
     * one worked on stands on top. «Status» tells a draft from a newsletter that went out (owner
     * 2026-12-20); every template would read the same, so that list has no such column. `kind` is an
     * extra — every link of the list carries it.
     */
    public static function chooseDefinition(string $kind): ListDefinition
    {
        $status = $kind === 'newsletter';

        // On a narrow window «Betreff» and «Empfänger» make room for «Status», which makes room for the title.
        return new ListDefinition(self::CHOOSE_ID, [
            Column::slot('Übernehmen'),
            Column::search('f_title', 'Titel', 'minmax(9rem, 1.4fr)', 'title', Parsers::text(), fixed: true),
            Column::search('f_subject', 'Betreff', 'minmax(5rem, 1.6fr)', 'subject', Parsers::text(), priority: '3', fixed: true),
            Column::search('f_source', 'Empfänger', 'minmax(6.5rem, 12rem)', null, Parsers::text(), priority: $status ? '3' : '2', fixed: true),
            ...($status ? [Column::search('f_status', 'Status', '8rem', 'state', Parsers::text(), priority: '2', fixed: true)] : []),
            Column::plain('Geändert', '6.5rem', 'updated', descendingFirst: true),
        ], 'updated', self::CHOOSE_LIMIT, ['kind' => ['template', 'newsletter']]);
    }

    /**
     * What the selection window asks the repository for. «Status» searches the WORDS the operator
     * reads ({@see SendStatus::STATE_WORDS}) — the matching states go to the database.
     *
     * @param array<string, string> $sourceLabels key => label
     */
    public static function chooseSearch(ListState $state, array $sourceLabels): NewsletterSearch
    {
        $word   = (string) $state->parsed('f_status');
        $states = $word === '' ? null : array_keys(array_filter(SendStatus::STATE_WORDS, static fn(string $label): bool => mb_stripos($label, $word) !== false));

        return self::search($state, $sourceLabels, $state->extra('kind') === 'newsletter' ? NewsletterSearch::ORIGINALS : 'templates', $states);
    }

    /** The selection window «Empfänger wählen»: whose mail the preview shows. */
    public static function previewDefinition(): ListDefinition
    {
        return new ListDefinition(self::PREVIEW_ID, [
            Column::slot('Übernehmen'),
            Column::search('f_name', 'Name', 'minmax(9rem, 1fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_email', 'E-Mail', 'minmax(11rem, 1.3fr)', 'email', Parsers::text(), fixed: true),
        ], 'name', self::CHOOSE_LIMIT);
    }

    /**
     * The live list. One column per placeholder the source declares («{name}» as the head),
     * so the operator sees what `{briefanrede}` will say for whom.
     *
     * The leading cell is the SELECTION «Senden» (owner 2026-12-09 — a selection for the send, not an
     * on/off property, so the shared selection checkbox of table rule 5a instead of a switch): its
     * head is «Alle auswählen» (`Column::checkAll()`) over the rows of the window's own selection
     * form {@see selectionForm()} — `$key` is the window's DOM key, so two open windows never share it.
     *
     * @param array<string, string> $placeholders name => description
     */
    public static function liveDefinition(array $placeholders = [], string $key = '0'): ListDefinition
    {
        $columns = [
            Column::checkAll(self::selectionForm($key), 'Senden'),
            Column::search('f_name', 'Name', 'minmax(9rem, 1fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_email', 'E-Mail', 'minmax(11rem, 1.3fr)', 'email', Parsers::text(), fixed: true),
            Column::plain('Sprache', '5.5rem', priority: '3'),
        ];
        foreach (array_keys($placeholders) as $name) {
            $columns[] = Column::plain("{" . $name . "}", 'minmax(7rem, 1fr)', priority: '3');
        }
        $columns[] = Column::search('f_note', 'Hinweis', 'minmax(8rem, 1.5fr)', null, Parsers::text(), priority: '2', fixed: true);

        return new ListDefinition(self::LIVE_ID, $columns, 'name', self::LIMIT);
    }

    /** The id of a window's selection form — the rows' checkboxes join it by `form=` (core.js «check all»). */
    public static function selectionForm(string $key): string
    {
        return self::LIVE_ID . '-select-' . $key;
    }

    /**
     * Whether the operator may tick / untick a live-list candidate: it gets the mail, or it was
     * excluded BY HAND. Every other reason (the source's own, the gate's) is final —
     * the row's checkbox is disabled and «Alle auswählen» passes it by.
     */
    public static function isSelectable(RecipientCandidate $candidate): bool
    {
        return $candidate->excludedReason === null || $candidate->excludedReason === Exclusions::MANUAL;
    }

    /**
     * The cell «Hinweis» of the live list: why the candidate gets no mail, else which of the source's
     * placeholders are empty for it ('' = nothing to say).
     *
     * @param list<string> $placeholders their names
     */
    public static function hint(RecipientCandidate $candidate, array $placeholders): string
    {
        $empty = array_filter($placeholders, static fn(string $name): bool => trim($candidate->values[$name] ?? '') === '');

        return $candidate->excludedReason ?? ($empty !== [] ? '{' . implode('}, {', $empty) . '} leer' : '');
    }

    /**
     * The live list as shown: searched by name / e-mail / «Hinweis» (case-insensitive, contains), sorted, the
     * EXCLUDED at the end (board: they stand last), the original index kept (it marks the row).
     *
     * @param list<RecipientCandidate> $candidates
     * @param list<string> $placeholders the names of the source's placeholders ({@see hint()})
     * @return list<array{index: int, candidate: RecipientCandidate}>
     */
    public static function filterCandidates(array $candidates, ListState $state, array $placeholders): array
    {
        $name  = (string) ($state->parsed('f_name') ?? '');
        $email = (string) ($state->parsed('f_email') ?? '');
        $note  = (string) ($state->parsed('f_note') ?? '');
        $rows  = [];
        foreach ($candidates as $index => $candidate) {
            if ($name !== '' && mb_stripos($candidate->name, $name) === false) {
                continue;
            }
            if ($email !== '' && mb_stripos($candidate->email, $email) === false) {
                continue;
            }
            if ($note !== '' && mb_stripos(self::hint($candidate, $placeholders), $note) === false) {
                continue;
            }
            $rows[] = ['index' => $index, 'candidate' => $candidate];
        }
        $field = $state->sort === 'email' ? 'email' : 'name';
        $sign  = $state->descending ? -1 : 1;
        usort($rows, static function (array $a, array $b) use ($field, $sign): int {
            $ax = $a['candidate']->excludedReason !== null;
            $bx = $b['candidate']->excludedReason !== null;
            if ($ax !== $bx) {
                return $ax ? 1 : -1;
            }
            $byField = strcasecmp(self::sortKey($a['candidate'], $field), self::sortKey($b['candidate'], $field)) * $sign;

            return $byField !== 0 ? $byField : $a['index'] <=> $b['index'];
        });

        return $rows;
    }

    public static function sentDefinition(): ListDefinition
    {
        return new ListDefinition(self::SENT_ID, [
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_name', 'Name', 'minmax(9rem, 1fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_email', 'E-Mail', 'minmax(11rem, 1.3fr)', 'email', Parsers::text(), fixed: true),
            Column::search('f_state', 'Status', '9rem', 'state', Parsers::text(), fixed: true),
            Column::plain('Zeit / Grund', 'minmax(8rem, 1fr)', priority: '2'),
        ], 'state', self::LIMIT);
    }

    /**
     * The recipients of a send as shown: searched by name / e-mail / the state in words, sorted —
     * by state the FAILED first (the open work), then waiting, sent, excluded.
     *
     * @param list<RecipientStatus> $statuses
     * @return list<RecipientStatus>
     */
    public static function filterStatuses(array $statuses, ListState $state): array
    {
        $name   = (string) ($state->parsed('f_name') ?? '');
        $email  = (string) ($state->parsed('f_email') ?? '');
        $word   = (string) ($state->parsed('f_state') ?? '');
        $rows   = array_values(array_filter($statuses, static fn(RecipientStatus $s): bool =>
            ($name === '' || mb_stripos($s->recipient->name, $name) !== false)
            && ($email === '' || mb_stripos($s->recipient->email, $email) !== false)
            && ($word === '' || mb_stripos(self::stateWord($s), $word) !== false || mb_stripos($s->label(), $word) !== false)));
        $sign   = $state->descending ? -1 : 1;
        $sort   = $state->sort;
        usort($rows, static function (RecipientStatus $a, RecipientStatus $b) use ($sort, $sign): int {
            $cmp = match ($sort) {
                'name'  => strcasecmp($a->recipient->name !== '' ? $a->recipient->name : $a->recipient->email, $b->recipient->name !== '' ? $b->recipient->name : $b->recipient->email),
                'email' => strcasecmp($a->recipient->email, $b->recipient->email),
                default => self::stateRank($a) <=> self::stateRank($b),
            };

            return $cmp !== 0 ? $cmp * $sign : $a->recipient->id <=> $b->recipient->id;
        });

        return $rows;
    }

    /** The recipient's state as ONE word for the status column (the detail stands in «Zeit / Grund»). */
    public static function stateWord(RecipientStatus $status): string
    {
        return match (self::stateRank($status)) {
            0       => 'Fehlgeschlagen',
            1       => 'Wartet',
            2       => 'Gesendet',
            default => 'Ausgeschlossen',
        };
    }

    /** 0 failed · 1 waiting · 2 sent · 3 excluded. */
    public static function stateRank(RecipientStatus $status): int
    {
        return match (true) {
            $status->recipient->state === 'excluded' => 3,
            $status->recipient->state === 'failed'   => 0,
            $status->delivery === 'sent'             => 2,
            $status->delivery === 'failed'           => 0,
            default                                  => 1,
        };
    }

    private static function sortKey(RecipientCandidate $candidate, string $field): string
    {
        return $field === 'email' ? $candidate->email : ($candidate->name !== '' ? $candidate->name : $candidate->email);
    }
}
