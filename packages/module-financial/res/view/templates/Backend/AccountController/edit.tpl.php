<?php
/**
 * The account WINDOW (ADR-047; board «Kontenplan» 4–4e, owner 2026-12-09) — add / edit an account
 * or a group: centred like every window, its title in the title bar («Konto anlegen», «Konto 1100 —
 * Forderungen …», «Gruppe 110 — …»), «Hilfe» there too (the list's help, its field sections). One
 * form, one save: the action row is «Speichern» only — the × closes (ADR-049 addendum 2026-12-08),
 * and a dirty form (`data-dirty="clean"`, core.js «dirty forms») asks before × / Esc only after a
 * real change. A plain form, no JavaScript of its own (Rule 7): `csrf_token` (`#[Csrf]`), an edit
 * also carries the entity token; the action carries the page's list query back, so the row answer
 * counts like the page. Without the script it is a page.
 *
 * The number is fixed once the account exists — settings and postings name accounts by number; the
 * field is read-only on edit and the controller never passes it on. There is no delete: an account
 * is deactivated (the switch «Aktiv», here and on the row).
 *
 * FIN-TYPE-001: a locked type (a line in a closed period) and «Bebuchbar» of an account with lines
 * are shown DISABLED with the reason — a disabled select is not submitted, so the stored value
 * stays. The server refuses the change regardless; this only spares the round trip.
 *
 * «Aktiv» (owner 2026-12-09): an account a module needs ($lockedBy) shows the switch ON and
 * DISABLED with one line — the reason only («Wird von «Debitoren» gebraucht — kann nicht
 * ausgeschaltet werden.»); it posts nothing (no hidden `0`), so nothing changes. Otherwise the switch
 * posts its hidden `0` and, when on, `1`.
 *
 * «Auf Belegen wählbar» (owner 2026-10-12) is shown for a revenue account and on «Konto anlegen»
 * (the type is chosen in the same form); on any other type it is not rendered, so nothing is
 * posted and the stored value stays — it is ignored there (`Account::$selectableOnDocuments`).
 * «Nur durch Module bebuchbar» (owner 2026-10-13) is shown for a postable account and on «Konto
 * anlegen»; not rendered for a group. On a VAT account of the mandator while the lock applies (owner
 * S4-17, 2026-11-25) a FIXED LINE stands instead of that switch: the account is read from the
 * mandator, not flagged — the input is not rendered, so the stored value stays.
 *
 * Labels only (backend-screen.md §5, D7): what a field means stands in its field section of the
 * list help (`data-help-field` = the field's `name`); on screen stay the refusals, the reasons of a
 * locked control and the fixed line of a VAT account.
 *
 * @var \Z77\Module\Financial\Entities\Account $entry
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var \Z77\Persistence\Validation\EntityValidator $validator
 * @var array<string,string> $typeLabels
 * @var list<array<string, mixed>> $groups  the groups a parent may be chosen from, as tree-picker nodes (`AccountTree::groupNodes()`)
 * @var array{type: bool, postable: bool} $locks  what the journal locks (`AccountService::postingLocks()`)
 * @var string|null $storedType  the STORED type — a locked (disabled) select shows it, not a refused draft's
 * @var string $actionBase
 * @var \DateTimeImmutable|null $vatFrom  «Abrechnung ab» when the STORED account is a VAT account of the mandator under the lock — today, or from a «Abrechnung ab» still ahead (owner 2026-11-25) — else null
 * @var string|null $lockedBy  the module that needs the (active) stored account, else null
 * @var string $listQuery  the page's list query, carried back with the action
 * @var bool   $window
 * @var string $origin
 * @var string $dirtyBase  the posted `_dirty_base` echoed back, '' on a GET
 */
use Z77\Module\Financial\Entities\AccountType;
use Z77\Module\Financial\Validators\AccountValidator;

$vatFrom    = $vatFrom ?? null;
$lockedBy   = $lockedBy ?? null;
$isNew      = $entry->getId() === null;
$isGroup    = !$isNew && !$entry->isPostable();
$actionBase = $actionBase ?? '/backend/finance/account';
$window     = !empty($window);
$query      = ($listQuery ?? '') !== '' ? ($isNew ? '?' : '&') . $listQuery : '';
$action     = $actionBase . ($isNew ? '/add' : '/edit?id=' . (int) $entry->getId()) . $query;
$parentId   = $entry->getParent()?->getId();
$locks      = $locks ?? ['type' => false, 'postable' => false];
$shownType  = $locks['type'] ? ($storedType ?? $entry->getType()) : $entry->getType();
$title      = $isNew ? 'Konto anlegen' : ($isGroup ? 'Gruppe ' : 'Konto ') . $entry->getNumber() . ' — ' . $entry->getName();
$fields     = ['number', 'name', 'type', 'postable', 'parent', 'active', 'selectable_on_documents', 'module_posting_only'];
$invalidIds = array_values(array_map(static fn(string $f) => 'account-' . $f, array_filter($fields, static fn(string $f) => $validator->hasFieldError($f))));
$fieldError = static fn(string $name): string => $validator->hasFieldError($name)
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
    : '';
