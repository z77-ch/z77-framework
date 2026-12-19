<?php

namespace Z77\Module\Backend\Ui\System;

use Z77\Shared\Auth\AccessLog,
    Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListState,
    Z77\Shared\Listing\Parsers
;

/**
 * Service › Protokolle › Anmeldeprotokoll as a standard list (listing.md, access-log.md): Zeitpunkt ·
 * Ereignis · Benutzer · Bereich · IP-Adresse · Gerät · Detail. Read only, no leading cell.
 *
 * ⚠️ Two named exceptions to the standard (access-log.md): the rows come from FILES, so search and
 * paging work over what {@see AccessLog::recent()} returns, not in a database; and the order is
 * fixed, newest first — no title sorts (`partials/listHead` with `sortable` false), a `sort` or
 * `dir` in the address changes nothing.
 *
 * The extras are the toolbar's filters: `result` (Ergebnis) and `realm` (Bereich). «Zeitpunkt» and
 * «Ereignis» make a row readable — fixed in the column chooser, the others are the user's choice.
 */
final class AccessLogListing
{
    public const ID = 'access-log-find';

    public const LIMIT = 50;

    /** @var array<string, string> the filter «Ergebnis», the first is the default */
    public const RESULTS = ['all' => 'Alle', 'ok' => 'Erfolgreich', 'refused' => 'Abgewiesen'];

    /** @var array<string, string> the filter «Bereich», the first is the default; also the column's words */
    public const REALMS = [
        'all'              => 'Alle',
        AccessLog::BACKEND => 'Backend',
        AccessLog::MEMBER  => 'Mitglieder',
        AccessLog::APP     => 'App',
    ];

    private const EVENTS = [
        'login'              => 'Angemeldet',
        'login.pending'      => 'Code ausstehend',
        'login.refused'      => 'Anmeldung abgewiesen',
        'code.refused'       => 'Code abgewiesen',
        'logout'             => 'Abgemeldet',
        'logout.all'         => 'Alle Geräte abgemeldet',
        'password.refused'   => 'Passwort abgewiesen',
        'password.requested' => 'Passwort-Link verschickt',
        'password.changed'   => 'Passwort geändert',
        'device.refused'     => 'Gemerktes Gerät abgewiesen',
        'device.reused'      => 'Gerät möglicherweise kopiert',
        'device.remove'      => 'Gemerktes Gerät entfernt',
        'totp.on'            => '2FA eingerichtet',
        'totp.off'           => '2FA entfernt',
        'totp.reset'         => '2FA zurückgesetzt',
        'user.created'       => 'Benutzer angelegt',
        'user.roles'         => 'Rollen geändert',
        'user.email'         => 'E-Mail geändert',
        'user.deleted'       => 'Benutzer gelöscht',
        'user.off'           => 'Benutzer deaktiviert',
        'user.on'            => 'Benutzer aktiviert',
        'log.capped'         => 'Weitere nicht protokolliert',
    ];

    private const DETAILS = [
        'password'     => 'Passwort',
        'code'         => 'Code',
        'device'       => 'gemerktes Gerät',
        'remembered'   => 'gemerktes Gerät',
        'redeem'       => 'Link',
        'link'         => 'Link',
        'totp'         => 'Link und Code',
        'form'         => 'Benutzerverwaltung',
        'setup'        => 'Ersteinrichtung',
        'unknown-user' => 'Benutzername unbekannt',
        'throttled'    => 'zu viele Versuche',
        'locked'       => 'gesperrt nach Fehlversuchen',
        'wrong'        => 'falscher Code',
        'unavailable'  => 'technisches Problem',
    ];

