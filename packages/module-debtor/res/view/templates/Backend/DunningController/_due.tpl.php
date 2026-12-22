<?php
/**
 * «Fällig» — the due list as of the Stichtag (owner 2026-12-09, F1 / F8 / F10; the board, picture 2):
 * every invoice a notice is due for, computed in PHP (`DunningService::dueList()`), sorted by the
 * column titles, no column search and no paging (the named exception of debtor.md — few rows, every
 * one pre-ticked for the run). «Spalten» chooses the columns; «Re-Nr.» and «Kunde» are fixed.
 *
 *   - the leading cells (table rule 5): the checkbox of the form `#dunning-run` (pre-ticked), then
 *     the lock — the invoice is posted, read only — that opens its WINDOW (ADR-047);
 *   - «Mahnlauf starten» is bound to the selection, so it stands in the selection bar ABOVE the list
 *     (green — it writes notices and posts fees); no hint line beside it (hint sweep 2026-12-22,
 *     D7): which invoices and which date are the help's «Mahnlauf starten», the day stands in the
 *     toolbar's «Stichtag»;
 *   - «Nächste Stufe» is plain text like every cell; a refusal of the due list (no level, a
 *     backdated or future day) stands as the error line instead of a list;
 *   - no section title: the active tab names the list (LIST-TAB-TITLE-001); no explanation on the
 *     screen — it is in the help (D7).
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var list<array{invoice: \Z77\Module\Debtor\Entities\Invoice, open: \Z77\Shared\Money\Money, current: ?\Z77\Module\Debtor\Entities\DunningLevel, next: \Z77\Module\Debtor\Entities\DunningLevel, dueSince: \DateTimeImmutable}> $due
 * @var \DateTimeImmutable $asOf
 * @var string|null $notice
 * @var array<string, string> $views
 * @var callable $fmt
 * @var string $actionBase
 * @var string $invoiceBase
 * @var string $csrfToken
 */
$listUrl = $actionBase . '/list';
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e($views['due'] ?? 'Fällig') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Rechnungen"><?= count($due) ?></span>
        </div>
        <?php if ($notice !== null): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($notice) ?></div>
        <?php endif; ?>

        <form id="dunning-run" method="post" action="<?= e($actionBase) ?>/run">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="as_of" value="<?= e($asOf->format('Y-m-d')) ?>">
        </form>
        <?php if ($due !== []): ?>
        <div class="z77-form-actions">
            <button type="submit" form="dunning-run" class="be-btn be-btn--confirm be-btn--sm">
                <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-check"/></svg>
                <span class="be-btn__label">Mahnlauf starten</span>
            </button>
        </div>
        <?php endif; ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($due as $item): $inv = $item['invoice']; $id = (int) $inv->getId(); $open = $invoiceBase . '/edit?id=' . $id; ?>
                <div class="be-list__item" data-due-invoice="<?= $id ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><input type="checkbox" name="doc[]" form="dunning-run" value="<?= $id ?>" checked aria-label="<?= e($inv->documentName()) ?> mahnen"></span>
                        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" aria-label="<?= e($inv->documentName()) ?> öffnen — verbucht, nur lesen" title="Rechnung öffnen — verbucht, nur lesen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
                        <span class="be-list__cell be-list__cell--num be-list__cell--mono" data-field="number"><?= (int) $inv->getNumber() ?></span>
                        <span class="be-list__cell" data-field="name"><?= e(trim($inv->getAddress()->getFirstName() . ' ' . $inv->getAddress()->getName())) ?></span>
                        <?php if ($definition->shows('due')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="due"><?= e($inv->getDueDate()->format('d.m.Y')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('open')): ?>
                        <span class="be-list__cell be-list__cell--num" data-field="open"><?= e($fmt($item['open'])) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('current')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="current"><?= $item['current'] !== null ? e($item['current']->getLabel()) : '–' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('next')): ?>
                        <span class="be-list__cell" data-field="next"><?= e($item['next']->getLabel()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('since')): ?>
                        <span class="be-list__cell" data-field="since"><?= e($item['dueSince']->format('d.m.Y')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('fee')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="2" data-field="fee"><?= $item['next']->getFee() > 0 ? e($fmt($item['next']->fee($inv->getCurrency()))) : '–' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($due === [] && $notice === null): ?>
        <p class="be-list__empty">Nichts fällig am <?= e($asOf->format('d.m.Y')) ?>.</p>
        <?php endif; ?>
    </div>
</div>
