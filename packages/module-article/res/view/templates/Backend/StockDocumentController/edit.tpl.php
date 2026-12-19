<?php
/**
 * The window «Lagerbewegung» (P7b stage 3, plan §8 B3, board «Lager · 3») — one window, five titles:
 * the kind comes from the button that opened it. A plain form; the rows use the shared core.js
 * blocks as the order window does — «rows» (add, remove, Enter moves on), «fill» (the article
 * completes its row) and «balance» («Neu» follows the typed quantity). Without the script «+ Artikel»
 * and × are submits, and the server fills what the article decides.
 *
 * «Buchen» is green (`be-btn--confirm`): it writes the journal, and a stock document is never
 * changed afterwards. The quantity carries a sign only for a correction — «Neu» shows the direction.
 * Name, unit, stock and «Neu» are `<output>`s: shown, never sent.
 *
 * Fetched, a WINDOW (ADR-047): mask `stock-document-<kind>`; opened for one article (⋮ in Bestand) it
 * carries that article as its record, so two articles may be open side by side.
 *
 * @var \Z77\Module\Article\Ui\StockDocumentForm $form
 * @var string $formKey  books once ({@see \Z77\Module\Article\Ui\StockDocumentControllerTrait})
 * @var array<string, \Z77\Module\Article\Entities\Variant> $articles  typed number → article
 * @var array<string, int> $onHand  typed number → stock on hand, thousandths
 * @var \Z77\Module\Article\Entities\Variant|null $preset
 * @var string $dirtyBase
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 * @var string $csrfToken provided by html()
 */
use Z77\Module\Article\Stock\Entities\StockDocument;
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Ui\ArticlePicker;
use Z77\Module\Article\Ui\StockLayout;

$window      = !empty($window);
$kind        = $form->kind;
$title       = StockKind::label($kind) . ' erfassen';
$action      = $actionBase . '/add?kind=' . $kind;
$pickUrl     = $actionBase . '/article-pick';
$invalidIds  = $form->invalidIds();
$invalid     = static fn(string $error): string => $error !== '' ? 'true' : 'false';
$placeholder = [
    StockKind::RECEIPT    => 'z. B. Lieferung, Lieferschein 8812',
    StockKind::CORRECTION => 'z. B. Wareneingang 52 doppelt erfasst',
    StockKind::SHRINKAGE  => 'z. B. Anschnitt ausgetrocknet',
    StockKind::BREAKAGE   => 'z. B. beim Auspacken zerbrochen',
    StockKind::OPENING    => 'z. B. gezählt bei der Inbetriebnahme',
][$kind] ?? '';
$winAttr = $window
    ? ' data-window="stock-document-' . e($kind) . '"' . ($preset !== null ? ' data-window-entity="stock-' . e($kind) . ':' . (int) $preset->getId() . '"' : '')
        . ' data-window-title="' . e($title) . '" data-window-width="46rem"'
    : '';

