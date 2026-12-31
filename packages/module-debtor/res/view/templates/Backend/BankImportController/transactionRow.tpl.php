<?php
/**
 * One transaction of a CAMT.054 message — the row of `detail`, and the HTML a
 * row action answers with (`FetchResponse::replaceRow('bank-transaction', id)`,
 * ADR-047 addendum 2026-10-10): the same markup on the page and in place.
 *
 * A transaction whose reference named a REPLACED invoice (ADR-054 decision 16, owner rule 13) carries
 * the END of the replacement chain as its suggestion: «Zuordnen zu Rechnung C» (one click, the number
 * as a hidden field) and the number pre-filled in the manual field; the server re-checks the
 * assignment (a successor still in the Faktura-Journal is refused until «Journal verbuchen»).
 *
 * The field «Re-Nr.» of a transaction with an invoice carries that invoice's number: nothing looks
 * unmatched, and overtyping it re-assigns (BANK-ASSIGN-ROW-001). `required` / `pattern` only spare
 * the round trip; the service checks the number.
 *
 * A row of a STANDARD LIST ({@see \Z77\Module\Debtor\Ui\BankTransactionListing}): the icon at the
 * start opens the matched invoice's window (empty without one) — the only opener, a click on a
 * cell opens the search of its column; the forms stand in the last column.
 *
 * «Zuordnen» and «Ignorieren» / «Zurücknehmen» are fetch POSTs
 * (`data-fetch-post`) that replace THIS row and the unbooked bar — nothing
 * else on the page changes; core.js wires the forms of the row it puts in, so
 * the next click on the same row is in place again. Each form keeps
 * `method="post"` + `action`: without the script it is the page POST (flash
 * + redirect to the detail) it always was. The URL carries the list's state
 * (message, page, search, sort), so both answers stay where the user is.
 *
 * @var \Z77\Module\Debtor\Entities\BankTransaction $t
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<int, \Z77\Shared\Money\Money> $open  invoice id → open amount now
 * @var array<string, string> $states
 * @var string $invoiceBase
 * @var callable $fmt
 * @var string $csrfToken
 * @var string $actionBase
 */
use Z77\Shared\Payment\QrReference;

