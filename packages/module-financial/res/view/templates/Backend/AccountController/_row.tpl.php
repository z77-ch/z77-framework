<?php
/**
 * One row of the chart (`.be-list__row` of the tree table) — the single place that renders it: the
 * list renders every node through it, and a save or the switch answers with it
 * (`FetchResponse::replaceRow()`, ADR-047 addendum 2026-10-10), so list and answer cannot drift.
 * The ROW carries `data-entity="account:<id>"` (not its item: a group's item holds its children,
 * which a row answer must not replace), the address `FetchResponse::rowTarget()` builds.
 *
 * The leading cells (backend-screen.md §4 table rule 5, board «Kontenplan», owner 2026-12-09):
 *
 *   - «Aktiv»: the switch, at once (`data-fetch-toggle`) — on every account and group row; an
 *     account a module needs ($lockedBy, `AccountService::activeLocks()`) is ON and DISABLED, its
 *     title the reason. The class head carries none (the class is switched in its window);
 *   - the pencil — the row's ONE action: it opens the account WINDOW (`data-window-open`, ADR-047);
 *   - the chevron of a BLOCK (a group holding accounts): a `<label for>` of the group's disclosure
 *     input, which sits in the item beside this row (LIST-TREE-001 — CSS only). A group's number and
 *     name are labels of the same input: a click on the head opens and closes it;
 *   - an ACCOUNT's number and name are `<label for>` of their column's search (the standard list's
 *     popup, `partials/listFindPop`) — a click opens the search of that field.
 *
 * Behind the name, quiet and only for an exception: «Nur Modul», «Nur MWST», «Nicht auf Belegen»,
 * and the type where it differs from the group's (board K11 — 6950 «Ertrag» in group 69). No word
 * «inaktiv»: an inactive row is muted and its name struck through (LIST-INACTIVE-STRIKE-001, the
 * table states its filter). Weight, not indent, tells the levels (FIN-UI-007): class `--l0`, a
 * heading `--l1`, a block `--l2`, an account plain.
 *
 * «Nur MWST» (owner S4-17, 2026-11-25): a VAT account of the mandator while the lock applies — read
 * from the mandator, not from the account. It replaces «Nur Modul» on that row: while the lock
 * applies the ledger judges the account by the VAT lock, not by the module flag.
 *
 * @var \Z77\Module\Financial\Entities\Account $account
 * @var string $kind        `AccountTree::kind()`: class | heading | block | leaf
 * @var int $level          below its class (0 = the class)
 * @var int $count          the accounts shown below (a block, the class head)
 * @var bool $searching     a column search narrows the tree — the count says «Treffer»
 * @var bool $expandable    a block with something shown below it — it gets the chevron (default: $count > 0)
 * @var string|null $deviating  the account's type where it differs from its group's
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var string $listQuery   the page's list query — the row URLs carry it, so a row answer counts like the page
 * @var string|null $lockedBy  the module that needs the account («Debitoren»), else null
 * @var array<string,string> $typeLabels
 * @var string $actionBase  URL root of THIS mount
 * @var list<string> $vatAccounts  the mandator's VAT accounts under the lock today or from a «Abrechnung ab» still ahead (`AccountControllerTrait::accountVatLock()`, read ONCE for the list)
 * @var \DateTimeImmutable|null $vatFrom  «Abrechnung ab» — set whenever $vatAccounts is not empty
 */
use Z77\Module\Financial\Entities\AccountType;
use Z77\Module\Financial\Ui\AccountListing;
use Z77\Module\Financial\Ui\AccountTree;

