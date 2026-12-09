<?php
namespace Z77\Module\Financial\Ui;

use Z77\Module\Financial\Entities\Account;

/**
 * Layout config for a host that mounts the account fragment (ADR-018): the
 * host's `Ui/Config/{Group}/accountControllerConfig.inc.php` delegates here
 * (one line) and pins the page body to the fragment's `listAction`
 * template in `module-financial`.
 *
 * Also the short labels of the class tabs (owner 2026-12-09, board «Kontenplan» K13): a class's
 * own name is too long for a tab («Übriger betrieblicher Aufwand, Abschreibungen …»), so the tab
 * reads «6 Betriebsaufwand» and carries the full name as its tooltip. A FIXED map by class number
 * — no schema change, no field «Kurzbezeichnung»; a class the map does not know (a migrated chart
 * whose top level is not 1–9) shows its own name.
 */
final class AccountLayout
{
    /** Namespace that owns the fragment's templates. */
    public const NS = 'Z77\\Module\\Financial';

    /** Short tab labels of the Swiss SME classes, by class number (presentation only). */
    public const CLASS_TABS = [
        '1' => 'Aktiven',
        '2' => 'Passiven',
        '3' => 'Ertrag',
        '4' => 'Material',
        '5' => 'Personal',
        '6' => 'Betriebsaufwand',
        '7' => 'Nebenbetrieb',
        '8' => 'Betriebsfremd',
        '9' => 'Abschluss',
    ];

    /** The tab of a class: its number and the short label, else its own name («6 Betriebsaufwand»). */
    public static function classTab(Account $class): string
    {
        return $class->getNumber() . ' ' . (self::CLASS_TABS[$class->getNumber()] ?? $class->getName());
    }

    /** @return array<string, mixed> */
    public static function config(): array
    {
        return [
            'levelElements' => [
                'body' => [
                    'main' => [[
                        'nameSpace' => self::NS,
                        'path'      => 'Backend/AccountController',
                        'name'      => 'listAction',
                    ]],
                ],
            ],
        ];
    }
}
