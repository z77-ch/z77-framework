<?php
/**
 * Auftragswesen › Aufträge (plan §9.3; the owner's board on the developer canvas) — one VIEW tab at a
 * time (toolbar): Eröffnet · Termin · Geliefert · Fakturiert · Gebucht · Erledigt · Abgelegt · Alle · Gelöscht — the
 * PHASES (`OrderListing::viewOf()`, ADR-043 addendum 2026-10-15). A STANDARD LIST (listing.md): the head and the
 * search form are the kernel's partials over {@see \Z77\Module\Order\Ui\OrderListing}, the rows
 * are `_row`; no CSS and no JavaScript of its own:
 *
 *   - the state icon opens the order as a WINDOW (ADR-047), the href stays for a ctrl-click;
 *   - in «Termin» and «Geliefert» (the bookable phases) each row carries a checkbox of the form `#order-book` (GET to
 *     `confirm-book`) with `{id}:{version}` — the version THIS row shows, so an order changed
 *     before the booking print is refused instead of booked unseen; «Buchungsdruck …» is bound
 *     to that selection, so it stands in the SELECTION BAR above the list (green, ADR-033
 *     exception 2), the confirmation names the count;
 *   - the whole list is a FETCH REGION (`order-find-list`): sort / page / search reload only this
 *     part, and a save in a window opened from here reloads it (`refresh-region`);
 *   - «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C2) at the header's left:
 *     the user chooses his columns — ONE choice for every tab (Q4); `$definition` is the chosen one
 *     (`ColumnChoice::apply()`), handed to `_row`, which wraps every choosable cell in `shows()`;
 *   - no section title: the active view tab names the list (owner 2026-11-27, LIST-TAB-TITLE-001) —
 *     the card keeps the name as its region label;
 *   - in the bookable phases the open Faktura-Journal stands as the STEP box at the top of the card
 *     (`partials/listStep`, owner 2026-11-27) — the controller hands its words, target and weight.
 *
 * @var list<\Z77\Module\Order\Entities\SalesOrder> $orders
 * @var array{title: string, text: string, href: string, severity: \Z77\Shared\Dashboard\Severity}|null $journalStep
 * @var array<int, \Z77\Module\Debtor\Services\PaymentState> $payments  order id → state (tabs «Fakturiert» and «Gebucht» only)
 * @var array<string, \Z77\Module\Order\Entities\OrderStatus> $statuses  code → status
 * @var array<string, \Z77\Module\Contact\Columns\ContactColumnInterface> $contactColumns  the shown columns other modules contribute about the customer
 * @var array<int, array<string, string>> $customerValues  contact id → column id → text
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $view
 * @var array<string, string> $views
 * @var string $actionBase
 */
use Z77\Module\Order\Ui\OrderListing;

$actionBase = $actionBase ?? \Z77\Module\Order\Ui\OrderLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$selectable = OrderListing::isSelectable($view);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e($views[$view] ?? 'Aufträge') ?>">
        <?php if (!empty($journalStep)): ?>
        <?= $this->partial('partials/listStep', $journalStep, 'Z77\\Shared') ?>
        <?php endif; ?>
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Aufträge"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <?php if ($selectable && $orders !== []): ?>
        <form id="order-book" method="get" action="<?= e($actionBase) ?>/confirm-book"></form>
        <div class="z77-form-actions">
            <button type="submit" form="order-book" class="be-btn be-btn--confirm be-btn--sm">
                <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-check"/></svg>
                <span class="be-btn__label">Fakturieren …</span>
            </button>
            <small class="be-list__cell--muted">für die angekreuzten Aufträge die Rechnungen erstellen und drucken (ins Faktura-Journal, noch nicht verbucht) — die Bestätigung nennt Anzahl und Total</small>
        </div>
        <?php endif; ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="sales-order">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($orders as $order): ?>
                <?= $this->partial('Backend/OrderController/_row', [
                    'order'      => $order,
                    'status'     => $statuses[$order->getStatusCode()] ?? null,
                    'payment'    => $payments[$order->getId()] ?? null,
                    'contactColumns' => $contactColumns ?? [],
                    'customerValues' => ($customerValues ?? [])[(int) $order->getContact()->getId()] ?? [],
                    'view'       => $view,
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Order') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($orders === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein Auftrag gefunden.' : 'Keine Aufträge in dieser Ansicht.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Aufträge',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
