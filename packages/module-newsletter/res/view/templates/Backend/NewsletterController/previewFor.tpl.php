<?php
/**
 * «Empfänger wählen» for «Mail anzeigen für» — the shared selection window (`Z77\Shared`
 * `partials/listPicker`, listing.md «The picker») over the newsletter window: mask `newsletter-preview`,
 * a click outside closes it (nothing is edited here). Listed is everybody who gets the mail
 * ({@see \Z77\Module\Newsletter\Ui\NewsletterListing::previewDefinition()}). The value posted is the
 * person's key, never a place in the list. Without the script a page with «Zurück».
 *
 * @var \Z77\Shared\Listing\ListPicker $picker  rows: array{index: int, candidate: RecipientCandidate}
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var array<string, string> $keep  the newsletter (`id`, or a new window's `new` and build) and `_origin`
 * @var string $back
 * @var bool   $window
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Mail\LiveList;
?>
<?= $this->partial('partials/listPicker', [
    'picker'     => $picker,
    'definition' => $definition,
    'action'     => $actionBase . '/preview-for',
    'keep'       => $keep,
    'window'     => !empty($window) ? ['mask' => 'newsletter-preview', 'title' => 'Empfänger wählen', 'width' => '44rem', 'dismiss' => true] : null,
    'title'      => 'Empfänger',
    'unit'       => 'Empfänger',
    'empty'      => $picker->isSearched() ? 'Kein Empfänger gefunden.' : 'Niemand bekommt diese Mail — die Liste steht auf dem Reiter «Empfänger».',
    'back'       => $back,
    'field'      => 'pv',
    'row'        => static fn(array $row): array => [
        'value' => LiveList::keyOf($row['candidate']),
        'label' => $row['candidate']->name !== '' ? $row['candidate']->name : $row['candidate']->email,
        'cells' => [
            [e($row['candidate']->name)],
            [e($row['candidate']->email), 'be-list__cell--wrap'],
        ],
    ],
], 'Z77\\Shared') ?>
