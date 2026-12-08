<?php
/**
 * Add / edit a typed address of a contact — a WINDOW above the contact dialog (ui-patterns K3,
 * ADR-047 / WIN-002), opened by «+ Adresse» or a card's «Bearbeiten» (`_addressCards`). A window,
 * not the shared popup: another `data-fetch-get` would replace the contact dialog and lose its
 * typed fields. The root declares the mask `contact-address` and, on «edit», the record; the
 * window's title bar carries the title, so there is no `.be-modal__header`.
 *
 * The action row (ADR-049) first: «Speichern» · on «edit» «Entfernen …» (the question loads into
 * the SAME window, `data-window-link`); the window's × closes (ADR-049 addendum 2026-12-08). The fields are the shared `_addressFields`
 * in three groups (`grouped`: Empfänger · Anschrift · Erreichbar unter — View 5); the address has
 * no «Firma» field, an organisation's name stands in «Name». On «add» the select offers active
 * types only; on «edit» the link's own type stays selectable even when it was deactivated since
 * (history). The form posts like every contact form (`data-fetch-post`, from inside the window
 * with the window as its context): a refusal re-renders THIS window with the errors, a save
 * answers with the cards, the list row and `close-window`. No hint text (U4) — the window's help
 * is `editAddress.help`.
 *
 * @var \Z77\Module\Contact\Entities\Contact $contact
 * @var \Z77\Module\Contact\Entities\ContactAddress|null $link  null on add before POST
 * @var \Z77\Module\Contact\Entities\Address $address
 * @var string $typeCode
 * @var string $linkTitle
 * @var list<\Z77\Module\Contact\Entities\AddressType> $types
 * @var string $entityCsrf
 * @var \Z77\Module\Contact\Validators\ContactAddressValidator|null $linkValidator
 * @var \Z77\Module\Contact\Validators\AddressValidator|null $addressValidator
 * @var string $actionBase
 */
$actionBase = $actionBase ?? '/backend/contact/contact';
$tplNs      = 'Z77\\Module\\Contact';
$isNew      = $link === null || $link->getId() === null;
$hasErrors  = ($linkValidator !== null && $linkValidator->hasErrors()) || ($addressValidator !== null && $addressValidator->hasErrors());
$target     = $isNew
    ? $actionBase . '/add-address?id=' . (int) $contact->getId()
    : $actionBase . '/edit-address?id=' . (int) $link->getId();
$title      = ($isNew ? 'Adresse hinzufügen' : 'Adresse bearbeiten') . ' · ' . $contact->displayName();
$winAttr    = ' data-window="contact-address"' . ($isNew ? '' : ' data-window-entity="contactAddress:' . (int) $link->getId() . '"')
    . ' data-window-title="' . e($title) . '" data-window-width="44rem"';
$remove     = $isNew ? '' : '<a class="be-btn be-btn--danger" href="' . e($actionBase . '/confirm-remove-address?id=' . (int) $link->getId()) . '" data-window-link>Entfernen …</a>';
?>
<div class="be-list"<?= $winAttr ?>>
    <form data-fetch-post="<?= e($target) ?>" class="be-list__section" autocomplete="off">
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?= $this->partial('partials/modalActions', ['submit' => 'Speichern', 'extra' => $remove], 'Z77\\Shared') ?>
        <?php if ($hasErrors): ?>
        <div class="be-modal__alert be-modal__alert--error">Bitte überprüfe die markierten Eingaben.</div>
        <?php endif; ?>
        <?= raw($this->partial('Backend/ContactController/_addressFields', [
            'address'          => $address,
            'typeCode'         => $typeCode,
            'linkTitle'        => $linkTitle,
            'types'            => $types,
            'linkValidator'    => $linkValidator,
            'addressValidator' => $addressValidator,
            'required'         => true,
            'grouped'          => true,
        ], $tplNs)) ?>
    </form>
</div>
