<?php
/**
 * «Erledigt» — the dunned invoices with NOTHING open, neither on the invoice nor on its fees (owner
 * 2026-12-09, F2 / F5 / F6 / F7 / F10; the board, picture 4) — the LAST tab, read only (D1). A full
 * STANDARD LIST (`DunningListing::settledDefinition()`): column search, sort, 50 a page, «Spalten».
 *
 *   - one leading cell: the lock that opens the invoice WINDOW (ADR-047) — no selection, no ⋮;
 *   - «wie» is how the invoice was settled (F6, read in the repository — never decided here):
 *     «bezahlt», «gutgeschrieben», «abgeschrieben»; «erledigt am» the last payment or credit note on
 *     the invoice or its fees; «Gebühr» what its notices charged;
 *   - the filter «Zeitraum» (toolbar) starts on «letzte 90 Tage» (F7).
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<\Z77\Module\Debtor\Repositories\DunnedInvoice> $rows
 * @var array<string, string> $levels
 * @var array<string, string> $views
 * @var callable $fmt
 * @var string $actionBase
 * @var string $invoiceBase
 */
$listUrl = $actionBase . '/list';
$link    = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e($views['settled'] ?? 'Erledigt') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Rechnungen"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): $open = $invoiceBase . '/edit?id=' . $row->id; ?>
                <div class="be-list__item" data-settled-invoice="<?= $row->id ?>">
                    <div class="be-list__row">
                        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" aria-label="<?= e($row->documentName()) ?> öffnen — nur lesen" title="Rechnung öffnen — nur lesen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="<?= e($definition->inputId('f_nr')) ?>" data-field="number"><?= $row->number ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($row->name) ?></label>
                        <?php if ($definition->shows('level')): ?>
                        <span class="be-list__cell" data-field="level"><?= e($levels[$row->levelCode] ?? $row->levelCode) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_date')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_date')) ?>" data-priority="2" data-field="date" title="Mahnlauf vom <?= e($row->runDate->format('d.m.Y')) ?> · gestartet von <?= e($row->runBy) ?>"><?= e($row->runDate->format('d.m.Y')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_settled')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_settled')) ?>" data-field="settled"><?= $row->settledOn !== null ? e($row->settledOn->format('d.m.Y')) : '' ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('settlement')): ?>
                        <span class="be-list__cell" data-field="settlement"><?= e($row->settlementLabel()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('fee')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="3" data-field="fee"><?= $row->feeGross->isPositive() ? e($fmt($row->feeGross)) : '–' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Keine erledigte Rechnung gefunden.' : 'Keine erledigte gemahnte Rechnung in diesem Zeitraum.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Rechnungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