// One row — the server's rows and the <template> row share it ($i = '__i__').
$row = static function (int|string $i, array $typed) use ($form, $articles, $onHand, $invalid, $actionBase, $pickUrl): string {
    $rid     = 'stock-row-' . $i . '-';
    $error   = static fn(string $field): string => is_int($i) ? $form->rowError($i, $field) : '';
    $article = $articles[$typed['article']] ?? null;
    $article = $article !== null && $article->getProduct()->isStockRelevant() ? $article : null;
    $stock   = $article !== null ? $onHand[$typed['article']] ?? 0 : null;
    $after   = $stock !== null ? $form->after($typed, $stock) : '';
    $pick    = ArticlePicker::url($pickUrl, ['target' => $rid . 'article']);
    ob_start(); ?>
            <div class="be-list__item" data-row>
                <div class="be-list__row be-rows__row" data-fill-scope data-balance="<?= $form->direction() ?>">
                    <span class="be-list__cell be-rows__article"><input class="be-input be-input--sm" type="text" id="<?= e($rid) ?>article" name="rows[<?= e((string) $i) ?>][article]" value="<?= e($typed['article']) ?>" spellcheck="false" data-fill-url="<?= e($actionBase . '/line') ?>" data-help-key="article" aria-label="Artikelnummer" aria-invalid="<?= $invalid($error('article')) ?>"><a class="be-rows__pick" href="<?= e($pick) ?>" target="_blank" rel="noopener" data-window-open="<?= e($pick) ?>" title="Artikel wählen …" aria-label="Artikel wählen …"><svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#icon-search"/></svg></a></span>
                    <span class="be-list__cell be-list__cell--wrap"><output class="be-list__cell--muted" data-fill-key="name"><?= e($article?->displayName() ?? '') ?></output></span>
                    <span class="be-list__cell"><output data-fill-key="unit"><?= e($article?->getUnit() ?? '') ?></output></span>
                    <span class="be-list__cell be-list__cell--num"><output class="be-list__cell--muted" data-fill-key="on_hand" data-balance-base><?= $stock !== null ? e(QuantityFormat::of($stock)) : '' ?></output></span>
                    <span class="be-list__cell be-list__cell--num"><input class="be-input be-input--sm" type="text" id="<?= e($rid) ?>quantity" name="rows[<?= e((string) $i) ?>][quantity]" value="<?= e($typed['quantity']) ?>" inputmode="<?= $form->kind === StockKind::CORRECTION ? 'text' : 'decimal' ?>" data-sum-qty data-balance-change data-help-key="quantity" aria-label="Menge" aria-invalid="<?= $invalid($error('quantity')) ?>"></span>
                    <span class="be-list__cell be-list__cell--num"><output class="be-list__cell--muted<?= str_starts_with($after, '−') ? ' be-list__cell--negative' : '' ?>" data-balance-result data-balance-negative="be-list__cell--negative" aria-label="Neuer Bestand"><?= e($after) ?></output></span>
                    <span class="be-list__cell be-rows__end"><button type="submit" class="be-rows__remove" name="op" value="remove:<?= e((string) $i) ?>" formnovalidate data-row-remove title="Zeile entfernen" aria-label="Zeile entfernen">×</button></span>
                </div>
                <?php $messages = array_filter([$error('article'), $error('quantity')]); ?>
                <?php if ($messages !== []): ?>
                <div class="be-list__row">
                    <span class="be-list__cell be-list__cell--wrap be-list__cell--span">
                        <?php foreach ($messages as $message): ?>
                        <small class="be-form__field-error"><?= e($message) ?></small>
                        <?php endforeach; ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-list__section" id="stock-document-form-<?= e($formKey) ?>" autocomplete="off" novalidate data-dirty="clean">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="form_key" value="<?= e($formKey) ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'      => 'Buchen',
            'kind'        => 'confirm',
            'submitAttrs' => ['name' => 'op', 'value' => 'save', 'data-dirty-submit' => ''],
            'cancel'      => $window ? '' : 'Zu den Bewegungen',
            'cancelHref'  => $window ? '' : StockLayout::MOVEMENTS_BASE . '/list',
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?>
        <h2 class="be-list__section-title"><?= e($title) ?></h2>
        <?php endif; ?>
        <div class="be-form__grid be-form__grid--single">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="stock-note">Notiz</label>
                <input type="text" id="stock-note" name="note" value="<?= e($form->note()) ?>" maxlength="<?= StockDocument::NOTE_LENGTH ?>" placeholder="<?= e($placeholder) ?>" autofocus aria-invalid="<?= $invalid($form->error('note')) ?>">
                <?php if ($form->error('note') !== ''): ?><small class="be-form__field-error" data-z77-field-error><?= e($form->error('note')) ?></small><?php endif; ?>
            </div>
        </div>
        <div class="be-list__frame be-list__frame--stick">
            <div class="be-list__table be-rows" style="--be-list-cols: 8.5rem minmax(9rem, 1fr) 4.4rem 5rem 5.4rem 5rem 2rem" data-rows="stock-rows" data-rows-enter="article">
                <div class="be-rows__top">
                    <div class="be-form__block-head be-rows__bar">
                        <h3 class="be-list__section-title">Positionen</h3>
                        <div class="be-rows__adders">
                            <button type="submit" class="be-btn be-btn--add be-btn--sm" name="op" value="add-article" formnovalidate data-window-open="<?= e($pickUrl) ?>" title="Artikel wählen …"><span aria-hidden="true">+</span> Artikel</button>
                        </div>
                    </div>
                    <div class="be-list__head">
                        <span class="be-list__col">Art.-Nr.</span>
                        <span class="be-list__col">Bezeichnung</span>
                        <span class="be-list__col">Einheit</span>
                        <span class="be-list__col be-list__col--num">Bestand</span>
                        <span class="be-list__col be-list__col--num">Menge</span>
                        <span class="be-list__col be-list__col--num">Neu</span>
                        <span class="be-list__col"></span>
                    </div>
                </div>
                <?php foreach ($form->rows() as $i => $typed): ?>
                <?= raw($row($i, $typed)) ?>
                <?php endforeach; ?>
                <template data-row-template="article"><?= raw($row('__i__', ['article' => '', 'quantity' => ''])) ?></template>
            </div>
        </div>
    </form>
</div>
