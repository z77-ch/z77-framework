<?php
/**
 * The NEWSLETTER WINDOW (ADR-047; the owner's boards «Newsletter · 1» sections 2–3 and «Newsletter ·
 * 2» section 1–2): mask `newsletter-edit`, record `newsletter:<id>`, the title in the title bar.
 *
 * ACTION ROW (ADR-049) first, the same on all three tabs — the tabs are sections of ONE window;
 * no «Schliessen» — the window's × closes (ADR-049 addendum 2026-12-08), as a page «Zur Liste»:
 *   - draft:     Speichern · Testmail … · Senden … (green: it opens the one confirmation)
 *   - template:  Speichern · Testmail …
 *   - scheduled: Planung aufheben · Kopieren
 *   - sending:   Versand abbrechen … (red outline)
 *   - aborted:   Versand fortsetzen (green) · Kopieren
 *   - sent:      Kopieren · Abschliessen … (red outline; only with recipient links, not closed) ·
 *                Links gültig bis … (idem)
 *   - closed:    Kopieren
 * The state stands in the row as a status field (the order window's `.be-status-field`).
 *
 * A NEW newsletter (`$isNew`, owner 2026-12-08 «Weg 1») is not written yet: the window shows a
 * transient draft (empty, a copy, from a template), its form posts to `add` with the build in the
 * hidden `_from` / `_copy` / `_fresh`, and the first «Speichern» writes it. Until then «Testmail …» and
 * «Senden …» are disabled («Erst nach dem ersten Speichern» — they act on a stored newsletter), the
 * tab «Versand» is left out, the «Senden» checkboxes of the live list wait, and the window carries no
 * `data-window-entity` (no record yet) but its own `data-nl-window="new-<hex>"` — every id, the form
 * and the tab count are keyed on that per-render key, so two new windows never collide. The save has
 * no `data-dirty-submit`: an untouched prefilled copy must be savable as it is; × on an untouched
 * new window closes without a question and nothing is left behind.
 *
 * THREE RADIO TABS (`.be-radiotabs`, CSS only; the labels inside the container — a window lives
 * outside `.be-shell`): «Inhalt», «Empfänger <n>», «Versand». The radios are named `_tab` and
 * belong to the save form (`form=`): a save comes back on the same tab, and «dirty forms» skips a
 * `_…` field — switching a tab is no change.
 *
 * ONE FORM, ONE SAVE: the POST form wraps the content of «Inhalt» (title, subject, preheader, the
 * block editor — its hidden `blocks` input must stand inside); the source and its parameters on
 * «Empfänger» join it through `form=` — they stand in the tab's fetch region (`_recipients`), which
 * follows them before a save (F-22). The live list and the recipients of a send stand OUTSIDE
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
 * @var array<int, list<array<string, mixed>>> $blockFaults a refused save: block index ⇒ its faults, shown at the fields
 * @var int    $tab
 * @var string $stamp
 * @var bool   $editable
 * @var array<string, list<array<string, mixed>>> $schemas
 * @var array<string, string> $types
 * @var \Z77\Shared\Content\DocumentReferences|null $documents
 * @var list<string> $placeholders
 * @var array<string, string> $sourceLabels
 * @var \Z77\Module\Newsletter\Source\RecipientSource|null $source
 * @var array<string, mixed> $recipients the tab «Empfänger» (`_recipients`)
 * @var array<string, mixed>|null $live   the live list's context (a draft), null otherwise
 * @var array<string, mixed>|null $delivery the recipients of a send, null for a draft
 * @var \Z77\Module\Newsletter\Ui\SendStatus $status
 * @var array<string, string> $adminLinks
 * @var bool   $hasLinks
 * @var string|null $pv     the preview's recipient by its key (`LiveList::keyOf()`)
 * @var string $pickUrl     «Empfänger wählen» for the preview, '' = nobody to choose from
 * @var \Z77\Module\Newsletter\Mail\RenderedMail|null $preview
 * @var string $previewError
 * @var string $previewTo
 * @var bool   $window
 * @var string $windowWidth
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 * @var string $dirtyBase  the posted `_dirty_base` echoed back (core.js «dirty forms»), '' on a GET
 * @var bool   $isNew      not written yet — the first «Speichern» creates it (`add`)
 * @var string $key        the DOM key: the id, or `new-<hex>` for a new window
 * @var array<string, string> $newQuery a new window's build (`from`, `copy`, `fresh`), [] otherwise
 * @var string $previewNote a quiet line above the preview ('' = none)
 */
