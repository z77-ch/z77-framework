<?php
/**
 * «Kunde wählen» (`Ui\CustomerPickerTrait::customerPickAction()`, owner 2026-10-15) — the shared
 * selection window (`Z77\Shared` `partials/listPicker`, listing.md «The picker») over the editor:
 * mask `customer-pick`, 72rem (the window caps it to the viewport, full width on a phone); without
 * the script the same markup is a page with «Zurück». A click into the list opens the search of that
 * column, the NAME included; only the icon «Übernehmen» takes the customer (owner 2026-12-19 — until
 * then a click on the name did as well). The answer replaces the editor's customer field and closes
 * this window — or, for a contact without a debtor profile, shows «Debitor anlegen» first.
 * «+ Neuer Kontakt» loads the host's new-contact form into THIS window; its save fills the editor.
 *
 * @var \Z77\Shared\Listing\ListPicker $picker  rows: array{contact: Contact, profile: ?DebtorProfile}
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var array<int, string> $cities  contact id → «PLZ Ort»
 * @var array<string, string> $keep  `_origin`, `back`
 * @var string $pickUrl
 * @var string $newContactUrl
 * @var string $back
 * @var bool   $window
 */
$window = !empty($window);
?>
<?= $this->partial('partials/listPicker', [
    'picker'     => $picker,
    'definition' => $definition,
    'action'     => $pickUrl,
    'keep'       => $keep,
    'window'     => $window ? ['mask' => 'customer-pick', 'title' => 'Kunde wählen', 'width' => '72rem'] : null,
    'title'      => 'Kunden',
    'note'       => 'Debitoren und Kontakte ohne Debitor',
    'unit'       => 'Kunden',
    'empty'      => $picker->isSearched() ? 'Kein Kunde gefunden — mit «+ Neuer Kontakt» erfassen.' : 'Noch kein Kontakt — mit «+ Neuer Kontakt» erfassen.',
    'new'        => ['label' => '+ Neuer Kontakt', 'href' => $newContactUrl . ($window ? '' : '?' . http_build_query(['back' => $back]))],
    'back'       => $back,
    'field'      => 'contact',
    'row'        => static function (array $row) use ($cities): array {
        $contact = $row['contact'];
        $profile = $row['profile'];

        return [
            'value' => (string) $contact->getId(),
            'label' => $contact->displayName(),
            'cells' => [
                [e($contact->displayName()), 'be-list__cell--wrap be-list__cell--name'],
                [e($cities[(int) $contact->getId()] ?? '')],
                [$profile !== null ? (string) $profile->getCustomerNumber() : '<span class="badge badge--muted" title="Noch kein Debitor — «Übernehmen» legt ihn als Debitor an">neu</span>', 'be-list__cell--mono'],
                [e($contact->getEmail()), 'be-list__cell--wrap'],
            ],
        ];
    },
], 'Z77\\Shared') ?>
