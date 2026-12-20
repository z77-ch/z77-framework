<?php

namespace Z77\Module\Backend\Ui\Service;

use Z77\Shared\Forms\FormLog,
    Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListState,
    Z77\Shared\Listing\Parsers
;

/**
 * Service › Protokolle › Formular-Protokoll, the list «Protokoll» as a standard list (listing.md,
 * forms.md): Zeitpunkt ↓ · Formular · Land · Herkunft · Ausgang · Identität · Über. Read only, no
 * leading cell.
 *
 * ⚠️ A named exception to the standard, as the Anmeldeprotokoll ({@see \Z77\Module\Backend\Ui\System\AccessLogListing}):
 * the rows come from FILES, so search, sort and paging work over what {@see FormLog::recent()}
 * returns, not in a database. Unlike there, every column sorts.
 *
 * The extra `form` is the toolbar's filter; its values are the forms the log holds. «Zeitpunkt» and
 * «Ausgang» make a row readable — fixed in the column chooser, the others are the user's choice.
 *
 * The words of the page live here, so the count «Was daraus wurde», the row, the search and the
 * sort can never disagree. ⚠️ PERSONAL DATA: the line also holds the user agent; it is no column —
 * do not add one without a sentence in the privacy policy ({@see FormLog}).
 */
final class FormLogListing
{
    public const ID = 'form-log-find';

    public const LIMIT = 50;

    /** An address whose country the database does not know — the count's word and the row's. */
    public const UNKNOWN_COUNTRY = 'unbekannt';

    /**
     * Flow details that EXPLAIN a `failed` outcome instead of being one.
     *
     * ⚠️ `PublicFormHandler` has one return value, so a gate that refused (a throttle) and a mail
     * server that broke both arrive as «failed». Displayed as such they read alike — a red «Versand
     * scheiterte» for a gate doing exactly its job. An operator who sees that alarm three times
     * without cause stops seeing it the fourth. (The country rule needs no entry — it is the
     * first-class outcome `geo` since the gate moved into the handler.)
     */
    private const GATE_DETAILS = ['throttled', 'throttled-ip'];

    /**
     * What each outcome MEANS in the operator's words, and its badge tone. A gate that refuses is no
     * defect: warning, not danger.
     */
    private const OUTCOMES = [
        'sent'         => ['Angenommen', 'success'],
        'bot'          => ['Bot abgewiesen', 'warning'],
        'geo'          => ['Land gesperrt', 'warning'],
        'limited'      => ['Limit erreicht', 'warning'],
        'invalid'      => ['Eingabe abgelehnt', 'warning'],
        'csrf'         => ['Token ungültig', 'warning'],
        'failed'       => ['Versand scheiterte', 'danger'],
        'throttled'    => ['Adress-Drossel', 'warning'],
        'throttled-ip' => ['Herkunfts-Drossel', 'warning'],
    ];

    private const DETAILS = [
        'new'          => 'neues Konto',
        'known'        => 'Adresse bekannt',
        'throttled'    => 'Adress-Drossel',
        'throttled-ip' => 'Herkunfts-Drossel',
    ];

