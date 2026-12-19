<?php
/**
 * «Bestand per Stichtag …» (P7b stage 6, board «Lager · 1» B7) — the window of the tool in Lager ›
 * Bestand: the day and the product group (preset from the list's filter), the action row «PDF» and
 * «CSV». Nothing is saved: a plain GET form whose two submits answer a FILE in the same tab, the
 * window stays (`data-no-pending` — no page load follows a download). Fetched, a WINDOW (mask
 * `stock-at-date`); without the script a page.
 *
 * @var bool   $window
 * @var string $date       Y-m-d, as asked
 * @var string $today      Y-m-d — the latest day offered
 * @var int    $group      0 = all
 * @var list<array<string, mixed>> $groups  `ProductGroupTree::selectableNodes()`
 * @var array<string, string> $errors       field → message
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::BASE;
$title      = 'Bestand per Stichtag';
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$name]) . '</small>'
    : '';
?>
<div class="be-list"<?= !empty($window) ? ' data-window="stock-at-date" data-window-title="' . e($title) . '" data-window-width="40rem"' : '' ?>>
    <form method="get" action="<?= e($actionBase . '/at-date') ?>" class="be-list__section" id="stock-at-date-form" autocomplete="off" data-no-pending>
        <?= $this->partial('partials/modalActions', [
            'submit'      => 'PDF',
            'submitAttrs' => ['name' => 'format', 'value' => 'pdf'],
            'extra'       => '<button type="submit" class="be-btn be-btn--ghost" name="format" value="csv">CSV</button>',
            'cancel'      => !empty($window) ? '' : 'Zur Liste',
            'cancelHref'  => !empty($window) ? '' : $actionBase . '/list',
        ], 'Z77\\Shared') ?>

        <?php if (empty($window)): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="stock-at-date">Stichtag</label>
                <input type="date" id="stock-at-date" name="date" value="<?= e($date) ?>" max="<?= e($today) ?>" required aria-invalid="<?= isset($errors['date']) ? 'true' : 'false' ?>">
                <?= raw($fieldError('date')) ?>
            </div>
            <?php if ($groups !== []): ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="stock-at-group">Warengruppe</label>
                <?= $this->partial('partials/productGroupField', [
                    'id'        => 'stock-at-group-picker',
                    'name'      => 'group',
                    'selectId'  => 'stock-at-group',
                    'label'     => 'Warengruppe',
                    'nodes'     => $groups,
                    'selected'  => $group,
                    'noneLabel' => 'Alle Warengruppen',
                    'invalid'   => isset($errors['group']),
                    'labels'    => ['clear' => 'Alle Warengruppen'],
                ], 'Z77\\Module\\Article') ?>
                <?= raw($fieldError('group')) ?>
            </div>
            <?php endif; ?>
        </div>
    </form>
</div>
