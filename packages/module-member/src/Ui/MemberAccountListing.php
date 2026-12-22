<?php
namespace Z77\Module\Member\Ui;

use Z77\Module\Member\Entities\MemberAccount;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Service › Member-Konten as a standard list (listing.md; member.md «backend screen»): row action ·
 * E-Mail · Name · Firma · Registriert · Bestätigt · Mandant · Freischaltung · Status, and «Hinweis»
 * on a mount that has something to say (`memberRowNotes()`).
 *
 * The rows come from the MOUNT (`AccountsControllerTrait::memberListRows()`, by default every account
 * of the FILE collection `framework/member/accounts.json`), so search, sort and paging run here over
 * the whole set, not in a database — the same contract: strictly parsed values, the sort from a fixed
 * `match`, never from input. What a row shows is what the search finds: {@see text()} serves both.
 *
 * Who approves an account must see WHO it is (2026-12-20): E-Mail, Name, Firma, Freischaltung and
 * Status are the default set, and all five stay at 1280px. Registriert, Bestätigt and Mandant are
 * OFF BY DEFAULT — one tick in «Spalten» away. Dropping them by width instead would need a third
 * stage: `--drop-wide` has two, and its second (64rem) already fires at 1280px, so it would take
 * Name and Firma with it or leave all five standing on a phone. With `--drop` alone Firma leaves
 * at 40rem, Name at 28rem.
 *
 * At rest the list is the operator's queue: waiting accounts first, then the unconfirmed, then the
 * active ones, each the oldest first — the sort of «Status». There is no filter «Aktive»: an account
 * has no on/off, and one that rests on «aktiv» would hide the waiting registrations.
 */
final class MemberAccountListing
{
    public const ID = 'member-account-find';

    public const LIMIT = 50;

    /** @var array<string, string> state → the word a row shows */
    public const STATES = [
        MemberAccount::STATE_CONFIRMED  => 'bestätigt, wartet',
        MemberAccount::STATE_REGISTERED => 'registriert',
        MemberAccount::STATE_ACTIVE     => 'aktiv',
    ];

    /** The operator's queue: what waits for him comes first. */
    private const RANK = [MemberAccount::STATE_CONFIRMED => 0, MemberAccount::STATE_REGISTERED => 1, MemberAccount::STATE_ACTIVE => 2];

    /** The columns with text a row shows, in column order — search key → {@see text()}'s field. */
    private const TEXTS = [
        'f_email'      => 'email',
        'f_name'       => 'name',
        'f_company'    => 'company',
        'f_state'      => 'state',
        'f_note'       => 'note',
        // Last: these two ask the project's membership hook.
        'f_tenant'     => 'tenant',
        'f_activation' => 'activation',
    ];

    /** @param bool $notes the mount has a note on at least one account */
    public static function definition(bool $notes = false): ListDefinition
    {
        $columns = [
            Column::slot('Aktionen'),
            Column::search('f_email', 'E-Mail', 'minmax(7rem, 1.5fr)', 'email', Parsers::text(), fixed: true),
            Column::search('f_name', 'Name', 'minmax(5rem, 1fr)', 'name', Parsers::text(), priority: '2'),
            Column::search('f_company', 'Firma', 'minmax(5rem, 1fr)', 'company', Parsers::text(), priority: '3'),
            Column::search('f_created', 'Registriert', '6.5rem', 'created', Parsers::dateRange(), priority: '3', descendingFirst: true, offByDefault: true),
            Column::search('f_confirmed', 'Bestätigt', '6.5rem', 'confirmed', Parsers::dateRange(), priority: '3', descendingFirst: true, offByDefault: true),
            Column::search('f_tenant', 'Mandant', 'minmax(5rem, 1fr)', 'tenant', Parsers::text(), priority: '3', offByDefault: true),
            // No drop priority: which of the two activations it is must be readable on a waiting row (B10 v1.6.0).
            Column::search('f_activation', 'Freischaltung', 'minmax(5rem, 1.6fr)', 'activation', Parsers::text()),
            Column::search('f_state', 'Status', 'minmax(6.5rem, 11.5rem)', 'state', Parsers::text()),
        ];
        if ($notes) {
            $columns[] = Column::search('f_note', 'Hinweis', 'minmax(5rem, 1fr)', 'note', Parsers::text(), priority: '3');
        }

        return new ListDefinition(self::ID, $columns, 'state', self::LIMIT);
    }

