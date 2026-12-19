<?php

namespace Z77\Module\Newsletter\SignUp\Ui;

use Z77\Module\Newsletter\SignUp\Repositories\SignUpSearch;
use Z77\Module\Newsletter\SignUp\SignUpStatus;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Newsletter › Anmeldungen as two standard lists (ADR-064 stage 5, board `AnmeldungListe`, owner 2026-12-18),
 * 50 per page, each with its own id, so its own choice of columns:
 *
 *   - {@see openDefinition()} — tab «Offen»: ⋮ · Eingang (newest first) · E-Mail · Anmeldung für · Status · Mail ·
 *     Bestätigt · Ergebnis, with the filter «Status»;
 *   - {@see doneDefinition()} — tab «Erledigt», read only: the lock · Eingang · E-Mail · Anmeldung für · Status ·
 *     Bestätigt (newest first) · Von · Ergebnis.
 *
 * «Anmeldung für» — column and filter — exists only where more than one thing can be signed up for (owner
 * 2026-12-18, board answer 4). The column chooser «Spalten» (table rule 7): «E-Mail» identifies the request —
 * FIXED; the ⋮ and the lock are leading cells; every other column is choosable. The actions render with
 * `ColumnChoice::apply(…)`; these methods stay pure.
 */
final class SignUpListing
{
    public const OPEN_ID = 'newsletter-sign-ups';
    public const DONE_ID = 'newsletter-sign-ups-done';

    public const LIMIT = 50;

    /** The filter «Status ▾» of the tab «Offen»: URL value => word ('' = all). */
    public const STATUS_FILTER = [
        ''                        => 'Alle',
        SignUpStatus::WAITING     => SignUpWords::STATUS[SignUpStatus::WAITING],
        SignUpStatus::UNCONFIRMED => SignUpWords::STATUS[SignUpStatus::UNCONFIRMED],
        SignUpStatus::ERROR       => SignUpWords::STATUS[SignUpStatus::ERROR],
    ];

    /** @param array<string, string> $titles hand-over key => title, as registered */
    public static function openDefinition(array $titles): ListDefinition
    {
        return new ListDefinition(self::OPEN_ID, [
            Column::slot('Aktionen', '1.6rem'),
            Column::plain('Eingang', '9.5rem', 'created', descendingFirst: true, id: 'created'),
            Column::search('f_email', 'E-Mail', 'minmax(11rem, 1fr)', 'email', Parsers::text(), fixed: true),
            ...self::subjectColumn($titles),
            Column::plain('Status', '9.8rem', id: 'status_word'),
            // Fixed: its longest words are known («keine · unzustellbar») and must be readable uncut.
            Column::plain('Mail', '9.5rem', priority: '2', id: 'mail'),
            Column::plain('Bestätigt', '9.5rem', 'confirmed', priority: '2', descendingFirst: true, id: 'confirmed'),
            Column::plain('Ergebnis', 'minmax(10rem, 1.25fr)', priority: '3', id: 'result'),
        ], 'created', self::LIMIT, ['status' => array_map(strval(...), array_keys(self::STATUS_FILTER))] + self::subjectExtra($titles));
    }

    /** @param array<string, string> $titles hand-over key => title, as registered */
    public static function doneDefinition(array $titles): ListDefinition
    {
        return new ListDefinition(self::DONE_ID, [
            Column::slot('Öffnen', '1.6rem'),
            Column::plain('Eingang', '9.5rem', 'created', descendingFirst: true, id: 'created'),
            Column::search('f_email', 'E-Mail', 'minmax(12rem, 1.3fr)', 'email', Parsers::text(), fixed: true),
            ...self::subjectColumn($titles),
            Column::plain('Status', '9rem', id: 'status_word'),
            Column::plain('Bestätigt', '9.5rem', 'confirmed', descendingFirst: true, id: 'confirmed'),
            Column::plain('Von', 'minmax(9rem, .8fr)', priority: '2', id: 'by'),
            Column::plain('Ergebnis', 'minmax(12rem, 1.2fr)', priority: '3', id: 'result'),
        ], 'confirmed', self::LIMIT, self::subjectExtra($titles));
    }

    /** What the repository is asked for. */
    public static function search(ListState $state, bool $done): SignUpSearch
    {
        $status = $done ? '' : $state->extra('status');
        $for    = array_key_exists('for', $state->definition->extras()) ? $state->extra('for') : '';

        return new SignUpSearch(
            $done,
            $state->parsed('f_email'),
            $status === '' ? null : $status,
            $for === '' ? null : $for,
            $state->sort,
            $state->descending,
        );
    }

    /**
     * The filter «Anmeldung für ▾»: hand-over key => title ('' = all).
     *
     * @param array<string, string> $titles
     * @return array<string, string>
     */
    public static function subjectFilter(array $titles): array
    {
        return ['' => 'Alle'] + $titles;
    }

    /** @param array<string, string> $titles @return list<Column> */
    private static function subjectColumn(array $titles): array
    {
        return count($titles) > 1 ? [Column::plain('Anmeldung für', '8.5rem', id: 'subject')] : [];
    }

    /** @param array<string, string> $titles @return array<string, list<string>> */
    private static function subjectExtra(array $titles): array
    {
        return count($titles) > 1 ? ['for' => ['', ...array_map(strval(...), array_keys($titles))]] : [];
    }
}