    /** @param list<string> $forms the forms the filter offers ({@see forms()}) */
    public static function definition(array $forms = []): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::search('f_at', 'Zeitpunkt', '11rem', 'at', Parsers::dateRange(), descendingFirst: true, fixed: true),
            Column::search('f_form', 'Formular', 'minmax(7rem, 0.8fr)', 'form', Parsers::text(), priority: '2'),
            Column::search('f_country', 'Land', '6rem', 'country', Parsers::text()),
            Column::search('f_ip', 'Herkunft', 'minmax(8.5rem, 0.8fr)', 'ip', Parsers::text(), priority: '3'),
            Column::search('f_outcome', 'Ausgang', 'minmax(11rem, 1.2fr)', 'outcome', Parsers::text(), fixed: true),
            Column::search('f_identity', 'Identität', 'minmax(8rem, 1.2fr)', 'identity', Parsers::text(), priority: '2'),
            Column::search('f_origin', 'Über', 'minmax(6rem, 0.8fr)', 'origin', Parsers::text(), priority: '3'),
        ], 'at', self::LIMIT, ['form' => ['', ...$forms]]);
    }

    /**
     * The distinct forms of ALL lines read, so the filter offers a form even while another one floods
     * the list.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    public static function forms(array $rows): array
    {
        $forms = [];
        foreach ($rows as $row) {
            $form = self::text($row, 'form');
            if ($form !== '') {
                $forms[$form] = true;
            }
        }
        $forms = array_map('strval', array_keys($forms));
        sort($forms);

        return $forms;
    }

    /**
     * The lines of one form, '' = all — what the two counts above the list count.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function ofForm(array $rows, string $form): array
    {
        return $form === '' ? $rows : array_values(array_filter($rows, static fn(array $row): bool => self::text($row, 'form') === $form));
    }

    /**
     * The lines the state asks for: the filter, the column searches — case-insensitive, a part of the
     * text as the row shows it, a country from its first letter («be» is Belgium, not «unbekannt») —
     * and the sort. Lines that compare equal stay newest first.
     *
     * @param list<array<string, mixed>> $rows {@see FormLog::recent()}, newest first
     * @return list<array<string, mixed>>
     */
    public static function apply(array $rows, ListState $state): array
    {
        $range   = $state->parsed('f_at');
        $needles = [];
        foreach (['form', 'country', 'ip', 'outcome', 'identity', 'origin'] as $column) {
            $needle = $state->parsed('f_' . $column);
            if (is_string($needle) && trim($needle) !== '') {
                $needles[$column] = mb_strtolower(trim($needle));
            }
        }
        $rows = self::ofForm($rows, $state->extra('form'));
        if (is_array($range) || $needles !== []) {
            $rows = array_values(array_filter($rows, static function (array $row) use ($range, $needles): bool {
                if (is_array($range)) {
                    $day = date('Y-m-d', $row['time']);
                    if ($day < $range[0] || $day > $range[1]) {
                        return false;
                    }
                }
                foreach ($needles as $column => $needle) {
                    $at = mb_strpos(mb_strtolower(self::shown($row, $column)), $needle);
                    if ($at === false || ($column === 'country' && $at !== 0)) {
                        return false;
                    }
                }

                return true;
            }));
        }
        if ($state->sort === 'at') {
            return $state->descending ? $rows : array_reverse($rows);
        }
        $keys = array_map(static fn(array $row): string => self::shown($row, $state->sort), $rows);
        $sign = $state->descending ? -1 : 1;
        uasort($keys, static fn(string $a, string $b): int => strnatcasecmp($a, $b) * $sign);

        return array_map(static fn(int $index): array => $rows[$index], array_keys($keys));
    }

    /** @param array<string, mixed> $row the text of a column as the row shows it */
    public static function shown(array $row, string $column): string
    {
        return match ($column) {
            'country' => self::country($row) ?? self::UNKNOWN_COUNTRY,
            'outcome' => trim(self::outcome(self::effective($row))[0] . ' ' . self::detail($row)),
            default   => self::text($row, $column),
        };
    }

    /** @param array<string, mixed> $row the country code, null when the lookup knew none */
    public static function country(array $row): ?string
    {
        $country = self::text($row, 'country');

        return $country === '' ? null : $country;
    }

    /** @param array<string, mixed> $row what the line IS: the gate that explains a «failed», else its outcome */
    public static function effective(array $row): string
    {
        $outcome = self::text($row, 'outcome') ?: '?';
        $detail  = self::text($row, 'detail');

        return $outcome === 'failed' && in_array($detail, self::GATE_DETAILS, true) ? $detail : $outcome;
    }

    /** @return array{0: string, 1: string} the word and the badge tone of {@see effective()}, an unknown one as it stands */
    public static function outcome(string $effective): array
    {
        return self::OUTCOMES[$effective] ?? [$effective, 'muted'];
    }

    /** @param array<string, mixed> $row the flow's note beside the outcome, '' when it became the outcome itself */
    public static function detail(array $row): string
    {
        $detail = self::text($row, 'detail');

        return $detail === self::effective($row) ? '' : (self::DETAILS[$detail] ?? $detail);
    }

    /** @param array<string, mixed> $row */
    public static function text(array $row, string $key): string
    {
        return is_scalar($row[$key] ?? null) ? (string) $row[$key] : '';
    }
}
