<?php
/**
 * «Artikel wählen» (`Ui\ArticlePickerTrait::articlePickAction()`, owner 2026-10-19) — the shared
 * selection window (`Z77\Shared` `partials/listPicker`, listing.md «The picker») over the editor: mask
 * `article-pick`, 52rem; a chooser without edits, so a click outside closes it too
 * (`data-window-dismiss`, owner 2026-10-20). Without the script the same markup is a page (opened in
 * a new tab — the editor behind keeps what was typed).
 *
 * Toolbar: the product-group filter (the module's shared `partials/productGroupPicker`) and the QUICK
 * SEARCH over number, name and description — the one exception of the picker rule, for the keyboard:
 * typing searches, ↑ / ↓ move the active row, Enter takes it. Nr. and Bezeichnung search and sort as in
 * every list; Einheit is plain. The last column is the SOURCE's (a price at the order's date and mode,
 * or the stock) — computed for the rows shown, not stored, so it neither sorts nor searches.
 * Only the icon «Übernehmen» takes an article (owner 2026-12-19; until then the whole row did).
 *
 * @var \Z77\Shared\Listing\ListPicker $picker  rows: Variant
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var int|null $group
 * @var array<int, string> $prices  variant id → the source's value
 * @var string $pickUrl
 * @var array<string, string> $keep  `_origin`, `target`, the source's context
 * @var bool   $window
 */
use Z77\Module\Article\Entities\Variant;
?>
<?= $this->partial('partials/listPicker', [
    'picker'     => $picker,
    'definition' => $definition,
    'action'     => $pickUrl,
    'keep'       => $keep,
    'window'     => !empty($window) ? ['mask' => 'article-pick', 'title' => 'Artikel wählen', 'width' => '52rem', 'dismiss' => true] : null,
    'title'      => 'Artikel',
    'unit'       => 'Artikel',
    'empty'      => $picker->isSearched() || $group !== null ? 'Kein Artikel gefunden.' : 'Noch kein aktiver Artikel.',
    'toolbar'    => $this->partial('partials/productGroupPicker', [
        'tree'  => $tree,
        'id'    => 'article-pick-group',
        'group' => $group,
        'href'  => static fn(int|string|null $id): string => $picker->url($pickUrl, $keep, ['group' => $id]),
    ], 'Z77\\Module\\Article'),
    'quick'      => ['label' => 'Artikel suchen', 'placeholder' => 'Nr., Bezeichnung oder Beschreibung …'],
    'field'      => 'article',
    'row'        => static function (Variant $variant) use ($prices): array {
        $description = $variant->getProduct()->getDescription();
        $price       = $prices[(int) $variant->getId()] ?? '';

        return [
            'value' => $variant->getNumber(),
            'label' => $variant->displayName(),
            'cells' => [
                [e($variant->getNumber()), 'be-list__cell--mono'],
                [e($variant->displayName()) . ($description !== '' ? ' <span class="be-list__cell--muted">' . e((string) strtok($description, "\n")) . '</span>' : ''), 'be-list__cell--wrap be-list__cell--name'],
                [e($variant->getUnit())],
                [$price !== '' ? e($price) : '<span class="be-list__cell--muted" title="Kein Preis an diesem Datum">–</span>', 'be-list__cell--mono'],
            ],
        ];
    },
], 'Z77\\Shared') ?>
