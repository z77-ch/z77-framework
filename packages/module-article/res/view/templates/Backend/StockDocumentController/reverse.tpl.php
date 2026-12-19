<?php
/**
 * «Lagerbeleg 57 stornieren» (board «Lager · 3» 3f) — loaded into the document's window
 * (`data-window-link`): what is booked, and a MANDATORY reason. It books a counter document; the
 * document itself stays as it is. A question with a field: no «Abbrechen», the × closes (ADR-049).
 *
 * @var \Z77\Module\Article\Stock\Entities\StockDocument $document
 * @var int    $lines
 * @var string $reason
 * @var string $error
 * @var int    $maxLength
 * @var string $entityCsrf
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 * @var string $csrfToken provided by html()
 */
$window  = !empty($window);
$id      = (int) $document->getId();
$title   = 'Lagerbeleg ' . $id . ' stornieren';
$winAttr = $window ? ' data-window="stock-document-reverse" data-window-entity="stock-document:' . $id . '" data-window-title="' . e($title) . '" data-window-width="36rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/reverse?id=' . $id) ?>" class="be-list__section" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Stornieren',
            'kind'       => 'danger',
            'cancel'     => $window ? '' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/view?id=' . $id,
            'errors'     => ['count' => $error !== '' ? 1 : 0, 'target' => 'stock-reverse-reason'],
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($title) ?></h2></div>
        <?php endif; ?>
        <div class="be-list__facts"><div>Bucht den Gegenbeleg: <?= $lines === 1 ? 'die Zeile' : 'alle ' . (int) $lines . ' Zeilen' ?> mit umgekehrter Menge. Lässt sich nicht rückgängig machen.</div></div>
        <div class="be-form__grid be-form__grid--single">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="stock-reverse-reason">Grund</label>
                <input type="text" id="stock-reverse-reason" name="reason" value="<?= e($reason) ?>" maxlength="<?= (int) $maxLength ?>" autofocus aria-invalid="<?= $error !== '' ? 'true' : 'false' ?>">
                <?php if ($error !== ''): ?><small class="be-form__field-error" data-z77-field-error><?= e($error) ?></small><?php endif; ?>
            </div>
        </div>
    </form>
</div>
