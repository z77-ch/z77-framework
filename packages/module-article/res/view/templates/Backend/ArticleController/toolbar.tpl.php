<?php
/**
 * Artikel — the toolbar (hc2), after the product-group filter (`groupPicker`): the filter
 * «Aktive ▾» (backend-screen.md §4 table rule 6), the shared `Z77\Shared` `partials/listFilter` over
 * the list's extra `active` ({@see \Z77\Module\Article\Ui\ArticleListing::ACTIVE_FILTER}), as on the
 * contact list. A partial of its own: the group picker of an empty tree renders nothing. The help
 * closes the row on its own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\ArticleListing;

if (!isset($state)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Article\Ui\ArticleLayout::BASE) . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => ArticleListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
