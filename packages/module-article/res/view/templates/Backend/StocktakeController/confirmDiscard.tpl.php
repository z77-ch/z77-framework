<?php
/**
 * «Verwerfen …» (P7b stage 5, board «Lager · 3» 4e) — the question, loaded into the count window; a
 * confirm without a field, its answers at the bottom (ADR-049). The stocktake stays listed as
 * «verworfen»; the stock is not touched.
 *
 * @var \Z77\Module\Article\Stock\Entities\Stocktake $stocktake
 * @var \Z77\Module\Article\Stock\StocktakeSheet $sheet
 * @var string $error
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$window     = !empty($window);
$id         = (int) $stocktake->getId();
$title      = 'Inventur ' . $id . ' verwerfen';
$winAttr    = $window ? ' data-window="stocktake-discard" data-window-entity="stocktake:' . $id . '" data-window-title="' . e($title) . '" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/confirm-discard?id=' . $id) ?>" class="be-list__section">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <input type="hidden" name="version" value="<?= (int) $stocktake->getVersion() ?>">
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($error) ?></div>
        <?php endif; ?>
        <p>Die Zählung verwerfen? Der Bestand bleibt, wie er ist.</p>
        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Verwerfen',
            'kind'       => 'danger',
            'cancelHref' => $actionBase . '/edit?id=' . $id,
            'end'        => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
