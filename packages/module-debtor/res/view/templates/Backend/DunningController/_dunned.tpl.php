<?php
/**
 * «Gemahnt» — one row per dunned invoice with its LATEST notice and something open on the invoice
 * or its fees (owner 2026-12-09, F1 / F3 / F5 / F9 / F10 / F11; the board, picture 3). A full
 * STANDARD LIST (`DunningListing::dunnedDefinition()`): column search in the database, sort, 50 a
 * page, «Spalten» («Rechnung» and «Debitor» fixed). The notice date is a COLUMN — never a heading
 * (table rule 1); who started the run is the column «Mahnlauf» and the date's tooltip.
 *
 *   - the leading cells (table rule 5): the checkbox of the form `#dunning-mail` (the head ticks all,
 *     `checkAll`), then the ⋮ of the notice (MENU-001 → `notice-actions`);
 *   - «Per E-Mail senden …» is bound to the selection → the bar ABOVE the list; a SECONDARY button
 *     (F3 — it posts nothing itself, the confirmation page does), with its fact line. Only with the
 *     outbox (module-mailing) and rows;
 *   - «offen» is the invoice's open amount TODAY (F9 — the amount at the notice is on its PDF);
 *     «Gebühr offen» what its fee documents still owe (F5: a paid invoice with an open fee stays
 *     here); «Versand» short, the full line as its tooltip; «nächste Stufe» plain text from
 *     `DunningService::outlook()` («… fällig», «… ab …», «letzte Stufe» — F11, «Mahnsperre» …);
 *   - every searched cell is a `<label for>` of its column's search; no section title
 *     (LIST-TAB-TITLE-001).
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<\Z77\Module\Debtor\Repositories\DunnedInvoice> $rows
 * @var array<int, list<array<string, mixed>>> $deliveries
 * @var array<int, string> $outlook
 * @var array<string, string> $levels
 * @var bool $mailable
 * @var array<string, string> $views
 * @var callable $fmt
 * @var string $actionBase
 */
use Z77\Module\Debtor\Mail\DocumentMailer;
use Z77\Module\Debtor\Mail\DunningMails;

$listUrl = $actionBase . '/list';
$link    = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e($views['dunned'] ?? 'Gemahnt') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Rechnungen"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <?php if ($mailable && $rows !== []): ?>
        <form id="dunning-mail" method="get" action="<?= e($actionBase) ?>/confirm-notices-mail">
            <input type="hidden" name="back" value="<?= e($state->query(['page' => $state->page])) ?>">
        </form>
        <div class="z77-form-actions">
            <button type="submit" form="dunning-mail" class="be-btn be-btn--ghost be-btn--sm">Per E-Mail senden …</button>
            <small class="be-list__cell--muted">für die angekreuzten Mahnungen</small>
        </div>
        <?php endif; ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $level = $levels[$row->levelCode] ?? $row->levelCode;
                [$shipping, $shippingLine] = DunningMails::shippingState($deliveries[$row->noticeId] ?? [], $row->email);
                $runTitle = 'Mahnlauf vom ' . $row->runDate->format('d.m.Y') . ' · gestartet von ' . $row->runBy . ', ' . $row->runAt->format('d.m.Y H:i');
                ?>
                <div class="be-list__item" data-dunning-notice="<?= $row->noticeId ?>" data-dunned-invoice="<?= $row->id ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><?php if ($mailable): ?><input type="checkbox" name="notice[]" form="dunning-mail" value="<?= $row->noticeId ?>" aria-label="<?= e($level . ' zu ' . $row->documentName()) ?> auswählen"><?php endif; ?></span>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — <?= e($level . ' zu ' . $row->documentName()) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase . '/notice-actions?id=' . $row->noticeId) ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="<?= e($definition->inputId('f_nr')) ?>" data-field="number"><?= $row->number ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($row->name) ?></label>
                        <?php if ($definition->shows('level')): ?>
                        <span class="be-list__cell" data-field="level"><?= e($level) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_date')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_date')) ?>" data-field="date" title="<?= e($runTitle) ?>"><?= e($row->runDate->format('d.m.Y')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('run_by')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3" data-field="run" title="<?= e($runTitle) ?>"><?= e($row->runBy) ?>, <?= e($row->runAt->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_open')): ?>
                        <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_open')) ?>" data-field="open"><?= e($fmt($row->open)) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('fee')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="2" data-field="fee"><?= $row->feeOpen->isPositive() ? e($fmt($row->feeOpen)) : '–' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('shipping')): ?>
                        <span class="be-list__cell" data-field="shipping"<?= $shippingLine !== '' ? ' title="' . e($shippingLine) . '"' : '' ?>><?= e($shipping) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('email')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="email"><?php if ($row->email === ''): ?><span class="be-list__cell--muted">keine</span><?php else: ?><?= e($row->email) ?><?php if (DocumentMailer::recipient($row->email) === ''): ?> <small class="be-list__cell--muted">(ungültig)</small><?php endif; ?><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('next')): ?>
                        <span class="be-list__cell" data-field="next"><?= e($outlook[$row->id] ?? '') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || $state->extra('run') !== '' || $state->extra('sent') !== '' || $state->extra('stage') !== '' ? 'Keine gemahnte Rechnung gefunden.' : 'Keine offene gemahnte Rechnung.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Rechnungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