    /**
     * The same columns as titles only — for a mount whose own `listAction()` hands the template its
     * accounts and nothing else (the contract before 2026-12-20): no search, no sort, one page. There
     * is no «Spalten» either, so the columns off by default are titles here too — they alone drop by width.
     */
    public static function titlesOnly(bool $notes = false): ListDefinition
    {
        return new ListDefinition(self::ID, array_map(
            static fn(Column $c): Column => $c->isSlot()
                ? Column::slot((string) $c->ariaLabel, '4rem')   // two icons side by side: no list action to ask for the ⋮
                : Column::plain($c->label, $c->width, $c->sort, priority: $c->offByDefault ? '3' : null),
            self::definition($notes)->declared()
        ), 'state', self::LIMIT);
    }

    /**
     * The operator's queue: confirmed, registered, active — inside a state the oldest first.
     *
     * @param array<MemberAccount> $accounts
     * @return list<MemberAccount>
     */
    public static function queue(array $accounts): array
    {
        usort($accounts, self::byQueue(...));

        return $accounts;
    }

    /**
     * The accounts the state asks for, out of the queue: the column searches (a part of the text as
     * the row shows it, case-insensitive; a date range), then the sort — ties keep the queue's order.
     *
     * @param list<MemberAccount> $queue {@see queue()}
     * @param callable(MemberAccount): list<array{label: string, note: string}> $memberships the project's
     *        memberships — asked only when «Mandant» or «Freischaltung» searches or sorts
     * @param array<string, string> $notes account id → the mount's note
     * @return list<MemberAccount>
     */
    public static function apply(array $queue, ListState $state, callable $memberships, array $notes = []): array
    {
        $text = static fn(MemberAccount $a, string $field): string => self::text($a, $field,
            in_array($field, ['tenant', 'activation'], true) ? $memberships($a) : [],
            $notes[(string) $a->getId()] ?? '');

        $needles = [];
        foreach (self::TEXTS as $key => $field) {
            $needle = is_string($state->parsed($key)) ? mb_strtolower(trim($state->parsed($key))) : '';
            if ($needle !== '') {
                $needles[$field] = $needle;
            }
        }
        $ranges = array_filter(['created' => $state->parsed('f_created'), 'confirmed' => $state->parsed('f_confirmed')], is_array(...));

        $rows = array_values(array_filter($queue, static function (MemberAccount $a) use ($needles, $ranges, $text): bool {
            foreach ($ranges as $field => [$from, $to]) {
                $day = self::isoDay($field === 'created' ? $a->getCreatedAt() : $a->getConfirmedAt());
                if ($day === '' || $day < $from || $day > $to) {
                    return false;
                }
            }
            foreach ($needles as $field => $needle) {
                if (!str_contains(mb_strtolower($text($a, $field)), $needle)) {
                    return false;
                }
            }

            return true;
        }));

        if ($state->sort === 'state') {
            return $state->descending ? array_reverse($rows) : $rows;
        }

        // Each sort value is computed once per account, not once per comparison.
        $keys = [];
        foreach ($rows as $i => $account) {
            $keys[$i] = match ($state->sort) {
                'created'   => (string) $account->getCreatedAt(),
                'confirmed' => (string) $account->getConfirmedAt(),
                default     => mb_strtolower($text($account, $state->sort)),
            };
        }
        $order = array_keys($rows);
        $sign  = $state->descending ? -1 : 1;
        usort($order, static fn(int $a, int $b): int => $sign * strcmp($keys[$a], $keys[$b]) ?: $a <=> $b);

        return array_map(static fn(int $i): MemberAccount => $rows[$i], $order);
    }