$window   = !empty($window);
$isNew    = !empty($isNew);
$id       = (int) $newsletter->getId();
$key      = (string) ($key ?? $id);
$formId   = 'nl-form-' . $key;
$state    = $newsletter->getState();
$template = $newsletter->isTemplate();
$closed   = $newsletter->getClosedAt() !== null;
$title    = $isNew ? 'Neuer Newsletter' : ($template ? 'Vorlage · ' : '') . $newsletter->getTitle();
$winAttr  = $window
    ? ' data-window="newsletter-edit"' . ($isNew ? '' : ' data-window-entity="newsletter:' . $id . '"') . ' data-nl-window="' . e($key) . '" data-window-title="' . e($title) . '"'
        . (!empty($windowWidth) ? ' data-window-width="' . e($windowWidth) . '"' : '')
    : '';
$newQuery = $newQuery ?? [];
$formUrl  = $isNew ? $actionBase . '/add' : $actionBase . '/edit?id=' . $id;
// Before the first save there is no newsletter to test or send: the button waits, its title says
// why. `disabled` lets no pointer through (`.be-btn[disabled]`) — the span carries the title.
$waiting  = static fn(string $label, string $class): string
    => '<span title="Erst nach dem ersten Speichern" style="display:inline-flex"><button type="button" class="' . $class . '" disabled>' . e($label) . '</button></span>';
$open     = static fn(string $url, string $label, string $class = 'be-btn be-btn--ghost', string $hint = '', string $waits = ''): string
    => '<a class="' . $class . '" href="' . e($url) . '" data-window-open="' . e($url) . '"' . ($hint !== '' ? ' title="' . e($hint) . '"' : '')
        . ($waits !== '' ? ' data-dirty-locks="' . e($formId) . '" data-dirty-locks-title="' . e($waits) . '"' : '') . '>' . e($label) . '</a>';
$post     = static fn(string $action, string $label, string $class = 'be-btn be-btn--ghost', array $fields = []): string
    => '<form class="be-form__buttons" data-fetch-post="' . e($action) . '" style="display:inline-flex">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . implode('', array_map(static fn($k, $v) => '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">', array_keys($fields), $fields))
        . '<button type="submit" class="' . $class . '">' . e($label) . '</button></form>';

// «Kopieren» opens the copy UNSAVED in a new window over this one — written by its first «Speichern».
$copy  = $open($actionBase . '/add?from=copy&copy=' . $id, 'Kopieren', 'be-btn be-btn--ghost', 'Ein neuer Entwurf mit diesem Inhalt — erst «Speichern» legt ihn an');

// The state in the action row: the order window's status field («STATUS ● Entwurf»).
$tones = ['draft' => '', 'template' => '', 'scheduled' => ' be-status-field--accent', 'sending' => ' be-status-field--accent',
    'aborted' => ' be-status-field--warn', 'sent' => ' be-status-field--good', 'closed' => ''];
$extra = '<span class="be-status-field' . ($tones[$status->state] ?? '') . '"><span class="be-status-field__label">Status</span><span class="be-status-field__dot"></span><span class="be-status-field__name">' . e($status->label) . '</span></span>';
$test  = $actionBase . '/test?id=' . $id . ($pv !== null ? '&pv=' . rawurlencode($pv) : '');
if ($isNew) {
    $extra .= $waiting('Testmail …', 'be-btn be-btn--ghost');
    $extra .= $waiting('Senden …', 'be-btn be-btn--confirm-open');
} elseif ($state === 'draft') {
    // Both act on the SAVED newsletter: while the window holds unsaved changes they wait
    // (core.js `data-dirty-locks`, owner 2026-12-08); the server checks the stored state anyway.
    $extra .= $open($test, 'Testmail …', 'be-btn be-btn--ghost', 'Sofort eine Testmail an eine Adresse — mit den Daten des Empfängers der Vorschau',
        'Erst speichern — die Testmail zeigt den gespeicherten Stand');
    if (!$template) {
        $extra .= $open($actionBase . '/send?id=' . $id, 'Senden …', 'be-btn be-btn--confirm-open', 'Prüft alles und zeigt, an wen die Mail geht',
            'Erst speichern — gesendet wird der gespeicherte Stand');
    }
} elseif ($state === 'scheduled') {
    $extra .= $post($actionBase . '/unschedule', 'Planung aufheben');
    $extra .= $copy;
} elseif ($state === 'sending') {
    $extra .= $open($actionBase . '/confirm?op=abort&id=' . $id, 'Versand abbrechen …', 'be-btn be-btn--danger');
} else {
    if ($status->state === 'aborted' && !$closed) {
        $extra .= $post($actionBase . '/resume', 'Versand fortsetzen', 'be-btn be-btn--confirm');
    }
    $extra .= $copy;
    if ($hasLinks && !$closed) {
        $extra .= $open($actionBase . '/links-until?id=' . $id, 'Links gültig bis …');
        $extra .= $open($actionBase . '/confirm?op=close&id=' . $id, 'Abschliessen …', 'be-btn be-btn--danger');
    }
}
$extra .= '<span class="z77-form-actions__spacer"></span>';

