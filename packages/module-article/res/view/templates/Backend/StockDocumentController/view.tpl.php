<?php
/**
 * A stock document, read only (board «Lager · 3» 3e) — opened from the lock of a movement in Lager ›
 * Bewegungen (mask `stock-document`, record `stock-document:<id>`): note, when and by whom, its lines
 * with their sign. «Stornieren …» leads to the question in the SAME window; a document that has its
 * counter document says so instead.
 *
 * @var \Z77\Module\Article\Stock\Entities\StockDocument $document
 * @var list<\Z77\Module\Article\Stock\Entities\StockMovement> $movements
 * @var \Z77\Module\Article\Stock\Entities\StockDocument|null $reversal
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Ui\StockLayout;

$window  = !empty($window);
$id      = (int) $document->getId();
$title   = 'Lagerbeleg ' . $id . ' — ' . StockKind::label($document->getKind());
$winAttr = $window ? ' data-window="stock-document" data-window-entity="stock-document:' . $id . '" data-window-title="' . e($title) . '" data-window-width="40rem"' : '';
$reverse = $actionBase . '/reverse?id=' . $id;
?>
<div class="be-list"<?= $winAttr ?>>
    <div class="be-list__section">
        <?= $this->partial('partials/modalActions', [
            'submit'     => '',
            'extra'      => $reversal === null ? '<a class="be-btn be-btn--danger" href="' . e($reverse) . '" data-window-link>Stornieren …</a>' : '',
            'cancel'     => $window ? '' : 'Zu den Bewegungen',
            'cancelHref' => $window ? '' : StockLayout::MOVEMENTS_BASE . '/list',
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
        <div class="be-list__facts">
            <div><span class="be-list__cell--muted">Notiz:</span> <?= e($document->getNote()) ?></div>
            <div><span class="be-list__cell--muted">Gebucht:</span> <?= e($document->getCreatedAt()->format('d.m.Y H:i')) ?> · <?= e($document->getActor()) ?></div>
            <?php if ($reversal !== null): ?>
            <div><span class="be-list__cell--muted">Storniert:</span> mit Lagerbeleg <?= (int) $reversal->getId() ?></div>
            <?php endif; ?>
        </div>
        <div class="be-list__frame">
            <div class="be-list__table" style="--be-list-cols: 6rem minmax(9rem, 1fr) 4rem 5rem">
                <div class="be-list__head">
                    <span class="be-list__col">Art.-Nr.</span>
                    <span class="be-list__col">Bezeichnung</span>
                    <span class="be-list__col">Einheit</span>
                    <span class="be-list__col be-list__col--num">Menge</span>
                </div>
                <?php foreach ($movements as $movement): $variant = $movement->getVariant(); ?>
                <div class="be-list__item">
                    <div class="be-list__row">
                        <span class="be-list__cell be-list__cell--mono"><?= e($variant->getNumber()) ?></span>
                        <span class="be-list__cell"><?= e($variant->displayName()) ?></span>
                        <span class="be-list__cell"><?= e($variant->getUnit()) ?></span>
                        <span class="be-list__cell be-list__cell--num"><?= e(QuantityFormat::signed($movement->quantityDelta())) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
