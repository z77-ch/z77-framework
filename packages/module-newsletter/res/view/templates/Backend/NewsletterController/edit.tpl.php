<?php
/**
 * The NEWSLETTER WINDOW (ADR-047; the owner's boards «Newsletter · 1» sections 2–3 and «Newsletter ·
 * 2» section 1–2): mask `newsletter-edit`, record `newsletter:<id>`, the title in the title bar.
 *
 * ACTION ROW (ADR-049) first, the same on all three tabs — the tabs are sections of ONE window:
 *   - draft:     Speichern · Testmail … · Senden … (green: it opens the one confirmation) · Schliessen
 *   - template:  Speichern · Testmail … · Schliessen
 *   - scheduled: Planung aufheben · Kopieren
 *   - sending:   Versand abbrechen … (red outline)
 *   - aborted:   Versand fortsetzen (green) · Kopieren
 *   - sent:      Kopieren · Abschliessen … (red outline; only with recipient links, not closed) ·
 *                Links gültig bis … (idem)
 *   - closed:    Kopieren
 * The state stands in the row as a status field (the order window's `.be-status-field`).
 *
 * THREE RADIO TABS (`.be-radiotabs`, CSS only; the labels inside the container — a window lives
 * outside `.be-shell`): «Inhalt», «Empfänger <n>», «Versand». The radios are named `_tab` and
 * belong to the save form (`form=`): a save comes back on the same tab, and «dirty forms» skips a
 * `_…` field — switching a tab is no change.
 *
 * ONE FORM, ONE SAVE: the POST form wraps the content of «Inhalt» (title, subject, preheader, the
 * block editor — its hidden `blocks` input must stand inside); the source and its parameters on
 * «Empfänger» join it through `form=`. The live list and the recipients of a send stand OUTSIDE
 * that form (their search forms are GET forms of their own — no nested forms). From «geplant» on
 * the content is read-only: no editor, the preview shows it.
 *
 * Shared building blocks only: the kernel's block editor (`partials/blockEditor`, the content
 * editor's script and look), `partials/modalActions`, the standard lists, `data-copy` for the
 * placeholder chips. The preview is the real mail for one recipient in a SANDBOXED iframe
 * (`srcdoc`, empty `sandbox` — the outbox detail's way, ADR-053): no script, no form, no navigation.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var array{title: string, subject: string, preheader: string, blocks: array, source: string, params: array} $form
 * @var list<string> $errors
 * @var int    $tab
 * @var string $stamp
 * @var bool   $editable
 * @var array<string, list<array<string, mixed>>> $schemas
 * @var array<string, string> $types
 * @var \Z77\Shared\Content\DocumentReferences|null $documents
 * @var list<string> $placeholders
 * @var array<string, string> $sourceLabels
 * @var \Z77\Module\Newsletter\Source\RecipientSource|null $source
 * @var array<string, mixed>|null $live   the live list's context (a draft), null otherwise
 * @var array<string, mixed>|null $delivery the recipients of a send, null for a draft
 * @var \Z77\Module\Newsletter\Ui\SendStatus $status
 * @var array<string, string> $adminLinks
 * @var bool   $hasLinks
 * @var array<int, string> $choices  the preview's recipients, candidate index => «Name <email>»
 * @var int|null $pv
 * @var \Z77\Module\Newsletter\Mail\RenderedMail|null $preview
 * @var string $previewError
 * @var string $previewTo
 * @var bool   $window
 * @var string $windowWidth
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window   = !empty($window);
$id       = (int) $newsletter->getId();
$formId   = 'nl-form-' . $id;
$state    = $newsletter->getState();
$template = $newsletter->isTemplate();
$closed   = $newsletter->getClosedAt() !== null;
$title    = ($template ? 'Vorlage · ' : '') . $newsletter->getTitle();
$winAttr  = $window
    ? ' data-window="newsletter-edit" data-window-entity="newsletter:' . $id . '" data-window-title="' . e($title) . '"'
        . (!empty($windowWidth) ? ' data-window-width="' . e($windowWidth) . '"' : '')
    : '';
$open     = static fn(string $url, string $label, string $class = 'be-btn be-btn--ghost', string $hint = ''): string
    => '<a class="' . $class . '" href="' . e($url) . '" data-window-open="' . e($url) . '"' . ($hint !== '' ? ' title="' . e($hint) . '"' : '') . '>' . e($label) . '</a>';
$post     = static fn(string $action, string $label, string $class = 'be-btn be-btn--ghost', array $fields = []): string
    => '<form class="be-form__buttons" data-fetch-post="' . e($action) . '" style="display:inline-flex">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . implode('', array_map(static fn($k, $v) => '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">', array_keys($fields), $fields))
        . '<button type="submit" class="' . $class . '">' . e($label) . '</button></form>';

// The state in the action row: the order window's status field («STATUS ● Entwurf»).
$tones = ['draft' => '', 'template' => '', 'scheduled' => ' be-status-field--accent', 'sending' => ' be-status-field--accent',
    'aborted' => ' be-status-field--warn', 'sent' => ' be-status-field--good', 'closed' => ''];
$extra = '<span class="be-status-field' . ($tones[$status->state] ?? '') . '"><span class="be-status-field__label">Status</span><span class="be-status-field__dot"></span><span class="be-status-field__name">' . e($status->label) . '</span></span>';
$test  = $actionBase . '/test?id=' . $id . ($pv !== null ? '&pv=' . $pv : '');
if ($state === 'draft') {
    $extra .= $open($test, 'Testmail …', 'be-btn be-btn--ghost', 'Sofort eine Testmail an eine Adresse — mit den Daten des Empfängers der Vorschau');
    if (!$template) {
        $extra .= $open($actionBase . '/send?id=' . $id, 'Senden …', 'be-btn be-btn--confirm-open', 'Prüft alles und zeigt, an wen die Mail geht');
    }
} elseif ($state === 'scheduled') {
    $extra .= $post($actionBase . '/unschedule', 'Planung aufheben');
    $extra .= $post($actionBase . '/copy', 'Kopieren');
} elseif ($state === 'sending') {
    $extra .= $open($actionBase . '/confirm?op=abort&id=' . $id, 'Versand abbrechen …', 'be-btn be-btn--danger');
} else {
    if ($status->state === 'aborted' && !$closed) {
        $extra .= $post($actionBase . '/resume', 'Versand fortsetzen', 'be-btn be-btn--confirm');
    }
    $extra .= $post($actionBase . '/copy', 'Kopieren');
    if ($hasLinks && !$closed) {
        $extra .= $open($actionBase . '/links-until?id=' . $id, 'Links gültig bis …');
        $extra .= $open($actionBase . '/confirm?op=close&id=' . $id, 'Abschliessen …', 'be-btn be-btn--danger');
    }
}
$extra .= '<span class="z77-form-actions__spacer"></span>';

$tabs = [1 => 'Inhalt', 2 => 'Empfänger', 3 => 'Versand'];
$count = $live !== null ? (int) $live['included'] : ($state === 'draft' ? null : $status->total);
$part       = fn(string $name, array $context): string => $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/' . $name, $context, \Z77\Module\Newsletter\Ui\NewsletterLayout::NS);
$fieldValue = static fn(string $key): string => (string) ($form[$key] ?? '');
?>
<div class="be-list"<?= $winAttr ?>>
    <?= $this->partial('partials/modalActions', [
        'submit'      => $editable ? 'Speichern' : '',
        'submitAttrs' => ['form' => $formId],
        'extra'       => $extra,
        'cancel'      => $window ? 'Schliessen' : 'Zur Liste',
        'cancelHref'  => $window ? '' : $actionBase . '/list',
    ], 'Z77\\Shared') ?>
    <?php if (!$window): ?><h2 class="be-list__section-title"><?= e($title) ?></h2><?php endif; ?>

    <?php if ($errors !== []): ?>
    <div class="be-modal__alert be-modal__alert--error" role="alert" data-nl-errors>
        <strong>Nicht gespeichert:</strong>
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="be-radiotabs">
        <?php foreach ($tabs as $n => $label): ?>
        <input type="radio" class="be-radiotabs__radio" name="_tab" value="<?= $n ?>" form="<?= e($formId) ?>" id="nl-<?= $id ?>-tab-<?= $n ?>" data-tab="<?= $n ?>"<?= $n === $tab ? ' checked' : '' ?>>
        <?php endforeach; ?>
        <div class="be-viewtabs" role="group" aria-label="Abschnitte">
            <?php foreach ($tabs as $n => $label): ?>
            <label class="be-viewtabs__tab be-viewtabs__tab--for" for="nl-<?= $id ?>-tab-<?= $n ?>" data-tab="<?= $n ?>"><?= e($label) ?><?php if ($n === 2 && $count !== null): ?> <span class="be-list__cell--muted" data-nl-tabcount="<?= $id ?>"><?= $count ?></span><?php endif; ?></label>
            <?php endforeach; ?>
        </div>

        <?php /* ── 1 · Inhalt ─────────────────────────────────────────────────────── */ ?>
        <section class="be-radiotabs__panel" data-tab="1" aria-label="Inhalt">
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(22rem, 1fr));gap:var(--space-4);align-items:start">
                <form method="post" action="<?= e($actionBase . '/edit?id=' . $id) ?>" id="<?= e($formId) ?>" autocomplete="off" novalidate data-dirty="<?= $errors !== [] ? 'dirty' : 'clean' ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
                    <input type="hidden" name="stamp" value="<?= e($stamp) ?>">
                    <fieldset class="be-form__fieldset"<?= $editable ? '' : ' disabled' ?>>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= $id ?>-title">Titel <small>(nur intern, für die Liste)</small></label>
                            <input type="text" id="nl-<?= $id ?>-title" name="title" value="<?= e($fieldValue('title')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::TITLE_LENGTH ?>" required>
                        </div>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= $id ?>-subject">Betreff</label>
                            <input type="text" id="nl-<?= $id ?>-subject" name="subject" value="<?= e($fieldValue('subject')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::SUBJECT_LENGTH ?>">
                        </div>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= $id ?>-preheader">Vorschauzeile</label>
                            <input type="text" id="nl-<?= $id ?>-preheader" name="preheader" value="<?= e($fieldValue('preheader')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::PREHEADER_LENGTH ?>">
                        </div>
                    </fieldset>
                    <?php if ($editable): ?>
                    <div class="be-form__field be-form__field--full" data-help-key="placeholders">
                        <span class="be-form__label">Platzhalter</span>
                        <div>
                            <?php foreach ($placeholders as $name): ?>
                            <button type="button" class="badge badge--info" id="nl-<?= $id ?>-ph-<?= e($name) ?>" data-copy="#nl-<?= $id ?>-ph-<?= e($name) ?>" title="Kopieren — dann im Text einfügen">{<?= e($name) ?>}</button>
                            <?php endforeach; ?>
                            <small class="be-form__hint">ein Klick kopiert ihn</small>
                        </div>
                    </div>
                    <?= $this->partial('partials/blockEditor', [
                        'schemas'   => $schemas,
                        'types'     => $types,
                        'blocks'    => $form['blocks'],
                        'name'      => 'blocks',
                        'documents' => $documents,
                    ], 'Z77\\Shared') ?>
                    <?php else: ?>
                    <p class="be-form__hint">Der Inhalt ist ab «Geplant» eingefroren — rechts die Mail, wie sie hinausgeht. «Kopieren» macht einen neuen Entwurf daraus.</p>
                    <?php endif; ?>
                </form>

                <div data-nl-preview="<?= $id ?>">
                    <?php if ($choices !== []): ?>
                    <form method="get" action="<?= e($actionBase . '/edit') ?>" data-window-form="change" class="be-form__field">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="tab" value="1">
                        <label for="nl-<?= $id ?>-pv">Vorschau für</label>
                        <select id="nl-<?= $id ?>-pv" name="pv" data-help-key="preview">
                            <?php foreach ($choices as $index => $who): ?>
                            <option value="<?= (int) $index ?>"<?= $index === $pv ? ' selected' : '' ?>><?= e($who) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php endif; ?>
                    <?php if ($preview !== null): ?>
                    <div class="be-list__facts">
                        <div><span class="be-list__cell--muted">An:</span> <?= e($previewTo) ?></div>
                        <div><span class="be-list__cell--muted">Betreff:</span> <?= e($preview->subject) ?></div>
                        <?php if ($newsletter->getPreheader() !== ''): ?><div><span class="be-list__cell--muted">Vorschau:</span> <?= e($newsletter->getPreheader()) ?></div><?php endif; ?>
                    </div>
                    <iframe title="Vorschau der Mail" sandbox="" referrerpolicy="no-referrer" loading="lazy" style="display:block;width:100%;height:40rem;border:1px solid var(--be-line);border-radius:var(--radius-sm);background:#fff" srcdoc="<?= e($preview->html) ?>"></iframe>
                    <small class="be-form__hint">Die gespeicherte Fassung — nach «Speichern» neu.</small>
                    <?php elseif ($previewError !== ''): ?>
                    <div class="be-modal__alert" role="status"><?= e($previewError) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php /* ── 2 · Empfänger ──────────────────────────────────────────────────── */ ?>
        <section class="be-radiotabs__panel" data-tab="2" aria-label="Empfänger">
            <div class="be-form__grid">
                <div class="be-form__field" data-z77-field-wrapper>
                    <label for="nl-<?= $id ?>-source">Quelle</label>
                    <select id="nl-<?= $id ?>-source" name="source" form="<?= e($formId) ?>"<?= $editable ? '' : ' disabled' ?>>
                        <?php foreach ($sourceLabels as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $key === $form['source'] ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                        <?php if (!isset($sourceLabels[$form['source']])): ?>
                        <option value="<?= e($form['source']) ?>" selected>«<?= e($form['source']) ?>» (unbekannt)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <?php if ($source !== null): ?>
                <?= $part('_params', [
                    'fields'   => $source->parameters(),
                    'values'   => $form['params'],
                    'formId'   => $formId,
                    'prefix'   => 'nl-' . $id . '-p-',
                    'disabled' => !$editable,
                ]) ?>
                <?php endif; ?>
            </div>
            <?php if ($live !== null): ?>
            <?= $part('_live', $live) ?>
            <?php elseif ($template): ?>
            <p class="be-form__hint">Eine Vorlage hat keine Empfängerliste — Quelle und Parameter gehen in jeden Newsletter aus der Vorlage mit.</p>
            <?php else: ?>
            <p class="be-form__hint">Die Empfänger sind seit dem Versand eingefroren — wer was bekam, steht unter «Versand».</p>
            <?php endif; ?>
        </section>

        <?php /* ── 3 · Versand ────────────────────────────────────────────────────── */ ?>
        <section class="be-radiotabs__panel" data-tab="3" aria-label="Versand">
            <?= $part('_status', [
                'newsletter' => $newsletter,
                'status'     => $status,
                'adminLinks' => $adminLinks,
                'actionBase' => $actionBase,
            ]) ?>
            <?php if ($delivery !== null): ?>
            <?= $part('_delivery', $delivery) ?>
            <?php endif; ?>
        </section>
    </div>
</div>
