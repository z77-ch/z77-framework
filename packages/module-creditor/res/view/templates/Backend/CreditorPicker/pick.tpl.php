<?php
/**
 * «Kreditor wählen» (`Ui\CreditorPickerTrait::creditorPickAction()`, owner 2026-12-20) — the shared
 * selection window (`Z77\Shared` `partials/listPicker`, listing.md «The picker») over the invoice
 * window or «Kreditor übernehmen …»: mask `creditor-pick`, 72rem like «Kunde wählen». A click into the
 * list opens the search of that column; only the icon «Übernehmen» takes. A contact that is no creditor
 * yet is marked «neu»: for the invoice the window asks first (`open`), for «Kreditor übernehmen …» it
 * does not — adopting already says that the contact becomes a creditor. Without the script a page
 * with «Zurück».
 *
 * @var \Z77\Shared\Listing\ListPicker $picker  rows: array{contact: Contact, profile: ?CreditorProfile}
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var array<int, string> $cities  contact id → «PLZ Ort»
 * @var array<int, list<\Z77\Module\Creditor\Entities\CreditorIban>> $ibans  profile id → its IBANs
 * @var array<string, string> $keep  `_origin`, `for`, `current`, `back`
 * @var string $pickUrl
 * @var string $back
 * @var bool   $window
 */
use Z77\Shared\Payment\Iban;
?>
<?= $this->partial('partials/listPicker', [
    'picker'     => $picker,
    'definition' => $definition,
    'action'     => $pickUrl,
    'keep'       => $keep,
    'window'     => !empty($window) ? ['mask' => 'creditor-pick', 'title' => 'Kreditor wählen', 'width' => '72rem'] : null,
    'title'      => 'Kreditoren',
    'note'       => 'Kreditoren und Kontakte, die noch keine sind',
    'unit'       => 'Kreditoren',
    'empty'      => ($picker->isSearched() ? 'Kein Kreditor gefunden' : 'Noch kein Kontakt erfasst')
        . (($keep['for'] ?? '') === 'adopt' ? ' — im Fenster «Kreditor übernehmen» einen neuen Kontakt anlegen.' : ' — einen neuen Kontakt erfasst du unter «Kontakte».'),
    'back'       => $back,
    'field'      => 'contact',
    'row'        => static function (array $row) use ($cities, $ibans): array {
        $contact = $row['contact'];
        $profile = $row['profile'];
        $own     = $profile !== null ? ($ibans[(int) $profile->getId()] ?? []) : [];

        return [
            'value' => (string) $contact->getId(),
            'label' => $contact->displayName(),
            'cells' => [
                [e($contact->displayName()), 'be-list__cell--wrap be-list__cell--name'],
                [e($cities[(int) $contact->getId()] ?? '')],
                [$profile !== null ? e((string) $profile->getUid()) : '<span class="badge badge--muted" title="Noch kein Kreditor">neu</span>', 'be-list__cell--mono'],
                [$own === [] ? '' : e(Iban::format($own[0]->getIban())) . (count($own) > 1 ? ' <small class="be-list__cell--muted">+ ' . (count($own) - 1) . '</small>' : ''), 'be-list__cell--mono'],
            ],
        ];
    },
], 'Z77\\Shared') ?>
