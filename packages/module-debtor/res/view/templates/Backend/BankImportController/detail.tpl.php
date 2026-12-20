<?php
/**
 * One CAMT.054 message (P4 part 2) with its transactions — a STANDARD LIST (listing.md, owner
 * 2026-12-19/20; until then every transaction on one page) over
 * {@see \Z77\Module\Debtor\Ui\BankTransactionListing}: state, the matched invoice and what is still
 * open on it, the remainder of an overpayment, the note — and the actions: «Zuordnen» (a document
 * number) and «Ignorieren» / «Zurücknehmen» per transaction that is not booked, «Verbuchen» for
 * every matched one of the MESSAGE (not only the shown ones) — at the TOP, with the notice «n
 * zugeordnet · noch nicht verbucht» and as the green confirm (`.be-btn--confirm`, it writes;
 * 2026-10-08). The filter «Status» stands in the toolbar (`detailToolbar`).
 *
 * The row and the bar are partials (`transactionRow`, `unbookedBar`): a row
 * action is a fetch POST that answers with exactly these two in place
 * (ADR-047 addendum 2026-10-10) — one row changes, nothing reloads, the page, the
 * search and the sort stay. The bar stands INSIDE the fetch region: a search changes what it has
 * to say. Without the script the forms are page POSTs as before; every POST carries
 * `csrf_token` (`#[Csrf]`). No JavaScript of its own (Rule 7).
 *
 * @var \Z77\Module\Debtor\Entities\BankMessage $message
 * @var list<\Z77\Module\Debtor\Entities\BankTransaction> $transactions  the page shown
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var array<int, \Z77\Shared\Money\Money> $open  invoice id → open amount now
 * @var array<string, int> $counts  of the whole message, per state
 * @var bool $partial  the list may not show every transaction
 * @var array<string, string> $states
 * @var string $invoiceBase
 * @var callable $fmt
 * @var string $csrfToken  provided by html()
 * @var string $actionBase
 */
$actionBase = $actionBase ?? '/backend/finance/bank-import';
$listUrl    = $actionBase . '/detail';
$rowContext = [
    'definition'  => $definition,
    'state'       => $state,
    'open'        => $open,
    'states'      => $states,
    'invoiceBase' => $invoiceBase,
    'fmt'         => $fmt,
    'csrfToken'   => $csrfToken ?? '',
    'actionBase'  => $actionBase,
];
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <?= $this->partial('Backend/BankImportController/unbookedBar', [
        'matched'    => (int) $counts['matched'],
        'partial'    => $partial,
        'messageId'  => (int) $message->getId(),
        'csrfToken'  => $csrfToken ?? '',
        'actionBase' => $actionBase,
    ], 'Z77\\Module\\Debtor') ?>
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">
                Meldung <?= e($message->getMessageId()) ?>
                <small class="be-list__cell--muted">· <?= e($message->getFileName()) ?> · vom <?= e($message->getCreatedOn()->format('d.m.Y')) ?> · Konto <?= e($message->getPaymentTargetCode()) ?> (<?= e($message->getIban()) ?>) · importiert <?= e($message->getImportedAt()->format('d.m.Y H:i')) ?> von <?= e($message->getImportedBy()) ?></small>
            </h2>
            <span class="be-list__section-badge" title="Zahlungen"><?= $paging->total ?></span>
            <a class="be-btn be-btn--ghost be-btn--sm" href="<?= e($actionBase) ?>/list">Zurück zur Liste</a>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
                <?php foreach ($transactions as $t): ?>
                <?= $this->partial('Backend/BankImportController/transactionRow', ['t' => $t] + $rowContext, 'Z77\\Module\\Debtor') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($transactions === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || $state->extra('state') !== '' ? 'Keine Zahlung gefunden.' : 'Diese Meldung enthält keine Zahlung.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $listUrl . '?' . $state->query(['page' => $p]),
            'unit'        => 'Zahlungen',
            'regionLinks' => true,
        ], 'Z77\Shared') ?>
        <p class="be-form__hint">Verbuchen legt je zugeordnete Transaktion eine Zahlung auf der Rechnung an (Valuta, Konto des Zahlungsziels). Mehr als offen: der Rest bleibt als Überzahlung stehen. Bereits beglichen: nichts gebucht, die Transaktion wird wieder offen.</p>
    </div>
</div>
