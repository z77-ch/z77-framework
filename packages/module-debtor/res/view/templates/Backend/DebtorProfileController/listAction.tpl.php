<?php
/**
 * Debtors (plan §6.1) — the receivables side of a contact. The list is
 * CONTACT-oriented on purpose: a debtor profile has no life of its own, and
 * mounting it into the contact screen would make module-contact know a
 * module it must not (plan §2). A STANDARD LIST since 2026-12-20 (listing.md,
 * owner 2026-12-19: every list searches, sorts and pages alike): the columns
 * {@see \Z77\Module\Debtor\Ui\DebtorProfileListing}, the head, the search form
 * and the pager the kernel's partials; the LIST is a fetch region
 * (`debtor-profile-find-list`) — sort, search and page reload only it, the
 * account settings above it stay. The filters are the toolbar's (`toolbar`).
 *
 * A contact with a profile shows its payment terms, the dunning block and
 * the active switch — no delete here (a profile with documents is only
 * deactivated; one WITHOUT documents is removed by the contact editor's role
 * switch «Debitor», owner 2026-10-12). A contact without one shows «kein
 * Debitor» and no button: a debtor is made in the CONTACT editor (role
 * «Debitor», which offers it only for an ACTIVE contact — a new reference
 * needs an active row, here an active party) or by the first draft of an
 * invoice. The action cell is empty; «+ Debitor» (2026-10-08) was removed
 * 2026-10-12. An existing profile on a contact deactivated since stays
 * editable.
 *
 * Above the list stand the account settings (the mandator's debtor
 * accounts, `DebtorAccounts::status()`) with the refusal each would raise,
 * so a wrong account is found here and not when an invoice is posted. They
 * are edited on the mandator screen — the panel only shows them.
 *
 * A contact row is `_row` — the same partial a save or a switch answers
 * with in place (`replaceRow('debtorContact', …)`, ADR-047 addendum
 * 2026-10-10). `$definition` is the user's chosen one (`ColumnChoice::apply()`,
 * «Spalten», table rule 7), handed to `_row`.
 *
 * Styling: the shared backend list/tree classes only; no JavaScript of its own.
 *
 * @var list<array{contact: \Z77\Module\Contact\Entities\Contact, profile: ?\Z77\Module\Debtor\Entities\DebtorProfile}> $rows  the page
 * @var array<int,string> $cities  contact id → zip and town
 * @var array<string,\Z77\Module\Debtor\Entities\PaymentTerms> $termsByCode
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var array<string,array{number: string, error: string|null}>|null $accounts  null on a fetch of the list region (the block is not rendered)
 * @var array<string,string> $accountLabels
 * @var string|null $accountsNotice  the red band while the account settings cannot be read at all (leftover config key, mandator unavailable)
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Debtor\Ui\DebtorProfileLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$filter     = $state->extra('active');
$debtors    = $state->extra('debtor') === 'with';
$unit       = $debtors ? 'Debitoren' : 'Kontakte';
$one        = $debtors ? 'Debitor' : 'Kontakt';
$empty      = match (true) {
    $state->isActive()                                                => "Kein {$one} gefunden.",
    $filter !== 'all' || $state->extra('debtor') === 'without'        => "Kein {$one} in dieser Auswahl.",
    default                                                           => "Noch kein {$one}.",
};
?>
<div class="be-list">
    <?php if ($accounts !== null): ?>
    <div class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Konteneinstellungen</h2>
            <span class="be-list__section-badge"><?= count($accounts) ?></span>
        </div>
        <?php if (!empty($accountsNotice)): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($accountsNotice) ?></div>
        <?php endif; ?>
        <div class="be-tree be-tree--hub be-tree--lead-switch">
            <?php foreach ($accounts as $key => $row): ?>
            <div class="be-tree__node" data-debtor-account="<?= e($key) ?>">
                <div class="be-tree__row">
                    <span class="be-tree__toggle" aria-hidden="true"></span>
                    <span class="be-tree__name" data-field="label"><?= e($accountLabels[$key] ?? $key) ?></span>
                    <span class="be-tree__url" data-field="number">
                        <?php if ($row['number'] !== ''): ?>Konto <?= e($row['number']) ?><?php else: ?><span class="be-list__cell--muted">kein Konto hinterlegt</span><?php endif; ?>
                    </span>
                    <span class="be-tree__route" data-field="state">
                        <?php if ($row['error'] === null): ?>
                        <span class="badge badge--success">ok</span>
                        <?php else: ?>
                        <span class="badge badge--warning" title="<?= e($row['error']) ?>">prüfen</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php foreach ($accounts as $row): ?>
        <?php if ($row['error'] !== null): ?>
        <p class="be-form__hint"><?= e($row['error']) ?></p>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title"><?= e($unit) ?></h2>
            <span class="be-list__section-badge" title="<?= e($unit) ?>"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="debtorContact" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?= $this->partial('Backend/DebtorProfileController/_row', [
                    'contact'     => $row['contact'],
                    'profile'     => $row['profile'],
                    'city'        => $cities[(int) $row['contact']->getId()] ?? '',
                    'termsByCode' => $termsByCode,
                    'definition'  => $definition,
                    'actionBase'  => $actionBase,
                ], 'Z77\\Module\\Debtor') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= e($empty) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => $unit,
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
