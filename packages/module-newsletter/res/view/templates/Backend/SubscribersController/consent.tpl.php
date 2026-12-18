<?php
/**
 * «Einwilligung erfassen …» — the WINDOW (ADR-047; board `MarketingDatensaetze` 2e) that records the yes
 * of a record never asked (telephone, paper): Herkunft (required) and Zeitpunkt (now, changeable). Opened
 * from the row's ⋮ and from the record window; the person and the project's fields stay as they are. The
 * action row first (ADR-049). Labels only — the explanations are in the help (`consent.help`).
 *
 * @var array{id: int, email: string} $record
 * @var string $contact  `&contact=<id>` while the window stands over a contact dialog, else ''
 * @var array{consent_source: string, consent_at: string} $form
 * @var array<string, string> $errors  field → sentence; '' = the whole form
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $dirtyBase
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$window     = !empty($window);
$title      = 'Einwilligung erfassen';
$invalidIds = array_values(array_map(static fn(string $f): string => 'newsletter-consent-' . $f, array_filter(['consent_source', 'consent_at'], static fn(string $f): bool => isset($errors[$f]))));
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$name]) . '</small>'
    : '';
$winAttr    = $window
    ? ' data-window="newsletter-subscriber-consent" data-window-entity="newsletterSubscriber:' . $record['id'] . '" data-window-title="' . e($title) . '" data-window-width="35rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/consent?id=' . $record['id'] . ($contact ?? '')) ?>" class="be-list__section" autocomplete="off" novalidate data-dirty="clean">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">

        <?= $this->partial('partials/modalActions', [
            'submit'      => 'Erfassen',
            'submitAttrs' => ['data-dirty-submit' => ''],
            'cancelHref'  => $window ? '' : $actionBase . '/list',
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <?php if (isset($errors[''])): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($errors['']) ?></div>
        <?php endif; ?>

        <div class="be-list__facts"><div><span class="be-list__cell--muted">E-Mail:</span> <?= e($record['email']) ?></div></div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-consent-consent_source">Herkunft</label>
                <input type="text" id="newsletter-consent-consent_source" name="consent_source" value="<?= e($form['consent_source']) ?>" maxlength="<?= NewsletterSubscriber::CONSENT_LENGTH ?>" required placeholder="z. B. Anmeldeliste Markt 2026" aria-invalid="<?= isset($errors['consent_source']) ? 'true' : 'false' ?>">
                <?= raw($fieldError('consent_source')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-consent-consent_at">Zeitpunkt</label>
                <input type="datetime-local" id="newsletter-consent-consent_at" name="consent_at" value="<?= e($form['consent_at']) ?>" aria-invalid="<?= isset($errors['consent_at']) ? 'true' : 'false' ?>">
                <?= raw($fieldError('consent_at')) ?>
            </div>
        </div>
    </form>
</div>