    /** Details that mean something else with one event. */
    private const DETAILS_OF = [
        'login'         => [AccessLog::MEMBER => ['device' => 'Link, auf anderem Gerät bestätigt']],
        'login.refused' => [AccessLog::APP => ['code' => 'falscher Code'], AccessLog::BACKEND => ['password' => 'falsches Passwort']],
    ];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::search('f_at', 'Zeitpunkt', '10rem', 'at', Parsers::dateRange(), descendingFirst: true, fixed: true),
            Column::search('f_event', 'Ereignis', 'minmax(15rem, 1.1fr)', null, Parsers::text(), fixed: true),
            Column::search('f_user', 'Benutzer', 'minmax(7rem, 0.9fr)', null, Parsers::text()),
            Column::plain('Bereich', '6.5rem', priority: '2', id: 'area'),
            Column::search('f_ip', 'IP-Adresse', '9rem', null, Parsers::text(), priority: '2'),
            Column::search('f_device', 'Gerät', 'minmax(8rem, 0.7fr)', null, Parsers::text(), priority: '3'),
            Column::search('f_detail', 'Detail', 'minmax(9rem, 1.2fr)', null, Parsers::text(), priority: '3'),
        ], 'at', self::LIMIT, ['result' => array_keys(self::RESULTS), 'realm' => array_keys(self::REALMS)]);
    }

    /**
     * The lines the state asks for, in the order they came (newest first): the two filters, then
     * the column searches — case-insensitive, a part of the text as the row shows it. The name is
     * asked last: it costs a lookup.
     *
     * @param list<array<string, mixed>>               $rows   {@see AccessLog::recent()}
     * @param callable(array<string, mixed>): string   $user   the name as the row shows it
     * @param callable(array<string, mixed>): string   $detail the detail as the row shows it
     * @return list<array<string, mixed>>
     */
    public static function apply(array $rows, ListState $state, callable $user, callable $detail): array
    {
        $result = $state->extra('result');
        $realm  = $state->extra('realm');
        $range  = $state->parsed('f_at');
        $needle = static fn(string $key): string => is_string($state->parsed($key)) ? mb_strtolower(trim($state->parsed($key))) : '';
        $event  = $needle('f_event');
        $ip     = $needle('f_ip');
        $device = $needle('f_device');
        $info   = $needle('f_detail');
        $who    = $needle('f_user');
        $has    = static fn(string $text, string $part): bool => $part === '' || str_contains(mb_strtolower($text), $part);

        return array_values(array_filter($rows, static function (array $row) use ($result, $realm, $range, $event, $ip, $device, $info, $who, $has, $user, $detail): bool {
            if (($result !== 'all' && ($result === 'refused') !== self::isRefused($row)) || ($realm !== 'all' && ($row['realm'] ?? '') !== $realm)) {
                return false;
            }
            if (is_array($range)) {
                $day = date('Y-m-d', (int) $row['time']);
                if ($day < $range[0] || $day > $range[1]) {
                    return false;
                }
            }

            return $has(self::event($row), $event)
                && $has((string) ($row['ip'] ?? ''), $ip)
                && $has((string) ($row['device'] ?? ''), $device)
                && ($info === '' || $has($detail($row), $info))
                && ($who === '' || $has($user($row), $who));
        }));
    }

    /** @param array<string, mixed> $row */
    public static function isRefused(array $row): bool
    {
        return in_array($row['event'] ?? '', AccessLog::REFUSED, true);
    }

    /** @param array<string, mixed> $row the event in German, an unknown one as it stands */
    public static function event(array $row): string
    {
        $event = (string) ($row['event'] ?? '');

        return self::EVENTS[$event] ?? $event;
    }

    /** @param array<string, mixed> $row */
    public static function realm(array $row): string
    {
        $realm = (string) ($row['realm'] ?? '');

        return $realm === 'all' ? $realm : self::REALMS[$realm] ?? $realm;
    }

    /**
     * The detail in German; the roles of a user by their labels.
     *
     * @param array<string, mixed>  $row
     * @param array<string, string> $roleLabels role => label
     */
    public static function detail(array $row, array $roleLabels): string
    {
        $event  = (string) ($row['event'] ?? '');
        $detail = (string) ($row['detail'] ?? '');
        if ($detail === '') {
            return '';
        }
        if ($event === 'user.roles' || ($event === 'user.created' && $detail !== 'setup')) {
            return strtr($detail, $roleLabels);
        }

        return self::DETAILS_OF[$event][(string) ($row['realm'] ?? '')][$detail] ?? self::DETAILS[$detail] ?? $detail;
    }
}
