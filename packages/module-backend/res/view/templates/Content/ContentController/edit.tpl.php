<?php
/** @var \Z77\Shared\Entities\Content $content */
/** @var bool $isNew */
/** @var array<int,string> $knownTypes */
/** @var array<string,array<int,array<string,mixed>>> $schemas  type => field descriptors */
/** @var \Z77\Shared\Content\Blueprint|null $blueprint  fixed slots (ADR-044), null = free block stream */
/** @var array<string,array<string,mixed>> $actions  project actions for `action:` links */
/** @var string $entityCsrf */
/** @var string $entityHash  optimistic lock: hash of the state this form was rendered from */
/** @var \Z77\Persistence\Validation\EntityValidator $validator */
/** @var string $rawBlocks */
/** @var array{key:string, type:string, label:string}|null $slot  slot mode (ADR-045 §4, ContentController::slotAction): only this slot, no metadata */
/** @var string $slotUrl     slot mode: where the form posts */
/** @var string $slotTarget  slot mode: the preview set a save creates the document in ('' = the document shown) */
/** @var \Z77\Shared\Content\DocumentReferences|null $documents  the asset store behind `document` fields (ContentExtensions) */

// Slot mode is the page editor in an iframe: one slot card, no title/active/slug
// fields (they are not the page's text), cancel tells the parent window.
$slot       = $slot ?? null;
$slotUrl    = $slotUrl ?? '';
$slotTarget = $slotTarget ?? '';

