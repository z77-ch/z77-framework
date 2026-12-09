<?php
/**
 * «Löschen …» of the contact dialog (owner 2026-12-09) — the question REPLACES the dialog in the
 * shared popup, a MODAL question without a field, so its action row stands at the END (ADR-049,
 * the one exception): «Löschen» (danger) · «Abbrechen» (closes the popup). Its warning stays on the
 * screen (D7 (3) — irreversible): what goes with the contact. When documents reference the contact
 * it is the refusal only — the reasons the modules name («Hat Rechnungen», «Hat Aufträge»), no
 * form, no action row; the × closes (the contact group's shape, ADR-049 addendum 2026-12-08). The
 * trait's `deleteAction()` refuses the same. The explanation — when deleting is possible, what
 * goes, what stays — is the help (`list.help`, section «Löschen»).
 *
 * @var \Z77\Module\Contact\Entities\Contact $entry
 * @var string $refusal     the German refusal (`ContactInUseException::refusal()`), '' = deletable
 * @var string $entityCsrf
 * @var string $actionBase
 */
$actionBase = $actionBase ?? '/backend/contact/contact';
$name       = $entry->displayName();
?>
<?php if ($refusal !== ''): ?>
<div class="be-modal__header">
    <h2 class="be-modal__title">Kontakt «<?= e($name) ?>» löschen</h2>
</div>
<div class="be-modal__body">
    <p><?= e($refusal) ?></p>
</div>
<?php return; endif; ?>
<form data-fetch-post="<?= e($actionBase) ?>/delete">
    <input type="hidden" name="id"          value="<?= (int) $entry->getId() ?>">
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <div class="be-modal__header">
        <h2 class="be-modal__title">Kontakt «<?= e($name) ?>» löschen</h2>
    </div>
    <div class="be-modal__body">
        <p>Kontakt «<?= e($name) ?>» endgültig löschen?</p>
        <p>Seine Adressen, Gruppenzugehörigkeiten und Rollen werden mitgelöscht.</p>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Löschen', 'kind' => 'danger', 'end' => true], 'Z77\\Shared') ?>
</form>