    /**
     * What one cell of an account's row reads.
     *
     * @param list<array{label: string, note?: string}> $memberships the project's memberships of this account
     */
    public static function text(MemberAccount $account, string $field, array $memberships = [], string $note = ''): string
    {
        return match ($field) {
            'email'      => $account->getEmail(),
            'name'       => trim(($account->getFirstName() ?? '') . ' ' . ($account->getLastName() ?? '')),
            'company'    => (string) $account->getCompany(),
            'created'    => self::day($account->getCreatedAt()),
            'confirmed'  => self::day($account->getConfirmedAt()),
            'tenant'     => self::labels($memberships),
            'activation' => self::activation($account, $memberships),
            'state'      => self::STATES[$account->getState()] ?? $account->getState(),
            'note'       => $note,
            default      => throw new \InvalidArgumentException("No text '{$field}' on a member account row"),
        };
    }

    /**
     * What the operator may do with an account — the actions themselves check again.
     *
     * @return list<array{path: string, icon: string, label: string, title: string, danger: bool}>
     */
    public static function actions(MemberAccount $account): array
    {
        $actions = [];
        if ($account->isConfirmed()) {
            $actions[] = ['path' => 'confirm-activate', 'icon' => 'icon-check', 'label' => 'Freischalten …', 'danger' => false,
                'title' => 'Freischalten: erzeugt die Projekt-Anbindung und sendet die Freischalt-Mail'];
        }
        if (!$account->isActive()) {
            $actions[] = ['path' => 'confirm-reject', 'icon' => 'icon-trash', 'label' => 'Ablehnen …', 'danger' => true,
                'title' => 'Ablehnen: löscht das Konto, ohne automatische Mail'];
        }
        if ($account->hasTotp()) {
            $actions[] = ['path' => 'confirm-totp-reset', 'icon' => 'icon-smartphone', 'label' => '2FA-Reset …', 'danger' => true,
                'title' => '2FA-Reset: entfernt den Zwei-Faktor-Schutz, nur bei verlorenem Gerät'];
        }

        return $actions;
    }

    /**
     * Which of the two activations a waiting account is (B10 v1.6.0): one CREATES a tenant (open
     * registration — with the button it came through), the other ATTACHES to an existing one (an
     * invitation, with the project's own sentence, printed and never interpreted). '' once decided.
     *
     * @param list<array{label: string, note?: string}> $memberships
     */
    private static function activation(MemberAccount $account, array $memberships): string
    {
        if (!$account->isConfirmed()) {
            return '';
        }
        if ($memberships === []) {
            return 'erzeugt einen neuen Mandanten' . ($account->getOrigin() !== null ? ' (über «' . $account->getOrigin() . '»)' : '');
        }
        $note = (string) ($memberships[0]['note'] ?? '');

        return 'hängt an «' . self::labels($memberships) . '» an' . ($note !== '' ? ' (' . $note . ')' : '');
    }

    /** @param list<array{label: string}> $memberships */
    private static function labels(array $memberships): string
    {
        return implode(', ', array_map(static fn(array $m): string => (string) $m['label'], $memberships));
    }

    private static function byQueue(MemberAccount $a, MemberAccount $b): int
    {
        return [self::RANK[$a->getState()] ?? 9, $a->getCreatedAt()] <=> [self::RANK[$b->getState()] ?? 9, $b->getCreatedAt()];
    }

    /** «2026-12-01» out of a stored time, '' when there is none. */
    private static function isoDay(?string $iso): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $iso, $m) === 1 ? $m[0] : '';
    }

    /** «01.12.2026», '' when there is none. */
    private static function day(?string $iso): string
    {
        $day = self::isoDay($iso);

        return $day === '' ? '' : implode('.', array_reverse(explode('-', $day)));
    }
}
