<?php
/**
 * «Versionen — <Titel> (<slug> · <LANG>)» (`ContentController::versionsAction()`, owner 2026-12-09:
 * board «Inhalte» 5b, F2 — the versions out of the list, into a window per content). Fetched it is
 * a WINDOW (ADR-047, mask `content-versions`, centred, 46rem); without the script the same markup
 * is a page. × closes — no action row: there is nothing to save (ADR-049 addendum 2026-12-08).
 *
 * The state line names the live copy's last save. Below a STANDARD LIST (listing.md,
 * `ContentListing::versionsDefinition()`): «Gespeichert» sorts (newest first), «von» searches and
 * sorts, «Blöcke»; 50 per page, a fetch region inside the window. The extras `slug` and `language`
 * name the content, so every link and the search form carry it. Each version row leads with ⋮ —
 * the version actions the list rows offered until 2026-12-09: «Vorschau öffnen», «Wiederherstellen
 * …», «Löschen …» (ADMIN). No switch: a version is history. A list inside a window: no «Spalten»
 * (table rule 7, a named exception). A version row is `data-entity="content:<slug>.<lang>.<key>"`,
 * so a delete removes it in place.
 *
 * @var \Z77\Module\Backend\Ui\Content\ContentEntry $entry
 * @var list<\Z77\Shared\Entities\Content> $versions  the page, filtered and sorted
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var bool $window
 */
use Z77\Module\Backend\Ui\Content\ContentListing;

$window  = !empty($window);
$listUrl = ContentListing::VERSIONS_URL;
$title   = 'Versionen: ' . $entry->title() . ' (' . $entry->slug . ' · ' . strtoupper($entry->language) . ')';
$winAttr = $window
    ? ' data-window="content-versions" data-window-entity="content:' . e($entry->id()) . '" data-window-title="' . e($title) . '" data-window-width="46rem"'
    : '';
$live    = $entry->live;
$saved   = $live !== null ? ContentListing::when($live->getChangedAt()) : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <?php if (!$window): ?>
    <div class="be-list__section">
        <h2 class="be-list__section-title"><?= e($title) ?></h2>
    </div>
    <?php endif; ?>
    <div class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
        <p class="be-modal__alert be-modal__alert--info"><?php if ($live === null): ?>Keine Live-Fassung. «Wiederherstellen» macht eine Version wieder live.<?php elseif ($saved !== ''): ?>Live: gespeichert <?= e($saved) ?><?= $live->getChangedBy() !== '' ? ' von ' . e($live->getChangedBy()) : '' ?><?php else: ?>Live: älterer Stand ohne Angabe<?php endif; ?></p>
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Versionen"><?= $paging->total ?></span>
        </div>
        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
        <div class="be-list__frame">
            <div class="be-list__table" style="<?= e($definition->style()) ?>" data-entity-list="content-version">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($versions as $version):
                    $qs    = 'slug=' . rawurlencode($version->getSlug()) . '&language=' . rawurlencode($version->getLanguage())
                           . '&variant=' . rawurlencode($version->getVariant());
                    $when  = ContentListing::versionSaved($version);
                    $by    = $version->getChangedBy();
                ?>
                <div class="be-list__item" data-entity="content:<?= e($version->getSlug() . '.' . $version->getLanguage() . '.' . $version->getVariant()) ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="<?= e('Aktionen: Version «' . $when . '»') ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="/backend/content/content/actions?<?= e($qs) ?>">⋮</button></span>
                        <span class="be-list__cell be-list__cell--mono"><?= e($when) ?></span>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_by')) ?>"><?= $by !== '' ? e($by) : '<span class="be-list__cell--muted">älterer Stand</span>' ?></label>
                        <span class="be-list__cell be-list__cell--num"><?= count($version->getBlocks()) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($versions === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Keine Version gefunden.' : 'Noch keine Version.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $listUrl . '?' . $state->query(['page' => $p]),
            'unit'        => 'Versionen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
