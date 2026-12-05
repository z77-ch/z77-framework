<!DOCTYPE html>
<?php
/**
 * Member SHELL skeleton — the signed-in surface.
 *
 * Two skeletons, two situations. `html-default-skeleton` is the door: one
 * centred card, no navigation — login, register, confirm, the waiting page.
 * This one is the room behind it.
 *
 * ── The shell is ONE grid (B10 spec v1.4.1, decision 5; v1.7.0 adds a row) ──
 * Three columns (rail · seam · content) and FOUR rows: header, the page's
 * tabs beside the area action, the breadcrumb line, work. That is why the
 * grid lives HERE and not in a partial: only the skeleton has `$main`, and
 * the content cell IS `$main`. Everything else falls out of the single grid —
 * the seam runs from the header to the foot, the header splits at the same
 * edge as the panes, and the horizontal edges meet because cells of one grid
 * row are the same height by construction.
 *
 * The breadcrumb got its own, slimmer row in v1.7.0: it carries smaller type
 * and shared its line with nothing that belonged to it. The chrome follows
 * ADR-033 (one rule for every shell, revised 2026-09-28): the ACTION CELL
 * carries the context's action(s) — `$shellActions`, the default place. The
 * TOOLBAR carries the page's tabs or tools on the left and, where a screen
 * decides so, actions on the SHOWN thing after them, left-aligned —
 * `$shellWorkActions` — an action stands where the thing it acts on is shown.
 * The CRUMB LINE says where one is — nothing else.
 *
 * ── On a narrow screen the left side is a drawer (Schublade) ──
 * Area switcher, action cell and rail slide in together from the menu icon,
 * the first thing in the header; the crumb gap is dropped. No JavaScript: the
 * state is the checkbox `#me-drawer` (first in the body, so every part is a
 * later sibling for `:checked ~`), the icon and the backdrop are its labels.
 * The server opens it when nothing is selected (`$detailOpen` empty) — then
 * the list is what one came for, and the work side would be empty.
 *
 * ── Two shapes, one skeleton ──
 * A page with a rail (`$railItems` present) gets the work area; a page without
 * keeps the old single-column shape (`--plain`). A second skeleton for that
 * would mean two places to change when the chrome changes.
 *
 * @var string $memberTheme  'light' | 'dark' | '' (no decision — follow the system)
 * @var ?array $railItems    rows of the left column; absent = plain page
 * @var ?array $shellActions the context's action(s), max two — the action cell (see partials/shell/action)
 * @var ?array $shellAction  legacy single action — normalised into the list
 * @var ?array $shellWorkActions actions on the SHOWN thing a screen places in the toolbar — after tabs or tools, left-aligned
 * @var ?bool  $detailOpen   something is selected: the narrow drawer starts closed (else open)
 * @var ?array $shellTabs    the page's tabs [{id,label,active?}]; absent = none
 * @var ?array $shellTools   the page's tools (see partials/shell/tools); ignored when tabs are present
 * @var ?array $crumbs       breadcrumb rows for the crumb line
 */
$theme      = in_array($memberTheme ?? '', ['light', 'dark'], true) ? $memberTheme : '';
$actionList = $shellActions ?? (!empty($shellAction) ? [$shellAction] : []);
$workList   = $shellWorkActions ?? [];
$work       = !empty($railItems) || $actionList !== [] || $workList !== [];
?>
<html lang="<?= e($language ?? 'de') ?>" class="me"<?= $theme !== '' ? ' data-theme="' . e($theme) . '"' : '' ?>>
<head>
    <?= $head ?? '' ?>
    <title><?= e($pageTitle ?? 'Member') ?></title>
    <?= $css ?? '' ?>
    <?= $jsHead ?? '' ?>
</head>
<?php if ($work): ?>
<?php /* `data-z77-split-root` sits on the BODY, not on the split below: the
         handle writes `--rail-w`, and the header cells of rows 1 and 2 read the
         same variable through the grid. Dragging the column therefore moves the
         whole left side, not just the pane (spec v1.4.1). The primitive allows
         the split — see its markup contract. */ ?>
