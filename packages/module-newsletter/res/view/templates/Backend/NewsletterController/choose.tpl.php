<?php
/**
 * «Aus Vorlage …» / «Aus Newsletter …» of the action cell — the shared selection window
 * (`Z77\Shared` `partials/listPicker`, listing.md «The picker») over the list: mask
 * `newsletter-choose`, a click outside closes it (nothing is edited here). A click into the list opens
 * the search of that column; only the icon «Übernehmen» takes the entry. It is a LINK (`href` per row,
 * no `field`): it loads the NEW newsletter into THIS window (`add?from=copy&copy=<id>&fresh=1`, the
 * window keeps its origin) — content, source and parameters copied, the title new, UNSAVED: its first
 * «Speichern» writes it (owner 2026-12-08, «Weg 1»). Without the script a plain link (the page).
 *
 * @var \Z77\Shared\Listing\ListPicker $picker  rows: Newsletter
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var array<string, string> $sourceLabels
 * @var bool $window
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Ui\SendStatus;

$template = $picker->state->extra('kind') === 'template';
$title    = $template ? 'Neuer Newsletter aus Vorlage' : 'Neuer Newsletter aus Newsletter';
$unit     = $template ? 'Vorlagen' : 'Newsletter';
?>
<?= $this->partial('partials/listPicker', [
    'picker'     => $picker,
    'definition' => $definition,
    'action'     => $actionBase . '/choose',
    'keep'       => [],
    'window'     => !empty($window) ? ['mask' => 'newsletter-choose', 'title' => $title, 'width' => '60rem', 'dismiss' => true] : null,
    'title'      => $unit,
    'unit'       => $unit,
    'empty'      => match (true) {
        $picker->isSearched() => $template ? 'Keine Vorlage gefunden.' : 'Kein Newsletter gefunden.',
        $template             => 'Noch keine Vorlage — im ⋮ eines Newsletters «Als Vorlage speichern».',
        default               => 'Noch kein Newsletter.',
    },
    'back'       => $actionBase . '/list',
    'row'        => static fn(Newsletter $newsletter): array => [
        'href'  => $actionBase . '/add?from=copy&copy=' . (int) $newsletter->getId() . '&fresh=1',
        'label' => $newsletter->getTitle(),
        'cells' => [
            [e($newsletter->getTitle()), 'be-list__cell--wrap'],
            [e($newsletter->getSubject())],
            [e($sourceLabels[$newsletter->getSourceKey()] ?? $newsletter->getSourceKey())],
            ...($template ? [] : [[e(SendStatus::STATE_WORDS[$newsletter->getState()])]]),
            ['<span title="' . e($newsletter->getUpdatedBy() . ' · ' . $newsletter->getUpdatedAt()->format('d.m.Y H:i')) . '">' . $newsletter->getUpdatedAt()->format('d.m.Y') . '</span>', 'be-list__cell--muted'],
        ],
    ],
], 'Z77\\Shared') ?>
