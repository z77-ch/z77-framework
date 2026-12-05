<?php
/**
 * «Links gültig bis …» — a window over the newsletter window (mask `newsletter-links`): the end of
 * the recipient links (ADR-062 decision 10, `links_until`); at that time the newsletter closes by
 * itself. Empty = until «Abschliessen …».
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string $value  `Y-m-d\TH:i` or ''
 * @var string $error
 * @var string $linkLabel
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window  = !empty($window);
$id      = (int) $newsletter->getId();
$winAttr = $window ? ' data-window="newsletter-links" data-window-entity="newsletter-links:' . $id . '" data-window-title="Links gültig bis" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/links-until?id=' . $id) ?>" class="be-list__section" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Speichern',
            'cancel'     => $window ? 'Schliessen' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/edit?id=' . $id . '&tab=3',
        ], 'Z77\\Shared') ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <div class="be-form__field" data-z77-field-wrapper data-help-key="links_until">
            <label for="nl-links-<?= $id ?>-until">Links<?= $linkLabel !== '' ? ' zur ' . e($linkLabel) : '' ?> gültig bis <small>(leer = bis zum Abschliessen)</small></label>
            <input type="datetime-local" id="nl-links-<?= $id ?>-until" name="until" data-help-key="links_until" value="<?= e($value) ?>">
        </div>
    </form>
</div>
