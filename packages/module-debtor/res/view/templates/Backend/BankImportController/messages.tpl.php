<?php
/**
 * The imported camt.054 messages with their counts per state — a STANDARD LIST (listing.md, owner
 * 2026-12-19/20) over {@see \Z77\Module\Debtor\Ui\BankMessageListing}: the head, the search form,
 * «Spalten», «Zurücksetzen» and the pager are the kernel's partials, the rows are this template's.
 *
 *   - the icon at the START of the row opens the message (a page); it is the ONLY way — a click on
 *     a cell opens the search of its column. The pencil while something can still be changed on it
 *     (a transaction not booked), the lock once every one is booked;
 *   - the whole card is a FETCH REGION; `[data-bank-messages]` is what an upload answers with
 *     `replace-html` (owner 2026-11-13 — the rows of refused files stay readable), always the list
 *     as it opens: «Offen», no search, the newest on top;
 *   - no section title: the tab names the list (LIST-TAB-TITLE-001).
 *
 * @var list<\Z77\Module\Debtor\Entities\BankMessage> $messages
 * @var array<int, array<string, int>> $counts  message id → state value → count
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $view  `open` | `done` — the tab
 * @var string $actionBase
 */
$actionBase = $actionBase ?? '/backend/finance/bank-import';
$listUrl    = $actionBase . '/list';
?>
<div class="be-list__section" data-bank-messages data-fetch-region="<?= e($definition->region()) ?>" role="region" aria-label="<?= $view === 'done' ? 'Erledigte Meldungen' : 'Offene Meldungen' ?>">
    <div class="be-list__section-header">
        <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
        <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
        <span class="be-list__section-badge" title="Meldungen"><?= $paging->total ?></span>
    </div>

    <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>

    <div class="be-list__frame">
        <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
            <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?php foreach ($messages as $message): ?>
            <?php
            $n      = $counts[$message->getId()];
            $detail = $actionBase . '/detail?id=' . (int) $message->getId();
            $closed = $n['unmatched'] + $n['matched'] + $n['ignored'] === 0;
            ?>
            <div class="be-list__item" data-bank-message="<?= (int) $message->getId() ?>">
                <div class="be-list__row">
                    <a class="be-list__cell be-list__state be-list__state--<?= $closed ? 'closed' : 'editable' ?>" href="<?= e($detail) ?>" aria-label="Meldung <?= e($message->getMessageId()) ?> öffnen" title="Meldung öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-<?= $closed ? 'lock' : 'edit' ?>"/></svg></a>
                    <?php if ($definition->shows('f_imported')): ?>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_imported')) ?>"><?= e($message->getImportedAt()->format('d.m.Y H:i')) ?></label>
                    <?php endif; ?>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_message')) ?>" title="<?= e($message->getMessageId()) ?>"><?= e($message->getMessageId()) ?></label>
                    <?php if ($definition->shows('f_file')): ?>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_file')) ?>" data-priority="3" title="<?= e($message->getFileName()) ?>"><?= e($message->getFileName()) ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_created')): ?>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_created')) ?>" data-priority="3"><?= e($message->getCreatedOn()->format('d.m.Y')) ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_account')): ?>
                    <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_account')) ?>" data-priority="2"><?= e($message->getPaymentTargetCode()) ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_unmatched')): ?>
                    <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_unmatched')) ?>"><?= $n['unmatched'] > 0 ? '<span class="badge badge--warning">' . $n['unmatched'] . '</span>' : '0' ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_matched')): ?>
                    <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_matched')) ?>" data-priority="2"><?= $n['matched'] > 0 ? '<span class="badge badge--info">' . $n['matched'] . '</span>' : '0' ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_booked')): ?>
                    <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_booked')) ?>" data-priority="3"><?= $n['booked'] ?></label>
                    <?php endif; ?>
                    <?php if ($definition->shows('f_ignored')): ?>
                    <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_ignored')) ?>" data-priority="3"><?= $n['ignored'] ?></label>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($messages === []): ?>
    <p class="be-list__empty"><?= $state->isActive() ? 'Keine Meldung gefunden.' : ($view === 'done' ? 'Noch keine erledigte Meldung.' : 'Keine offene Meldung — alles verbucht oder ignoriert.') ?></p>
    <?php endif; ?>
    <?= $this->partial('partials/pager', [
        'paging'      => $paging,
        'pageLink'    => static fn(int $p): string => $listUrl . '?' . $state->query(['page' => $p]),
        'unit'        => 'Meldungen',
        'regionLinks' => true,
    ], 'Z77\Shared') ?>
</div>