// A new newsletter has no «Versand» yet — the tab appears with the first save.
$tabs = $isNew ? [1 => 'Inhalt', 2 => 'Empfänger'] : [1 => 'Inhalt', 2 => 'Empfänger', 3 => 'Versand'];
// The tab count is the count line's number (`_count`): the live list as the region shows it — none
// where the region shows a refusal instead of a list. The region follows its fields; its answer
// replaces `[data-nl-tabcount]` too (`recipientsAction`, owner 2026-12-08).
$count = $live !== null ? ($live['problems'] === [] ? (int) $live['included'] : null) : ($state === 'draft' ? null : $status->total);
$part       = fn(string $name, array $context): string => $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/' . $name, $context, \Z77\Module\Newsletter\Ui\NewsletterLayout::NS);
$fieldValue = static fn(string $key): string => (string) ($form[$key] ?? '');

// What a refused save marks on «Inhalt»: the empty title and the fields of the blocks. «n Fehler»
// goes to the first (the block editor's script to the first inside the blocks).
$blockFaults  = $blockFaults ?? [];
$titleMissing = $errors !== [] && $fieldValue('title') === '';
$refused      = ['count' => (int) $titleMissing + array_sum(array_map('count', $blockFaults)),
    'target' => 'nl-' . $key . ($titleMissing ? '-title' : '-blocks')];
