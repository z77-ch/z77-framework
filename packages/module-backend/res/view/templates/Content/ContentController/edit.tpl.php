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
/** @var string $documentScope  the page whose areas the media fields name, '' while the server knows none (`ContentController::documentScope()`) */
/** @var array<string,string> $groups  the configured groups, key → label (`backendConfig['contentGroups']`); empty/unset = no field */
/** @var array<int, list<string|array<string, mixed>>> $blockFaults  a refused save: block index ⇒ its faults (`ContentValidator::blockFaults()`) */
/** @var string $group  the content's group key — kept per slug, the same in every language (`ContentGroup`); '' = none */

// Labels only (backend-screen.md §5, hint sweep 2026-12-08): «Aktiv», the language and the fixed
// structure are explained in `edit.help`; «Feste Struktur» stays as the state line in place of
// the add / move controls a free block stream has.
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
        <span class="be-lang-tag" title="Die Live-Fassung bleibt unverändert. Die Änderung erscheint erst nach «Satz veröffentlichen» live">speichert in Variante <?= e($slotTarget) ?></span>
        <?php elseif (!$content->isLive()): ?>
        <span class="be-lang-tag" title="Variante: erscheint erst nach «Satz veröffentlichen» live">Variante <?= e($content->getVariant()) ?></span>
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
    // «n Fehler» jumps to the first invalid field; of the blocks that is the block editor, whose
    // script goes to its first fault (partials/blockEditor `id`). Each refused block field counts.
    $blockFaults = $blockFaults ?? [];
    $invalid     = [];
    foreach (['slug' => 'content-slug', 'title' => 'content-title', 'group' => 'content-group', 'language' => '', 'blocks' => 'content-blocks'] as $name => $id) {
        if ($validator->hasFieldError($name)) {
            $invalid[$name] = $id;
        }
    }
    $errorCount  = count($invalid) + max(0, array_sum(array_map('count', $blockFaults)) - 1);
    $firstTarget = (string)(array_values(array_filter($invalid))[0] ?? '');
    // No «Schliessen» (ADR-049 addendum 2026-12-08): the shell popup closes with its ×, the
    // slot mode (page editor in an iframe) with the × of the page's editor layer (content-edit.js);
    // Esc in the iframe asks the parent window to close it (slot.js).
    echo $this->partial('partials/modalActions', [
        'submit' => 'Speichern',
        'errors' => ['count' => $errorCount, 'target' => $firstTarget],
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
                <span class="be-switch__label">Aktiv</span>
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
                <?= raw($fieldError('language')) ?>
            </div>
        </div>

        <div class="be-form__field" data-z77-field-wrapper>
            <label>Titel</label>
            <input type="text" id="content-title" name="title" value="<?= e($content->getTitle()) ?>" required autocomplete="off"
                   aria-invalid="<?= $validator->hasFieldError('title') ? 'true' : 'false' ?>">
            <?= raw($fieldError('title')) ?>
        </div>
        <?php if (!empty($groups)):
            // «Gruppe» (owner 2026-12-09, board «Inhalte» 5d, F7): a choice from the configured list
            // (`backendConfig['contentGroups']`), '' = no group; what the groups mean is the help's.
            // The group is the CONTENT's (per slug, every language — owner 2026-12-09); only the
            // live copy's dialog offers it, a variant's has no field (the controller passes no list).
            // Without a configured list the field is not rendered (and the stored group stays).
        ?>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="content-group">Gruppe</label>
            <select id="content-group" name="group" aria-invalid="<?= $validator->hasFieldError('group') ? 'true' : 'false' ?>">
                <option value="">ohne Gruppe</option>
                <?php foreach ($groups as $groupKey => $groupLabel): ?>
                <option value="<?= e($groupKey) ?>"<?= ($group ?? '') === (string) $groupKey ? ' selected' : '' ?>><?= e($groupLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <?= raw($fieldError('group')) ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <div class="be-form__field" data-z77-field-wrapper>
            <?php if ($slot === null): ?>
            <label>Blöcke</label>
            <?php endif; ?>
            <?php if ($validator->hasFieldError('blocks')): ?>
                <?= raw($fieldError('blocks')) ?>
            <?php endif; ?>

            <?php if ($blueprint !== null && $slot === null): ?>
            <small class="be-form__hint">Feste Struktur</small>
            <?php endif;
            // The editor itself: the shared block-editor markup (ADR-062). Fixed mode = the
            // blueprint's rows; slot mode passes only that slot's card (orphans are not the
            // page's text).
            $editorRows = null;
            if ($blueprint !== null) {
                $editorRows = [];
                foreach ($blueprint->arrange($content->getBlocks(), $schemas) as $index => $row) {
                    if ($slot === null || ($row['slot']['key'] ?? null) === $slot['key']) {
                        $editorRows[$index] = $row;   // the key stays: the faults name a block by it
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
                'documentScope' => $documentScope ?? '',
                'faults'    => $blockFaults,
                'id'        => $validator->hasFieldError('blocks') ? 'content-blocks' : '',
            ], 'Z77\\Shared'); ?>
        </div>
    </div>
</form>
