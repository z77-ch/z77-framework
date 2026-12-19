<?php
/**
 * «Inventur eröffnen» (P7b stage 5, board «Lager · 3» 4a / 4b) — the window behind «+ Inventur»: the
 * count time and the scope, under them the orders in Termin that hold goods of that scope — a
 * warning, not a block (owner Q7). While one is open only the refusal stands here.
 *
 * The scope field, the sentence «Korrektur von Inventur n» and the orders are ONE fetch region that
 * follows both fields (core.js «follow»): a chosen group or moment reloads it, saves nothing. The
 * count time stands OUTSIDE the region (`data-fetch-region-field`), so typing it is never
 * interrupted; the region is `display: contents` — its parts lie in the form's grid like any field.
 *
 * @var \Z77\Module\Article\Stock\Entities\Stocktake|null $open  the open one — then nothing can be opened
 * @var string $error
 * @var array<string, string> $errors  `count_time` / `group` → message
 * @var string $countTime  the `datetime-local` value
 * @var int $group         0 = all stock articles
 * @var list<array<string, mixed>> $groups  `ProductGroupTree::selectableNodes()`
 * @var list<\Z77\Module\Article\Stock\Entities\Stocktake> $corrects  the closed ones it would correct (same moment, scope covered)
 * @var list<\Z77\Persistence\Doctrine\OpenWork\Finding> $findings
 * @var string $csrfToken
 * @var bool   $window
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$window     = !empty($window);
$title      = 'Inventur eröffnen';
$winAttr    = $window ? ' data-window="stocktake-open" data-window-title="' . e($title) . '" data-window-width="' . ($open !== null ? '32rem' : '40rem') . '"' : '';
$invalid    = static fn(string $field): string => isset($errors[$field]) ? 'true' : 'false';
$fieldError = static fn(string $field): string => isset($errors[$field]) ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$field]) . '</small>' : '';
$targets    = ['count_time' => 'stocktake-count_time', 'group' => 'stocktake-group'];
$first      = array_key_first($errors);
?>
<div class="be-list"<?= $winAttr ?>>
    <?php if ($open !== null): ?>
    <div class="be-list__section">
        <div class="be-modal__alert be-modal__alert--error"><?= e($error) ?></div>
        <?php if (!$window): ?><p><a href="<?= e($actionBase . '/list') ?>">Zur Liste</a></p><?php endif; ?>
    </div>
    <?php else: ?>
    <form method="post" action="<?= e($actionBase . '/add') ?>" class="be-list__section" id="stocktake-open-form" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Eröffnen',
            'cancelHref' => $window ? '' : $actionBase . '/list',
            'errors'     => ['count' => count($errors), 'target' => $first !== null ? $targets[$first] : ''],
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($error) ?></div>
        <?php endif; ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="stocktake-count_time">Zählzeitpunkt</label>
                <input type="datetime-local" id="stocktake-count_time" name="count_time" value="<?= e($countTime) ?>" required data-fetch-region-field="stocktake-scope" aria-invalid="<?= $invalid('count_time') ?>">
                <?= raw($fieldError('count_time')) ?>
            </div>
            <div style="display: contents" data-fetch-region="stocktake-scope" data-fetch-region-src="<?= e($actionBase . '/add') ?>" data-fetch-region-follow>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label for="stocktake-group">Umfang</label>
                    <?= $this->partial('partials/productGroupField', [
                        'id'        => 'stocktake-group-picker',
                        'name'      => 'group',
                        'selectId'  => 'stocktake-group',
                        'label'     => 'Umfang',
                        'nodes'     => $groups,
                        'selected'  => $group,
                        'noneLabel' => 'Alle Warengruppen',   // as in every group filter (owner 2026-12-19)
                        'invalid'   => isset($errors['group']),
                        'labels'    => ['allIn' => 'In «%s»', 'clear' => 'Alle Warengruppen'],
                    ], 'Z77\\Module\\Article') ?>
                    <?= raw($fieldError('group')) ?>
                </div>
                <?php if (($corrects ?? []) !== []): ?>
                <div class="be-modal__alert be-modal__alert--info" role="status" style="grid-column: 1 / -1">Korrektur von <?= e(\Z77\Module\Article\Stock\StocktakeService::named($corrects)) ?>: die gezählten Mengen werden übernommen.</div>
                <?php endif; ?>
                <?php if ($findings !== []): ?>
                <div style="grid-column: 1 / -1">
                    <?= $this->partial('Backend/StocktakeController/_orders', ['findings' => $findings], 'Z77\\Module\\Article') ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
