<?php
/**
 * The subscriber WINDOW (ADR-047; board `NewsletterAbonnenten`: «E-Mail, Name, Sprache,
 * Einwilligung»; Briefanrede owner 2026-12-16) — one form, one save, the action row first (ADR-049, `partials/modalActions`).
 *
 *   - NEW («+ Abonnent»): E-Mail, Name, Briefanrede, Sprache, Einwilligung — Quelle (required) and — Zeit (now,
 *     changeable: a consent given on paper last week);
 *   - EXISTING (state icon, ⋮ › Öffnen): Name, Briefanrede and Sprache; the address and the consent are the
 *     record of who agreed where and when — shown, not editable. An address on the suppression
 *     list says so in one line.
 *
 * Labels only — every explanation is in the help (`edit.help`, a section per field). A plain form,
 * no JavaScript of its own (Rule 7): `csrf_token` (`#[Csrf]`), an edit also the entity token.
 *
 * @var \Z77\Module\Newsletter\Entities\NewsletterSubscriber|null $subscriber
 * @var \Z77\Module\Newsletter\Entities\NewsletterSuppression|null $suppression
 * @var array{email: string, name: string, letter_salutation: string, language: string, consent_source: string, consent_at: string} $form
 * @var array<string, string> $errors  field → sentence; '' = the whole form
 * @var list<string> $languages
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$isNew      = $subscriber === null;
$window     = !empty($window);
$title      = $isNew ? 'Abonnent anlegen' : 'Abonnent «' . $subscriber->getEmail() . '»';
$action     = $actionBase . ($isNew ? '/add' : '/edit?id=' . (int) $subscriber->getId());
$fields     = ['email', 'name', 'letter_salutation', 'language', 'consent_source', 'consent_at'];
$invalidIds = array_values(array_map(static fn(string $f) => 'newsletter-subscriber-' . $f, array_filter($fields, static fn(string $f) => isset($errors[$f]))));
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$name]) . '</small>'
    : '';
$invalid    = static fn(string $name): string => isset($errors[$name]) ? 'true' : 'false';
$winAttr    = $window
    ? ' data-window="newsletter-subscriber-edit"' . ($isNew ? '' : ' data-window-entity="newsletterSubscriber:' . (int) $subscriber->getId() . '"')
        . ' data-window-title="' . e($title) . '" data-window-width="40rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-list__section" id="newsletter-subscriber-form" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if (!$isNew): ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', [
            'submit'     => $isNew ? 'Anlegen' : 'Speichern',
            'cancelHref' => $window ? '' : $actionBase . '/list',
            'errors'     => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <?php if (isset($errors[''])): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($errors['']) ?></div>
        <?php endif; ?>
        <?php if ($suppression !== null): ?>
        <div class="be-modal__alert be-modal__alert--error" role="status">Steht auf der Sperrliste: <?= e($suppression->getReason() === NewsletterSuppression::REASON_UNDELIVERABLE ? 'unzustellbar' : 'abgemeldet') ?> seit <?= e($suppression->getCreatedAt()->format('d.m.Y H:i')) ?>.</div>
        <?php endif; ?>

        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-email">E-Mail</label>
                <input type="email" id="newsletter-subscriber-email" name="email" value="<?= e($form['email']) ?>" maxlength="<?= NewsletterSubscriber::EMAIL_LENGTH ?>" spellcheck="false"<?= $isNew ? ' required' : ' readonly' ?> aria-invalid="<?= $invalid('email') ?>">
                <?= raw($fieldError('email')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-name">Name</label>
                <input type="text" id="newsletter-subscriber-name" name="name" value="<?= e($form['name']) ?>" maxlength="<?= NewsletterSubscriber::NAME_LENGTH ?>" aria-invalid="<?= $invalid('name') ?>">
                <?= raw($fieldError('name')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-letter_salutation">Briefanrede</label>
                <input type="text" id="newsletter-subscriber-letter_salutation" name="letter_salutation" value="<?= e($form['letter_salutation']) ?>" maxlength="<?= NewsletterSubscriber::LETTER_LENGTH ?>" placeholder="z. B. Liebe Anna" aria-invalid="<?= $invalid('letter_salutation') ?>">
                <?= raw($fieldError('letter_salutation')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-language">Sprache</label>
                <select id="newsletter-subscriber-language" name="language" aria-invalid="<?= $invalid('language') ?>">
                    <?php foreach ($languages as $code): ?>
                    <option value="<?= e($code) ?>"<?= $code === $form['language'] ? ' selected' : '' ?>><?= e($code) ?></option>
                    <?php endforeach; ?>
                    <?php if ($form['language'] !== '' && !in_array($form['language'], $languages, true)): ?>
                    <option value="<?= e($form['language']) ?>" selected><?= e($form['language']) ?></option>
                    <?php endif; ?>
                </select>
                <?= raw($fieldError('language')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-consent_source">Einwilligung — Quelle</label>
                <input type="text" id="newsletter-subscriber-consent_source" name="consent_source" value="<?= e($form['consent_source']) ?>" maxlength="<?= NewsletterSubscriber::CONSENT_LENGTH ?>"<?= $isNew ? ' required placeholder="z. B. Anmeldeliste Markt Schwyz 2026"' : ' readonly' ?> aria-invalid="<?= $invalid('consent_source') ?>">
                <?= raw($fieldError('consent_source')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-subscriber-consent_at">Einwilligung — Zeit</label>
                <input type="datetime-local" id="newsletter-subscriber-consent_at" name="consent_at" value="<?= e($form['consent_at']) ?>"<?= $isNew ? '' : ' readonly' ?> aria-invalid="<?= $invalid('consent_at') ?>">
                <?= raw($fieldError('consent_at')) ?>
            </div>
        </div>
        <?php if (!$isNew): ?>
        <p class="be-form__hint">Angelegt am <?= e($subscriber->getCreatedAt()->format('d.m.Y H:i')) ?> von <?= e($subscriber->getCreatedBy()) ?>.</p>
        <?php endif; ?>
    </form>
</div>