$invalid    = static fn(string $name): string => $validator->hasFieldError($name) ? 'true' : 'false';
$winAttr    = $window
    ? ' data-window="account-edit"' . ($isNew ? '' : ' data-window-entity="account:' . (int) $entry->getId() . '"')
        . ' data-window-title="' . e($title) . '" data-window-width="46rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-list__section" id="account-form" autocomplete="off" novalidate data-dirty="clean">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if (!$isNew): ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', [
            'submit'      => 'Speichern',
            'submitAttrs' => ['data-dirty-submit' => ''],
            'cancelHref'  => $window ? '' : $actionBase . '/list',
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <?php if ($validator->hasErrors()): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php foreach ($validator->getErrors() as $error): ?>
            <div><?= e($error) ?></div>
            <?php endforeach; ?>
            Bitte überprüfe die markierten Eingaben.
        </div>
        <?php endif; ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="account-number"><?= $isGroup ? 'Nummer' : 'Kontonummer' ?></label>
                <input type="text" id="account-number" name="number" value="<?= e($entry->getNumber()) ?>" maxlength="10" inputmode="numeric" autocomplete="off"
                       placeholder="z.B. 1020"<?= $isNew ? ' required' : ' readonly' ?>
                       aria-invalid="<?= $invalid('number') ?>">
                <?= raw($fieldError('number')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="account-type">Kontoart</label>
                <select id="account-type" name="type" required<?= $locks['type'] ? ' disabled' : '' ?> aria-invalid="<?= $invalid('type') ?>">
                    <?php foreach ($typeLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $shownType === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($locks['type'] && !$validator->hasFieldError('type')): ?>
                <small><?= e(AccountValidator::TYPE_LOCKED) ?></small>
                <?php endif; ?>
                <?= raw($fieldError('type')) ?>
            </div>
        </div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="account-name">Bezeichnung</label>
                <input type="text" id="account-name" name="name" value="<?= e($entry->getName()) ?>" maxlength="120" required autocomplete="off"
                       placeholder="z.B. Bankguthaben"
                       aria-invalid="<?= $invalid('name') ?>">
                <?= raw($fieldError('name')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="account-postable">Bebuchbar</label>
                <select id="account-postable" name="postable"<?= $locks['postable'] ? ' disabled' : '' ?> aria-invalid="<?= $invalid('postable') ?>">
                    <option value="1"<?= $entry->isPostable() ? ' selected' : '' ?>>Ja — Konto</option>
                    <?php if (!$locks['postable']): ?>
                    <option value="0"<?= $entry->isPostable() ? '' : ' selected' ?>>Nein — Gruppe</option>
                    <?php endif; ?>
                </select>
                <?php if ($locks['postable'] && !$validator->hasFieldError('postable')): ?>
                <small><?= e(AccountValidator::POSTABLE_LOCKED) ?></small>
                <?php endif; ?>
                <?= raw($fieldError('postable')) ?>
            </div>
        </div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="account-parent">Gruppe</label>
                <?php // The shared tree picker as a FORM FIELD (2026-12-20): a search over the groups by number and
                      // name; without the script a plain select. Posts `parent_id`, as before. ?>
                <?= $this->partial('partials/treePicker', [
                    'id'         => 'account-parent-picker',
                    'name'       => 'parent_id',
                    'selectId'   => 'account-parent',
                    'label'      => 'Gruppe',
                    'allLabel'   => '– keine (oberste Ebene) –',
                    'emptyValue' => '0',
                    'invalid'    => $validator->hasFieldError('parent'),
                    'nodes'      => $groups,
                    'value'      => $parentId,
                    'labels'     => [
                        'search' => 'Nummer oder Bezeichnung suchen …',
                        'top'    => 'Alle Gruppen',
                        'allIn'  => 'Unter «%s»',
                        'none'   => 'Keine Gruppe gefunden.',
                        'level'  => '%d Gruppen',
                        'clear'  => 'Auf die oberste Ebene',
                    ],
                ], 'Z77\\Shared') ?>
                <?= raw($fieldError('parent')) ?>
            </div>
        </div>
        <?php if (!$isNew): ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <?php if ($lockedBy !== null): ?>
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" id="account-active" checked disabled data-help-key="active">
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Aktiv</span>
                </label>
                <small data-active-lock>Wird von «<?= e($lockedBy) ?>» gebraucht — kann nicht ausgeschaltet werden.</small>
                <?php else: ?>
                <input type="hidden" name="active" value="0">
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" id="account-active" name="active" value="1"<?= $entry->isActive() ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Aktiv</span>
                </label>
                <?php endif; ?>
                <?= raw($fieldError('active')) ?>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($isNew || $shownType === AccountType::Revenue->value): ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <input type="hidden" name="selectable_on_documents" value="0">
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" id="account-selectable_on_documents" name="selectable_on_documents" value="1"<?= $entry->isSelectableOnDocuments() ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Auf Belegen wählbar</span>
                </label>
                <?= raw($fieldError('selectable_on_documents')) ?>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$isNew && $vatFrom !== null): ?>
        <div class="be-modal__alert be-modal__alert--info" data-vat-account>
            <span class="badge badge--info">Nur MWST</span>
            MWST-Konto des Mandanten — ab <?= e($vatFrom->format('d.m.Y')) ?> («Abrechnung ab») nur Steuerzeilen, die z77 aus den MWST-Codes rechnet.
            Festgelegt im <a href="<?= e(\Z77\Module\Financial\Ui\VatReturnLayout::MANDATOR_URL) ?>">Mandanten, Reiter «Konten»</a>.
        </div>
        <?php elseif ($isNew || $entry->isPostable()): ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <input type="hidden" name="module_posting_only" value="0">
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" id="account-module_posting_only" name="module_posting_only" value="1"<?= $entry->isModulePostingOnly() ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Nur durch Module bebuchbar</span>
                </label>
                <?= raw($fieldError('module_posting_only')) ?>
            </div>
        </div>
        <?php endif; ?>
    </form>
</div>
