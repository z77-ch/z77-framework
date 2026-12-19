<?php
/**
 * Action cell (hc1) of Lager › Bestand AND Lager › Bewegungen — the most frequent action as a SPLIT
 * picker (backend-screen.md §2, boards «Lager · 1» and «Lager · 2»): «+ Wareneingang | ▾», the menu
 * with the five kinds of a manual movement. Each opens the window «Lagerbewegung»
 * ({@see \Z77\Module\Article\Ui\StockDocumentControllerTrait}) over the list; the origin names the
 * list region, so a booking reloads it. Without the script the links open it as a page. Added by
 * the two `listAction()`s for the page only.
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition
 */
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Ui\StockLayout;

if (!isset($definition)) { return; }
$origin = 'region:' . $definition->region();
$href   = static fn(string $kind): string => StockLayout::DOCUMENT_BASE . '/add?kind=' . $kind;
$plus   = '<svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>';
?>
<div class="be-shell-add be-shell-add--split" data-panel-root>
    <div class="be-shell-add__main">
        <a class="be-btn be-btn--primary" href="<?= e($href(StockKind::RECEIPT)) ?>" data-window-open="<?= e($href(StockKind::RECEIPT)) ?>" data-origin="<?= e($origin) ?>">
            <?= raw($plus) ?>
            <span class="be-btn__label"><?= e(StockKind::label(StockKind::RECEIPT)) ?></span>
        </a>
    </div>
    <button type="button" class="be-btn be-btn--primary be-shell-add__toggle" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Lagerbewegung — wählen" title="Lagerbewegung — wählen">
        <svg class="be-icon be-shell-add__chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Lagerbewegung">
        <?php foreach (StockKind::MANUAL as $kind): ?>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($href($kind)) ?>" data-window-open="<?= e($href($kind)) ?>" data-origin="<?= e($origin) ?>"><?= raw($plus) ?> <?= e(StockKind::label($kind)) ?></a>
        <?php endforeach; ?>
    </div>
</div>
