<?php
/**
 * «Formular-Protokoll» — the form log and the country blocklist decided from it.
 *
 * Order on the page follows the decision: first WHERE the attempts come from
 * (with the button that acts on it), then WHAT the gates made of them, then
 * the countries already blocked, then the raw lines (`_log`, a standard list in
 * a fetch region of its own). The evidence stands above the switch it justifies and
 * counts every line of the chosen form — a search of the list changes no count.
 *
 * A FETCH (search, sort, page) wants the list alone (`$isPage` false): the list's
 * variables are given, none of the others.
 *
 * ⚠️ EVERY value below came from outside — address, user agent, identity,
 * even the country is derived from a header-free but visitor-supplied
 * connection. All of it goes through `e()`.
 *
 * ⚠️ The MaxMind line at the foot is a LICENCE TERM (GeoLite EULA), not a
 * credit we may drop for tidiness.
 *
 * @var bool $isPage
 * @var list<array<string,mixed>> $rows  the lines of the list's page
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 * @var array<string,int> $byCountry
 * @var array<string,int> $byOutcome
 * @var array<string,\Z77\Shared\Entities\BlockedCountry> $blocked
 * @var bool $blockedBroken
 * @var int $total      the lines of the chosen form
 * @var bool $cut       older lines exist that are not read
 * @var int $retention
 * @var bool $geoReady
 * @var int|null $geoBuilt
 * @var string $geoNotice
 */
use Z77\Module\Backend\Ui\Service\FormLogListing;

$log = $this->partial('Service/FormLogController/_log', [
    'rows' => $rows, 'definition' => $definition, 'state' => $state, 'paging' => $paging, 'actionBase' => $actionBase,
], 'Z77\\Module\\Backend');
if (!$isPage) {
    echo $log;

    return;
}
?>
<div class="be-list">

    <section class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Übermittlungen an öffentliche Formulare</h2>
            <span class="be-list__section-badge"><?= (int)$total ?></span>
        </div>

        <p class="be-list__section-hint">
            <?php /* State only (backend-screen.md §5, hint sweep 2026-12-08): which forms are
                     logged and who clears them is in `list.help`. */ ?>
            Aufbewahrung <?= (int)$retention ?> Tage
            <?php if ($cut): ?>
                <br>Gezählt und aufgelistet sind nur die neuesten Einträge; ältere stehen im Ordner <code>logs</code> auf dem Server.
            <?php endif; ?>
            <?php if (!$geoReady): ?>
                <br><strong>Kein Länder-Datenbestand installiert</strong> — in der Spalte «Land»
                steht «unbekannt» und die Sperrliste kann nie greifen, alles andere wird
                trotzdem geführt (Einrichtung: docs/topics/geoip.md).
            <?php elseif ($geoBuilt !== null): ?>
                <br>Länder-Datenbestand vom <?= e(date('d.m.Y', $geoBuilt)) ?>.
            <?php endif; ?>
        </p>

        <?php if ($total === 0): ?>
            <p class="be-list__empty">
                Noch keine Übermittlung aufgezeichnet.
            </p>
        <?php else: ?>

        <div class="be-list__tally">
            <div>
                <div class="be-list__tally-title">Woher</div>
                <?php foreach ($byCountry as $code => $count):
                    // «unbekannt» is not a country and cannot be blocked — an unknown
                    // origin is localhost, a private range or a missing
                    // database, and blocking it would bar everyone the lookup
                    // cannot place. Same reason the gate itself fails open.
                    $known     = $code !== FormLogListing::UNKNOWN_COUNTRY;
                    $isBlocked = $known && isset($blocked[$code]);
                ?>
                    <div class="be-list__tally-row">
                        <span<?= $known ? '' : ' class="be-list__cell--muted"' ?>><?= e((string)$code) ?></span>
                        <span class="be-list__tally-value">
                            <strong><?= (int)$count ?></strong>
                            <?php if ($known): ?>
                            <span data-form-log-country="<?= e($code) ?>"><?= $this->partial('Service/FormLogController/_countryState', [
                                'code' => $code, 'isBlocked' => $isBlocked, 'blockedBroken' => $blockedBroken, 'actionBase' => $actionBase,
                            ], 'Z77\\Module\\Backend') ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div>
                <div class="be-list__tally-title">Was daraus wurde</div>
                <?php foreach ($byOutcome as $key => $count): ?>
                    <div class="be-list__tally-row">
                        <span><?= e(FormLogListing::outcome((string)$key)[0]) ?></span>
                        <strong><?= (int)$count ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php endif; ?>
    </section>

    <?= $this->partial('Service/FormLogController/_blocked', [
        'blocked'       => $blocked,
        'blockedBroken' => $blockedBroken,
        'actionBase'    => $actionBase,
    ], 'Z77\\Module\\Backend') ?>

    <?= $total > 0 ? $log : '' ?>

    <?php if ($geoReady): ?>
        <p class="be-list__note">
            <?= e($geoNotice) ?>
        </p>
    <?php endif; ?>
</div>
