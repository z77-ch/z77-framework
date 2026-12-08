<?php
/**
 * «Löschen …» of a contact-group row — a MODAL question without a field, so its action row stands
 * at the END (ADR-049, the one exception). Owner Q1 (2026-12-07): a group WITH members is deleted
 * after this question, which names the number — «12 Kontakte verlieren diese Gruppe. Die Kontakte
 * bleiben bestehen.» (the sentence only when there are members). A group with SUB-GROUPS is never
 * deleted: the refusal and «Schliessen» only (`deleteAction()` refuses it too). The group is named
 * by its PATH (plan D8).
 *
 * @var \Z77\Module\Contact\Entities\ContactGroup $group
 * @var string $path
 * @var int    $children  groups below it (all levels)
 * @var int    $members   DISTINCT contacts that lose the group
 * @var string $entityCsrf
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Contact\Ui\ContactGroupLayout::BASE;
?>
<?php if ($children > 0): ?>
<div class="be-modal__header">
    <h2 class="be-modal__title">Kontaktgruppe «<?= e($path) ?>» löschen</h2>
</div>
<div class="be-modal__body">
    <p>Die Gruppe hat Untergruppen und kann nicht gelöscht werden — zuerst die Untergruppen verschieben oder löschen.</p>
</div>
<?= $this->partial('partials/modalActions', ['submit' => '', 'cancel' => 'Schliessen', 'end' => true], 'Z77\\Shared') ?>
<?php return; endif; ?>
<form data-fetch-post="<?= e($actionBase) ?>/delete">
    <input type="hidden" name="id"          value="<?= (int) $group->getId() ?>">
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <div class="be-modal__header">
        <h2 class="be-modal__title">Kontaktgruppe «<?= e($path) ?>» löschen</h2>
    </div>
    <div class="be-modal__body">
        <p>Gruppe «<?= e($path) ?>» löschen?</p>
        <?php if ($members > 0): ?>
        <p><?= $members === 1 ? '1 Kontakt verliert' : $members . ' Kontakte verlieren' ?> diese Gruppe. Die Kontakte bleiben bestehen.</p>
        <?php endif; ?>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Löschen', 'kind' => 'danger', 'end' => true], 'Z77\\Shared') ?>
</form>
