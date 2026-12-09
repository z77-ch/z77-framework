<?php
/**
 * One row of Webseiten › Inhalte — ONE content in the editing language (owner 2026-12-09, board
 * «Inhalte» variant B without «Sprachen»; {@see \Z77\Module\Backend\Ui\Content\ContentEntry}). The
 * single place that renders it: the list loops over it, the switch answers with it
 * (`FetchResponse::replaceRow()`, FETCH-ROW-001). The node carries `data-entity="content:<slug>.<lang>"`
 * — the live copy's entity-CSRF key.
 *
 * The leading cells after the table rule (backend-screen.md §4, rule 5):
 *
 *   - «Aktiv»: the switch of the LIVE copy (`data-fetch-toggle`; every switch is a live save and
 *     keeps a version, ADR-045). A content without a live copy (only variants / versions left) has
 *     an empty cell;
 *   - ⋮ opens the row's CONTEXT MENU (`data-menu-open` → `actions`: «Bearbeiten», «Versionen (n) …»,
 *     «Variante anlegen», the open variants' entries, «Löschen …» for ADMIN — table rule 5c).
 *
 * Then the data: «Titel» (`be-list__cell--name` — struck through when inactive under «Alle»,
 * LIST-INACTIVE-STRIKE-001), «Gruppe» (the configured label, «—» without), «Schlüssel» (the slug),
 * «Versionen» (the count — a link that opens the window «Versionen», as the ⋮ entry does), «Variante»
 * (the keys of the open variants, «—» without), «Blöcke», «Geändert» / «von» (the live copy's last
 * save). The searching cells are `<label for>` of their column's search (table rule 2). Every cell of
 * a CHOOSABLE column is wrapped in `$definition->shows('…')` («Spalten», table rule 7).
 *
 * @var \Z77\Module\Backend\Ui\Content\ContentEntry $entry
 * @var array<string, string> $groups  the configured groups, key → label
 * @var \Z77\Shared\Listing\ListDefinition $definition  the user's chosen one
 */
use Z77\Module\Backend\Ui\Content\ContentListing;

$live      = $entry->live;
$active    = $entry->isActive();
$title     = $entry->title();
$group     = ContentListing::groupLabel($entry->group(), $groups);
$versions  = count($entry->versions);
$variants  = $entry->variantKeys();
$changed   = ContentListing::when($entry->changedAt());
$by        = $entry->changedBy();
$versionsUrl = ContentListing::VERSIONS_URL . '?slug=' . rawurlencode($entry->slug) . '&language=' . rawurlencode($entry->language);
$muted     = static fn(): string => '<span class="be-list__cell--muted">—</span>';
?>
                <div class="be-list__item" data-entity="content:<?= e($entry->id()) ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <?php if ($live !== null): ?>
                            <label class="be-switch be-switch--sm">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $title) ?>"
                                       data-fetch-toggle="/backend/content/content/toggle-active?<?= e($entry->query()) ?>"<?= $live->isActive() ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                            <?php endif; ?>
                        </span>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="<?= e('Aktionen — «' . $title . '»') ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="/backend/content/content/actions?<?= e($entry->query()) ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_title')) ?>" data-field="name"><?= e($title) ?></label>
                        <?php if ($definition->shows('f_group')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_group')) ?>" data-field="group"><?= $group !== '' ? e($group) : raw($muted()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_slug')): ?>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_slug')) ?>" data-priority="2" data-field="slug"><?= e($entry->slug) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('versions')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="3" data-field="versions"><?php if ($versions > 0): ?><a href="<?= e($versionsUrl) ?>" data-window-open="<?= e($versionsUrl) ?>" data-origin="region:<?= e($definition->region()) ?>" title="Versionen zeigen"><?= $versions ?></a><?php else: ?>0<?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('variant')): ?>
                        <span class="be-list__cell be-list__cell--mono" data-priority="3" data-field="variant"><?= $variants !== [] ? e(implode(', ', $variants)) : raw($muted()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('blocks')): ?>
                        <span class="be-list__cell be-list__cell--num" data-field="blocks"><?= $entry->blockCount() ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('changed')): ?>
                        <span class="be-list__cell be-list__cell--mono" data-field="changed"><?= $changed !== '' ? e($changed) : raw($muted()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_by')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_by')) ?>" data-priority="2" data-field="by"><?= e($by) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
