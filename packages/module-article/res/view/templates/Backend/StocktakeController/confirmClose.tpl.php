<?php
/**
 * «Inventur abschliessen …» (P7b stage 5, board «Lager · 3» 4d) — the question, loaded into the count
 * window (`data-window-link`); a confirm without a field, so its answers stand at the bottom
 * (ADR-049). The button reads «Abschliessen», never «buchen»: nothing goes into the books. While it
 * cannot be closed (count time ahead or before «Lager in Betrieb nehmen», that step not done) there
 * is no button, the sentence says why.
 *
 * @var \Z77\Module\Article\Stock\Entities\Stocktake $stocktake
 * @var \Z77\Module\Article\Stock\StocktakeSheet $sheet
 * @var string $error
 * @var bool   $blocked  it cannot be closed now — $error says why
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$window     = !empty($window);
$id         = (int) $stocktake->getId();
$title      = 'Inventur ' . $id . ' abschliessen';
$winAttr    = $window ? ' data-window="stocktake-close" data-window-entity="stocktake:' . $id . '" data-window-title="' . e($title) . '" data-window-width="34rem"' : '';
$ready      = $stocktake->getCountTime() <= new \DateTimeImmutable() && empty($blocked);
$total      = $sheet->total();
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/confirm-close?id=' . $id) ?>" class="be-list__section">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <input type="hidden" name="version" value="<?= (int) $stocktake->getVersion() ?>">
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($ready): ?>
        <p><?= $sheet->counted ?> von <?= $total ?> Artikeln gezählt, <?= $sheet->differences ?> mit Differenz. <?= $sheet->differences > 0 ? 'Der Bestand wird um die Differenzen berichtigt, per ' . e($stocktake->getCountTime()->format('d.m.Y H:i')) . '.' : 'Der Bestand bleibt, wie er ist.' ?><?= $sheet->counted < $total ? ' Nicht gezählte Artikel bleiben unverändert und stehen mit dem Soll in der Liste.' : '' ?> Danach lässt sich diese Inventur nicht mehr ändern.</p>
        <?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $ready ? 'Abschliessen' : '',
            'kind'       => 'confirm',
            'cancelHref' => $actionBase . '/edit?id=' . $id,
            'end'        => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
