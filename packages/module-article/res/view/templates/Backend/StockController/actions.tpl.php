<?php
/**
 * The context menu of a Lager › Bestand row (⋮, core.js «context menu», table rule 5c; board
 * «Lager · 1», answer 1): «Bewegungen» — Lager › Bewegungen searched by this article number (a page,
 * a plain link) — and «Artikel öffnen» — the article WINDOW of Stammdaten › Artikel (ADR-047, the
 * href stays for a ctrl-click); its save reloads this list (the origin is the list region). Only the
 * items — no header, no action row. «Wareneingang …» and «Korrektur …» join with stage 3.
 *
 * @var \Z77\Module\Article\Entities\Variant $variant
 * @var string $movementsHref
 * @var string $articleHref
 */
use Z77\Module\Article\Ui\StockListing;

$ic = static fn(string $name): string => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen — <?= e($variant->getNumber() . ' ' . $variant->displayName()) ?>">
    <a class="be-menu__item" role="menuitem" href="<?= e($movementsHref) ?>"><?= raw($ic('icon-eye')) ?> Bewegungen</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($articleHref) ?>" data-window-open="<?= e($articleHref) ?>" data-origin="region:<?= e(StockListing::ID) ?>-list"><?= raw($ic('icon-edit')) ?> Artikel öffnen</a>
</div>
