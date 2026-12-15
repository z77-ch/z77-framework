<?php
/**
 * Debitoren — the open-item list (2026-10-07, after wdv-630's «Debitoren»):
 * one row per FINAL payable document (invoice, fee). A STANDARD LIST
 * (listing.md): the head and the search form are the kernel's partials over
 * {@see \Z77\Module\Debtor\Ui\OpenItemListing}, the rows are this template's;
 * no CSS and no JavaScript of its own:
 *
 *   - the header carries the open total and its overdue part (wdv «OP-Total»)
 *     over ALL open documents, whatever the view or the search — plain
 *     figures beside the title, NOT inside `be-list__toggles` (that container
 *     holds scope links; 2026-10-08, ADR-033 rev. 2026-10-08 migration);
 *   - the row action LEADS the row (backend-screen.md §4, table rule 5c, owner 2026-12-08): an
 *     OPEN document has two actions — open it, record a payment — so its row starts with the ⋮
 *     (`data-menu-open` → `actions`: «Beleg öffnen», «Zahlung erfassen …», each a WINDOW,
 *     ADR-047, origin `region:debtor-find-list` — a save reloads this region); a SETTLED one has
 *     only «open», so its row starts with the lock that opens the document's mask (read-only, it
 *     is final) as a window, the href kept for a ctrl-click. Until 2026-12-08 the lock led every
 *     row and «Zahlung» was a text button at the row's end (cut off at the card's edge). The
 *     views never mix the two (table rule 6, owner 2026-12-08): «Offen» / «Überfällig» hold open
 *     rows only (⋮), the last tab «Bezahlt» settled rows only (lock) — one kind of row per tab;
 *     the branch stays per row (the row's own figures decide, not the tab). «Bezahlt» has no
 *     column «Offen» and sorts by «Bezahlt am» newest first (owner 2026-12-09,
 *     `OpenItemListing::definition(settled: true)`);
 *   - every searchable cell is a `<label for>` of its column's search field;
 *   - «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C1) at the header's
 *     left: the user chooses his columns; `$definition` is the chosen one (`ColumnChoice::apply()`),
 *     so the head, the search form and the tracks follow by themselves — this template wraps the
 *     cell of every CHOOSABLE column in `$definition->shows('…')` (the slot, «Re-Nr.» and «Kunde»
 *     are fixed and always rendered);
 *   - the table drops columns EARLY (`be-list__table--drop-wide`, css-backend.md
 *     LIST-DROP-WIDE-001): twelve columns do not fit the shared stages — but only WITHOUT a stored
 *     choice: a chosen set is shown as chosen and scrolls sideways when wider than the pane; the
 *     phone stages of `--drop` stay;
 *   - the whole list is a FETCH REGION: sort / page / search reload only
 *     this part.
 *
 * Status: «bezahlt» (nothing open), «gutgeschrieben» (nothing open, settled by
 * credit notes alone), «abgeschrieben» (nothing open, a loss among what settled it — the
 * slash sign `badge--cancelled`, a loss is no success and no neutral «offen» either; a fee
 * document the same, its loss counts like an invoice's) — `OpenItem::paymentState()`, the rule of
 * `PaymentState`, owner 2026-12-09 —, «überfällig» (open, due date passed), «teilbezahlt» (something
 * settled, the rest not yet due), «offen». The badge carries `data-payment-state`.
 * The dunning level stands beside it when the document carries a notice.
 *
 * @var list<\Z77\Module\Debtor\Repositories\OpenItem> $items
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var \DateTimeImmutable $today
 * @var \Z77\Shared\Money\Money $openTotal
 * @var \Z77\Shared\Money\Money $overdueTotal
 * @var int $openCount
 * @var int $overdueCount
 * @var array<string, string> $views
 * @var callable $fmt
 * @var string $actionBase
 * @var string $documentBase
 */
