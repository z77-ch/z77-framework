<?php
/**
 * The article window (plan §4.1 / §9.5, P6 slim) — ONE flat article: one form, one save. The
 * product and its hidden default variant are one mask (owner Q2 2026-10-14); the price is ONE
 * field with «gültig ab» (owner Q3) — the history is shown below the form, read-only. A plain
 * form, no JavaScript of its own (Rule 7): `csrf_token` (`#[Csrf]`), an edit also carries the
 * entity token and the VERSION it was rendered from (`ArticleService::update()`).
 *
 * Fetched, a WINDOW (ADR-047): the root declares the mask `article-edit` and the record, the
 * title moves into the title bar, the form carries `_origin` back. The action row (ADR-049) is
 * the shared `partials/modalActions`, first in the form: Speichern · «Löschen …» (an existing
 * article — the confirmation loads into the same window) · Abbrechen · «N Fehler». No
 * explanations in the form — the help (ADR-048, `edit.help`) has a section per field.
 *
 * Price and tax code are optional (owner 2026-11-20): an empty price = no price row (the order
 * line sets it). While the mandator is NOT liable to VAT ($liableToVat, the server's answer —
 * `CurrentMandator::liableToVat()`) «MWST-Code» and «Preis ist» are not shown; their values travel
 * as hidden fields so an existing article keeps its code for a later switch to liable. A refusal
 * on one of them shows the field again (an error is never hidden).
 *
 * Section «Lager» (P7b stage 2, board «Lager · 4» 5a/5b, owner answers 9 and 10): «Führt Bestand»
 * (moved here from the tax row) and «Einstandswert» (one value per unit, overwritable — no history);
 * below, read-only and only for a saved article that «führt Bestand», its figures Bestand ·
 * Reserviert · Verfügbar (a negative one red). «Bewegungen» in the action row, quiet, behind the
 * separator: it leaves the window for Lager › Bewegungen searched by this article number — it
 * waits while the form holds unsaved changes (`data-dirty-locks`, backend-screen.md §4).
 *
 * @var \Z77\Module\Article\Entities\Product|null $product  null = new
 * @var \Z77\Module\Article\Entities\Variant|null $variant
 * @var \Z77\Module\Article\Services\ArticleDraft $draft    what the form shows (stored or typed)
 * @var int $version
 * @var \Z77\Module\Article\Validators\ArticleValidator $validator
 * @var list<\Z77\Module\Vat\Entities\TaxCode> $codes      `TaxCodeRepository::selectable()`
 * @var list<array<string, mixed>> $groups  the choosable groups as tree-picker nodes, `ProductGroupTree::selectableNodes()`
 * @var list<array{number: string, label: string}> $accounts  `LedgerAccountCheck::documentAccounts()`
 * @var bool $ledger      module-financial is there — the account is checked
 * @var bool $liableToVat the mandator is liable to VAT (none saved = liable)
 * @var list<\Z77\Module\Article\Entities\Price> $history  newest first
 * @var \Z77\Module\Article\Stock\StockFigure|null $figure  the stored article's stock figures — null when new or without «führt Bestand»
 * @var string $movementsHref  Lager › Bewegungen of this article ('' = no link)
 * @var callable $fmt
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
use Z77\Module\Article\Entities\AbstractProduct;
use Z77\Module\Article\Entities\AbstractVariant;
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Vat\Calculation\PriceMode;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\ArticleLayout::BASE;
$isNew      = $product === null;
$window     = !empty($window);
$title      = $isNew ? 'Artikel anlegen' : 'Artikel ' . ($variant?->getNumber() ?? '') . ' — ' . $product->getName();
$action     = $actionBase . ($isNew ? '/add' : '/edit?id=' . (int) $product->getId());
$fields     = ['product_group', 'number', 'name', 'unit', 'description','price', 'valid_from', 'price_mode', 'tax_code', 'revenue_account', 'stock_relevant', 'cost_price'];
$invalidIds = array_values(array_map(static fn(string $f) => 'article-' . $f, array_filter($fields, static fn(string $f) => $validator->hasFieldError($f))));
$fieldError = static fn(string $name): string => $validator->hasFieldError($name)
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
    : '';
$invalid    = static fn(string $name): string => $validator->hasFieldError($name) ? 'true' : 'false';
$showVat    = ($liableToVat ?? true) || $validator->hasFieldError('tax_code') || $validator->hasFieldError('price_mode');
$winAttr    = $window
    ? ' data-window="article-edit"' . ($isNew ? '' : ' data-window-entity="article:' . (int) $product->getId() . '"')
        . ' data-window-title="' . e($title) . '" data-window-width="46rem"'
    : '';
$delete     = $isNew ? '' : '<a class="be-btn be-btn--danger" href="' . e($actionBase . '/confirm-delete?id=' . (int) $product->getId()) . '" data-window-link>Löschen …</a>';
$figure        = $figure ?? null;
$movementsHref = (string) ($movementsHref ?? '');
if ($movementsHref !== '') {
    $delete .= '<span class="z77-form-actions__spacer"></span><span class="z77-form-actions__sep" aria-hidden="true"></span>'
        . '<a class="be-btn be-btn--quiet" href="' . e($movementsHref) . '" title="Lager › Bewegungen dieses Artikels"'
        . ' data-dirty-locks="article-form" data-dirty-locks-title="Erst speichern oder schliessen — der Link verlässt das Fenster">Bewegungen</a>';
}
$unitText   = $variant !== null && $variant->getUnit() !== '' ? ' ' . $variant->getUnit() : '';
$fact       = static fn(int $value): string => $value < 0
    ? '<span class="be-list__cell--negative">' . e(QuantityFormat::of($value) . $unitText) . '</span>'
    : e(QuantityFormat::of($value) . $unitText);
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-list__section" id="article-form" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if (!$isNew): ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <input type="hidden" name="version" value="<?= (int) $version ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', [
            'submit'     => $isNew ? 'Anlegen' : 'Speichern',
            'extra'      => $delete,
            'cancelHref' => $window ? '' : $actionBase . '/list',
            'errors'     => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <?php if ($validator->getErrors() !== []): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php foreach ($validator->getErrors() as $error): ?>
            <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-product_group">Warengruppe</label>
                <?php // The shared tree picker as a FORM FIELD (owner 2026-12-18): a search over the tree
                      // with the path; without the script a plain select. Posts `product_group` as before. ?>
                <?= $this->partial('partials/productGroupField', [
                    'id'        => 'article-product_group-picker',
                    'name'      => 'product_group',
                    'selectId'  => 'article-product_group',
                    'label'     => 'Warengruppe',
                    'nodes'     => $groups,
                    'selected'  => $draft->productGroup,
                    'noneLabel' => '– wählen –',
                    'required'  => true,
                    'invalid'   => $validator->hasFieldError('product_group'),
                    'labels'    => ['allIn' => 'In «%s»', 'clear' => 'Warengruppe entfernen'],
                ], 'Z77\\Module\\Article') ?>
                <?= raw($fieldError('product_group')) ?>
            </div>
        </div>

        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-number">Artikelnummer</label>
                <input type="text" id="article-number" name="number" value="<?= e($draft->number) ?>" maxlength="<?= AbstractVariant::NUMBER_LENGTH ?>" required spellcheck="false" aria-invalid="<?= $invalid('number') ?>">
                <?= raw($fieldError('number')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-name">Bezeichnung</label>
                <input type="text" id="article-name" name="name" value="<?= e($draft->name) ?>" maxlength="<?= AbstractProduct::NAME_LENGTH ?>" required aria-invalid="<?= $invalid('name') ?>">
                <?= raw($fieldError('name')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-unit">Einheit</label>
                <input type="text" id="article-unit" name="unit" value="<?= e($draft->unit) ?>" maxlength="<?= AbstractVariant::UNIT_LENGTH ?>" aria-invalid="<?= $invalid('unit') ?>">
                <?= raw($fieldError('unit')) ?>
            </div>
        </div>

        <div class="be-form__grid be-form__grid--single">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-description">Beschreibung</label>
                <textarea id="article-description" name="description" rows="4" maxlength="<?= AbstractProduct::DESCRIPTION_LENGTH ?>" aria-invalid="<?= $invalid('description') ?>"><?= e($draft->description) ?></textarea>
                <?= raw($fieldError('description')) ?>
            </div>
        </div>

        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-price">Preis</label>
                <input type="text" id="article-price" name="price" value="<?= e($draft->price) ?>" inputmode="decimal" aria-invalid="<?= $invalid('price') ?>">
                <?= raw($fieldError('price')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-valid_from">Gültig ab</label>
                <input type="date" id="article-valid_from" name="valid_from" value="<?= e($draft->validFrom) ?>" aria-invalid="<?= $invalid('valid_from') ?>">
                <?= raw($fieldError('valid_from')) ?>
            </div>
            <?php if ($showVat): ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-price_mode">Preis ist</label>
                <select id="article-price_mode" name="price_mode" aria-invalid="<?= $invalid('price_mode') ?>">
                    <option value="<?= PriceMode::Net->value ?>"<?= $draft->priceMode === PriceMode::Net->value ? ' selected' : '' ?>>netto</option>
                    <option value="<?= PriceMode::Gross->value ?>"<?= $draft->priceMode === PriceMode::Gross->value ? ' selected' : '' ?>>brutto (inkl. MWST)</option>
                </select>
                <?= raw($fieldError('price_mode')) ?>
            </div>
            <?php else: ?>
            <input type="hidden" name="price_mode" value="<?= e($draft->priceMode) ?>">
            <?php endif; ?>
        </div>

        <div class="be-form__grid">
            <?php if ($showVat): ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-tax_code">MWST-Code</label>
                <?= $this->partial('partials/taxCodeSelect', [
                    'codes'     => $codes,
                    'name'      => 'tax_code',
                    'selected'  => $draft->taxCode,
                    'id'        => 'article-tax_code',
                    'label'     => 'MWST-Code',
                    'invalid'   => $validator->hasFieldError('tax_code'),
                    'allowNone' => true,
                ], 'Z77\\Module\\Vat') ?>
                <?= raw($fieldError('tax_code')) ?>
            </div>
            <?php else: ?>
            <input type="hidden" name="tax_code" value="<?= e($draft->taxCode) ?>">
            <?php endif; ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-revenue_account">Ertragskonto</label>
                <input type="text" id="article-revenue_account" name="revenue_account" value="<?= e($draft->revenueAccount) ?>" maxlength="<?= AbstractProduct::ACCOUNT_LENGTH ?>" inputmode="numeric" required list="article-accounts" aria-invalid="<?= $invalid('revenue_account') ?>">
                <?= raw($fieldError('revenue_account')) ?>
            </div>
        </div>
        <?= $this->partial('partials/accountDatalist', ['id' => 'article-accounts', 'accounts' => $accounts], 'Z77\\Module\\Mandator') ?>

        <div class="be-form__section">Lager</div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" id="article-stock_relevant" name="stock_relevant" value="1"<?= $draft->stockRelevant ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Führt Bestand</span>
                </label>
                <?= raw($fieldError('stock_relevant')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="article-cost_price">Einstandswert</label>
                <input type="text" id="article-cost_price" name="cost_price" value="<?= e($draft->costPrice) ?>" inputmode="decimal" placeholder="z. B. 30.00" aria-invalid="<?= $invalid('cost_price') ?>">
                <?= raw($fieldError('cost_price')) ?>
            </div>
        </div>
        <?php if ($figure !== null): ?>
        <div class="be-list__facts">
            <div><span class="be-list__cell--muted">Bestand:</span> <?= raw($fact($figure->onHand)) ?></div>
            <div><span class="be-list__cell--muted">Reserviert:</span> <?= raw($fact($figure->reserved)) ?></div>
            <div><span class="be-list__cell--muted">Verfügbar:</span> <?= raw($fact($figure->available())) ?></div>
        </div>
        <?php endif; ?>

        <?php if (!$isNew): ?>
        <div class="be-form__section">Preisverlauf</div>
        <?php if ($history === []): ?>
        <p class="be-list__empty">Noch kein Preis.</p>
        <?php else: ?>
        <div class="be-list__table" style="--be-list-cols: 8rem 8rem minmax(6rem, 1fr)">
            <?php foreach ($history as $row): ?>
            <div class="be-list__item">
                <div class="be-list__row">
                    <span class="be-list__cell">ab <?= e($row->getValidFrom()->format('d.m.Y')) ?></span>
                    <span class="be-list__cell be-list__cell--num"><?= e($fmt($row->getAmount())) ?></span>
                    <span class="be-list__cell be-list__cell--muted"><?= $row->priceMode() === PriceMode::Gross ? 'brutto' : 'netto' ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </form>
</div>
