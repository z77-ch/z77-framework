<?php
/**
 * The record WINDOW of a marketing record (ADR-047; board `MarketingDatensaetze` 2a–2d) — one form, one
 * save, the action row first (ADR-049, `partials/modalActions`).
 *
 *   - NEW («+ Datensatz»): the yes — Herkunft (required) and Zeitpunkt (now, changeable: a
 *     consent given on paper last week) —, the person, the project's fields;
 *   - EXISTING (⋮ › Öffnen): address and answer are the record of who answered what, where and when —
 *     facts, not fields. «Letztes Nein» / «Letztes Ja» only when there are both. The person and the
 *     project's fields are editable, whatever the answer. Beside «Speichern» what the answer allows:
 *     ja → Abmelden …, Löschen …; nie gefragt → Einwilligung erfassen …, Abmelden …; nein → Löschen ….
 *     They act on the SAVED record and wait while the form is dirty (core.js `data-dirty-locks`);
 *   - «Vorlieben»: a field per list the PROJECT defines (`MarketingLists`) — no list, no field; no list at
 *     all, no section. A stored key its list no longer holds stays, named «— nicht mehr vorhanden —».
 *
 * Labels only — every explanation is in the help (`edit.help`, a section per field). A plain form,
 * no JavaScript of its own (Rule 7): `csrf_token` (`#[Csrf]`), an edit also the entity token.
 *
 * @var array<string, mixed>|null $record  `NewsletterSubscriberRepository::record()`; null = new
 * @var array{email: string, first_name: string, name: string, letter_salutation: string, language: string, consent_source: string, consent_at: string} $form
 * @var array{periodicity: string, dates: array<string, string>, interests: list<string>} $fields  as stored, or as typed
 * @var array{periodicity: string, dates: array<string, \DateTimeImmutable>, interests: list<string>} $stored
 * @var \Z77\Module\Newsletter\Marketing\MarketingLists $lists
 * @var string $contact  `&contact=<id>` while the window stands over a contact dialog, else ''
 * @var array<string, string> $errors  field → sentence (`date_<label>` for a date); '' = the whole form
 * @var list<string> $languages
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $dirtyBase  the posted `_dirty_base` echoed back (core.js «dirty forms»), '' on a GET
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Repositories\SubscriberSearch;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$isNew      = $record === null;
$window     = !empty($window);
$formId     = 'newsletter-subscriber-form-' . ($isNew ? 'new' : $record['id']);
$prefix     = 'newsletter-subscriber-' . ($isNew ? '' : $record['id'] . '-');
$title      = $isNew ? 'Marketing-Datensatz anlegen' : 'Marketing-Datensatz «' . $record['email'] . '»';
$action     = $actionBase . ($isNew ? '/add' : '/edit?id=' . $record['id'] . ($contact ?? ''));

// A field of «Vorlieben» per list; the stored keys a list no longer holds come after it.
$periodicities = $lists->periodicities();
if ($periodicities !== [] && $stored['periodicity'] !== '' && !isset($periodicities[$stored['periodicity']])) {
    $periodicities[$stored['periodicity']] = SubscriberListing::GONE;
}
$dates     = $lists->dateLabels() === [] ? [] : $lists->dateLabels() + array_fill_keys(array_keys($stored['dates']), SubscriberListing::GONE);
$interests = $lists->interests() === [] ? [] : $lists->interests() + array_fill_keys($stored['interests'], SubscriberListing::GONE);

$order      = [...($isNew ? ['consent_source', 'consent_at', 'email', 'language', 'first_name', 'name', 'letter_salutation'] : ['first_name', 'name', 'letter_salutation', 'language']),
    'periodicity', ...array_map(static fn(string $label): string => 'date_' . $label, array_map(strval(...), array_keys($dates))), 'interests'];
$invalidIds = array_values(array_map(static fn(string $f): string => $prefix . $f, array_filter($order, static fn(string $f): bool => isset($errors[$f]))));
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$name]) . '</small>'
    : '';
$invalid    = static fn(string $name): string => isset($errors[$name]) ? 'true' : 'false';
$input      = static fn(string $name, string $label, int $length, string $attrs = '', string $type = 'text'): string
    => '<div class="be-form__field" data-z77-field-wrapper><label for="' . e($prefix . $name) . '">' . e($label) . '</label>'
        . '<input type="' . $type . '" id="' . e($prefix . $name) . '" name="' . e($name) . '" value="' . e($form[$name]) . '"' . ($length > 0 ? ' maxlength="' . $length . '"' : '') . $attrs . ' aria-invalid="' . $invalid($name) . '">'
        . $fieldError($name) . '</div>';
$fact       = static fn(string $label, string $value): string
    => $value === '' ? '' : '<div><span class="be-list__cell--muted">' . e($label) . ':</span> ' . e($value) . '</div>';

// What the answer allows, beside «Speichern».
$extra = '';
if (!$isNew) {
    $answer = $record['answer'];
    $query  = '?id=' . $record['id'] . ($contact ?? '');
    $open   = static fn(string $path, string $label, string $class): string
        => '<a class="be-btn ' . $class . '" href="' . e($actionBase . '/' . $path . $query) . '" data-window-open="' . e($actionBase . '/' . $path . $query)
            . '" data-dirty-locks="' . e($formId) . '" data-dirty-locks-title="Erst speichern">' . e($label) . '</a>';
    if ($answer === SubscriberSearch::NEVER_ASKED && !$record['undeliverable']) {
        $extra .= $open('consent', 'Einwilligung erfassen …', 'be-btn--ghost');
    }
    if ($answer !== SubscriberSearch::NO) {
        $extra .= $open('confirm-unsubscribe', 'Abmelden …', 'be-btn--danger');
    }
    if ($answer !== SubscriberSearch::NEVER_ASKED) {
        $extra .= $open('confirm-delete', 'Löschen …', 'be-btn--danger');
    }
}
$winAttr    = $window
    ? ' data-window="newsletter-subscriber-edit"' . ($isNew ? '' : ' data-window-entity="newsletterSubscriber:' . $record['id'] . '"')
        . ' data-window-title="' . e($title) . '" data-window-width="40rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-list__section" id="<?= e($formId) ?>" autocomplete="off" novalidate data-dirty="clean">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if (!$isNew): ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', [
            'submit'      => $isNew ? 'Anlegen' : 'Speichern',
            'submitAttrs' => ['data-dirty-submit' => ''],
            'extra'       => $extra,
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

        <?php if ($isNew): ?>
        <div class="be-form__section">Werbung: ja</div>
        <div class="be-form__grid">
            <?= raw($input('consent_source', 'Herkunft', NewsletterSubscriber::CONSENT_LENGTH, ' required placeholder="z. B. Anmeldeliste Markt 2026"')) ?>

            <?= raw($input('consent_at', 'Zeitpunkt', 0, '', 'datetime-local')) ?>

        </div>
        <?php else: ?>
        <div class="be-list__facts"><?= raw($fact('E-Mail', $record['email'])) ?></div>
        <div class="be-form__section">Werbung</div>
        <div class="be-list__facts">
            <div><span class="be-list__cell--muted">Antwort:</span> <span class="badge <?= SubscriberListing::ANSWER_BADGES[$answer] ?>"><?= e(SubscriberListing::ANSWER_LABELS[$answer]) ?></span><?php if ($record['undeliverable']): ?>&nbsp; <span class="badge badge--danger">unzustellbar</span><?php endif; ?></div>
            <?= raw($fact('Herkunft', $record['origin'])) ?>

            <?= raw($fact('Zeitpunkt', (string) $record['at']?->format('d.m.Y H:i'))) ?>

            <?php if ($answer === SubscriberSearch::YES): ?>
            <?= raw($fact('Letztes Nein', implode(' · ', array_filter([$record['noOrigin'], (string) $record['noAt']?->format('d.m.Y H:i')])))) ?>

            <?php elseif ($answer === SubscriberSearch::NO): ?>
            <?= raw($fact('Letztes Ja', implode(' · ', array_filter([$record['yesOrigin'], (string) $record['yesAt']?->format('d.m.Y H:i')])))) ?>

            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="be-form__section">Person</div>
        <div class="be-form__grid">
            <?php if ($isNew): ?>
            <?= raw($input('email', 'E-Mail', NewsletterSubscriber::EMAIL_LENGTH, ' required spellcheck="false"', 'email')) ?>

            <?php else: ?>
            <?= raw($input('first_name', 'Vorname', NewsletterSubscriber::NAME_LENGTH)) ?>

            <?= raw($input('name', 'Name', NewsletterSubscriber::NAME_LENGTH)) ?>

            <?= raw($input('letter_salutation', 'Briefanrede', NewsletterSubscriber::LETTER_LENGTH, ' placeholder="z. B. Liebe Anna"')) ?>

            <?php endif; ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="<?= e($prefix) ?>language">Sprache</label>
                <select id="<?= e($prefix) ?>language" name="language" aria-invalid="<?= $invalid('language') ?>">
                    <?php foreach ($languages as $code): ?>
                    <option value="<?= e($code) ?>"<?= $code === $form['language'] ? ' selected' : '' ?>><?= e($code) ?></option>
                    <?php endforeach; ?>
                    <?php if ($form['language'] !== '' && !in_array($form['language'], $languages, true)): ?>
                    <option value="<?= e($form['language']) ?>" selected><?= e($form['language']) ?></option>
                    <?php endif; ?>
                </select>
                <?= raw($fieldError('language')) ?>
            </div>
            <?php if ($isNew): ?>
            <?= raw($input('first_name', 'Vorname', NewsletterSubscriber::NAME_LENGTH)) ?>

            <?= raw($input('name', 'Name', NewsletterSubscriber::NAME_LENGTH)) ?>

            <?= raw($input('letter_salutation', 'Briefanrede', NewsletterSubscriber::LETTER_LENGTH, ' placeholder="z. B. Liebe Anna"')) ?>

            <?php endif; ?>
        </div>

        <?php if ($periodicities !== [] || $dates !== [] || $interests !== []): ?>
        <div class="be-form__section">Vorlieben</div>
        <div class="be-form__grid">
            <?php if ($periodicities !== []): ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="<?= e($prefix) ?>periodicity">Periodizität</label>
                <select id="<?= e($prefix) ?>periodicity" name="periodicity" aria-invalid="<?= $invalid('periodicity') ?>">
                    <option value="">–</option>
                    <?php foreach ($periodicities as $key => $label): ?>
                    <option value="<?= e((string) $key) ?>"<?= (string) $key === $fields['periodicity'] ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= raw($fieldError('periodicity')) ?>
            </div>
            <?php endif; ?>
            <?php foreach ($dates as $key => $label): ?>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="<?= e($prefix . 'date_' . $key) ?>"><?= e($label) ?></label>
                <input type="date" id="<?= e($prefix . 'date_' . $key) ?>" name="dates[<?= e((string) $key) ?>]" value="<?= e($fields['dates'][$key] ?? '') ?>" data-help-key="dates" aria-invalid="<?= $invalid('date_' . $key) ?>">
                <?= raw($fieldError('date_' . $key)) ?>
            </div>
            <?php endforeach; ?>
            <?php if ($interests !== []): ?>
            <fieldset class="be-form__fieldset" id="<?= e($prefix) ?>interests" data-z77-field-wrapper>
                <legend class="be-form__label">Interessen</legend>
                <?php foreach ($interests as $key => $label): ?>
                <label class="be-choice"><input type="checkbox" class="be-choice__input" name="interests[]" value="<?= e((string) $key) ?>"<?= in_array((string) $key, $fields['interests'], true) ? ' checked' : '' ?>><span class="be-choice__label"><?= e($label) ?></span></label>
                <?php endforeach; ?>
                <?= raw($fieldError('interests')) ?>
            </fieldset>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </form>
</div>