$fieldError = function (string $name) use ($validator): string {
    return $validator->hasFieldError($name)
        ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
        : '';
};
?>
<form <?= $slot !== null ? 'class="ce-slot" data-fetch-post="' . e($slotUrl) . '"' : 'data-fetch-post' ?>>
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <input type="hidden" name="entity_hash" value="<?= e($entityHash) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <?php if ($slot !== null): ?>
        <h2 class="be-modal__title">Bearbeiten: <?= e($slot['label']) ?></h2>
        <?php else: ?>
        <h2 class="be-modal__title"><?= $isNew ? 'Neuer Inhalt' : 'Inhalt bearbeiten' ?></h2>
        <?php endif; ?>
        <span class="be-lang-tag" title="Bearbeitungssprache"><?= e(strtoupper($content->getLanguage())) ?></span>
        <?php if ($slotTarget !== ''): ?>
        <span class="be-lang-tag" title="Die Live-Fassung bleibt unverändert — die Änderung erscheint erst nach «Satz veröffentlichen» live">speichert in Variante <?= e($slotTarget) ?></span>
        <?php elseif (!$content->isLive()): ?>
        <span class="be-lang-tag" title="Variante — erscheint erst nach «Satz veröffentlichen» live">Variante <?= e($content->getVariant()) ?></span>
        <?php endif; ?>
        <?php
        // The live copy's last save (ADR-045); saving keeps it as a version.
        $savedAt = '';
        try {
            $savedAt = ($content->isLive() && $slotTarget === '' && $content->getChangedAt() !== '') ? (new DateTimeImmutable($content->getChangedAt()))->format('d.m.Y H:i') : '';
        } catch (Exception) {
        }
        ?>
        <?php if ($savedAt !== ''): ?>
        <small class="be-form__hint" title="Beim Speichern wird dieser Stand als Version gesichert">zuletzt gespeichert <?= e($savedAt) ?><?= $content->getChangedBy() !== '' ? ' von ' . e($content->getChangedBy()) : '' ?></small>
        <?php endif; ?>
    </div>
    <?php
    // ONE fixed action row under the header (ADR-049 revision 2026-10-10) — this is the one
    // long form of the area, so «Speichern» must not wait at the end of the block list.
    // «n Fehler» jumps to the first invalid field that has an input of its own (slug, title);
    // a blocks error is shown in place by the alert at the top of the body.
    $invalid = [];
    foreach (['slug' => 'content-slug', 'title' => 'content-title', 'language' => '', 'blocks' => ''] as $name => $id) {
        if ($validator->hasFieldError($name)) {
            $invalid[$name] = $id;
        }
    }
    $firstTarget = (string)(array_values(array_filter($invalid))[0] ?? '');
    // Slot mode (page editor in an iframe): cancel asks the parent window (slot.js), never
    // the shell popup — so no `data-popup-close`, the cancel goes in as `extra`.
    echo $this->partial('partials/modalActions', [
        'submit' => 'Speichern',
        'cancel' => $slot !== null ? '' : 'Schliessen',
        'extra'  => $slot !== null ? '<span class="z77-form-actions__spacer"></span><span class="z77-form-actions__sep" aria-hidden="true"></span><button type="button" class="be-btn be-btn--quiet" data-ce-slot-close>Schliessen</button>' : '',
        'errors' => ['count' => count($invalid), 'target' => $firstTarget],
    ], 'Z77\\Shared');
    ?>
    <div class="be-modal__body">
        <?php if ($validator->hasErrors()): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php if ($validator->hasStateConflict()): ?>
                <?php foreach ($validator->getErrors() as $error): ?>
                <div><?= e($error) ?></div>
                <?php endforeach; ?>
                <?php if ($slot !== null): ?>
                <a class="be-btn be-btn--ghost be-btn--sm" style="margin-top:.5rem" href="<?= e($slotUrl) ?>">Neu laden</a>
                <?php else: ?>
                <button type="button" class="be-btn be-btn--ghost be-btn--sm" style="margin-top:.5rem"
                        data-fetch-get="/backend/content/content/edit?slug=<?= e(urlencode($content->getSlug())) ?>&amp;language=<?= e(urlencode($content->getLanguage())) ?>&amp;variant=<?= e(urlencode($content->getVariant())) ?>">Neu laden</button>
                <?php endif; ?>
            <?php else: ?>
                Bitte überprüfe die markierten Eingaben.
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($slot === null): ?>
        <div class="be-modal__switches">
            <label class="be-switch">
                <input type="checkbox" class="be-switch__input" name="active" value="1"<?= $content->isActive() ? ' checked' : '' ?>>
                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                <span class="be-switch__label">Aktiv <small>(inaktiver Inhalt wird im Frontend nicht gerendert)</small></span>
            </label>
        </div>

        <div class="be-form__grid" style="grid-template-columns:1fr 1fr">
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Slug</label>
                <input type="text" id="content-slug" name="slug" value="<?= e($content->getSlug()) ?>" required autocomplete="off"
                       placeholder="z.B. home" <?= $isNew ? '' : 'disabled' ?>
                       aria-invalid="<?= $validator->hasFieldError('slug') ? 'true' : 'false' ?>">
                <?= raw($fieldError('slug')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Sprache</label>
                <input type="text" name="language" value="<?= e($content->getLanguage()) ?>" autocomplete="off" disabled
                       aria-invalid="<?= $validator->hasFieldError('language') ? 'true' : 'false' ?>">
                <small class="be-form__hint"><?= $isNew ? 'Folgt der Bearbeitungssprache' : 'Sprache ist unveränderlich' ?></small>
                <?= raw($fieldError('language')) ?>
            </div>
        </div>

        <div class="be-form__field" data-z77-field-wrapper>
            <label>Titel</label>
            <input type="text" id="content-title" name="title" value="<?= e($content->getTitle()) ?>" required autocomplete="off"
                   aria-invalid="<?= $validator->hasFieldError('title') ? 'true' : 'false' ?>">
            <?= raw($fieldError('title')) ?>
        </div>
        <?php endif; ?>

        <div class="be-form__field" data-z77-field-wrapper>
            <?php if ($slot === null): ?>
            <label>Blöcke</label>
            <?php endif; ?>
            <?php if ($validator->hasFieldError('blocks')): ?>
                <?= raw($fieldError('blocks')) ?>
            <?php endif; ?>

            <?php if ($blueprint !== null && $slot === null): ?>
            <small class="be-form__hint">Feste Struktur: Abschnitte können hier nicht hinzugefügt, entfernt oder verschoben werden.</small>
            <?php endif;
            // The editor itself: the shared block-editor markup (ADR-062). Fixed mode = the
            // blueprint's rows; slot mode passes only that slot's card (orphans are not the
            // page's text).
            $editorRows = null;
            if ($blueprint !== null) {
                $editorRows = [];
                foreach ($blueprint->arrange($content->getBlocks(), $schemas) as $row) {
                    if ($slot === null || ($row['slot']['key'] ?? null) === $slot['key']) {
                        $editorRows[] = $row;
                    }
                }
            }
            echo $this->partial('partials/blockEditor', [
                'schemas'   => $schemas,
                'types'     => array_combine($knownTypes, $knownTypes),
                'blocks'    => $content->getBlocks(),
                'rows'      => $editorRows,
                'name'      => 'blocks',
                'actions'   => $actions,
                'documents' => $documents ?? null,
            ], 'Z77\\Shared'); ?>
        </div>
    </div>
</form>