<body class="me-body me-body--shell" data-z77-split-root<?= !empty($detailOpen) ? ' data-z77-split-overlay="detail"' : '' ?>>
    <input type="checkbox" id="me-drawer" class="me-drawer" aria-label="<?= e(t('member.shell.toggleList')) ?>"<?= empty($detailOpen) ? ' checked' : '' ?>>
    <?= is_string($flash ?? null) ? $flash : '' ?>

    <?= $this->partial('partials/shell/headLeft', [
        'areaName' => $areaName ?? '',
        'areas'    => $areas ?? [],
    ]) ?>

    <div class="me-shell__seam"></div>

    <?= $this->partial('partials/shell/userMenu', [
        'memberUser'       => $memberUser ?? null,
        'memberTheme'      => $memberTheme ?? '',
        'memberTenant'     => $memberTenant ?? '',
        'memberTenants'    => $memberTenants ?? [],
        'memberTenantBack' => $memberTenantBack ?? '',
        'csrfToken'        => $csrfToken ?? '',
        'showHelp'         => !empty($helpBlock),
    ]) ?>

    <div class="me-shell__act">
        <?php if ($actionList !== []): ?>
        <?= $this->partial('partials/shell/action', [
            'actions'   => $actionList,
            'csrfToken' => $csrfToken ?? '',
        ]) ?>
        <?php endif; ?>
    </div>

    <?php /* Tabs OR tools on the left — a page with tabs has its
             tools inside the tabbed surface. `$shellToolbar` is the body
             SECTION fallback (LayoutManager::addPartials(..., 'shellToolbar')):
             a page whose tools are richer than a button list — a filter form,
             say — hands in its own partial, the same way a backend screen
             fills hc2. Actions a screen puts on the WORK side
             (`$shellWorkActions`) follow them, left-aligned like everything
             in the toolbar, beside tabs as well
             as beside tools (ADR-033, revised 2026-09-28). */ ?>
    <div class="me-shell__toolbar">
        <?php if (!empty($shellTabs)): ?>
        <?= $this->partial('partials/shell/tabs', ['tabs' => $shellTabs]) ?>
        <?php elseif (!empty($shellTools)): ?>
        <?= $this->partial('partials/shell/tools', [
            'tools'     => $shellTools,
            'csrfToken' => $csrfToken ?? '',
        ]) ?>
        <?php else: ?>
        <?= $shellToolbar ?? '' ?>
        <?php endif; ?>
        <?php if ($workList !== []): ?>
        <div class="me-shell__actions">
            <?= $this->partial('partials/shell/action', [
                'actions'   => $workList,
                'csrfToken' => $csrfToken ?? '',
            ]) ?>
        </div>
        <?php endif; ?>
        <?php /* The action cell's buttons a second time, on purpose (owner 2026-11-01, ADR-033):
                 on a phone the cell lives in the drawer, two taps from the page's main action.
                 CSS shows this copy only there (member.scss, narrow block). */ ?>
        <?php if ($actionList !== []): ?>
        <div class="me-shell__actions me-shell__actions--narrow">
            <?= $this->partial('partials/shell/action', [
                'actions'   => $actionList,
                'csrfToken' => $csrfToken ?? '',
            ]) ?>
        </div>
        <?php endif; ?>
    </div>

    <?php /* Row 3 — the crumb line: the position, nothing else (ADR-033
             revision — switches are tools). Column 1 is a bare cell so the
             dark island runs through. The help trigger is NOT here: it stands
             in the head (`partials/shell/userMenu`, ADR-048 addendum, owner
             2026-10-09), so the crumb line is the same on every page. */ ?>
    <div class="me-shell__crumbgap"></div>
    <div class="me-shell__crumbs">
        <?= $this->partial('partials/shell/crumbs', ['crumbs' => $crumbs ?? []]) ?>
    </div>

    <?php /* Row 4 — the shared primitive. The rail is pane 1 (fixed width,
             drag-resizable), the detail takes the rest. On a narrow screen the
             rail becomes part of the drawer and the detail keeps the width
             (member.scss, narrow block) — the primitive's detail overlay and
             the `‹ Liste` button are switched off there. */ ?>
    <div class="me-shell__work">
        <div class="z77-split" style="--z77-split-1: var(--rail-w, 17rem)">
            <div class="z77-split__pane me-rail">
                <?= $this->partial('partials/shell/rail', [
                    'items'     => $railItems ?? [],
                    'emptyNote' => $railEmpty ?? '',
                ]) ?>
            </div>
            <?php /* The bounds are px, the token is rem — 200…560px leaves room
                     on both sides of the project's own width, which is what a
                     drag handle is for. Bounds that hug the default make the
                     handle look broken. */ ?>
            <span class="z77-split__handle" data-z77-split="--rail-w"
                  data-z77-split-min="200" data-z77-split-max="560"></span>
            <div class="z77-split__pane z77-split__pane--grow z77-split__pane--detail">
                <?= $main ?? '' ?>
            </div>
            <div class="z77-split__backdrop" data-z77-split-close></div>
        </div>
    </div>

    <?php /* Narrow only: dims the work side while the drawer is open; a tap closes it. */ ?>
    <label class="me-shell__backdrop" for="me-drawer" aria-hidden="true"></label>

    <?= $jsFooter ?? '' ?>
</body>
<?php else: ?>
<body class="me-body me-body--shell me-body--plain">
    <?= is_string($flash ?? null) ? $flash : '' ?>
    <?= $shellHeader ?? '' ?>
    <main class="me-shell__main">
        <?= $main ?? '' ?>
    </main>
    <?= $shellFooter ?? '' ?>
    <?= $jsFooter ?? '' ?>
</body>
<?php endif; ?>
</html>