?>
<div class="be-list"<?= $winAttr ?>>
    <?= $this->partial('partials/modalActions', [
        'submit'      => $editable ? 'Speichern' : '',
        'submitAttrs' => ['form' => $formId],
        'extra'       => $extra,
        'errors'      => $refused,
        'cancel'      => $window ? '' : 'Zur Liste',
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
        <input type="radio" class="be-radiotabs__radio" name="_tab" value="<?= $n ?>" form="<?= e($formId) ?>" id="nl-<?= e($key) ?>-tab-<?= $n ?>" data-tab="<?= $n ?>"<?= $n === $tab ? ' checked' : '' ?>>
        <?php endforeach; ?>
        <div class="be-viewtabs" role="group" aria-label="Abschnitte">
            <?php foreach ($tabs as $n => $label): ?>
            <label class="be-viewtabs__tab be-viewtabs__tab--for" for="nl-<?= e($key) ?>-tab-<?= $n ?>" data-tab="<?= $n ?>"><?= e($label) ?><?php if ($n === 2 && ($live !== null || $count !== null)): ?><?= $part('_tabcount', ['newsletter' => $newsletter, 'key' => $key, 'count' => $count]) ?><?php endif; ?></label>
            <?php endforeach; ?>
        </div>

        <?php /* ── 1 · Inhalt ─────────────────────────────────────────────────────── */ ?>
        <section class="be-radiotabs__panel" data-tab="1" aria-label="Inhalt">
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(22rem, 1fr));gap:var(--space-4);align-items:start">
                <form method="post" action="<?= e($formUrl) ?>" id="<?= e($formId) ?>" autocomplete="off" novalidate data-dirty="clean">
                    <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
                    <?php if ($isNew): ?>
                    <?php /* The build the window was opened from — the POST builds the same draft again. */ ?>
                    <input type="hidden" name="_from" value="<?= e($newQuery['from'] ?? 'empty') ?>">
                    <input type="hidden" name="_copy" value="<?= e($newQuery['copy'] ?? '') ?>">
                    <input type="hidden" name="_fresh" value="<?= e($newQuery['fresh'] ?? '') ?>">
                    <?php else: ?>
                    <input type="hidden" name="stamp" value="<?= e($stamp) ?>">
                    <?php endif; ?>
                    <?php /* ONE grid for every part of the content: its gap spaces the fields, the
                        placeholder chips and the block editor alike (owner 2026-12-08 — the
                        chips' label stood on the field above it, outside the fieldset's gap). */ ?>
                    <fieldset class="be-form__fieldset"<?= $editable ? '' : ' disabled' ?>>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= e($key) ?>-title">Titel</label>
                            <input type="text" id="nl-<?= e($key) ?>-title" name="title" value="<?= e($fieldValue('title')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::TITLE_LENGTH ?>" required<?= $titleMissing ? ' aria-invalid="true"' : '' ?>>
                            <?php if ($titleMissing): ?><small class="be-form__field-error" data-z77-field-error>Der Titel fehlt.</small><?php endif; ?>
                        </div>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= e($key) ?>-subject">Betreff</label>
                            <input type="text" id="nl-<?= e($key) ?>-subject" name="subject" value="<?= e($fieldValue('subject')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::SUBJECT_LENGTH ?>">
                        </div>
                        <div class="be-form__field" data-z77-field-wrapper>
                            <label for="nl-<?= e($key) ?>-preheader">Kurztext neben dem Betreff</label>
                            <input type="text" id="nl-<?= e($key) ?>-preheader" name="preheader" value="<?= e($fieldValue('preheader')) ?>" maxlength="<?= \Z77\Module\Newsletter\Entities\Newsletter::PREHEADER_LENGTH ?>">
                        </div>
                    <?php if ($editable): ?>
                    <div class="be-form__field be-form__field--full" data-help-key="placeholders">
                        <span class="be-form__label">Platzhalter</span>
                        <div>
                            <?php foreach ($placeholders as $name): ?>
                            <button type="button" class="badge badge--info" id="nl-<?= e($key) ?>-ph-<?= e($name) ?>" data-copy="#nl-<?= e($key) ?>-ph-<?= e($name) ?>" title="Kopieren — dann im Text einfügen">{<?= e($name) ?>}</button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?= $this->partial('partials/blockEditor', [
                        'schemas'      => $schemas,
                        'types'        => $types,
                        'descriptions' => $descriptions ?? [],
                        'blocks'       => $form['blocks'],
                        'name'         => 'blocks',
                        'documents'    => $documents,
                        'faults'       => $blockFaults,
                        'id'           => $blockFaults !== [] ? 'nl-' . $key . '-blocks' : '',
                    ], 'Z77\\Shared') ?>
                    <?php else: ?>
                    <p class="be-form__hint">Der Inhalt ist ab «Geplant» eingefroren.</p>
                    <?php endif; ?>
                    </fieldset>
                </form>

                <div data-nl-preview="<?= e($key) ?>" class="be-sticky-pane">
                    <?php if ($pickUrl !== ''): ?>
                    <?php /* «Empfänger wählen» writes `pv` (`set-value`); its `change` loads the window again for
                        that person. The preview renders the SAVED state: field and link wait while the form holds
                        unsaved changes (core.js `data-dirty-locks`, owner 2026-12-08) — a choice made
                        in a picker that was already open then changes nothing and loses nothing. */ ?>
                    <form method="get" action="<?= e($actionBase . ($isNew ? '/add' : '/edit')) ?>" data-window-form="change" class="be-form__field" data-help-key="preview">
                        <?php foreach ($isNew ? $newQuery : ['id' => (string) $id] as $qName => $qValue): ?>
                        <input type="hidden" name="<?= e($qName) ?>" value="<?= e($qValue) ?>">
                        <?php endforeach; ?>
                        <input type="hidden" name="tab" value="1">
                        <input type="hidden" id="nl-<?= e($key) ?>-pv" name="pv" value="<?= e((string) $pv) ?>" autocomplete="off" data-dirty-locks="<?= e($formId) ?>">
                        <span class="be-form__label">Mail anzeigen für</span>
                        <span class="be-customer">
                            <span class="be-customer__who"><strong class="be-customer__name"><?= e($previewTo) ?></strong></span>
                            <a class="be-customer__change" href="<?= e($pickUrl) ?>" data-window-open="<?= e($pickUrl) ?>" data-dirty-locks="<?= e($formId) ?>" data-dirty-locks-title="Erst speichern — die Vorschau zeigt den gespeicherten Stand">Empfänger wechseln</a>
                        </span>
                    </form>
                    <?php endif; ?>
                    <?php if (!empty($previewNote)): ?>
                    <p class="be-form__hint" data-nl-preview-note><?= e($previewNote) ?></p>
                    <?php endif; ?>
                    <?php if ($preview !== null): ?>
                    <div class="be-list__facts">
                        <div><span class="be-list__cell--muted">An:</span> <?= e($previewTo) ?></div>
                        <div><span class="be-list__cell--muted">Betreff:</span> <?= e($preview->subject) ?></div>
                        <?php if ($newsletter->getPreheader() !== ''): ?><div><span class="be-list__cell--muted">Kurztext:</span> <?= e($newsletter->getPreheader()) ?></div><?php endif; ?>
                    </div>
                    <iframe class="be-sticky-pane__fill" title="Vorschau der Mail" sandbox="" referrerpolicy="no-referrer" loading="lazy" style="display:block;width:100%;border:1px solid var(--be-line);border-radius:var(--radius-sm);background:#fff" srcdoc="<?= e($preview->html) ?>"></iframe>
                    <?php elseif ($previewError !== ''): ?>
                    <div class="be-modal__alert" role="status"><?= e($previewError) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php /* ── 2 · Empfänger ──────────────────────────────────────────────────── */ ?>
        <section class="be-radiotabs__panel" data-tab="2" aria-label="Empfänger">
            <?= $part('_recipients', $recipients) ?>
        </section>

        <?php /* ── 3 · Versand ────────────────────────────────────────────────────── */ ?>
        <?php if (!$isNew): ?>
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
        <?php endif; ?>
    </div>
</div>