$actionBase = $actionBase ?? '/backend/finance/account';
$id         = (int) $account->getId();
$kind       = $kind ?? AccountTree::LEAF;
$definition = $definition ?? AccountListing::definition();
$active     = $account->isActive();
$leaf       = $kind === AccountTree::LEAF;
$query      = ($listQuery ?? '') !== '' ? '&' . $listQuery : '';
$editUrl    = $actionBase . '/edit?id=' . $id . $query;
$vatFrom    = $vatFrom ?? null;
$isVat      = $vatFrom !== null && $leaf && in_array((string) $account->getNumber(), $vatAccounts ?? [], true);
$lockedBy   = $lockedBy ?? null;
$locked     = $lockedBy !== null && $active;
$what       = $leaf ? 'Konto' : 'Gruppe';
$label      = $what . ' ' . $account->getNumber() . ' — ' . $account->getName();
$disclose   = 'account-open-' . $id;
$weight     = match ($kind) {
    AccountTree::CLASS_HEAD => ' be-list__row--group be-list__row--l0',
    AccountTree::HEADING    => ' be-list__row--group be-list__row--l1',
    AccountTree::BLOCK      => ' be-list__row--group be-list__row--l2',
    default                 => '',
};
$count      = (int) ($count ?? 0);
$expandable = $kind === AccountTree::BLOCK && ($expandable ?? $count > 0);
$unit       = ($searching ?? false) ? 'Treffer' : ($count === 1 ? 'Konto' : 'Konten');
$countText  = match ($kind) {
    AccountTree::CLASS_HEAD => $count . ' ' . $unit,
    AccountTree::BLOCK      => $count > 0 ? '· ' . $count . ' ' . $unit : ($expandable ? '' : '· leer'),
    default                 => '',
};
// A cell of the row: an account's number and name open their column's search, a group's open and
// close the group (its disclosure input); the class head and a heading only show.
$cellFor = static function (string $key) use ($leaf, $expandable, $definition, $disclose): string {
    if ($leaf) {
        return ' for="' . e($definition->inputId($key)) . '"';
    }

    return $expandable ? ' for="' . e($disclose) . '"' : '';
};
$cellTag = $leaf || $expandable ? 'label' : 'span';
?>
                    <div class="be-list__row<?= $weight ?><?= $active ? '' : ' be-list__row--inactive' ?>" data-entity="account:<?= $id ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <?php if ($kind !== AccountTree::CLASS_HEAD): ?>
                            <label class="be-switch be-switch--sm" title="<?= e($locked ? 'Wird von «' . $lockedBy . '» gebraucht — kann nicht ausgeschaltet werden.' : ($active ? 'Aktiv' : 'Inaktiv')) ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $label) ?>"
                                       data-fetch-toggle="<?= e($actionBase . '/toggle-active?id=' . $id . $query) ?>"<?= $active ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                            <?php endif; ?>
                        </span>
                        <a class="be-list__cell be-list__state be-list__state--editable" href="<?= e($editUrl) ?>" data-window-open="<?= e($editUrl) ?>"
                           aria-label="<?= e($label . ' bearbeiten') ?>" title="Bearbeiten"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></a>
                        <?php if ($expandable): ?>
                        <label class="be-list__cell be-list__disclosure" for="<?= e($disclose) ?>" title="Auf- und zuklappen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-chevron-right"/></svg></label>
                        <?php else: ?>
                        <span class="be-list__cell"></span>
                        <?php endif; ?>
                        <<?= $cellTag ?> class="be-list__cell be-list__cell--mono"<?= $cellFor('f_number') ?> data-field="number"><?= e($account->getNumber()) ?></<?= $cellTag ?>>
                        <<?= $cellTag ?> class="be-list__cell be-list__cell--name"<?= $cellFor('f_name') ?> data-field="name"><?= e($account->getName()) ?><?php if ($countText !== ''): ?> <span class="be-list__cell--muted"><?= e($countText) ?></span><?php endif; ?><?php if ($leaf): ?><?php if ($deviating ?? null): ?> <span class="badge badge--muted" title="Kontoart abweichend von der Gruppe"><?= e($typeLabels[$deviating] ?? $deviating) ?></span><?php endif; ?><?php if (!$account->isSelectableOnDocuments() && $account->getType() === AccountType::Revenue->value): ?> <span class="badge badge--muted" title="Ertragskonto, das nicht als Konto einer Beleg-Position angeboten wird">Nicht auf Belegen</span><?php endif; ?><?php if ($isVat): ?> <span class="badge badge--info" title="MWST-Konto des Mandanten: ab <?= e($vatFrom->format('d.m.Y')) ?> nur Steuerzeilen aus MWST-Codes">Nur MWST</span><?php elseif ($account->isModulePostingOnly()): ?> <span class="badge badge--muted" title="Sammelkonto: nur ein Modul bucht darauf, manuelle Buchungen werden abgelehnt">Nur Modul</span><?php endif; ?><?php endif; ?></<?= $cellTag ?>>
                    </div>