$actionBase   = $actionBase ?? '/backend/finance/debtor';
$documentBase = $documentBase ?? '/backend/finance/invoice';
$listUrl      = $actionBase . '/list';
$link         = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$view         = $state->extra('view');
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <?php /* No section title: the active view tab names the list (owner 2026-11-27, LIST-TAB-TITLE-001). */ ?>
    <div class="be-list__section" role="region" aria-label="<?= e($views[$view] ?? 'Offene Posten') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span data-field="open-total" title="<?= (int) $openCount ?> offene Belege">OP-Total <strong><?= e($fmt($openTotal)) ?></strong></span>
            <span data-field="overdue-total" title="<?= (int) $overdueCount ?> überfällige Belege">davon überfällig <strong><?= e($fmt($overdueTotal)) ?></strong></span>
            <span class="be-list__section-badge" title="Belege"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop<?= $definition->isChosen() ? '' : ' be-list__table--drop-wide' ?>" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($items as $item): ?>
                <?php
                $detail  = $documentBase . '/edit?id=' . $item->id;   // the document's one mask (owner 2026-10-21), read-only for a final document
                $overdue = $item->isOverdue($today);
                $payment = $item->paymentState();   // a settled one: «bezahlt», «gutgeschrieben» (credit notes alone) or «abgeschrieben» (a loss), owner 2026-12-09
                [$label, $tone] = match (true) {
                    // «abgeschrieben» wears the slash sign, not `muted`: a muted badge IS the neutral ⓘ
                    // sign of «offen» since STATUS-SIGNS-001 (DEBTOR-WRITTEN-OFF-001, 2026-12-09).
                    $item->isSettled()        => [$payment->label(), $payment->status === \Z77\Module\Debtor\Services\PaymentState::WRITTEN_OFF ? 'cancelled' : 'success'],
                    $overdue                  => ['überfällig', 'danger'],
                    !$item->settled->isZero() => ['teilbezahlt', 'info'],
                    default                   => ['offen', 'muted'],
                };
                ?>
                <div class="be-list__item" data-open-item="<?= e((string) $item->id) ?>">
                    <div class="be-list__row">
                        <?php if ($item->isSettled()): ?>
                        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($detail) ?>" data-window-open="<?= e($detail) ?>" aria-label="<?= e($item->documentName()) ?> öffnen" title="<?= e($item->documentName()) ?> öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
                        <?php else: ?>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — <?= e($item->documentName()) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase . '/actions?id=' . $item->id) ?>">⋮</button></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('status')): ?>
                        <span class="be-list__cell" data-field="status">
                            <span class="badge badge--<?= $tone ?>" data-payment-state="<?= e($payment->status) ?>"><?= e($label) ?></span>
                            <?php if ($item->level > 0): ?><small class="be-list__cell--muted" title="Höchste Mahnstufe">M<?= $item->level ?></small><?php endif; ?>
                        </span>
                        <?php endif; ?>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="<?= e($definition->inputId('f_nr')) ?>" data-field="number"><?= $item->number ?><?= $item->kind->value === 'fee' ? ' <small class="be-list__cell--muted">Geb.</small>' : '' ?></label>
                        <?php if ($definition->shows('f_customer')): ?>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="<?= e($definition->inputId('f_customer')) ?>" data-priority="2" data-field="customer"><?= $item->customerNumber > 0 ? $item->customerNumber : '' ?></label>
                        <?php endif; ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($item->name) ?></label>
                        <?php if ($definition->shows('f_gross')): ?>
                        <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_gross')) ?>" data-priority="2" data-field="gross"><?= e($fmt($item->gross)) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('settled')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="3" data-field="settled"><?= $item->settled->isZero() ? '' : e($fmt($item->settled)) ?></span>
                        <?php endif; ?>
                        <?php if ($view !== 'paid' && $definition->shows('f_open')): ?><?php /* «Bezahlt» declares no «Offen» (owner 2026-12-09) — shows() answers true for an undeclared id */ ?>
                        <label class="be-list__cell be-list__cell--num" for="<?= e($definition->inputId('f_open')) ?>" data-field="open"><strong><?= e($fmt($item->open)) ?></strong></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_date')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_date')) ?>" data-priority="3" data-field="date"><?= e($item->invoiceDate->format('d.m.Y')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_due')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_due')) ?>" data-field="due"><?= e($item->dueDate->format('d.m.Y')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_paid')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_paid')) ?>" data-priority="2" data-field="paid"><?= e($item->payment->paidOnLabel()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('target')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3" data-field="target"><?= e($item->payment->targetLabel()) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($items === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein Beleg gefunden.' : ($view === 'paid' ? 'Noch kein Beleg bezahlt.' : 'Keine offenen Posten.') ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Belege',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
