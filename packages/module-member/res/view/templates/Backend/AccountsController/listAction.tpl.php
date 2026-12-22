<?php
/**
 * Service › Member-Konten (B7 backend handgrip) — a STANDARD LIST (listing.md) over
 * {@see \Z77\Module\Member\Ui\MemberAccountListing}; no CSS and no JavaScript of its own. At rest it
 * is the operator's queue: confirmed accounts first, then registered, then active.
 *
 *   bestätigt   → amber badge, ⋮ with «Freischalten …» / «Ablehnen …»
 *   registriert → muted badge, the icon «Ablehnen» (never confirmed; cleanup also removes them
 *                 after the grace period)
 *   aktiv       → green badge, no action but the 2FA reset where 2FA is set up (B8/B10)
 *
 * The leading cell follows table rule 5c: several actions → the ⋮ (its items come from this list's
 * own address, `?menu=<id>`), exactly one → its icon, none → an empty cell.
 *
 * ⚠️ A waiting row MUST say which of the two activations it is (B10 v1.6.0): one CREATES a tenant
 * (open registration), the other ATTACHES to an existing one (an invitation — the project reports a
 * pending membership). Without that sentence one activates blind, and the difference is exactly the
 * one nobody can see afterwards. It is the column «Freischaltung»; it has no drop priority.
 *
 * ⚠️ A MOUNT WITH A `listAction()` OF ITS OWN may hand over only `accounts` (and the other keys it
 * knows from before 2026-12-20). It then gets every account on one page, in the given order, the
 * same columns as titles without search and sort, and an icon per action (there is no list action
 * that answers the ⋮) — `$rows` is what tells the two apart.
 *
 * @var list<\Z77\Module\Member\Entities\MemberAccount> $accounts  every account of the mount
 * @var list<\Z77\Module\Member\Entities\MemberAccount>|null $rows  the accounts of this page
 * @var \Z77\Shared\Listing\ListDefinition $definition  the user's chosen one (`ColumnChoice::apply()`)
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $listUrl     the address of THIS list — sort, search and page links
 * @var array<string, list<array{ref:string,label:string,usable:bool,note:string}>> $memberships
 *      the project's memberships per account id (ADR-038, `membershipHook`)
 * @var string $actionBase  URL root of THIS mount — see memberListBase()
 * @var string $listTitle
 * @var string $listEmpty
 * @var array<string,string> $rowNotes  account id -> one short sentence the MOUNT
 *      wants on that row (memberRowNotes()). Neutral seam: the module does not
 *      know what a project has to say about an account, only that a waiting
 *      decision is better made with it than without.
 */
use Z77\Module\Member\Ui\MemberAccountListing;

$badges = ['confirmed' => 'badge--warning', 'active' => 'badge--success'];

// Fallbacks keep an older mount that passes none of them working.
$actionBase   = $actionBase ?? '/backend/service/member-accounts';
$listUrl      = $listUrl    ?? $actionBase . '/list';
$listTitle    = $listTitle  ?? 'Member-Konten';
$listEmpty    = $listEmpty  ?? 'Keine Registrierungen vorhanden.';
$memberships  = $memberships ?? [];
$rowNotes     = $rowNotes ?? [];
$standard     = isset($rows);
if (!$standard) {
    $rows       = $accounts;
    $definition = MemberAccountListing::titlesOnly($rowNotes !== []);
    $state      = $definition->read([]);
    $paging     = new \Z77\Shared\Paging\Paging(1, max(1, count($rows)), count($rows));
}
// The cells' drop priorities follow the definition: titles only, just the three extra columns drop.
$drops = static fn(string $priority): string => $standard ? 'data-priority="' . $priority . '"' : '';
?>
<div class="be-list"<?php if ($standard): ?> data-fetch-region="<?= e($definition->region()) ?>"<?php endif; ?>>
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title"><?= e($listTitle) ?></h2>
            <span class="be-list__section-badge" title="Konten"><?= $paging->total ?></span>
        </div>

        <?php if ($standard): ?>
        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <?php endif; ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop<?= $standard ? '' : ' be-list__table--drop-wide' ?>" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'sortable' => $standard], 'Z77\\Shared') ?>
                <?php foreach ($rows as $account): ?>
                <?php
                $id      = (string) $account->getId();
                $note    = (string) ($rowNotes[$id] ?? '');
                $text    = static fn(string $field): string => MemberAccountListing::text($account, $field, $memberships[$id] ?? [], $note);
                $cell    = static fn(string $key): string => e($definition->inputId($key));
                $actions = MemberAccountListing::actions($account);
                ?>
                <div class="be-list__item" data-account-id="<?= e($id) ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><?php if ($standard && count($actions) > 1): ?><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen: «<?= e($account->getEmail()) ?>»" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($listUrl) ?>?menu=<?= e(rawurlencode($id)) ?>">⋮</button><?php else: ?><?php foreach ($actions as $action): ?><button type="button" class="be-icon-btn" title="<?= e($action['title']) ?>" aria-label="<?= e($action['label'] . ' ' . $account->getEmail()) ?>" data-fetch-get="<?= e($actionBase) ?>/<?= e($action['path']) ?>?id=<?= e(rawurlencode($id)) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#<?= e($action['icon']) ?>"/></svg></button><?php endforeach; ?><?php endif; ?></span>
                        <label class="be-list__cell" for="<?= $cell('f_email') ?>" data-field="email" title="<?= e($text('email')) ?>"><?= e($text('email')) ?></label>
                        <?php if ($definition->shows('f_name')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_name') ?>" <?= $drops('2') ?> data-field="name" title="<?= e($text('name')) ?>"><?= e($text('name')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_company')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_company') ?>" <?= $drops('3') ?> data-field="company" title="<?= e($text('company')) ?>"><?= e($text('company')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_created')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_created') ?>" data-priority="3" data-field="created"><?= e($text('created')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_confirmed')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_confirmed') ?>" data-priority="3" data-field="confirmed"><?= e($text('confirmed')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_tenant')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_tenant') ?>" data-priority="3" data-field="tenant" title="<?= e($text('tenant')) ?>"><?= e($text('tenant')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_activation')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_activation') ?>" data-field="activation" title="<?= e($text('activation')) ?>"><?= e($text('activation')) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_state')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_state') ?>" data-field="state" title="<?= e($text('state')) ?>"><span class="badge <?= $badges[$account->getState()] ?? 'badge--muted' ?>"><?= e($text('state')) ?></span></label>
                        <?php endif; ?>
                        <?php if ($rowNotes !== [] && $definition->shows('f_note')): ?>
                        <label class="be-list__cell" for="<?= $cell('f_note') ?>" <?= $drops('3') ?> data-field="note" title="<?= e($note) ?>"><?php if ($note !== ''): ?><span class="badge badge--info"><?= e($note) ?></span><?php endif; ?></label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= e($state->isActive() ? 'Kein Konto gefunden.' : $listEmpty) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $listUrl . '?' . $state->query(['page' => $p]),
            'unit'        => 'Konten',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
