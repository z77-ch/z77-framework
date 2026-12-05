<?php
/**
 * «Adressen einfügen / CSV importieren …» — the import WINDOW (ADR-062 S5; board
 * `NewsletterAbonnenten` dialog 2). Action row first (ADR-049), then the two kinds as tabs
 * («Einfügen» · «CSV-Datei» — window links, `?mode=`), then the fields and the preview:
 *
 *   - Einfügen: the addresses (one per line, the name after a comma or a tab), «Einwilligung —
 *     Quelle», «Sprache» (of the lines that name none);
 *   - CSV-Datei: the file (`partials/uploadField` — one file that travels with the form), «Einwilligung
 *     — Quelle». A read file's rows travel on as `csv_rows`, so «Übernehmen» does not need the file again;
 *   - «Prüfen» reads and classifies, nothing is written; the preview: «n Zeilen gelesen», the buckets
 *     (neu · schon Abonnent · auf der Sperrliste · ungültig · doppelt) and one line per line not taken;
 *   - with something new, the green «n Abonnenten übernehmen» — it writes exactly the previewed
 *     result (the `fingerprint`), else it shows the new preview and writes nothing.
 *
 * Labels only — the explanations (formats, columns, consent, why an address stays blocked) are in
 * the help (`import.help`, a section per field). A plain multipart form, no JavaScript of its own.
 *
 * @var string $mode  `paste` | `csv`
 * @var array{text: string, language: string, consent_source: string, csv_rows: string, csv_name: string} $form
 * @var \Z77\Module\Newsletter\Ui\Subscribers\ImportPreview|null $preview
 * @var string $notice
 * @var array<string, string> $errors  field → sentence
 * @var list<string> $languages
 * @var \Z77\Shared\Upload\UploadPolicy $uploadPolicy
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$window     = !empty($window);
$csv        = $mode === 'csv';
$title      = 'Adressen einfügen / CSV importieren';
$action     = $actionBase . '/import?mode=' . ($csv ? 'csv' : 'paste');
$fields     = $csv ? ['file', 'consent_source'] : ['text', 'consent_source', 'language'];
$invalidIds = array_values(array_map(static fn(string $f) => 'newsletter-import-' . $f, array_filter($fields, static fn(string $f) => isset($errors[$f]))));
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($errors[$name]) . '</small>'
    : '';
$invalid    = static fn(string $name): string => isset($errors[$name]) ? 'true' : 'false';
$canApply   = $preview !== null && $preview->newCount() > 0;
$check      = '<button type="submit" class="be-btn be-btn--ghost" name="op" value="check">Prüfen</button>';
$shown      = 20;   // notes shown — the rest as «… und n weitere»
$winAttr    = $window ? ' data-window="newsletter-subscriber-import" data-window-title="' . e($title) . '" data-window-width="40rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="be-list__section" id="newsletter-import-form" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if ($canApply): ?><input type="hidden" name="fingerprint" value="<?= e($preview->fingerprint()) ?>"><?php endif; ?>
        <?php if ($csv && $form['csv_rows'] !== ''): ?>
        <input type="hidden" name="csv_rows" value="<?= e($form['csv_rows']) ?>">
        <input type="hidden" name="csv_name" value="<?= e($form['csv_name']) ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', $canApply ? [
            'submit'      => $preview->submitLabel(),
            'kind'        => 'confirm',
            'submitAttrs' => ['name' => 'op', 'value' => 'apply'],
            'extra'       => $check,
            'cancelHref'  => $window ? '' : $actionBase . '/list',
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ] : [
            'submit'      => 'Prüfen',
            'submitAttrs' => ['name' => 'op', 'value' => 'check'],
            'cancelHref'  => $window ? '' : $actionBase . '/list',
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>
        <?php endif; ?>

        <nav class="be-viewtabs" aria-label="Art des Imports">
            <a class="be-viewtabs__tab<?= $csv ? '' : ' is-active' ?>" href="<?= e($actionBase . '/import?mode=paste') ?>" data-window-link<?= $csv ? '' : ' aria-current="page"' ?>>Einfügen</a>
            <a class="be-viewtabs__tab<?= $csv ? ' is-active' : '' ?>" href="<?= e($actionBase . '/import?mode=csv') ?>" data-window-link<?= $csv ? ' aria-current="page"' : '' ?>>CSV-Datei</a>
        </nav>

        <?php if (isset($errors[''])): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($errors['']) ?></div>
        <?php endif; ?>
        <?php if ($notice !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="status"><?= e($notice) ?></div>
        <?php endif; ?>

        <?php if ($csv): ?>
        <div class="be-form__field be-form__field--full" data-z77-field-wrapper>
            <?= $this->partial('partials/uploadField', ['policy' => $uploadPolicy, 'id' => 'newsletter-import-file', 'invalid' => isset($errors['file'])], 'Z77\\Shared') ?>
            <?php if ($form['csv_name'] !== '' && !isset($errors['file'])): ?>
            <p class="be-form__hint">Gelesen: <?= e($form['csv_name']) ?></p>
            <?php endif; ?>
            <?= raw($fieldError('file')) ?>
        </div>
        <div class="be-form__grid be-form__grid--single">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-import-consent_source">Einwilligung — Quelle</label>
                <input type="text" id="newsletter-import-consent_source" name="consent_source" value="<?= e($form['consent_source']) ?>" maxlength="<?= NewsletterSubscriber::CONSENT_LENGTH ?>" placeholder="z. B. Anmeldeliste Markt Schwyz 2026" required aria-invalid="<?= $invalid('consent_source') ?>">
                <?= raw($fieldError('consent_source')) ?>
            </div>
        </div>
        <?php else: ?>
        <div class="be-form__field be-form__field--full" data-z77-field-wrapper>
            <label for="newsletter-import-text">Adressen — eine pro Zeile, Name nach Komma oder Tab</label>
            <textarea id="newsletter-import-text" name="text" rows="7" spellcheck="false" class="be-form__control" aria-invalid="<?= $invalid('text') ?>"><?= e($form['text']) ?></textarea>
            <?= raw($fieldError('text')) ?>
        </div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-import-consent_source">Einwilligung — Quelle</label>
                <input type="text" id="newsletter-import-consent_source" name="consent_source" value="<?= e($form['consent_source']) ?>" maxlength="<?= NewsletterSubscriber::CONSENT_LENGTH ?>" placeholder="z. B. Anmeldeliste Markt Schwyz 2026" required aria-invalid="<?= $invalid('consent_source') ?>">
                <?= raw($fieldError('consent_source')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="newsletter-import-language">Sprache</label>
                <select id="newsletter-import-language" name="language" aria-invalid="<?= $invalid('language') ?>">
                    <?php foreach ($languages as $code): ?>
                    <option value="<?= e($code) ?>"<?= $code === $form['language'] ? ' selected' : '' ?>><?= e($code) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= raw($fieldError('language')) ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($preview !== null): ?>
        <div class="be-modal__alert be-modal__alert--info" role="status">
            <strong><?= e($preview->readLine()) ?></strong><br>
            <span data-import-counts><?= e($preview->countLine()) ?></span>
        </div>
        <?php if ($preview->notes !== []): ?>
        <ul class="be-form__hint" data-import-notes>
            <?php foreach (array_slice($preview->notes, 0, $shown) as $note): ?>
            <li><?= e($note) ?></li>
            <?php endforeach; ?>
            <?php if (count($preview->notes) > $shown): ?>
            <li>… und <?= count($preview->notes) - $shown ?> weitere</li>
            <?php endif; ?>
        </ul>
        <?php endif; ?>
        <?php endif; ?>
    </form>
</div>
