<?php
/**
 * «Aus Vorlage …» / «Aus Newsletter …» of the action cell — a chooser WINDOW over the list (mask
 * `newsletter-choose`, a click outside closes it: nothing is typed here). The newest 50 rows (a
 * template: the templates; a newsletter: the sent ones, then the drafts); «Übernehmen» POSTs
 * `from=copy` to `create` — a new draft with the content, the source and its parameters copied,
 * the title new — and the new draft opens as a window.
 *
 * @var string $kind  template | newsletter
 * @var list<\Z77\Module\Newsletter\Entities\Newsletter> $rows
 * @var array<string, string> $sourceLabels
 * @var bool $window
 * @var string $origin
 * @var string $actionBase
 */
$window  = !empty($window);
$title   = $kind === 'template' ? 'Neuer Newsletter aus Vorlage' : 'Neuer Newsletter aus Newsletter';
$winAttr = $window ? ' data-window="newsletter-choose" data-window-title="' . e($title) . '" data-window-width="48rem" data-window-dismiss' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <div class="be-list__section">
        <?= $this->partial('partials/modalActions', [
            'submit'     => '',
            'cancel'     => $window ? 'Schliessen' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/list',
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?><h2 class="be-list__section-title"><?= e($title) ?></h2><?php endif; ?>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $kind === 'template' ? 'Noch keine Vorlage — im ⋮ eines Newsletters «Als Vorlage speichern».' : 'Noch kein Newsletter.' ?></p>
        <?php else: ?>
        <div class="be-list__frame">
            <div class="be-list__table" style="--be-list-cols: 7.5rem minmax(10rem, 1.4fr) minmax(10rem, 2fr) 9rem; --be-list-cols-sm: 7.5rem minmax(10rem, 1fr) 9rem; --be-list-cols-xs: 7.5rem minmax(8rem, 1fr)">
                <div class="be-list__head" role="row">
                    <span class="be-list__col"></span>
                    <span class="be-list__col">Titel</span>
                    <span class="be-list__col" data-priority="3">Betreff</span>
                    <span class="be-list__col" data-priority="2">Empfänger</span>
                </div>
                <?php foreach ($rows as $row): ?>
                <div class="be-list__item">
                    <div class="be-list__row">
                        <span class="be-list__cell">
                            <form data-fetch-post="<?= e($actionBase) ?>/create">
                                <input type="hidden" name="from" value="copy">
                                <input type="hidden" name="copy" value="<?= (int) $row->getId() ?>">
                                <input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>">
                                <button type="submit" class="be-btn be-btn--primary be-btn--sm">Übernehmen</button>
                            </form>
                        </span>
                        <span class="be-list__cell"><?= e($row->getTitle()) ?></span>
                        <span class="be-list__cell" data-priority="3"><?= e($row->getSubject()) ?></span>
                        <span class="be-list__cell" data-priority="2"><?= e($sourceLabels[$row->getSourceKey()] ?? $row->getSourceKey()) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
