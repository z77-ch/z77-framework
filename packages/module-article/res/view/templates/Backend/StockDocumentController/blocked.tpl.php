<?php
/**
 * The window «Lagerbewegung» of a kind that is locked until «Lager in Betrieb nehmen» is done (owner
 * 2026-12-19): the sentence that names the step, nothing to fill in. It carries no record
 * (`data-window-entity`) on purpose: opened again after the step it must load anew, not come to the front.
 *
 * @var string $kind     a {@see \Z77\Module\Article\Stock\StockKind} that waits for the step
 * @var string $sentence
 * @var bool   $window
 */
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Ui\StockLayout;

$window = !empty($window);
$title  = StockKind::label($kind) . ' erfassen';
?>
<div class="be-list" data-stock-document-blocked<?= $window ? ' data-window="stock-document-' . e($kind) . '" data-window-title="' . e($title) . '" data-window-width="40rem"' : '' ?>>
    <?php if (!$window): ?>
    <div class="be-list__section">
        <?= $this->partial('partials/modalActions', ['submit' => '', 'cancel' => 'Zum Bestand', 'cancelHref' => StockLayout::BASE . '/list'], 'Z77\\Shared') ?>
        <h2 class="be-list__section-title"><?= e($title) ?></h2>
    </div>
    <?php endif; ?>
    <div class="be-list__section">
        <div class="be-modal__alert be-modal__alert--error" role="status"><?= e($sentence) ?></div>
    </div>
</div>
