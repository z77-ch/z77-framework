<?php
/**
 * «Entfernen …» of the address window — the question, loaded into the SAME window
 * (`data-window-link`, ui-patterns K3), a question with its answers (ADR-049: the action row
 * stands at the bottom for a confirm without input). Its warning stays on the screen (D7 (3)):
 * the address row goes with the link when nothing else points at it; documents that used the
 * address keep their own copy, so nothing issued changes. «Abbrechen» loads the address editor
 * into the window again; «Entfernen» answers with the cards, the list row and `close-window`.
 *
 * @var \Z77\Module\Contact\Entities\ContactAddress $entry
 * @var string $entityCsrf
 * @var \Z77\Module\Contact\Services\AddressTypes $addressTypes
 * @var string $actionBase
 */
$actionBase  = $actionBase ?? '/backend/contact/contact';
$addressLine = $this->partial('Backend/ContactController/_address', ['link' => $entry, 'addressTypes' => $addressTypes], 'Z77\\Module\\Contact');
$winAttr     = ' data-window="contact-address" data-window-entity="contactAddress:' . (int) $entry->getId() . '"'
    . ' data-window-title="' . e('Adresse entfernen · ' . $entry->getContact()->displayName()) . '" data-window-width="44rem"';
?>
<div class="be-list"<?= $winAttr ?>>
    <form data-fetch-post="<?= e($actionBase) ?>/remove-address" class="be-list__section">
        <input type="hidden" name="id"          value="<?= (int) $entry->getId() ?>">
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <p>Die Adresse <?= raw($addressLine) ?> von «<?= e($entry->getContact()->displayName()) ?>» wirklich entfernen?
           Bereits erstellte Belege behalten ihre Kopie.</p>
        <?= $this->partial('partials/modalActions', [
            'submit' => 'Entfernen',
            'kind' => 'danger',
            'cancel' => 'Abbrechen',
            'cancelHref' => $actionBase . '/edit-address?id=' . (int) $entry->getId(),
            'end' => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
