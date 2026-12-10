<?php
/**
 * The ⋮ context menu of the content area (core.js «context menu», owner 2026-10-22) — only the
 * items: no header, no action row; an item's `data-fetch-get` opens its dialog, `data-window-open`
 * its window. Two shapes (`ContentController::actionsAction()`, owner 2026-12-09 — board «Inhalte»
 * 5a):
 *
 *   - `$row` — a row of a CARD (one content in one language): «Bearbeiten» (the live copy),
 *     «Versionen (n) …» (the window, only when there are versions), «Variante anlegen»; per open
 *     variant «Variante <key> bearbeiten», «Vorschau der Variante öffnen», «Satz <key> veröffentlichen
 *     …» and, for ADMIN, «Variante <key> löschen …»; «Nach oben» / «Nach unten» (owner 2026-12-10,
 *     board «Inhalte-Karten» K5 — a form posting to the move endpoint: before the row above, after
 *     the row below; none on the first / last row and none during a search); «Löschen …» (the live
 *     copy, ADMIN). The edit and variant URLs carry the list state (`$listQuery`) so their answers
 *     draw the row as the cards show it;
 *   - `$version` — a row of the window «Versionen»: «Vorschau öffnen», «Wiederherstellen …»,
 *     «Löschen …» (ADMIN) — no edit: a version is history.
 *
 * «Löschen» only when the user may delete (ADMIN, access config — the item follows the same rule
 * the server enforces). Identity is (slug, language, variant) — variant '' = the live copy.
 *
 * @var \Z77\Module\Backend\Ui\Content\ContentEntry|null $row
 * @var array<string, string> $previews  variant key → website start page with ?preview=<key> (`$row`)
 * @var \Z77\Shared\Entities\Content|null $version
 * @var string $previewUrl  the version's preview (`$version`)
 * @var bool   $canDelete   the user may call confirm-delete/remove
 * @var array{up: ?string, down: ?string} $moves  the slugs above / below in the card (`$row`)
 * @var string $moveUrl     the move endpoint with the list state (`$row`)
 * @var string $listQuery   the list state as a query (`$row`)
 */
use Z77\Module\Backend\Ui\Content\ContentCards;
use Z77\Module\Backend\Ui\Content\ContentListing;
use Z77\Shared\Listing\ManualOrder;

$row      = $row ?? null;
$version  = $version ?? null;
$previews = $previews ?? [];
$moves    = $moves ?? ['up' => null, 'down' => null];
$tail     = ($listQuery ?? '') !== '' ? '&' . $listQuery : '';
$base     = '/backend/content/content/';
$ic       = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<?php if ($version !== null):
    $qs   = 'slug=' . rawurlencode($version->getSlug()) . '&language=' . rawurlencode($version->getLanguage())
          . '&variant=' . rawurlencode($version->getVariant());
    $name = ($version->getTitle() !== '' ? $version->getTitle() : $version->getSlug()) . ' · Version ' . ContentListing::versionSaved($version);
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($name) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($previewUrl ?? '') ?>" target="_blank" rel="noopener"><?= raw($ic('icon-eye')) ?> Vorschau öffnen</a>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($base . 'confirm-restore?' . $qs) ?>"><?= raw($ic('icon-upload')) ?> Wiederherstellen …</button>
    <?php if ($canDelete): ?>
    <button type="button" class="be-menu__item be-menu__item--danger" role="menuitem" data-fetch-get="<?= e($base . 'confirm-delete?' . $qs) ?>"><?= raw($ic('icon-trash')) ?> Löschen …</button>
    <?php endif; ?>
</div>
<?php elseif ($row !== null):
    $versions    = count($row->versions);
    $versionsUrl = ContentListing::VERSIONS_URL . '?slug=' . rawurlencode($row->slug) . '&language=' . rawurlencode($row->language);
    // «Nach oben» = before the row above, «Nach unten» = after the row below (ManualOrder: by neighbour).
    $shifts = array_filter([
        ['to' => $moves['up'], 'place' => ManualOrder::BEFORE, 'label' => 'Nach oben', 'icon' => 'icon-arrow-up'],
        ['to' => $moves['down'], 'place' => ManualOrder::AFTER, 'label' => 'Nach unten', 'icon' => 'icon-arrow-down'],
    ], static fn(array $shift): bool => $shift['to'] !== null);
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($row->title()) ?>»">
    <?php if ($row->live !== null): ?>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($base . 'edit?' . $row->query() . $tail) ?>"><?= raw($ic('icon-edit')) ?> Bearbeiten</button>
    <?php endif; ?>
    <?php if ($versions > 0): ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($versionsUrl) ?>" data-window-open="<?= e($versionsUrl) ?>" data-origin="region:<?= e(ContentCards::definition()->region()) ?>"><?= raw($ic('icon-file-text')) ?> Versionen (<?= $versions ?>) …</a>
    <?php endif; ?>
    <?php if ($row->live !== null): ?>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($base . 'create-variant?' . $row->query() . $tail) ?>"><?= raw($ic('icon-copy')) ?> Variante anlegen</button>
    <?php endif; ?>
    <?php foreach ($row->variantKeys() as $key): ?>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($base . 'edit?' . $row->query($key)) ?>"><?= raw($ic('icon-edit')) ?> Variante <?= e($key) ?> bearbeiten</button>
    <a class="be-menu__item" role="menuitem" href="<?= e($previews[$key] ?? '') ?>" target="_blank" rel="noopener"><?= raw($ic('icon-eye')) ?> Vorschau der Variante öffnen</a>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($base . 'confirm-publish?variant=' . rawurlencode($key)) ?>"><?= raw($ic('icon-upload')) ?> Satz <?= e($key) ?> veröffentlichen …</button>
    <?php if ($canDelete): ?>
    <button type="button" class="be-menu__item be-menu__item--danger" role="menuitem" data-fetch-get="<?= e($base . 'confirm-delete?' . $row->query($key)) ?>"><?= raw($ic('icon-trash')) ?> Variante <?= e($key) ?> löschen …</button>
    <?php endif; ?>
    <?php endforeach; ?>
    <?php foreach ($shifts as $shift): ?>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($moveUrl ?? ContentCards::MOVE_URL) ?>">
        <input type="hidden" name="key" value="<?= e($row->slug) ?>">
        <input type="hidden" name="to" value="<?= e($shift['to']) ?>">
        <input type="hidden" name="place" value="<?= e($shift['place']) ?>">
        <input type="hidden" name="focus" value="menu">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic($shift['icon'])) ?> <?= e($shift['label']) ?></button>
    </form>
    <?php endforeach; ?>
    <?php if ($canDelete && $row->live !== null): ?>
    <button type="button" class="be-menu__item be-menu__item--danger" role="menuitem" data-fetch-get="<?= e($base . 'confirm-delete?' . $row->query()) ?>"><?= raw($ic('icon-trash')) ?> Löschen …</button>
    <?php endif; ?>
</div>
<?php endif; ?>
