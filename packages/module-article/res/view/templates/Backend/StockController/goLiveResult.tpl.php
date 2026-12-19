<?php
/**
 * The RESULT of a run of «Lager in Betrieb nehmen» that did not take everything (P7b stage 4) — in the
 * window of the confirmation (the same mask; without the script a page): how many are in, the failed
 * documents each with the reason and a link that opens its window, how many are left because the
 * run's time was up, and the button again — a repeat takes only what is still missing.
 *
 * @var array{taken: int, left: int, noun: string, failures: list<array{label: string, url: string, reason: string}>} $result
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
use Z77\Module\Article\Stock\StockPendingGroup;

$title  = 'Lager in Betrieb nehmen';
$window = !empty($window);
$failed = count($result['failures']);
$shown  = 20;   // the rest is counted
?>
<div class="be-list" data-stock-go-live-result<?= $window ? ' data-window="stock-go-live" data-window-entity="stock:go-live" data-window-title="' . e($title) . '" data-window-width="40rem"' : '' ?>>
    <form method="post" action="<?= e($actionBase) ?>/go-live" class="be-list__section">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $result['left'] > 0 ? 'Weiter' : 'Nochmals versuchen',
            'kind'       => 'confirm',
            'cancel'     => $window ? '' : 'Zum Bestand',
            'cancelHref' => $window ? '' : $actionBase . '/list',
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
    </form>

    <div class="be-list__section">
        <div class="be-modal__alert be-modal__alert--info" role="status"><?= e(StockPendingGroup::number($result['taken']) . ' ' . $result['noun']) ?> übernommen<?= $result['left'] > 0 ? ', ' . e(StockPendingGroup::number($result['left'])) . ' noch offen' : '' ?>.</div>
        <?php if ($failed > 0): ?>
        <div class="be-modal__alert be-modal__alert--error" role="status" data-stock-go-live-failed="<?= $failed ?>">
            <strong>Nicht übernommen:</strong>
            <ul class="be-modal__alert-list">
                <?php foreach (array_slice($result['failures'], 0, $shown) as $failure): ?>
                <li><?php if ($failure['url'] !== ''): ?><a href="<?= e($failure['url']) ?>" data-window-open="<?= e($failure['url']) ?>"><?= e($failure['label']) ?></a><?php else: ?><?= e($failure['label']) ?><?php endif; ?> — <?= e($failure['reason']) ?></li>
                <?php endforeach; ?>
                <?php if ($failed > $shown): ?><li>… und <?= e(StockPendingGroup::number($failed - $shown)) ?> weitere</li><?php endif; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>