$stand   = $t->state()->value;
$invoice = $t->getInvoice();
$badge   = match ($stand) {
    'booked'    => 'badge--success',
    'matched'   => 'badge--info',
    'unmatched' => 'badge--warning',
    default     => 'badge--muted',
};
$query  = $state->query(['page' => $state->page]);
$assign = $actionBase . '/assign?' . $query;
$ignore = $actionBase . '/ignore?' . $query;
$open   = $open ?? [];
$show   = $invoice !== null ? $invoiceBase . '/edit?id=' . (int) $invoice->getId() : null;
$refNo  = $t->getReferenceType() === 'QRR' ? QrReference::format($t->getReference()) : $t->getReference();   // in groups as printed — 27 digits in one piece would not wrap
$number = ($invoice ?? $t->getSuggestedInvoice())?->getNumber();   // what the field «Re-Nr.» opens with
$party  = $invoice !== null ? trim($invoice->getAddress()->getFirstName() . ' ' . $invoice->getAddress()->getName()) : '';
?>
<div class="be-list__item" data-entity="bank-transaction:<?= (int) $t->getId() ?>" data-bank-transaction="<?= (int) $t->getId() ?>" data-state="<?= e($stand) ?>">
    <div class="be-list__row">
        <?php if ($show !== null): ?>
        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($show) ?>" data-window-open="<?= e($show) ?>" aria-label="<?= e($invoice->documentName()) ?> öffnen" title="<?= e($invoice->documentName()) ?> öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
        <?php else: ?>
        <span class="be-list__cell"></span>
        <?php endif; ?>
        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_nr')) ?>"><?= (int) $t->getPosition() ?></label>
        <?php if ($definition->shows('f_date')): ?>
        <label class="be-list__cell" for="<?= e($definition->inputId('f_date')) ?>" data-priority="2"><?= e($t->getValueDate()->format('d.m.Y')) ?></label>
        <?php endif; ?>
        <?php if ($definition->shows('f_amount')): ?>
        <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_amount')) ?>"><?= e($t->getCurrency()) ?> <?= e($fmt($t->getAmount())) ?></label>
        <?php endif; ?>
        <?php if ($definition->shows('f_payer')): ?>
        <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_payer')) ?>">
            <?= e($t->getDebtorName() !== '' ? $t->getDebtorName() : '–') ?><?= $t->getDebtorCity() !== '' ? ', ' . e($t->getDebtorCity()) : '' ?>
            <br><small class="be-list__cell--muted"><?= e($t->getReferenceType() !== '' ? $t->getReferenceType() : '–') ?><?= $refNo !== '' ? ' ' . e($refNo) : '' ?><?= $t->getRemittance() !== '' ? ' · ' . e($t->getRemittance()) : '' ?></small>
        </label>
        <?php endif; ?>
        <?php if ($definition->shows('f_invoice')): ?>
        <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_invoice')) ?>" data-priority="3">
            <?php if ($invoice !== null): ?>
            <?= e($invoice->documentName()) ?>
            <small class="be-list__cell--muted">· <?= e($party) ?> · offen <?= e($fmt($open[$invoice->getId()] ?? null)) ?></small>
            <?php if ($t->getRemainder()->isPositive()): ?>
            <br><span class="badge badge--warning">Überzahlung <?= e($fmt($t->getRemainder())) ?></span>
            <?php endif; ?>
            <?php else: ?>
            <span class="be-list__cell--muted">–</span>
            <?php endif; ?>
        </label>
        <?php endif; ?>
        <span class="be-list__cell"><span class="badge <?= $badge ?>"><?= e($states[$stand] ?? $stand) ?></span></span>
        <span class="be-list__cell be-list__cell--wrap">
            <?php if ($t->getNote() !== null): ?><small><?= e($t->getNote()) ?></small><br><?php endif; ?>
            <?php if ($t->getPayment() !== null): ?><small class="be-list__cell--muted">Zahlung #<?= (int) $t->getPayment()->getId() ?></small><?php endif; ?>
            <?php if ($stand !== 'booked' && $t->getSuggestedInvoice() !== null && $t->getSuggestedInvoice()->getNumber() !== null): $suggested = $t->getSuggestedInvoice(); ?>
            <?php // The reference named a REPLACED document (ADR-054 decision 16, owner rule 13): the end of the chain pre-selected, one click confirms. ?>
            <form method="post" action="<?= e($assign) ?>" data-fetch-post="<?= e($assign) ?>" class="be-list__form" data-suggested-invoice="<?= (int) $suggested->getId() ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                <input type="hidden" name="transaction" value="<?= (int) $t->getId() ?>">
                <input type="hidden" name="number" value="<?= (int) $suggested->getNumber() ?>">
                <button type="submit" class="be-btn be-btn--confirm be-btn--sm" title="<?= e($suggested->isInJournal() ? 'Erst nach «Journal verbuchen» zuordenbar' : 'Die Zahlung der Nachfolgerin zuordnen') ?>">Zuordnen zu <?= e($suggested->documentName()) ?></button>
            </form>
            <?php endif; ?>
            <?php if ($stand !== 'booked'): ?>
            <form method="post" action="<?= e($assign) ?>" data-fetch-post="<?= e($assign) ?>" class="be-list__form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                <input type="hidden" name="transaction" value="<?= (int) $t->getId() ?>">
                <input class="be-input be-input--sm be-input--short" type="text" name="number" inputmode="numeric" placeholder="Re-Nr." aria-label="Rechnungsnummer" value="<?= $number !== null ? (int) $number : '' ?>" required pattern="\s*[0-9]{1,10}\s*" title="Rechnungsnummer eingeben.">
                <button type="submit" class="be-btn be-btn--ghost be-btn--sm">Zuordnen</button>
            </form>
            <form method="post" action="<?= e($ignore) ?>" data-fetch-post="<?= e($ignore) ?>" class="be-list__form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                <input type="hidden" name="transaction" value="<?= (int) $t->getId() ?>">
                <input type="hidden" name="value" value="<?= $stand === 'ignored' ? '0' : '1' ?>">
                <button type="submit" class="be-btn be-btn--ghost be-btn--sm"><?= $stand === 'ignored' ? 'Zurücknehmen' : 'Ignorieren' ?></button>
            </form>
            <?php endif; ?>
        </span>
    </div>
</div>
