<?php
/**
 * One row of a card of Webseiten › Inhalte — ONE content in the editing language (owner 2026-12-10,
 * board «Inhalte-Karten» K3–K5; {@see \Z77\Module\Backend\Ui\Content\ContentEntry}). The single
 * place that renders it: the card loops over it (`partials/cardListCard`), the switch, a save and
 * «Variante anlegen» answer with it (`FetchResponse::replaceRow()`, FETCH-ROW-001; K16). The node
 * carries `data-entity="content:<slug>.<lang>"` — the live copy's entity-CSRF key — and
 * `data-row-key="<slug>"`, the key of a move (core.js «rows», `data-rows-post`).
 *
 * The leading cells (backend-screen.md §4 rule 5, the card list's exception names the grip):
 *
 *   - the grip ⠿ (`partials/cardGrip`) — only while the card can be ordered (`$sortable`: no
 *     search; hidden on a phone by CSS);
 *   - «Aktiv»: the switch of the LIVE copy (`data-fetch-toggle`; every switch is a live save and
 *     keeps a version, ADR-045). A content without a live copy has an empty cell;
 *   - ⋮ opens the row's CONTEXT MENU (`data-menu-open` → `actions`: «Bearbeiten», «Versionen (n) …»,
 *     «Variante anlegen», the open variants' entries, «Nach oben» / «Nach unten», «Löschen …»).
 *
 * Then the data (K3, changed 2026-12-11 by the owner): «Titel» — a button that opens «Bearbeiten»
 * (K4, a second trigger of the ⋮ entry; plain text without a live copy; a long title wraps), struck
 * through when inactive under «Alle» (LIST-INACTIVE-STRIKE-001), with the sign «Variante» while one
 * is open (the keys as its title); «Geändert» (the live copy's last save: the DATE, on one line —
 * date and time in its `title`, owner 2026-12-11, so four cards fit side by side). No
 * «Schlüssel» cell: the slug stays the row's key (`data-row-key`, the ids) and shows in the dialog.
 * The row's URLs carry the list's state (`$listQuery` — the filter, a search) so the answers of the
 * menu, the dialog and the switch render the row as the cards show it.
 *
 * @var \Z77\Module\Backend\Ui\Content\ContentEntry $entry
 * @var \Z77\Shared\Listing\ListDefinition $definition  `ContentCards::definition()`
 * @var bool   $sortable   the card can be ordered — the grip leads the row
 * @var string $listQuery  the list state as a query ('' = at rest)
 */
use Z77\Module\Backend\Ui\Content\ContentListing;

$sortable  = $sortable ?? false;
$listQuery = $listQuery ?? '';
$live      = $entry->live;
$active    = $entry->isActive();
$title     = $entry->title();
$variants  = $entry->variantKeys();
$changed   = ContentListing::when($entry->changedAt());
$day       = ContentListing::day($entry->changedAt());
$query     = $entry->query() . ($listQuery !== '' ? '&' . $listQuery : '');
$base      = '/backend/content/content/';
?>
                <div class="be-list__item"<?= $sortable ? ' data-row' : '' ?> data-row-key="<?= e($entry->slug) ?>" data-entity="content:<?= e($entry->id()) ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <?php if ($sortable): ?>
                        <?= $this->partial('partials/cardGrip', ['id' => $definition->id . '-grip-' . $entry->slug, 'label' => $title], 'Z77\\Shared') ?>
                        <?php endif; ?>
                        <span class="be-list__cell be-list__cell--switch">
                            <?php if ($live !== null): ?>
                            <label class="be-switch be-switch--sm">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $title) ?>"
                                       data-fetch-toggle="<?= e($base . 'toggle-active?' . $query) ?>"<?= $live->isActive() ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                            <?php endif; ?>
                        </span>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" id="<?= e($definition->id . '-menu-' . $entry->slug) ?>" title="Aktionen" aria-label="<?= e('Aktionen — «' . $title . '»') ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="/backend/content/content/actions?<?= e($query) ?>">⋮</button></span>
                        <span class="be-list__cell be-list__cell--name" data-field="name"><?php if ($live !== null): ?><button type="button" class="be-cards__open" id="<?= e($definition->id . '-open-' . $entry->slug) ?>" data-fetch-get="<?= e($base . 'edit?' . $query) ?>" title="Bearbeiten"><?= e($title) ?></button><?php else: ?><?= e($title) ?><?php endif; ?><?php if ($variants !== []): ?> <span class="badge be-cards__variant" title="<?= e('Offene Variante: ' . implode(', ', $variants)) ?>">Variante</span><?php endif; ?></span>
                        <span class="be-list__cell be-list__cell--mono" data-priority="2" data-field="changed"<?= $changed !== '' ? ' title="' . e($changed) . '"' : '' ?>><?= $day !== '' ? e($day) : raw('<span class="be-list__cell--muted">—</span>') ?></span>
                    </div>
                </div>
