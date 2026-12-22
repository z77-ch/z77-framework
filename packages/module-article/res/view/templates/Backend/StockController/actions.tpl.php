<?php
/**
 * The context menu of a Lager › Bestand row (⋮, core.js «context menu», table rule 5c; board
 * «Lager · 1», answer 1): «Bewegungen» — Lager › Bewegungen searched by this article number (a page,
 * a plain link) — and «Artikel öffnen» — the article WINDOW of Stammdaten › Artikel (ADR-047, the
 * href stays for a ctrl-click); its save reloads this list (the origin is the list region). Only the
 * items — no header, no action row. «Wareneingang …» and «Korrektur …» open the window «Lagerbewegung»
 * with this article in its first row (stage 3); a booking reloads this list.
 *
 * @var \Z77\Module\Article\Entities\Variant $variant
 * @var string $movementsHref
 * @var string $articleHref
 * @var string $receiptHref
 * @var string $correctionHref
 */
use Z77\Module\Article\Ui\StockListing;

$ic = static fn(string $name): string => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen für <?= e($variant->getNumber() . ' ' . $variant->displayName()) ?>">
    <a class="be-menu__item" role="menuitem" href="<?= e($movementsHref) ?>"><?= raw($ic('icon-eye')) ?> Bewegungen</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($articleHref) ?>" data-window-open="<?= e($articleHref) ?>" data-origin="region:<?= e(StockListing::ID) ?>-list"><?= raw($ic('icon-edit')) ?> Artikel öffnen</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($receiptHref) ?>" data-window-open="<?= e($receiptHref) ?>" data-origin="region:<?= e(StockListing::ID) ?>-list"><?= raw($ic('icon-plus')) ?> Wareneingang …</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($correctionHref) ?>" data-window-open="<?= e($correctionHref) ?>" data-origin="region:<?= e(StockListing::ID) ?>-list"><?= raw($ic('icon-plus')) ?> Korrektur …</a>
</div>
