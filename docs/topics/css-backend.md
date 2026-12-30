# css-backend

2026-12-22

## entry

1. `packages/module-backend/res/scss/` — SCSS source files (tokens, base, components, layout)
2. `docs/01-handbook/css-conventions.md` — BEM naming, token rules, component patterns
3. `packages/module-backend/src/Ui/Config/layoutConfig.inc.php` — which CSS files are loaded and in what order

## file map

SOURCE=/packages/module-backend/res/scss/
SOURCE=/packages/module-backend/res/assets/css/
SOURCE=/packages/kernel/shared/res/scss/components/
SOURCE=/packages/kernel/shared/res/assets/js/split.js
SOURCE=/packages/module-dms/res/scss/components/_media.scss
SOURCE=/packages/module-dms/res/scss/components/_image-adjust.scss
SOURCE=/packages/module-dms/res/scss/components/_video-assign.scss
SOURCE=/packages/module-backend/res/scss/components/_split-host.scss
SOURCE=/packages/module-backend/res/assets/js/shell.js
SOURCE=/packages/module-backend/res/assets/js/appearance.js
SOURCE=/packages/module-backend/src/Ui/Config/layoutConfig.inc.php
SOURCE=/packages/module-backend/src/App/Config/Palettes.php
SOURCE=/packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php
SOURCE=/tests/backend-shell-browser.php
SOURCE=/docs/01-handbook/css-conventions.md

## mental model

A **single `base.css`** carries tokens + all components + their responsive rules (`@media` blocks live inside the component partials — the shell, overview and forms are self-contained). It is the only stylesheet `layoutConfig.inc.php` lists (`styleSheets` = just `base`); the former per-breakpoint layout files (`mobile`/`tablet`/`desktop`/`nav-*`) were retired in the shell cleanup. Design tokens (`--be-*` + generic `--color-*`/`--space-*`/…) are declared on the `.be` viewArea wrapper (`<html class="be">`), not `:root` (ADR-018); the seven palettes (Salbei = the `.be` base block + six `[data-be-palette]` overrides, catalogue `App/Config/Palettes.php`) × light/dark are layered on top via `[data-be-palette]` / `[data-be-theme]` attribute selectors on the same `<html>` element (same `(0,1,0)` specificity as `.be` → cascade unchanged).

- Two stylesheets besides `base.css` come per page, not from the layout config: `content/editor.css` (hand-written, no SCSS source — the content block editor and `.be-bare`, added by `ContentController` with `addCss('content/editor')`) and z77/kibot's `/assets/kibot/css/bot.css` (written by `html-shell-skeleton` only while the KI-Assistent is on, ADR-055; its palette binding is `_assistant-host.scss`).
- Backend JS is external assets only, registered in `layoutConfig.inc.php` (`core`, `panel-toggle`, `split`, `upload` from `Z77\Shared`; `appearance`, `system/cache`, `shell` from the module) or added per action with `addJs()` (`content/editor`, `navigation/list`, `backend-user/list`, `password-meter`, …) — no inline `<script>`. No bundler: each `*.js` is minified to its `*.min.js` with `npm run build:js` ([`js-build.md`](js-build.md)).
- Watch / build workflow (incl. the start-of-session ask-for-watcher rule) is uniform across modules — see [`css-watch.md`](css-watch.md).

## scss source files

```text
packages/module-backend/res/scss/
├── tokens/
│   ├── _fonts.scss         @font-face (global): Instrument Sans 400–700 + IBM Plex Mono 400/500, latin + latin-ext, OFL — res/assets/fonts/
│   ├── _colors.scss        --be-* backend theme tokens (8 palettes × light/dark, Salbei = the base block, default Schwarz-Weiss) + derived roles
│   ├── _typography.scss    font tokens (ui/base/display = Instrument Sans, mono = IBM Plex Mono); --font-size-* all 1rem = 16px at slider 100 % (flat baseline FONT-FLAT-001, 2026-11-26; no slider factor — the slider acts once, on the root in base/_elements.scss); --be-font-scale-cap + font-size-capped mixin
│   ├── _spacing.scss       --space-* + the work side's top: --be-work-top / --be-card-top / --be-step-pad (read by the list AND the rail, RAIL-ALIGN-001)
│   ├── _effects.scss       --z-topbar:40, --z-dropdown:100, --z-overlay:300, shadows, transitions, radii (+ roles --radius-card 8px, --radius-field 5px)
│   ├── _signs.scss         --be-sign-* status signs (SVG data URLs: five masks + the success image light/dark) + mixins `box` / `mask` / `image` for a status's ::before
│   └── _caret.scss         --be-caret-* the ONE caret of every select-like control (1rem, 2px, currentColor; SELECT-CARET-001) + mixins `select($gap, $inset)` / `glyph`
├── base/
│   ├── _normalize.scss
│   ├── _elements.scss      base html/body + slim backend scrollbars
│   ├── _utilities.scss     .be-font-cap — caps font growth past --be-font-scale-cap (apply to any region)
│   └── _index.scss
├── components/
│   ├── _buttons.scss       .be-btn (palette-aware) + .be-icon-btn — the single backend button system (font-capped by default)
│   ├── _icon.scss          .be-icon — presentation for <use> sprite icons (stroke/currentColor/caps); .be-caret — the caret as markup (SELECT-CARET-001)
│   ├── _input-look.scss    mixins only (no CSS): `rest` + `focus` + `quiet` (a control in a table row) — THE input look every text control includes
│   ├── _link-hover.scss    mixin only (no CSS): `hover` — THE hover of a link / navigation entry, a grey ground from the element's own text colour (LINK-HOVER-001)
│   ├── _forms.scss
│   ├── _docview.scss       .be-docview — a stored document LARGE beside the fields of its record (the receipt window, 2026-11-12)
│   ├── _switch.scss        .be-switch reusable on/off toggle slider
│   ├── _cards.scss
│   ├── _alerts.scss
│   ├── _badges.scss
│   ├── _lang-switch.scss   .be-lang-switch — the content-editing language banner (content.md)
│   ├── _tables.scss
│   ├── _list.scss          .be-list / .be-tree / .be-tabs — shared backend listing/tree (all list views)
│   ├── _rows.scss          .be-rows — rows to add / remove / move / indent in a form (ROWS-001; core.js «rows»)
│   ├── _tree-picker.scss   .be-tree-picker — a filter over a long tree as a toolbar FIELD (kernel `partials/treePicker` + core.js «tree picker»); `--field` = the same in a form
│   ├── _pick-list.scss     .be-pick — a selection window with a toolbar (quick search, active row; core.js «pick list») + .be-rows__article / __pick (the order row's magnifier)
│   ├── _modal.scss
│   ├── _menu.scss          .z77-menu / .be-menu — the row ⋮ context menu (core.js «context menu», `data-menu-open`)
│   ├── _pagination.scss
│   ├── _login.scss         Login box (Werkbank design)
│   ├── _guest.scss         .be-guest — chrome-less full-page GUEST wrapper (login/setup)
│   ├── _shell.scss         .be-shell* shell grid (topbar / band / crumb / rail + work area) + .be-shell-add picker + topbar right cluster (.backend-topbar__env/__avatar; no bell since 2026-11-15) + body.backend base + own @media responsive + @media print (chrome hidden, shell as plain flow, .be-noprint)
│   ├── _radiotabs.scss     .be-radiotabs (radios + panels, no JS) + .be-viewtabs__tab--for — tabs that switch sections of ONE page/form
│   ├── _shell-banner.scss  .be-shell-banner — shared Störer band at the top of the shell; users: crawl block (SEO-NOINDEX-001) + missing installation identity (ADR-030)
│   ├── _subnav.scss        .backend-subnav + .backend-tree-*
│   ├── _service-panel.scss .backend-service-panel (avatar dropdown)
│   ├── _overview.scss      .be-overview + .be-tile + .be-pending — the dashboard, ADR-052 (+ own @media responsive); .be-tile--list, .be-tile__fold — the card list's cards (2026-12-10; `.be-overview__tiles--cards` the dashboard's grid rule, up to four, a card ≥ 22.75rem — 2026-12-11)
│   ├── _card-list.scss     .be-cards — the rows of a card list: grip, title button, one search over all cards, the card table's OWN phone stage (21rem container or < 768px; no list drop stages — 2026-12-11) (listing.md «The card list»)
│   ├── _flash-messages.scss    .flash-messages — flash channel (messages.md)
│   ├── _popup-messages.scss    .msg-popups — popup message channel (messages.md)
│   ├── _split-host.scss        host binding: --z77-split-* → --be-* on `.be .z77-split`
│   ├── _windows-host.scss      host binding: the shared windows (ADR-047)
│   ├── _help-host.scss         host binding: the help window (surface; its text in paragraphs — spacing of p / lists with markers / h3 / h4 / field sections, no size change, ui-patterns U3) + the «?» help trigger (ADR-048)
│   ├── _assistant-host.scss    host binding: z77/kibot's chat panel (ADR-055)
│   ├── _form-actions-host.scss host binding: the form action bar (ADR-049)
│   ├── _upload-host.scss       host binding: the upload component (UPLOAD-001)
│   ├── _pending-host.scss      host binding: the pending state's bar in the palette accent (PENDING-001)
│   └── _dms-host.scss          host binding: maps --dms-* onto --be-* on `.be .dms` (ADR-018 rule 4); --dms-media-* and --dms-adjust-* for what renders outside the Drive
└── base.scss               tokens + base + all components — the ONLY stylesheet
```

`base.scss` additionally `@use`s these partials from outside the module (compiled INTO
`base.css`, each followed by its `*-host` binding above):

```text
packages/kernel/shared/res/scss/components/_split.scss          .z77-split — shared pane primitive
packages/kernel/shared/res/scss/components/_windows.scss        .z77-window* — controller-led windows (ADR-047)
packages/kernel/shared/res/scss/components/_help.scss           the help window (ADR-048)
packages/kernel/shared/res/scss/components/_form-actions.scss   .z77-form-actions (ADR-049)
packages/kernel/shared/res/scss/components/_upload.scss         .z77-upload (fetch.md UPLOAD-001)
packages/kernel/shared/res/scss/components/_pending.scss        the pending state: [data-z77-pending] + .z77-pending__spin, [aria-busy], html[data-z77-loading] (fetch.md PENDING-001)
packages/module-dms/res/scss/components/_media.scss             media field + picker (documents.md)
packages/module-dms/res/scss/components/_image-adjust.scss      «Bild anpassen», opened over any page with a media field (css-dms.md)
packages/module-dms/res/scss/components/_video-assign.scss      «Video zuordnen», the same
```

(No `layout/` dir and no per-breakpoint entry files any more — the shell cleanup
retired `mobile`/`tablet`/`desktop`/`nav-*`; `_topbar.scss` was split, its live parts
folded into `_shell.scss`.)

## compiled output

```text
packages/module-backend/res/assets/css/
└── base.css        the single backend stylesheet
```

## build commands (run from framework root)

```bash
npm run watch:backend    # watch + auto-compile on save (development)
npm run build:backend    # one-time build, compressed, no source maps (deploy)
```

The watch does **not** start on its own — without it, saved SCSS is simply not compiled
and the browser keeps showing the old CSS. When a session starts on backend SCSS, ask
whether to start `npm run watch:backend` and run it in the background if confirmed,
rather than leaving it to be remembered every time.

### and then it still has to reach the project

Compiling writes `packages/module-backend/res/assets/css/base.css` — the PACKAGE. A project
serves its own published copy, `public/assets/backend/css/base.css`
([`installer.md`](installer.md)). With `path` repositories / dev junctions the package file is
live in `vendor/` immediately, which is exactly what makes this invisible: the CSS is «there»
and the page still renders with the old classes, no error anywhere (measured on z77.ch,
INST-ASSET-DIFF-001).

```bash
npm run build:backend                 # framework root: SCSS → package
cd <project> && composer install      # project: package → public/assets/backend/css
```

Since 2026-09-23 that second step needs no answer: an untouched published copy is refreshed
without a prompt and the run says which files it rewrote. A `base.css` the project compiled
itself into `public/` is NOT touched — that file belongs to the project.

## what goes where

| Change | File |
|---|---|
| Color, spacing, shadow, radius, z-index, transition | `tokens/_*.scss` |
| Font-size scale + cap mechanism (`--be-font-scale`, `--be-font-scale-cap`, mixins) | `tokens/_typography.scss` |
| Cap font growth for a region (`max-font-size` behaviour) | add `.be-font-cap` in markup (`base/_utilities.scss`) |
| Body, html base styles, slim scrollbars | `base/_elements.scss` |
| CSS reset, incl. `[hidden] { display: none !important }` (the attribute always hides — HIDDEN-RESET-001) | `base/_normalize.scss` |
| Button, form, card, alert, badge, table, modal, pagination | `components/_*.scss` |
| The input LOOK of every text control (line, corner, ground, ink, focus ring) — `.be-input`, `.be-form__control`, `.be-form__field input/select`, `.be-form__param-row input`, `.be-list__filter-input` all `@include` it; geometry stays per rule. A control inside a `.be-list__row` is QUIET (`look.quiet`: no ground/line at rest, line on hover, field + accent on focus, an `aria-invalid` field keeps its red frame and ring in every state) | `components/_input-look.scss` (mixins `look.rest` / `look.focus` / `look.quiet`) |
| The MARK on a field — one family, always the field's own FRAME (owner 2026-12-19): **red** (`aria-invalid="true"`) = an error, does not save; **warning colour** `--be-warn` = saves anyway — `data-missing` (a value the next step still needs, with «— fehlt» at the label) or `data-warn` (a hint of the server: the order line's quantity above the stock, core.js «row hints»). No ground, bar or mixed colour of its own; on focus the line and a 2px ring in the mark's colour; also in a quiet table row; an error wins over the hint. A photo field carries the red on its thumbnail's frame, a block editor's list and block on their own (`content/editor.css`). `--be-warn` is the ink in Schwarz-Weiss (a black frame, white in dark) and only 2.1–2.3:1 on the card in Citrus, Coral, Lagune and Beere (light) | `components/_forms.scss` |
| Form helpers instead of inline styles: one-column grid `.be-form__grid--single`, the address rows `.be-form__grid--street` (Strasse wide · Nr. 5rem) and `--place` (PLZ 6rem · Ort wide · Land 5rem — `_addressFields`, ui-patterns U4), fill grid `--fill`, warning hint `.be-form__hint--warn`, the 2FA enrolment's `.be-form__qr` and `.be-form__secret`, divider `.be-form__divider`, option column `.be-form__stack`, short input `.be-input--short`; a disabled `.be-choice` dims itself | `components/_forms.scss` |
| The row ⋮'s context menu (owner 2026-10-22, MENU-001 in [`fetch.md`](fetch.md)): the fixed box `.z77-menu` core.js builds (above windows and help), the card `.be-menu` (surface, line, corner, shadow, min 12rem, max-height with scroll), `.be-menu__item` rows (icon + label, ≈ 2rem, accent on hover / focus), `--danger` red, `.be-menu__form` (a form around one item), `.be-menu__switch` (a real switch as a row — the Drive's «Aktiv»), `.be-menu__note` (+ `--error`, `--warn`); the open ⋮ keeps its hover look (`[aria-expanded="true"]`, `_list.scss`). ONE look for every row menu | `components/_menu.scss` |
| Records listed in a dialog with per-record buttons (`.be-modal__rows` / `__row` / `__row-main` / `__row-name` / `__row-meta` — Drive trash, access rules); messages in an alert (`.be-modal__alert-list`); a fixed STATE line that stands in a dialog where a control would be — not a defect, not a warning (`.be-modal__alert--info`: `--be-accent-soft` ground, body text colour, a 25 % accent border, like `.badge--info`; first user the account dialog's «MWST-Konto des Mandanten — ab {Datum} …» instead of the switch «Nur durch Module bebuchbar», 2026-11-25) | `components/_modal.scss` / `components/_alerts.scss` |
| Work-area helpers instead of inline styles: `.be-list__note`, `__bar`, `__facts`, `__copy`, `__tally*`, `__form`, cell modifiers `--indent` / `--span` / `--rest`; hub-tree `.be-tree__url--text`, `__meta--accent`, `__menu--placeholder`, `__detail` (+ `--actions`, `-form`); field diff `.be-diff`; plain-table cells `.be-table__cell--muted` / `--nowrap` / `--end` | `components/_list.scss` / `components/_tables.scss` |
| Labelled fields side by side in declared columns (`.be-form__row` + `--be-form-cols`), a shown-not-entered value (`.be-form__static`), a resolved value under a field (`.be-form__resolved`) | `components/_forms.scss` |
| A form laid out as CARDS on the window ground (ADR-051, first user the order window): the form `.be-form--blocks` (no card itself), a head row `.be-form__blocks` (columns in `--be-form-blocks`, stacks below 900px), each card `.be-form__block` (head `.be-form__block-head` = title + a block-wide control), `.be-form__pair` (two short fields), `.be-form__card` + `.be-form__card-label` (an address / a fact in a framed box; a long title beside a `.be-form__card-action` breaks inside the card), `.be-form__foot` (audit left `.be-form__audit`, totals right `.be-form__totals`), `details.be-form__block` (a collapsed card at the end), the status as `.be-status-field` (the former `.be-status-pill` is gone — see [buttons, tabs, switch](#buttons-tabs-switch)), `.be-form__fieldset` (a bare fieldset, replaces inline resets) | `components/_forms.scss` |
| A DIALOG laid out as cards that grows with its columns (ui-patterns K2, the contact dialog 2026-12-08): the ONE body `.be-modal__body--blocks` (no card ground, the window's), `.be-form__blocks` with DECLARED track measures in `--be-form-blocks` (e.g. `minmax(0, 36rem) minmax(0, 28rem)` — a fluid grid has no width of its own), each column `.be-form__column` (cards stacked); `.be-modal:has(.be-modal__body--blocks)` is `width: fit-content; max-width: 95vw` (95vw below 900px), beside the docked help `max-width: calc(100vw - 28rem)` — no JS, no pixel cap | `components/_modal.scss` / `components/_forms.scss` |
| An optional part of a form opened by a checkbox, no JS (`.be-reveal` — `__toggle` / `__label` / `__panel`; `__panel--off` shows while the toggle is OFF — an either/or pair under one switch, the mandator's logo window 2026-11-20) | `components/_forms.scss` |
| A COLLAPSED section of a form (`.be-reveal` with a toggle WITHOUT a name; `.be-form__reveal-head` — the `<label for>` head line with a caret that turns when open, `.be-form__reveal-summary` what is chosen; `.be-form__tree-choice` — a checkbox of a tree, indented by `--node-depth`) — the contact dialog's «Gruppen», ui-patterns K4 2026-12-08 | `components/_forms.scss` |
| A switch whose checkbox lives elsewhere — the `.be-reveal__toggle` before it — (`.be-switch--for`, a `<label for>`; its look follows `:checked ~` / `:focus-visible ~`), a switch as a field of a form (`.be-form__field > .be-switch`: ONE line, track left whatever the markup order, as high as an input, the line the click target, the label normal text — SWITCH-FIELD-001), only in a one-line `.be-form__row` text as the caption and track on the input line (`.be-form__row > .be-form__field > .be-switch`), and a label that shortens on a phone (`.be-switch__label-more`, hidden below 768px) | `components/_switch.scss` |
| Tabs that switch SECTIONS of one page or form without a request and without JS — radios + panels in the form, the tab labels anywhere (the toolbar), active underline via `:has()` (`.be-radiotabs` / `__radio` / `__panel`, `.be-viewtabs__tab--for`, all matched by `data-tab` = position) | `components/_radiotabs.scss` |
| Icon look (`.be-icon`) / add an icon (`<symbol>`) | `components/_icon.scss` / `res/view/templates/partials/icon-sprite.tpl.php` |
| Backend list rows with real columns (v2 — use this for new screens) | `components/_list.scss` (`.be-list__frame` / `__table` / `__head` / `__row` / `__cell` / `__detail`; a tree of rows in the same columns: `__table--tree`, `__cell--indent-2` — LIST-TREE-001) |
| Legacy tree/hub rows (v1 — migration only, do not build new screens on it) | `components/_list.scss` (`.be-tree` / `.be-tree--hub`) |
| Group tabs, section headers, empty state, section hint | `components/_list.scss` (`.be-tabs`, `.be-list__section-*`, `.be-list__empty`; a header without title — a list with view tabs, LIST-TAB-TITLE-001 — keeps «Zurücksetzen» left and the count right by itself) |
| The open STEP at the top of a list's card (sign, bold title, one line, «→», the whole box a link) | `components/_list.scss` (`.be-list__step` / `--urgent` / `__step-body` / `__step-title` / `__step-text` / `__step-go`) — markup the kernel's `partials/listStep` ([`listing.md`](listing.md)); first user the order list's open Faktura-Journal |
| Pager for a v2 list | `components/_pagination.scss` (`.be-pagination`) |
| A list FILTER over a long tree (the article list's product group): the field, «×», the no-script link list, the popover (search, path, one level, counts, «›», `mark`); its FORM FIELD variant (the «Verweis» of a navigation entry, 2026-12-18): `--field` — as wide and tall as the form's inputs, the value in their weight, the card in the flow under the field, a row's `__pick` a button, `[aria-disabled]` a node that only groups, an `aria-invalid` select gives the field the error border (2026-12-18, the article's «Warengruppe») | `components/_tree-picker.scss` (`.be-tree-picker` / `__field` / `__panel` / `__pop` / `__row` / `--field` …) — markup from the kernel's `partials/treePicker`, behaviour core.js «tree picker» |
| A searching CHOICE window (the article picker over the order window, 2026-10-19): toolbar with tree picker + quick search over a STANDARD list (since 2026-12-19: the cells search, only the leading icon takes — listing.md «The picker»), the active row on the accent; the order row's magnifier beside the article number | `components/_pick-list.scss` (`.be-pick` / `__bar` / `__find`, `.be-rows__article` / `__pick`) — markup the kernel's `partials/listPicker`, behaviour core.js «pick list» |
| A header cell that sorts AND searches (a click on a cell opens the column's search pop-up — HTML `popover`, «{Spalte} suchen», no JS, owner 2026-10-16), a row state icon, scope toggles as links | `components/_list.scss` (`.be-list__find` / `__sort` / `__find-icon` / `__find-value` / `__find-pop` / `__find-input`, `.be-list__state--*`, `.be-list__toggle`) — first consumer: the journal list (FIN-JOURNAL-CAPTURE-001); rendered by the kernel's `partials/listHead` over a `ListDefinition` since 2026-10-08 — [`listing.md`](listing.md) |
| A document beside the record it belongs to (the photo of a receipt left, its fields right; one column on a narrow window), a document's small picture in a list cell, «— fehlt» at the label of a field a next step needs, a field across the whole two-column grid | `components/_docview.scss` (`.be-docview` / `__media` / `__frame` / `__meta` / `__fields`), `components/_list.scss` (`.be-list__thumb`; `.be-list__preview` — a picture shown WHOLE, not cropped, at most 2.5rem × 12rem, e.g. a logo, 2026-11-20), `components/_forms.scss` (`.be-form__missing` + `[data-missing]`, `.be-form__field--full`) — first consumer: module-receipt's «Belegjournal» (2026-11-12, `receipt.md`) |
| Login page | `components/_login.scss` |
| GUEST full-page wrapper (login/setup, no chrome) | `components/_guest.scss` (`.be-guest`) |
| Shell (grid: topbar / band / crumb / rail + work area, header slots, add-picker, columns/drawers, topbar right cluster env/avatar (no bell since 2026-11-15), `body.backend` base, responsive) | `components/_shell.scss` |
| Shell Störer band (`.be-shell-banner`, white-on-danger, full width, non-dismissible) — shared by the crawl block (SEO-NOINDEX-001) and the missing canonical base URL (ADR-030) | `components/_shell-banner.scss` |
| Left sidebar (subnav tree) | `components/_subnav.scss` |
| Avatar dropdown panel | `components/_service-panel.scss` |
| Dashboard overview page (+ its responsive) | `components/_overview.scss` |
| Card list (cards per group, ordered by hand — Webseiten › Inhalte) | `components/_overview.scss` (the card) + `components/_card-list.scss` (the rows) |
| Make an embedded foreign fragment (`.dms`, later others) follow the backend palette/theme | `components/_dms-host.scss` — bind that fragment's own tokens to `--be-*`; never edit the fragment |
| Resizable panes, pane scrolling, drag handle, narrow-screen detail overlay | `kernel/shared/res/scss/components/_split.scss` (`.z77-split`) — SHARED, host-neutral; edit only for geometry |
| Make `.z77-split` follow the backend palette | `components/_split-host.scss` (4 tokens) |

## shell regions (glossary)

ONE region vocabulary for the backend shell and the member shell (decided 2026-09-28,
SHELL-GLOSSARY-001). The English name is the job name used in new classes and template
suffixes; the German column is the word used when talking about the screen (it matches
[`arbeitsflaeche-bauplan.md`](../03-development/arbeitsflaeche-bauplan.md)). The existing
classes are NOT renamed — this table is their translation. Member is the reference shell.
Where each ACTION goes between these regions is [ADR-033](../02-decisions/adr-033-shell-action-placement.md).

![Shell regions — backend and member side by side, same colour = same region](../01-handbook/shell-regions.svg)

| Region | Backend | Member | German |
|---|---|---|---|
| Shell (grid root) | `.be-shell` | `.me-body--shell` | Schale |
| Top bar (right cluster: environment · «? Hilfe» `.z77-help-trigger` — only when the page carries help, ADR-048 addendum 2026-10-08 · avatar; the bell was removed 2026-11-15 until notifications exist, `backend.md`) | `.be-shell-topbar` (`--shell-bar`, `--be-topbar`) | `.me-shell__head-l` / `__head-r` (right: tenant · «? Hilfe» since 2026-10-09 · appearance · avatar · mark) | Kopfleiste |
| Area switcher (top left, over the rail) | `.be-shell-topbar__mod`, `.be-shell-mod*` | `.me-shell__area`, `.me-switcher` | Bereichswähler |
| Action cell (backend: the MOST FREQUENT action of the selected navigation entry — exactly one INSET button in the island accent, or empty; ADR-033 rev. 2026-10-08. Member: the actions on what the rail shows) | `.be-shell-band__slot--1`, template `{action}.act` (old: `.hc1`) | `.me-shell__act` | Aktionszelle |
| Toolbar (tabs first, then the tools in secondary form — left-aligned; no primary button once a screen is migrated, ADR-033 rev. 2026-10-08. **One exception, rev. 2026-10-10:** a view of the WHOLE collection, which needs no selection and is not a tool — the Drive's «Papierkorb» — stands as a tab at the RIGHT end, pushed there by a gap element; tools on the selection keep the left. A LIST's «Hilfe» `.z77-help-trigger` closes it at the right end, written by the shell when the controller attached help with `toolbar: true` — HELP-003, 2026-10-20) | `.be-shell-band__slot--2`, template `{action}.toolbar` (old: `.hc2`) | `.me-shell__toolbar` | Werkzeugzeile |
| Tab row (backend only, optional; work column only since 2026-11-21, SHELL-RAIL-TOP-001) | `.be-shell-tabs`, `.be-viewtabs`, template `{action}.tabs` | tabs live inside `__toolbar` (`.me-tabs`) | Reiterzeile |
| Crumb line (position only; ONE fixed height — backend `--shell-crumb`, member `--crumb-h`, track and cell, the cell clips; no help trigger since 2026-10-08, member since 2026-10-09; backend: work column only since 2026-11-21, SHELL-RAIL-TOP-001) | `.be-shell-crumb__slot--2`, `.be-crumb`, template `{action}.crumb` (old: `.hc3`) | `.me-shell__crumbs`, `.me-crumb` | Krumenzeile |
| Crumb gap (island cell left of the crumb line — member only. The backend's `.be-shell-crumb__slot--1` was removed 2026-11-21, SHELL-RAIL-TOP-001: its «Dashboard» link is the rail's first row now) | — | `.me-shell__crumbgap` | Krumenlücke |
| Rail (left orientation column; backend: from directly under the action cell to the bottom, grid rows 3–5, SHELL-RAIL-TOP-001) | `.be-shell-col--1` (`--shell-c1`), content `.backend-subnav` | `.me-rail` (`--rail-w`) | Schiene |
| Way back (the «Dashboard» link — the rail's FIRST row, `--shell-crumb` high, sticky; not on the dashboard itself; owner 2026-10-22, in the rail since 2026-11-21) | `.be-shell-home` at the top of `.be-shell-col--1`, from `crumbRoot` | — | Dashboard-Link |
| Rail-top selection (a choice that holds for the whole AREA — the fiscal year; above the menu entries, under «Dashboard»; ADR-033 rev. 2026-10-08) | `.be-shell-select` at the top of `.be-shell-col--1`, section `railSelect`, template `{action}.select` | — | Bereichsauswahl |
| Work area (content column) | `.be-shell-col--2` | the detail pane `.z77-split__pane--detail` inside `.me-shell__work` (which is the whole row: rail + detail) | Arbeitsfläche |
| Seam (divider between rail and work area) | no class of its own; the handle is `.be-shell__resizer` | `.me-shell__seam` | Naht |
| Drawer (phone: area switcher + rail (backend: «Dashboard», rail-top selection, menu) slide in together from the menu icon; the member's crumb gap is dropped. Backend: the action cell is NOT in it — it is a square icon at the right end of the toolbar row, rev. 2026-10-08) | `.be-shell.is-drawer-l`, icon `.be-shell-topbar__burger` (`shell.js`), below 767px | `#me-drawer` checkbox, icon `.me-shell__burger`, `.me-shell__backdrop` (CSS only), below 60rem — action cell still inside | Schublade |
| Banner (shell-level, non-dismissible) | `.be-shell-banner` | — | Störer |
| State (dot + text) | `.be-shell-status` | `.me-band` | Zustand |

- **Band** is not a region of its own: it is the backend's name for the ROW that holds action
  cell + toolbar (`.be-shell-band`, `--shell-band`). The member has no such row name. Since
  2026-10-08 the band is exactly as high as the top bar: `--shell-band: var(--shell-bar)` (48px)
  — one value, area switcher and action cell form one column of equal cells.
- **Developer canvas** — the owner's design canvas of the backend shell, where the standard was
  worked out (2026-10-08): <https://claude.ai/artifact/4hTQySATC3KMhqxN7RZMGh> (rules and
  building blocks, one board per area, the phone). Extend it when a new area comes; the target
  table below is its text form.

## action cell per area (target)

The TARGET of ADR-033's revision 2026-10-08, from the developer canvas — the most frequent
action of each navigation entry. «—» = the cell stays empty. «(built)» = checked against the
template on 2026-11-14: a host screen's auto-loaded `{action}.act.tpl.php`
(`BackendAbstractController::loadHeaderSlots()`), or a fragment module's partial added to
`hc1` by its trait (`act.tpl.php`; older names `captureAct`, `editAct`, `addButton`,
`openButton`). Deviations from the target are named in the row and in `## pending`. Kinds: create = accent, confirm =
green (`.be-btn--confirm`), picker = `.be-shell-add` with «▾» (several kinds; a click opens the menu, the everyday kind
first; the split picker is retired, ACTION-PICKER-001).

**Look** (owner 2026-10-08, «Insel-Akzent», after the live look — replaces «flush»): the button
sits INSET in the cell (cell padding 7px 8px, radius 7px, the cell's height less the padding).
Create = the ISLAND's light `--be-accent` with the island's dark `--be-on-accent`; confirm =
`--be-confirm-island` (light green `#6fd49c`) with `--be-on-confirm-island` (`#0f2a1b`) in every
palette. Dark mode has no island: create takes the dark theme's (light) `--be-accent` with
`--be-on-accent-page` (the dark ground), confirm the same light green. **Exception Schwarz-Weiss
light** (owner 2026-11-26, decision 1 = B, PALETTE-SW-001): no dark island — the column stays white
with a black line on its right; create = black with white ink, confirm = `#1a7f4b` with white ink.
A picker panel in the cell
is the **shell card** (`@mixin shell-card`, `_shell.scss`; owner 2026-10-08 — the first build's
pure white card did not belong to the palette): a light TINT of the page accent —
`color-mix(--be-accent-soft-page 45%, --be-surface-page)`, a 1px line
`color-mix(--be-accent-page 18%, --be-accent-soft-page)`, hover and the current item the full
`--be-accent-soft-page` with the page accent as ink; dark theme: the dark accent-soft is too
close to the surface, so the card mixes the page accent in (9% card, 28% line, 20% hover/current)
— a dark surface with a palette cast, light text. Shadow `0 8px 24px rgba(0,0,0,.35)`, radius 8px,
padding 6px, items 8px 10px, at least as wide as the button and growing with its longest item
(SHELL-ADD-WIDTH-001); it resets the island tokens to `--be-*-page`.
No value per palette — it reads the page tokens. Phone: the square in the toolbar is OUTSIDE
the island and flush — page accent (`--be-accent-page` + `--be-on-accent-page`), confirm
`--be-confirm`; a picker shows only its caret (one square that opens the menu), the panel
anchors right inside the viewport.

| Area › entry | Action cell | Kind |
|---|---|---|
| Webseiten › Inhalte | «+ Inhalt» | create (built) |
| Webseiten › Metadaten | — | n/a |
| Webseiten › Übersetzungen | «+ Eintrag ▾» (menu: Texteintrag, Slug-Eintrag) | picker (built; split until 2026-12-22) |
| Webseiten › Navigation | «+ Eintrag» | create (built) |
| Webseiten › Navigation › Nav Alias | «+ Alias» | create (built) |
| Finanzen › Journal | «Buchen» (`captureAct`, submits the capture form) | confirm (built) |
| Finanzen › Belegjournal | «Journal verbuchen …» (built 2026-11-12, `receipt.md` — disabled with its reason only while empty; opens the posting WINDOW with the cut-off, proposed today (E16, `partials/postConfirm`); the toolbar carries the tabs «Im Journal» · «Verbuchte Journale») | confirm (built) |
| Finanzen › Kreditorenjournal | «↑ PDF hochladen» — the kernel `partials/upload` in its `cell` shape, several PDFs, the whole work area the drop target (built 2026-11-15, stage 1b, `creditor.md`); the toolbar carries the tabs «Im Journal» · «Gesperrt» · «Verbuchte Journale». In stage 1c «Journal verbuchen …» takes the cell and the upload moves to the toolbar (creditor plan §8) | create (built) → confirm (1c) |
| Finanzen › Auswertungen | — | n/a |
| Finanzen › Änderungsprotokoll | — | n/a |
| Finanzen (whole area) | fiscal year at the TOP OF THE RAIL | selection (built) |
| Aufträge › Aufträge | «+ Neuer Auftrag» (opens the order window; built 2026-10-14, `order.md`) — the toolbar carries the nine phase tabs (Eröffnet … Gelöscht), «Fakturieren …» the selection bar of «Termin» and «Geliefert» | create (built) |
| Aufträge › Debitoren | — | n/a |
| Aufträge › Rechnungen | «+ Rechnung» | create (built) |
| Aufträge › Faktura-Journal | «Journal verbuchen …» (built 2026-10-23, ADR-054 — disabled with its reason while empty; opens the posting WINDOW, errors only while blocked — E16, 2026-11-12; the toolbar carries the tabs «Im Journal» · «Verbuchte Journale» and «Journal drucken») | confirm (built) |
| Aufträge › Zahlungseingänge | «↑ camt.054 Upload» — the kernel `partials/upload` in its `cell` shape (a `<label>` with the text glyph «↑», not a `.be-icon`); the whole work area is the drop target (fetch.md UPLOAD-001) | create (built) |
| Aufträge › Mahnungen | — (the toolbar carries the tabs «Fällig» · «Gemahnt» · «Erledigt» and the tab's tools — «Stichtag» or the filters; «Mahnlauf starten» the selection bar of «Fällig», «Per E-Mail senden …» of «Gemahnt»; built 2026-12-09, `debtor.md`) | n/a |
| Aufträge › Lager › Bestand | **+ Wareneingang** \| ▾ (menu: Korrektur … · Schwund … · Bruch … · Anfangsbestand …) — each opens the window «Lagerbewegung» of its kind (P7b stage 3, built 2026-12-19, `article.md`); the toolbar carries the Warengruppe, «Bestand» (Alle / negativ) and «Status». The one-time step «Lager in Betrieb nehmen …» (stage 4) stands above the list's header, not here, until it is done | create |
| Aufträge › Lager › Bewegungen | the same cell as Bestand (board answer 4); the toolbar carries «Art» and the Warengruppe (built 2026-12-18, the cell 2026-12-19, `article.md`) | create |
| Aufträge › Lager › Inventur | + Inventur (built 2026-12-19, `article.md`); the toolbar carries the view tabs «Offen» · «Abgeschlossen» | create |
| Kontakte › Kontakte | «+ Kontakt» | create (built) |
| Newsletter › Newsletter | «+ Newsletter ▾» (Wie letzter Newsletter, Leer, Aus Vorlage …, Aus Newsletter …; built 2026-12-05, ADR-062 stage 5; split until 2026-12-22) | picker (built) |
| Newsletter › Marketing-Datensätze | «+ Datensatz \| ▾» (split: Adressen einfügen / CSV importieren …; built 2026-12-05, renamed 2026-12-17, ADR-063) | create (built) |
| Newsletter › Anmeldungen | EMPTY — nothing is created by hand, a sign-up comes from a form only (built 2026-12-19, ADR-064 stage 5) | n/a |
| Drive › Dokumente | «+ Hochladen» | create (built) |
| Stammdaten › Mandant | «Speichern» («Mandant anlegen» while there is no record) | accent (ADR-033 addendum 2026-10-16); built as `confirm` — `editAct.tpl.php` still carries `be-btn--confirm` (pending) |
| Stammdaten › Geschäftsjahre | «+ Geschäftsjahr» (`openButton`) | create (built) |
| Stammdaten › Kontenplan | «+ Konto» (`addButton`) | create (built) |
| Stammdaten › MWST-Codes | «+ Steuercode» | create (built) |
| Stammdaten › Belegvorlagen | «+ Vorlage» (opens the template window; built 2026-11-12, `receipt.md`) | create (built) |
| Finanzen › Bankkonto | «↑ camt.053 Upload» — the kernel `partials/upload` in its `cell` shape, the whole work area is the drop target; EMPTY while no bank account takes statements (built 2026-11-17, `bank.md`) | create (built) |
| Finanzen › MWST-Abrechnungen | «Neue Abrechnung» (owner decision 3 of 2026-11-25 — «Nächste Abrechnung» until then) — WITHOUT «+» (it opens the first elapsed period not settled, a period already computed, nothing is created), accent; the glyph `icon-arrow-right` for the phone square; EMPTY when no elapsed period is open (built 2026-11-24, renamed 2026-11-25, `financial.md`) | accent (built) |
| Finanzen › MWST-Abrechnungen › one return (tabs «Formular · Herkunft · Abstimmung», tool «PDF»; posted: «Beleg», «Aufheben …» for admins) | «MWST buchen …» (`be-btn--confirm`, green, WITHOUT the check mark — owner decision 4 of 2026-11-25, a deviation from §2 of the recipe; the glyph `icon-file-check`, a document with a check mark, for the phone square — owner 2026-11-25, FIN-VAT-ACTCELL-001) while the open period has no blocking point; EMPTY otherwise — the reason is the first open point, no disabled button (decision 5); EMPTY on a posted return (built 2026-11-25, `financial.md`) | confirm (built, glyph `file-check`) |
| Finanzen › MWST-Abrechnungen › Buchungen einer Ziffer | — (a list of a report; the tabs stay with «Herkunft» active) | n/a |
| Stammdaten › Bankkonten | «+ Bankkonto» (opens the bank account window; built 2026-11-17, `bank.md`) | create (built) |
| Stammdaten › Zahlungsarten | «+ Zahlungsart» (the window of «Bezahlt mit», E10; built 2026-11-12, `receipt.md`) | create (built) |
| Stammdaten › Kreditoren | empty — a creditor is made by the role «Kreditor» in the contact editor (the debtor decision of 2026-10-12); built 2026-11-15, `creditor.md` | — (none) |
| Stammdaten › Debitoren | — (since 2026-10-12: a debtor is made in the contact dialog, role «Debitor» — `debtor.md`) | n/a |
| Stammdaten › Zahlungskonditionen | «+ Kondition» | create (built) |
| Stammdaten › Zahlungsziele | «+ Zahlungsziel» | create (built) |
| Stammdaten › Mahnstufen | «+ Mahnstufe» | create (built) |
| Stammdaten › Auftragsstatus | «+ Status» (opens the status window; built 2026-10-14, `order.md`) | create (built) |
| Stammdaten › Warengruppen | «+ Warengruppe» (opens the group window for a root group; a sub-group from its parent's row icon; built 2026-10-14, `article.md`) | create (built) |
| Stammdaten › Artikel | «+ Artikel» (opens the article window — with `?group=` while the list is filtered by a product group, the rail-top picker; built 2026-10-14, `article.md`) | create (built) |
| Stammdaten › Adresstypen | «+ Adresstyp» | create (built) |
| Stammdaten › Kontaktgruppen | «+ Kontaktgruppe» (opens the group dialog for a root group; a sub-group from its parent's ⋮ «Untergruppe anlegen»; built 2026-12-08, `contact.md`) | create (built) |
| Stammdaten › Benutzer | «+ Benutzer» | create (built) |
| Service › Protokolle › Anmeldeprotokoll | — | n/a |
| Stammdaten › App-Benutzer | «+ App-Benutzer» (opens the window of a new app user — person first; built 2026-11-12, `api.md`; replaces «Geräte» and its «+ Gerät koppeln») | create (built) |
| Service › Backup | «↓ Sicherung ▾» (Daten, Datenbank, Gesamtprojekt) | picker (built; split until 2026-12-22) |
| Service › E-Mail | — | n/a |
| Service › Jobs | — | n/a |
| Service › Import | «Plan berechnen» (only while no plan exists — then «Übernehmen» / «Verwerfen» stand in the toolbar and the cell is empty) | target confirm; built as `be-btn--primary` with `icon-plus` (pending) |
| Service › Protokolle › Formular-Protokoll | — | n/a |
| Service › Statistik | — | n/a |
| Service › Protokolle › Logs | — | n/a |
| Service › Postausgang | — (a log of the outbox; «Versand starten» is the pending-step band above the list, built 2026-10-22, `mailing.md`) | n/a |

## buttons, tabs, switch

One look per KIND of control (owner 2026-10-08) — the eye learns the look once, not per screen.
The rules are in `## rules`; this is the vocabulary.

**An icon replaces a word only where the word does not fit, or where the layout prescribes
one** (owner 2026-10-10, measured at «? Hilfe»: the badge beside the word said «Hilfe»
twice). So: the word on a desktop, the icon on a phone — and the label goes away VISUALLY
there (`clip-path`, as `.be-shell-band__slot--1 .be-btn__label` does), never
`display: none`, or the button loses its name. The leading KIND glyph of an action («+»
create, «↑» upload, «✓» confirm) is exempt: it marks the kind, it does not repeat the
label.

⚠️ **The help trigger is the icon alone, on every screen size** (owner 2026-11-27, replaces the
«? Hilfe» measurement above for this one control): a square button, a ringed «?» in the text
colour, the frame of the view switcher beside it (`_help-host.scss`). The button's accessible
name and tooltip stay «Hilfe (F1)» (`aria-label` on the button, the word span is `aria-hidden`).
The KI-Assistent variant is its «✦» alone in the same square (owner 2026-11-27, same day), name
«KI-Assistent» kept; the window title bar keeps the word «Hilfe».

⚠️ **The view switcher (frontend | backend) is the icon alone too** (owner 2026-12-15, replaces the
pill with dot, word and chevron): `.backend-topbar__env`, the same square, the filled glyph
`icon-view-switch`, name and tooltip «Ansicht wechseln». Its menu shows one icon per view
(`ViewAreaIcons`, a new view area adds its entry there, else the grid icon) and marks the current view by
ground, weight AND check mark.

| Kind | Class | Look |
|---|---|---|
| Create | `.be-btn--primary` | accent fill, «+» — the action cell's create action (there: the island's light accent, dark ink) |
| Confirm (booked / finalised) | `.be-btn--confirm` | green fill (`--be-confirm`, from `--be-good`, white text) — Buchen, Journal verbuchen …, Fakturieren … in a list's selection bar; in the action cell `--be-confirm-island` (light green, dark ink). «Speichern» is NOT confirm: it takes the accent like create (ADR-033 addendum 2026-10-16) |
| Secondary | `.be-btn` (base) = `.be-btn--ghost` | surface with border — Drucken, Neuer Ordner, Abbrechen |
| Danger | `.be-btn--danger` | red border and text, never filled; «…» when a confirmation follows |
| Confirm that opens a dialog | `.be-btn--confirm-open` | green LINE and ink (`--be-confirm-ink`), never filled — a «…» confirm such as «Fakturieren …» in the order window and the invoice form (was «Buchungsdruck …» until ADR-054, 2026-10-23); the fill is the dialog's button (ADR-033 addendum 2026-10-18) |
| Add a row to a form | `.be-btn--add` (+ `--sm`) | dashed line, the «+» in the accent, no fill — «+ Artikel», «+ Textzeile» under the order's positions (2026-10-18); it adds to what is there, it creates no record (that is `--primary`) |
| Leave | `.be-btn--quiet` | text only, at the end of an action row behind `.z77-form-actions__sep` — a button that LEADS somewhere («Zurück», «Zur Liste», «Abbrechen»; `modalActions` `cancelKind` 'quiet', the default; 'ghost' is the outlined alternative). Never «Schliessen»: since the [ADR-049 addendum 2026-12-08](../02-decisions/adr-049-form-action-bar.md) the × alone closes a dialog or window |
| Save with nothing to save | `.be-btn[data-dirty-submit][aria-disabled="true"]` | quiet: line and muted ink, readable, no fill — core.js «dirty forms» switches it back to its fill as soon as a field differs (order window 2026-10-18) |
| Status in an action row | `.be-status-field` (+ `--accent` / `--warn` / `--good` / `--danger`) | a FIELD: input look, «Status» label, phase dot, name — a link to the status change or the wrapper of a start-status select; replaces `.be-status-pill` |
| Tab (language, mode, view) | `.be-viewtabs` (aliases until migrated: `.be-tabs`, in-band `.be-lang-switch`) | text with an accent underline, never a box. **Schwarz-Weiss only** (owner 2026-11-27, VIEWTABS-SW-001): the active tab is a solid black fill (`--be-active` `#000000`, white ink — owner 2026-12-15, was «Fernblau» `#4d6f8f`; dark: white, black ink), rounded, inset by the band's padding — no underline, not grey |
| Tab over sections of ONE form (radio tabs) | `.be-viewtabs__tab--for` (a `<label for>` of a `.be-radiotabs__radio` in the form) — the Mandant's Briefkopf · UID und MWST · Konten · Belege (its only user) | the same underline tab; switches a panel, not a page |
| Switch (on/off) | `.be-switch` (checkbox inside); `.be-switch--for` (a `<label for>` of a `.be-reveal__toggle` placed before it — the journal's «MwSt»); `.be-switch__label-more` (the tail of a label that leaves on a phone — the Kreditorenjournal's «KI-Erkennung» → «KI» in the toolbar; the input keeps the full name in `aria-label`) | the only on/off form. **On / off by FORM, never by colour alone** (owner 2026-12-08, board «Schalter» variant A, SWITCH-NOCOLOR-001): ON = filled dark track, knob right, a ✓ in the free part of the track; OFF = light track with an outline, a smaller knob left, the track empty — readable alone, in black/white and for colour-blind users; an inactive list row's text is muted (the row markers `.be-list__row--inactive` / `.be-tree__node--inactive`, the switch itself never dimmed) |
| List filter over a long tree (a node of a tree, not an area: the article list's «Warengruppe», owner 2026-10-18) | `.be-tree-picker` (kernel `partials/treePicker`, core.js «tree picker»), in the TOOLBAR | a FIELD like `.be-status-field` (input look, muted label, the chosen node's path shortened «A › … › Z», caret) + «×» to clear; the popover (card, `--be-line-strong`, `--shadow-lg`): search over all levels (hits with their parent path, matches as `mark` in `--be-warn` 28 %), the path line back, ONE level with «Alle in «X»» first, counts in mono, «›» to the children; without JS a `<details>` with every node as an indented link |
| Link / navigation entry (hover) | `@include link.hover($bleed, $radius, $focus)` from `components/_link-hover.scss` — rail nodes, «Dashboard», crumbs, area name and switcher tiles, environment items, row menu and picker items, service-panel rows, tile links / rows / figures, pending rows, pager links, tree-picker links / steps / entries, a state link in a list row (LINK-HOVER-001) | a soft grey rounded ground on hover and keyboard focus: `color-mix(in srgb, var(--be-text) 10%, transparent)` as a background IMAGE over the element's own ground; text colour unchanged; `$bleed` = padding taken back as negative inline margin for a link without padding of its own (the text does not move); `--radius-sm` unless the element has its own radius |
| Area selection | `.be-shell-add--select` in `.be-shell-select` | dropdown at the top of the rail: «Variante B» — inset like the action button (7px 8px, radius 7px, its height), island `--be-accent-soft` fill, 1px island-accent frame, the value (`.be-shell-select__value`) bold in the accent, the caret right (in the text colour since 2026-12-22, SELECT-CARET-001); the list = the floating shell card (control width, `max-height` with own scroll), current item with a check mark, `.be-shell-add__sep` before «Alle Jahre» |
- When a form grid lays out fields (`.be-form__grid`, `--single`) → MUST size its columns `minmax(0, 1fr)` and give `.be-form__field` `min-width: 0`; MUST NOT use a bare `1fr` — a column's minimum is then its widest content (a native file field, a long option) and the grid grows past its window (owner 2026-11-19: «Geschäftlich buchen …» overflowed, «Gegenkonto» cut off).
- **Slot numbers are positions, not names.** `hc1|hc2|hc3` and `__slot--1|--2` say where a
  thing sits, not what it is — `hc3` meant column 3 before it meant the crumb line
  (SHELL-COL3-REMOVED-001), which is exactly the confusion a job name prevents.
- **«Kopfzeile» is not a region name** — it was used for the top bar, the band and the crumb
  line. Say Kopfleiste, Aktionszelle/Werkzeugzeile or Krumenzeile.

## backend theme tokens (--be-*)

Defined in `tokens/_colors.scss`, declared on the `.be` wrapper (`<html class="be">`), not `:root` (ADR-018). Eight palettes. Default **`schwarzweiss`** «Schwarz-Weiss» since 2026-11-26 (owner, design-lab handoff step 1, PALETTE-SW-001; `UserPreferences::DEFAULT_PALETTE`, first in `Palettes::all()`); `salbei` was the default 2026-10-17 – 2026-11-26 (ADR-051 addendum: the owner's order-window draft as a palette). Salbei is the `.be` block and the bare `[data-be-theme="dark"]` block — the BASE, what applies when no palette block matches; every other palette, the default included, overrides it with `[data-be-palette="schwarzweiss|werkbank|citrus|coral|lagune|beere|sonne"]` and `[data-be-palette="…"][data-be-theme="dark"]` (kept after the `.be` block in source → wins at equal specificity). A user who stored a palette keeps it — and `UserPreferences::toArray()` always writes the palette, so whoever saved ANY preference before 2026-11-26 (appearance, partial labels, page editor) stays on the palette of that day.

| Schwarz-Weiss | bg | surface | surface2 (card) | topbar | text / topbar-text / muted / line / accent / good / warn | accent-soft | on-accent |
|---|---|---|---|---|---|---|---|
| light | `#e4e4e3` | `#f2f2f2` | `#ffffff` | `#ffffff` | `#000000` | `#e4e4e3` | `#ffffff` |
| dark | `#1e1e1e` | `#2a2a2a` | `#3a3a3a` | `#2a2a2a` | `#ffffff` | `#2a2a2a` | `#000000` |

Fixed derived roles for this palette only (the shared formulas would go wrong): `--be-confirm`
`#1a7f4b` in both themes — mixed from `--be-good` it would be black, and «Bestätigen» stays green
(green only for confirming / posting); `--be-confirm-ink` `#1a7f4b` light, `#5cc98c` dark; dark
`--be-field` `#2a2a2a` and `--be-row-tint` `#333333` (the draft's dark field is darker than the
card; the formula mixes toward the text and would lift it). Light field and row tint stay derived;
`--be-line-strong` derives to black / white. `--be-danger` stays `#dc2626`. Light-mode column 1 is
NOT a dark island (owner 2026-11-26, decision 1 = B): white `--be-nav`, `--be-surface #f2f2f2`,
`--be-surface2 / --be-field #ffffff`, `--be-row-tint #f2f2f2`, black ink, line and accent,
`--be-accent-soft #e4e4e3`, `--be-on-accent #ffffff`, `--be-confirm-island #1a7f4b` with white
ink, `color-scheme: light`, and a black line on its right (column, action cell, topbar module zone).
Two roles exist in this palette ONLY (owner 2026-11-27, VIEWTABS-SW-001, the design lab's tokens):
`--be-active` / `--be-on-active` — the fill and ink of the active view tab, `#000000` (owner 2026-12-15, was «Fernblau» `#4d6f8f`) /
`#ffffff` in light, `#ffffff` / `#000000` in dark. Read only by palette-scoped rules
(`[data-be-palette="schwarzweiss"] .be-viewtabs__tab.is-active` in `_shell.scss`, the radio-tab
labels in `_radiotabs.scss`); the other palettes keep the underline.

| Salbei | bg | surface | surface2 (card) | text | muted | line | accent | accent-soft | good | warn |
|---|---|---|---|---|---|---|---|---|---|---|
| light | `#f3f4f2` | `#f9faf8` | `#ffffff` | `#1d2421` | `#66706b` | `#dde1dd` | `#1f6b5c` | `#e2efeb` | `#2f7d4a` | `#9a5b00` |
| dark | `#141816` | `#181d1b` | `#1c211f` | `#e4e9e6` | `#98a29d` | `#2d3431` | `#6cc3ad` | `#1f3530` | `#8fd18a` | `#e3ac5c` |

From the draft: bg, sheet → `--be-surface2`, fg, muted, line, accent, accent-soft, warn (light and dark block); `--be-surface` (between ground and card), `--be-topbar` (= surface), good and the light-mode island (deep sage `#1a2f29`, accent `#6cc3ad`) are additions — the draft has no shell. `--be-danger` stays the shared `#dc2626`.

**Derived roles** (ADR-051 decision 2) — declared once on `.be` next to `--be-confirm`, every palette and theme (exception: the fixed values of Schwarz-Weiss above); redeclared on the light-mode island so they follow its dark set:

| Token | Formula | Salbei light (draft) | Salbei dark (draft) |
|---|---|---|---|
| `--be-field` (input ground) | `color-mix(in srgb, var(--be-surface2) 97%, var(--be-text))` | `#f8f8f8` (`#f8f9f7`) | `#222725` (`#232927`) |
| `--be-line-strong` (table head rule, strong frames, secondary button line) | `color-mix(in srgb, var(--be-line) 80%, var(--be-muted))` | `#c5cac6` (`#c3c9c4`) | `#424a47` (`#414a46`) |
| `--be-row-tint` (a secondary row — the row detail) | `color-mix(in srgb, var(--be-surface2) 96%, var(--be-text))` | `#f6f6f6` (`#f5f6f2`) | `#242927` (`#202624`) |

⚠️ Field and row tint mix toward `--be-text`, not toward `--be-bg` as the ADR's start formula said: the draft's dark field is LIGHTER than its card, which no mix with the ground can give.

**Faces** (ADR-051 addendum, replacing Inter): `--font-family-ui` / `-base` / `-display` = `'Instrument Sans', 'Segoe UI', system-ui, sans-serif`; `--font-family-mono` = `'IBM Plex Mono', ui-monospace, Consolas, monospace`. Self-hosted woff2 under `res/assets/fonts/instrument-sans/` (400/500/600/700) and `res/assets/fonts/ibm-plex-mono/` (400/500), latin + latin-ext with `unicode-range`, `font-display: swap`, each folder with its `OFL.txt`; taken from `@fontsource/*` 5.3.0, not a dependency. Published to `public/assets/backend/fonts/` like the CSS. The page CSP ships report-only (`SecurityHeaders`: `default-src 'self'`, which covers the self-hosted fonts); an enforced CSP must keep fonts on `'self'`. The Inter files are gone from the package (a project's published `fonts/inter/` copy is dead and may be deleted).

**Font sizes and the font slider** (`tokens/_typography.scss`, FONT-SCALE-LINEAR-001; flat baseline FONT-FLAT-001, owner 2026-11-26). The slider (service panel › Aussehen › Schriftgrösse, 85–115 %, step 5, default 100 in the middle — 7 stops) sets `--be-font-scale` on `<html>`; it acts ONCE, on the root: `html { font-size: calc(1rem * var(--be-font-scale)) }` = 16px × slider. Every `rem` follows from there — the tokens below, spacing, and the shell's heights and widths that hold text (`--shell-bar` 3rem, `--shell-crumb` 2rem, `--shell-tabs` 2.375rem, `--shell-c1` 15.5rem, the rail's node 2rem, the service panel 20rem, the module panel 22.5rem …). The tokens carry no slider factor of their own.

**One measure (FONT-FLAT-001, owner 2026-11-26).** Every font size in the backend is 16px at 100 % — lists, number column, rail, navigation, menus, tabs, buttons, forms, service panel, cards, overview, help/assistant hosts, the Drive (DMS, `--dms-font-size-*` = 1rem), the media field and the upload component (`1rem`, host-neutral). The six token names stay and the existing uses keep them, so the former intent of each place stays readable; the tiers (smaller heads, hints, badges; larger titles) are re-introduced later, deliberately, with the owner (`## pending`). This replaces the tiered table and the 80–120 % range of the same morning.

First smaller size back (owner 2026-11-27): in the service panel the meta line under the name
(«superUser · z77 Backend»), the palette buttons and the footer are `.75rem` (25 % below the
baseline, follows the slider); the rows lost their grey sub line («Debug-Overlay, API-Logs» …) —
the panel shows each label alone.

| Token | Value | at 0.85 | at 1.0 | at 1.15 | former tier (14px root) |
|---|---|---|---|---|---|
| `--font-size-xs` … `--font-size-2xl` | `1rem` | 13.6px | 16px | 18.4px | xs 12 · sm 13 · md 14 · lg 15 · xl 18 · 2xl 20px |

Exceptions — a size that is not text, or small text in a fixed small shape (rem, so they still grow with the slider): the glyphs (✓ / – in the checkbox `_forms.scss` `.be-choice__input::after` and `.be-reveal__label::before`; the ✓ of an ON switch `_switch.scss` `.be-switch__track::before`; the caret `.be-caret` and the select caret (`--be-caret-size`, SELECT-CARET-001); the × of flash, popup and `.be-rows__remove`; the ⋮ `.be-tree__menu` and DMS `.dms-rowmenu`; the sort arrows `.9em`; the area switcher's glyph `.be-shell-mod__apps`; the window and help title-bar buttons; the ✦ of the assistant trigger and the «?» badge of the help trigger; the upload ↑ and its row ✓/!; the small and large «A» either side of the slider) and the initials in the avatar circles (`.backend-topbar__avatar`, `.backend-service-panel__avatar`) and the environment pill's mono label. Out of scope: mail templates, the frontend, the member area, kernel debug output and the statistics report (`StatsController/_report`, «paper» with its own scoped styles, also printed and opened without the backend stylesheet).

Capped regions (`.be-font-cap`, the mixin `font-size-capped` — today the service panel's INFO dump and its row badge) redeclare the same tokens as `rem × min(slider, cap) / slider` = base size × min(slider, `--be-font-scale-cap`): with the cap at `1.0` they are 16px from 100 % up to 115 % and shrink with the slider down to 85 % (FONT-CAP-001). The cap only reaches text sized through a `--font-size-*` token. `.be-btn` is NOT capped since 2026-11-26 — a button grows with the slider like every other text. The stored value is clamped to 0.85–1.15 (rounded to the 5 % step) by `UserPreferences` on read and on write; a value stored under the 80–120 range (0.80) reads 0.85 — no migration.

Active palette + theme are written by `BackendAbstractController::html()` as `data-be-palette` / `data-be-theme` attributes on the `<html>` element (rendered by `html-shell-skeleton.tpl.php`, `html-guest-skeleton.tpl.php` and `html-bare-skeleton.tpl.php`; also `--be-font-scale` as an inline style). `appearance.js` updates these attributes on user clicks for instant switching and POSTs the change to `/backend/system/system/save-preferences` for persistence. No JS-side token mirror — `_colors.scss` is the single source of truth.

| Token | Use |
|---|---|
| `--be-bg` | page background |
| `--be-surface` | panel surface between ground and card (top bar, panels) |
| `--be-surface2` | the card (the draft's «sheet») — the lightest surface in light, white in Salbei light |
| `--be-topbar` | top bar background (was `--be-rail` until 2026-09-28 — SHELL-GLOSSARY-001) |
| `--be-topbar-text` | top bar text color (was `--be-rail-text`) |
| `--be-text` | primary text |
| `--be-muted` | secondary / helper text |
| `--be-line` | borders and dividers |
| `--be-accent` | primary accent color (black / white in the default Schwarz-Weiss, dark sage green in Salbei) |
| `--be-accent-soft` | accent at low opacity (the active / current entry, the area selection) — NOT the hover of a link, which is the neutral grey of `_link-hover.scss` (LINK-HOVER-001; accent-soft is tinted in every palette but Schwarz-Weiss) |
| `--be-good` | success / green indicator |
| `--be-warn` | warning / orange indicator |
| `--be-danger` | the one danger red `#dc2626` (palette-independent) |
| `--be-on-accent` | ink on `--be-accent` (switch thumb, check mark) |
| `--be-confirm` / `--be-confirm-ink` / `--be-confirm-island` | confirm fill / confirm line + ink / confirm in the action cell (see ACTION-CELL-ISLAND-001) |
| `--be-*-page` | the page's own surface, text, line, accent — island-proof (see ACTION-CELL-ISLAND-001) |
| `--be-field` / `--be-line-strong` / `--be-row-tint` | derived roles, see above |

## status signs

Design-lab handoff «Statuszeichen, Schritt 1» (Lulu's signs, round 2026-11-26), owner decisions
2026-11-27 (STATUS-SIGNS-001). A status is a SIGN before its word instead of a coloured pill or a
dot: a circle one text line high, only fill and mark change; the word stays and stays in text
colour — form and word carry the meaning, never the colour alone. Red only for «dringend», green
only for «erledigt».

One home: `tokens/_signs.scss` — the signs as custom properties on `.be` (ADR-018), each an SVG
data URL, plus three mixins (`box`, `mask`, `image`) a component includes in its `::before`.

| Token | Meaning | Kind |
|---|---|---|
| `--be-sign-danger` | dringend — a disc, the «!» punched out | mask |
| `--be-sign-warning` | offen — a clock (hands about 12 and 4) | mask |
| `--be-sign-success` | erledigt — a ring with a check | mask |
| `--be-sign-info` | Hinweis / neutral — a ring with an «i» | mask |
| `--be-sign-cancelled` | storniert / aufgegeben — a ring with a slash (`.badge--cancelled`, first user «abgeschrieben» 2026-12-09) | mask |
| `--be-sign-success-img` | erledigt, filled — green disc `#1a7f4b` + white check; dark: `#3fb950` + black check (`[data-be-theme="dark"]`) | image (fixed colours) |

- **Mask** (one colour): the SVG gives the shape only, `background` the colour — the sign follows
  every palette and light/dark. **Image** (two colours): the SVG is the picture, one version per theme.
- **Size `1.25em`** (the lab's 20px at 16px text): it follows the font slider AND the line it stands
  in; the box is one line high (`1lh`, at least 1.25em) and the sign `contain`ed in it, so it sits
  centred on the first line also where the text wraps.
- **Mask beside the sprite.** The `<use>` sprite (`partials/icon-sprite.tpl.php`, `.be-icon`) stays
  the path for an icon IN markup; a status sign is pure CSS (`::before` + mask), no markup — the
  ~150 templates with a badge stay unchanged and the colour comes from a token. The CSP admits the
  data URL (`img-src 'self' data:`, `SecurityHeaders`). Not a breach of the icon rule below: the
  sign replaces the pill or the dot as the carrier of the state, it is no decoration of a control.

Where they sit (no markup or template changed):

| Place | Sign | Colour |
|---|---|---|
| `.badge` (base, also `--info`, `--muted`, `--primary`) | `--be-sign-info` | mask, `--be-text` |
| `.badge--warning` | `--be-sign-warning` | mask, `--be-text` |
| `.badge--danger` | `--be-sign-danger` | mask, `--be-danger` |
| `.badge--success` | `--be-sign-success-img` | image |
| `.badge--cancelled` (2026-12-09, «abgeschrieben» — debtor.md DEBTOR-WRITTEN-OFF-001) | `--be-sign-cancelled` | mask, `--be-text` |
| `.be-tile__todo` (a dashboard tile's row) | `--be-sign-warning` | mask, `--be-text` |
| `.be-tile__todo--urgent` | `--be-sign-danger` | mask, `--be-danger` |
| `.be-list__step` (the open step on top of a list, 2026-11-27) | `--be-sign-warning` | mask, `--be-text` |
| `.be-list__step--urgent` | `--be-sign-danger` | mask, `--be-danger` |
| `.flash-msg` (success, info) | `--be-sign-success` | mask, `--color-text` |
| `.flash-msg--error` | `--be-sign-danger` | mask, `--be-danger` |
| `.be-form__field-error` (not when emptied), `.z77-form-actions__errors` (host binding), `.be-modal__alert--error` | `--be-sign-danger` | mask, `--be-danger` |

`.badge`: no pill — no ground, no radius, no padding, no frame; word in `--be-text`, gap `.4rem`.
`.be-tile__todo`: the sign replaces the dot (`--dot` is gone), its column `1.25em`, gap
`--space-3`; the urgent row's figure is in text colour (was tinted red); hover = the shared link
hover (LINK-HOVER-001, was `--be-accent-soft`) like the pending list's row. `.be-modal__alert--error`: the sign stands absolutely in the left
padding (an alert holds free content — text, a list — that a flex row would split).

Decisions 2026-11-27 (owner):

1. **Danger as a MASK** (B): `--be-sign-danger` in `--be-danger` — the red follows the token; the «!»
   shows the ground behind it instead of white, no white rim in dark. The lab's two-colour
   `--be-sign-danger-img` (fixed `#991b1b`) is NOT built — it waits for the decided red (`## pending`).
2. **«erledigt» in a badge green FILLED**, as Lulu built it (the pair to «dringend»):
   `--be-sign-success-img` with fixed colours — a deliberate exception to «colours only through
   tokens» for this one image. A flash keeps the one-colour mask.
3. **Mask, not sprite** (see above).

Deviation from the lab's table: the flash ring is `--color-text`, not `--be-text` — the flash grounds
are the fixed light `--color-*-bg` in both themes, the dark theme's light `--be-text` would vanish on
them. The table's `.flash-msg--danger` does not exist (flash types: success / info / error).

## JavaScript (no build)

External files only, no inline `<script>` (the CSP allows `script-src 'self'`), no bundler —
each `*.js` is minified to its `*.min.js` with `npm run build:js` ([`js-build.md`](js-build.md)).
The former inline script in `partials/footer.tpl.php` went with that partial in the shell cleanup.

- **Every page — `layoutConfig.inc.php` `javascripts`** (served via the asset pipeline):
  - `Z77\Shared` / `core` — fetch envelope, windows, help, menus, rows, pickers, `--z77-scrollbar-width` …
  - `Z77\Shared` / `panel-toggle` — the `data-panel-trigger` dropdowns (service panel, `.be-shell-add` pickers)
  - `Z77\Shared` / `split` — `.z77-split` pane resizing, incl. the shell's column-1 handle
  - `Z77\Shared` / `upload` — the upload component (fetch.md UPLOAD-001)
  - `Z77\Module\Backend` / `appearance` — palette + dark-mode click handlers (sets `data-be-*` on `<html>`, POST to save endpoint)
  - `Z77\Module\Backend` / `system/cache` — service-panel cache-clear button
  - `Z77\Module\Backend` / `shell` — the phone drawer (`is-drawer-l`)
- **One screen — `addJs()` in the controller:** `content/editor` + `content/slot`, `navigation/list`, `backend-user/list`, `password-meter`, `password-toggle` (and module scripts of their own packages).

All layout entries default to `position: footer` + `defer: true`. To run a script before first paint, add `'position' => 'head'` — see commented example in `layoutConfig.inc.php`.

## templates that use these styles

```text
packages/module-backend/res/view/templates/
├── html-shell-skeleton.tpl.php      <html class="be" data-be-*> (token wrapper) → body.backend, .be-shell grid (layoutConfig documentTpl)
├── html-guest-skeleton.tpl.php      chrome-less GUEST skeleton (login/setup) → <body class="be-guest">, only $main
├── html-bare-skeleton.tpl.php       no chrome, for an iframe (the page editor's slot) → <body class="be-bare">
├── html-report-skeleton.tpl.php     the public statistics report — no backend CSS at all (stats.md)
├── partials/popupDialog.tpl.php     the popup's <dialog>: the shell's popup, the bare page's closed pattern
├── partials/shell/topbar.tpl.php    top bar: area switcher, installation name, env · help trigger · avatar + service panel
├── partials/shell/crumb.tpl.php     default crumb line
├── partials/shell/noindex-banner.tpl.php · system-banner.tpl.php   the Störer bands
├── partials/subnav.tpl.php          the rail (.backend-subnav)
├── partials/icon-sprite.tpl.php     the <symbol> sprite (.be-icon)
├── System/LoginController/loginAction.tpl.php
└── System/DashboardController/overviewAction.tpl.php
```

## rules

- When styling a label, title, tab or pill → MUST NOT set it in capitals (`text-transform: uppercase` or a typed-out word); weight and colour carry the hierarchy. Abbreviations and codes (MWST, IBAN, DE) stay. Every module, owner 2026-12-15 — [ADR-051 addendum](../02-decisions/adr-051-backend-cards-on-ground.md).
- When a backend SCSS change must be visible in a PROJECT → MUST run `npm run build:backend` (framework) AND `composer install` (project); the browser serves `public/assets/backend/css/base.css`, not the package file. MUST NOT conclude from a fresh `vendor/` that the project is current — with path repos/junctions `vendor/` is always current and `public/` is not (INST-ASSET-DIFF-001).
- When styling colors, spacing, or effects → MUST use `--be-*` token variables; values MUST NOT be hardcoded
- When setting a font size → MUST use a `--font-size-*` token (all `1rem` today, FONT-FLAT-001 — pick the name of the intended tier so the later re-introduction finds it); MUST NOT multiply it by `--be-font-scale` (the root already holds the slider — it would count twice, FONT-SCALE-LINEAR-001), MUST NOT give it in px (px ignores the slider) and MUST NOT add a raw rem size for TEXT. Only a glyph, or small text in a fixed small shape (avatar initials, the environment pill), keeps a raw size — in rem. When a height or width holds text → MUST be rem (it grows with the slider like the text in it), never px; borders, hairlines, radii and shadows stay px. A region whose text must not grow with the slider → `.be-font-cap` / `font-size-capped` (FONT-CAP-001), never a fixed size; a button is NOT such a region (owner 2026-11-26)
- When a surface sets its own dark or light ground (a theme, an island) → MUST declare `color-scheme` with it; MUST NOT fix a native control's option list or picker per control — the browser draws those from `color-scheme` (DARK-NATIVE-001)
- When declaring tokens (`--be-*`, `--color-*`, `--space-*`, …) → MUST place the default block on the `.be` wrapper selector (the `tokens/_*.scss` files), keeping the `[data-be-palette]` / `[data-be-theme]` override blocks after it; MUST NOT declare design tokens on `:root` (ADR-018; only `@font-face` in `tokens/_fonts.scss` stays global)
- When adding component styles → MUST live in `components/_*.scss`; MUST NOT be added to layout files
- When an embedded foreign fragment (`.dms`, later others) must follow the backend palette / dark mode → MUST bind that fragment's OWN tokens to `--be-*` in `components/_dms-host.scss` using a two-class selector (`.be .dms`, specificity `(0,2,0)` — the fragment's bundle loads AFTER `base.css`, so a one-class binding loses); MUST NOT edit the fragment's SCSS to reference `--be-*` (that breaks it for every other host — ADR-018 rule 4, [`css-dms.md`](css-dms.md) DMS-HOST-BIND-001)
- When building a NEW backend list screen → MUST use `.be-list` v2 (`__frame` > `__table` > `__head` + `__item` > `__row` > `__cell`), declaring the columns once as `--be-list-cols` on `__table`; MUST NOT use `.be-tree--hub` (v1, migration only) and MUST NOT glue several fields into one cell with `·` — that is the defect v2 exists to remove
- When a list row can be inactive → MUST mark the row (`be-list__row--inactive` / `be-tree__node--inactive`), name its name cell `be-list__cell--name` and put the «Aktiv» switch into the LEFT leading cell `be-list__cell--switch` (table rule 5b — not the right-aligned `be-list__cell--actions`); when the list has an active-state filter → MUST state it on the table (`data-active-filter="<value>"`) so «Inaktive» marks nothing (LIST-INACTIVE-STRIKE-001); MUST NOT strike or select a cell by position (`:first-of-type`, `:nth-child`)
- When a v2 list needs a select box, state switch, ⋮ menu, disclosure or action column → MUST add the matching `--`modifier on `__table` (`--select` / `--state` / `--menu` / `--disclose` / `--actions`); an absent modifier contributes NO track, so MUST NOT render a placeholder cell to fill a slot the list does not use
- When a row carries an icon or an action (state, ⋮, document / PDF, start, retry) → MUST place it in a narrow LEADING cell (state first), an empty cell where the row lacks it; MUST NOT add it as a trailing column (owner 2026-11-20, [`backend-screen.md`](../01-handbook/backend-screen.md) §4 ROW-ICONS-LEAD-001)
- When a v2 column may be dropped on a narrow pane → MUST add `.be-list__table--drop`, a second track list `--be-list-cols-sm`, and the SAME `data-priority` on both the `__col` and its `__cell`; without the modifier the pane scrolls instead, which is the safe default
- When a v2 list's tracks add up to more than its pane at a usual desktop width (rule of thumb: more than ~60rem — a 1280px screen leaves the work area ~61rem) → MUST check the arithmetic against 1440px and 1280px, not only against a phone; a list of many columns adds `.be-list__table--drop-wide` beside `--drop` (stages at 84rem / 64rem, LIST-DROP-WIDE-001) and keeps every track ≤ 84rem, without priority 3 ≤ 64rem. A searched head's width holds its label + the sort arrow + the magnifier (it keeps its place while invisible) — size the column for that, not for the label. `--drop-wide` applies only while the user has NO column choice: a list with «Spalten» renders it `!$definition->isChosen()` (LIST-DROP-WIDE-001, LIST-COLUMNS-001)
- When a standard list offers the column chooser (kernel `partials/listColumns`, table rule 7) → it is the quiet text button `.be-list__columns-button` at the LEFT of `be-list__section-header`, before «Zurücksetzen» (in a header without a title the two form the left group, `_list.scss`), its pop-up `.be-list__columns-pop` in the look of `.be-list__find-pop` (HTML `popover`), the checkboxes `be-choice`, the action row under the title (ADR-049) — LIST-COLUMNS-001. MUST NOT draw a chooser of its own, put it in the toolbar, or open it with a script
- When a FORM needs an optional part the user switches on (the journal's «MwSt» row) → MUST use `.be-reveal`: a SUBMITTED checkbox `.be-reveal__toggle` first, then the element holding its control and the `.be-reveal__panel` as siblings, rendered `checked` by the server when the part was on; the control is a `.be-switch--for` `<label for=…>` (owner 2026-10-08, the journal's «MwSt» — or the checkbox look `.be-reveal__label`); MUST NOT hide/show it with JavaScript, MUST NOT draw the switch's state with `:has()` or a script — the toggle's `:checked ~` drives panel and switch alike and MUST NOT use the list's `__disclosure-input` for it (that one is a row detail, not a form field). A section that is only COLLAPSED (the contact dialog's «Gruppen», ui-patterns K4) → the same `.be-reveal`, but the toggle carries NO `name` (not posted, not counted by the dirty check) and is never rendered `checked`; its `<label for>` is the head line `.be-form__reveal-head`
- When a form grid (`.be-form__grid`) is shown on a phone (below 768px) → it is ONE column (`_forms.scss`, a media query on the shell's phone line — owner 2026-12-07, ui-patterns U1 / P9); the fill grid (`--fill`) keeps its own `auto-fill`. MUST NOT give a screen its own phone columns and MUST NOT switch it to a container query (that needs a `container-type` on every dialog and window body); a template's inline `grid-template-columns` defeats the rule and is a leftover to remove (inline-style pending)
- When a secondary button stands in a `.be-form__field` (a role's «Debitor bearbeiten …», a filter's «Suchen») → it is as wide as its text (`.be-form__field > .be-btn { align-self: flex-start }`); MUST NOT stretch it to the field width — it then reads as an input
- When a v2 row needs an expandable detail (diff, subform, error list) → MUST use the `__disclosure-input` checkbox + `__detail` sibling; MUST NOT use `<details>/<summary>` (a `<summary>` swallows clicks on the switches and submit buttons inside the row) and MUST NOT add JS for it
- When a v2 list must show a TREE whose child rows keep the list's columns (the VAT return's «Herkunft»: field › origin › account, the revenue accounts of «Abstimmung») → MUST add `.be-list__table--tree` (with `--disclose` for the chevron track): an item holds its `__disclosure-input`, its `__row` and its child `__item`s, a nested item shows only while its parent's input is checked, collapsed by default; indent the NAME cell one step per level (`__cell--indent`, `__cell--indent-2`; a tree of FREE depth — the contact and product groups, 2026-12-09 — `__cell--depth` with `style="--node-depth:N"`, the same 1.5rem step per level), never the chevron (LIST-TREE-001, 2026-11-24). A hierarchy whose levels are told by WEIGHT, not indent (the chart of accounts, FIN-UI-007, owner 2026-12-09), marks its group rows `be-list__row--group` + `--l0` / `--l1` / `--l2` instead; an item that is always open (a class or a heading above the collapsible groups) carries `be-list__item--open` and no input — its children show without a click. MUST NOT put the children into a `__detail` (free content leaves the grid — the amounts no longer stand in one line), MUST NOT use `<details>` and MUST NOT add JS for it
- When sorting or paging a v2 list → MUST use server-side links (`?sort=` / `?dir=` / `?page=`) with `.be-list__col[data-sort]` / `.be-pagination`; MUST NOT sort or page in JavaScript
- When a backend screen must print over several pages (the financial reports) → MUST rely on the shell's `@media print` block in `components/_shell.scss` (chrome hidden, shell and column 2 as plain flow — on screen column 2 scrolls INSIDE the viewport, so an unchanged print shows one viewport slice) and mark screen-only parts (parameter form, pager) with `.be-noprint`; MUST NOT add a print stylesheet or a print button with JavaScript — the browser's print is the trigger (Rule 7)
- When adding backend interactivity → MUST be a vanilla IIFE file under `res/assets/js/` (registered in `layoutConfig.inc.php` `javascripts` when every page needs it, else `addJs()` in the action) and minified with `npm run build:js`; MUST NOT write an inline `<script>` (the CSP allows `script-src 'self'`) and MUST NOT introduce a bundler
- When a surface needs resizable side-by-side panes (workspace, list + detail, tree + list + preview) → MUST use the shared `.z77-split` primitive (`kernel/shared`) with the handle contract `data-z77-split-root` / `data-z77-split="--var"` / `-min` / `-max`; MUST NOT write a second drag implementation and MUST NOT rename its classes to `be-*` (it renders in frontend and member hosts too — ADR-018 R5–R7)
- When a `.z77-split` handle is NOT a DOM sibling of the pane it resizes (e.g. a grid overlay like the shell's) → MUST state `data-z77-split-dir="1|-1"`; sibling handles infer the direction and MUST NOT carry it
- When adding a colour/font/radius declaration to `_split.scss` → MUST stop: that breaks the geometry-only test (ADR-018 rule 5) and the component would no longer be shareable. Put the visual part in the consuming area's own component instead
- When running build commands → MUST run from framework root (`npm run watch:backend` / `npm run build:backend`)
- When a dialog must show a fixed STATE of the record in place of a control (a setting decided elsewhere — the account dialog of a VAT account, owner S4-17 2026-11-25) → MUST use `.be-modal__alert.be-modal__alert--info` (accent family, body text colour; a `.badge--info` inside may name the state) and leave the control's input unrendered so the stored value stays; MUST NOT use `--error` (or a plain alert) for a state that is no defect, and MUST NOT disable the control instead (a disabled switch reads as «switchable later»)
- When building a radio/checkbox **selection** (select/choose one or many) → MUST use the shared `.be-choice` component (`__input` / `__label`, optional `--filled` for a tinted row); MUST NOT use `.be-switch` for that (the switch is on/off only)
- The header band renders ALWAYS (both slots, even when empty) — it is a property of the shell, not of the screen (HEADER-BAND-ALWAYS-001). When a screen has no global action → MUST leave the slot empty rather than reintroduce a conditional band; MUST NOT invent an add button for a screen whose actions are all per row (use `.be-shell-status` for its state instead).
- The rail starts DIRECTLY under the action cell, and the action cell is as high on every page, empty or not (SHELL-RAIL-TOP-001, owner 2026-11-21, decided on a board of the developer canvas): «Dashboard» (`.be-shell-home`) is the rail's first row, the rail-top selection and the menu follow — at the same y on a page with a tab row and on one without. When adding a row to the shell grid or a cell beside the rail → MUST put it in the WORK column only (`grid-column: 2`, `1` below 767px) and keep `.be-shell-col--1` and `.be-shell__resizer` on the same rows (`3 / -1`); MUST NOT give a work-side row an island cell over the rail again (an empty cell there pushed every rail entry down by the row's height — 39px on every page with tabs) and MUST NOT give the action cell a height of its own (it is `--shell-band`). The one exception stays the dashboard (`be-shell--bare`, owner 2026-10-22, confirmed 2026-11-21): no band, the rail starts under the top bar. Fence: `tests/backend-shell-browser.php`. **Since 2026-11-27 (RAIL-ALIGN-001)** «Dashboard» and the selection keep this place, but the MENU below them no longer starts directly under them — see the next rule.
- When a screen has a crumb line → the rail's MENU (`.backend-subnav__tree`, not the dashboard's `--sections`) MUST start so its first entry's text stands on the line of the work side's first text line — the first line in the first card (owner 2026-11-27, RAIL-ALIGN-001). The offset is ONE formula in `_subnav.scss` over shared values: `max(0, tabs + --be-work-top + 1px + --be-card-top + step − select − .25rem)` — `--be-work-top` / `--be-card-top` / `--be-step-pad` (tokens/_spacing.scss) are ALSO the paddings of `.be-list` / `.be-list__section` / `.be-list__step`, and the flags `--rail-tabs` / `--rail-step` / `--rail-select` are set in `_shell.scss` with `:has()` from what the page holds (a tab row, a step box first in the first card, a rail-top selection). MUST NOT give a screen its own offset or a px value; when a work-side top padding changes, change the token, not the rule. Phone: 0 (the drawer).
- When a list has view tabs → MUST NOT show a section title that repeats the active tab (LIST-TAB-TITLE-001, owner 2026-11-27; [`listing.md`](listing.md) rules): the `.be-list__section-header` without `.be-list__section-title` lays itself out (`justify-content: flex-end`, «Zurücksetzen» `margin-right: auto`) — MUST NOT add per-screen CSS for it.
- When a column searches → its head MUST NOT show a magnifier (LIST-FIND-HIDE-001, owner 2026-12-15; from 2026-11-27 until then it showed on hover). The button (`.be-list__find-icon`, kernel `partials/listFindPop`) is clipped to nothing and takes no room, but MUST stay in the markup and focusable — it is the target of the row cells' `<label for>` and the keyboard's way to the search (focus outlines the head): MUST NOT use `display: none` / `visibility: hidden` and MUST NOT remove button or popover. An active search shows its value (`.be-list__find-value`, a `<label for>` of the button — the way back in when no row is left), an unreadable one in red with a wavy line. No exception since 2026-12-19 (`shownFinds` / `.be-list__find--shown` are gone): a cell of a searching column MUST be the search's `<label for>` — in a selection window too, where only the leading icon takes the entry (listing.md «The picker»).
- When a column title sorts → it MUST carry an arrow only while the list is sorted by it (`data-sort="asc"` ↑ / `"desc"` ↓); a bare `data-sort` (sortable, not sorted) draws nothing — no ↕ (LIST-SORT-SIGN-001, owner 2026-12-15). A `ListDefinition` requires a default sort, so a list shows its arrow from the start; a tree and the content cards sort nothing and show none.
- When a list column holds a figure one calculates with — an amount, a quantity, a count, a rate → it MUST be right-aligned: `numeric: true` on its `Column` (→ `.be-list__col--num`) AND `.be-list__cell--num` on its cells. Text, dates, status and every number that only NAMES something MUST stay left — the running numbers of entries, invoices, orders, customers, creditors, receipts, stocktakes («Nr.», «Re-Nr.», «Kd-Nr.», any «…-Nr.»), a line's «Pos.», the «Reihenfolge», and the identifiers (account, article number, IBAN, UID, VAT code): no `numeric`, the cell `.be-list__cell--mono` (every cell has tabular figures already); MUST NOT give such a cell `.be-list__cell--num` (LIST-ALIGN-001, owner 2026-12-15; owner 2026-12-22 moved the running numbers from right to left — only amounts right). The sort arrow follows from the modifier — `::after` a left-aligned title, `::before` a right-aligned one; MUST NOT place it per screen.
- When a figure is NEGATIVE where negative is a warning (a stock on hand or available below zero — P7b, owner Q2 2026-12-18) → it MUST carry `.be-list__cell--negative` (red, `--be-danger`; `_list.scss`, after the cell's own colour) on the cell or on the figure's span in a window's facts, and keep its «−»; MUST NOT colour it inline or per screen. A negative CHANGE (a delivery in Lager › Bewegungen) is an ordinary outflow and stays uncoloured.
- When the active view tab is drawn in the Schwarz-Weiss palette → it is the black FILL with white ink (dark: white with black ink; `--be-active` / `--be-on-active`, palette-scoped rules in `_shell.scss` and `_radiotabs.scss`; VIEWTABS-SW-001, owner 2026-11-27). MUST NOT declare `--be-active` outside the Schwarz-Weiss blocks or read it in a rule that is not palette-scoped; `.be-tabs` (group tabs) and the rail's active entry are NOT part of it (candidates, `## pending`).
- When placing a screen's main action (ADR-033 rev. 2026-10-08) → MUST put the MOST FREQUENT action of the selected navigation entry into the action cell as a speaking `{action}.act.tpl.php` (a fragment module: an `act.tpl.php` its trait adds with `addPartials(…, 'hc1')`) with exactly ONE element: a `.be-btn--primary` (create), a `.be-btn--confirm` (something is written), or a `.be-shell-add` picker (several kinds: its label names WHAT is made, «+ Newsletter ▾», «↓ Sicherung ▾»; a click only opens the menu, the everyday kind listed first — ACTION-PICKER-001, owner 2026-12-22); the target per entry is the table in [action cell per area](#action-cell-per-area-target). MUST NOT put a second button into the action cell, MUST NOT give it own padding/radius/colours (the shell renders it inset in the island accent, owner 2026-10-08) and MUST NOT leave a migrated screen's primary button in the toolbar. An entry without a frequent action leaves the cell EMPTY. MUST NOT build a split button — a part that runs one kind by itself — in the action cell (ACTION-PICKER-001: the backup's «↓ Daten sichern | ▾» and the newsletter's «+ Wie letzter Newsletter | ▾» left the user guessing what started, and the long default label was cut off).
- When an action-cell button is built → MUST lead with ONE `.be-icon` glyph (`icon-plus` create, `icon-check` confirm; a picker's trigger ends with the chevron carrying `.be-shell-add__chevron`) and wrap its word in `<span class="be-btn__label">`: below 767px the cell is a square icon at the right end of the toolbar row and the label is visually hidden there (it stays the accessible name). MUST NOT use a bare text node (cannot be hidden) and MUST NOT add `data-shell-act-inline` (removed 2026-10-08 — the phone shape is the rule now).
- When a choice holds for the whole AREA (the fiscal year of Finanzen) → MUST render it at the top of the rail: a `{action}.select.tpl.php` (backend host) or `addPartials(…, 'railSelect')` from a fragment trait, built as the CSS-only `.be-shell-add--select` dropdown; MUST NOT put it into the action cell or the toolbar. On a phone it rides along in the drawer with the rail.
- When a LIST is filtered by a node of a long tree (the article list's product group — a choice for the list, not for the area) → MUST render the kernel's `partials/treePicker` in the toolbar (hc2) with a generic node list (id, parent, name, count incl. sub-nodes) and a link per node built by the server (the filter stays a list extra the server validates); MUST NOT put it at the top of the rail (that is the AREA choice) and MUST NOT ship the tree to the script as HTML — the data island `script[data-tree-picker-data]` carries it, core.js builds the rows with `createElement` / `textContent`.
- On a phone (below 767px) the drawer holds area switcher and rail — «Dashboard», rail-top selection, menu (SHELL-DRAWER-001) → MUST NOT move the action cell into the drawer again and MUST NOT add a second copy of the action to the toolbar — the same element is re-placed by CSS (`order` in the flex band).
- When a screen's health or queue state must be readable without reading the body (job runner, import plan, member queue) → MUST use `.be-shell-status` (`__dot` + `__text`, `--ok` / `--bad`) in hc2; MUST NOT use `.badge` for it — a badge is the state SIGN of a row (a sign before the word, no pill since 2026-11-27 — see [status signs](#status-signs)), not the state of a screen.
- When a control, a region or a window waits for the server → MUST rely on the shared pending state (`kernel/shared` `_pending.scss`, set by core.js: `[data-z77-pending]` + `.z77-pending__spin`, `[aria-busy="true"]`, `html[data-z77-loading]`); MUST NOT style a busy look per screen and MUST NOT give `[aria-busy]` a meaning of its own in a component (it is the waiting part's — inert, faded after 300 ms) (owner 2026-11-20, [`fetch.md`](fetch.md) PENDING-001)
- When a row's state is work the server does RIGHT NOW and the page follows it (a job recognising an invoice — creditor «in Arbeit …» / «KI liest …», owner 2026-11-15) → MUST add `.badge--busy` to the toned badge (`badge badge--muted badge--busy`): it only breathes (opacity), still under `prefers-reduced-motion`; MUST NOT use it for a state that waits on a person.
- When something stands in the LEFT column (area name, action cell, «Dashboard», rail-top selection, menu) → its text or leading glyph MUST start on ONE line, `--be-rail-text` (`_shell.scss`; ACTION-CELL-LEFT-001, owner 2026-12-15 — the action button was centred until then): every action-cell control is left-aligned by the shell (create, confirm, picker, upload), a picker's chevron stands at the right end; on a phone the cell is the centred square. MUST NOT set an alignment or a left padding per screen.
- When filling a shell header slot (`{Group}/{Controller}/{action}.hc1|hc2|hc3.tpl.php`) → MUST keep it to a SINGLE line. `.be-shell-band__slot` is a FIXED-height band (`height: var(--shell-band)` = the top bar's `--shell-bar`, 3rem = 48px at slider 100 % — 48px since 2026-10-08, rem since 2026-11-26; not `min-height`) so every slot stays exactly equal (empty or filled) and the band lines up across columns. Content that needs more room MUST go into a dropdown or popup — MUST NOT make the band taller (would break the cross-column alignment) and MUST NOT give the band its own height value (it is the top bar's). An hc1 primary action MUST wrap its text in `<span class="be-btn__label">` — the phone shows the action cell as its glyph, and a bare text node cannot be hidden by CSS (SHELL-BAND-ROW-001). A view with SEVERAL add kinds MUST use the `.be-shell-add` hc1 picker (a «＋ add» button that opens a panel to choose the type, via the panel-toggle contract) rather than stacking multiple add buttons in the band (e.g. translation: Text / Slug). The band's height is `rem` and grows with the font slider, as do the top bar, the tab row, the crumb line and the rail (owner 2026-11-26, FONT-FLAT-001 — replaces «the band scales in fixed px, it is chrome and matches the font-capped buttons»: the buttons are no longer capped, so a px band would clip them at 115 %). Fixed means: one token for every slot, never a per-screen height. **One exception, the phone only (owner 2026-12-09, board «Kontenplan» decision 8):** a toolbar whose tabs and tools do not fit one line wraps its slot in `<div class="be-toolbar be-toolbar--wrap">` — below 767px the tabs take the band's first line, the tools wrap below, and the shell's band row grows for it (`.be-shell:has(.be-toolbar--wrap)`, `_shell.scss`); the action cell stays at the first line's right. On a desktop `.be-toolbar` is `display: contents` — the band stays one line, nothing changes. First user: the chart of accounts.
- When naming a NEW shell region, a region-level class, or a new header-slot template in any shell → MUST use the glossary job name (`topbar` / `area` / `act` / `toolbar` / `crumbs` / `rail` / `work` / `seam` — see [shell regions](#shell-regions-glossary)); new slot templates MUST be `{action}.act|toolbar|crumb.tpl.php`. MUST NOT name a class after a slot number or file suffix (`hc1`, `hc2`, `hc3`) — a client project's `.be-stock__hcfilter|hccount|hctools|…` is the counterexample. Existing `hc*` templates and `__slot--N` classes stay valid; do not rename them in passing.
- `rail` / Schiene MUST mean the LEFT orientation column in every shell; the top bar is `topbar` (`--be-topbar`). `band` MUST mean the backend row holding action cell + toolbar only; a state sentence is `status` / Zustand (`.be-shell-status`), a shell-level notice is `banner` / Störer (`.be-shell-banner`). MUST NOT introduce a new `*-rail*` or `*-band*` name for anything else.
- When a status needs a sign before its word (a badge, a tile row, a message, an error) → MUST take a `--be-sign-*` token from `tokens/_signs.scss` in the element's `::before` through the mixins `signs.box` + `signs.mask` / `signs.image`, sized `1.25em`; MUST NOT draw a new pill or dot for a state, MUST NOT add a sign as markup or sprite `<use>`, MUST NOT give it a px size and MUST NOT let the sign stand without its word (STATUS-SIGNS-001, [status signs](#status-signs)).
- When a control shows an ICON → MUST have a reason: no room for the word (a phone, a narrow cell) or a layout that prescribes the icon; MUST NOT put an icon next to its own label as decoration (the «?» badge beside «Hilfe», removed 2026-10-10). Where the icon takes over, the label MUST be hidden visually (`clip-path`), never with `display: none` — an icon-only button without an accessible name is unusable with a screen reader. The leading KIND glyph of an action («+», «↑», «✓») is not a repetition and stays.
- When a control opens a list to choose from (a native `<select>`, the tree picker and every list filter, the status field, the rail-top selection, an action-cell picker, a menu button «Drucken» / «Senden» / «Spalten») → its caret MUST be the ONE caret of `tokens/_caret.scss` (owner 2026-12-22, SELECT-CARET-001 — the designer's «Preise» select: the OS arrow glued to the border, too thin): 1rem wide (`--be-caret-size`, half as high), a 2px stroke (`--be-caret-stroke`) in the control's TEXT colour (`--be-caret-color: currentColor` — every palette, both themes, a disabled control's muted ink follow by themselves), as far from the right border as the text is from the left one. A `<select>` takes `@include caret.select($gap, $inset)` (`$gap` = its left padding; `0px` inset where a wrapping field pads, the status field); markup takes `<span class="be-caret" aria-hidden="true"></span>` as the control's last item (with `be-shell-add__chevron` in a picker); plain CSS outside the build (`content/editor.css`) reads `--be-caret-image` / `--be-caret-size`. MUST NOT leave the OS arrow (`appearance: auto`), MUST NOT type a glyph «▾» / «▼» into a control (it becomes part of its accessible name) and MUST NOT size or colour a caret per screen. Drawn as two gradients because a gradient is the one background image that reads `currentColor`; under forced colours a `<select>` falls back to the native arrow and `.be-caret` opts out of the forcing (both in the mixins). Not a caret: a disclosure's chevron (`.be-reveal__label`, the service panel's sections, a tree's toggle) and the article row's VAT rate, which shows a value without a caret on purpose (`_rows.scss`).
- When a screen needs a button → MUST pick it by KIND ([buttons, tabs, switch](#buttons-tabs-switch)): `.be-btn--primary` for create and for «Speichern» (ADR-033 addendum 2026-10-16), `.be-btn--confirm` when something is booked or finalised (Buchen, Verbuchen, Fakturieren — «Definitiv stellen» until 2026-10-10), the secondary look (`.be-btn` / `.be-btn--ghost`) for tools, `.be-btn--danger` for destructive actions; MUST NOT fill a danger button and MUST NOT build a button that reads as bare text (a plain `.be-btn` has the secondary look since 2026-10-08 — that is its meaning, not an accident).
- When a LINK or NAVIGATION ENTRY gets a hover (a text link, a rail node, a crumb, a menu or picker item, a tile's link or row, a pager link) → MUST `@include link.hover(…)` from `components/_link-hover.scss` — the soft grey ground from the element's own `--be-text` (owner 2026-11-27, LINK-HOVER-001); a link without padding takes `$bleed` so its text does not move; an active / current entry keeps its own look (`:where(:not(--active))` or a later active rule with the `background` shorthand). MUST NOT colour a link's hover with `--be-accent-soft` or change its text to the accent, MUST NOT declare the ground as a token on `.be` (it would freeze the page text and be dark inside the island). Buttons, cards (`.be-tile`), tabs (underline), switches and toggles, fields, list rows with their row hover and anything on the accent band (`.be-tile__title a` keeps its underline) MUST NOT include it; a danger menu item keeps its red tint.
- When a screen needs tabs (language, mode Einzel/Sammel, view Offen/Alle) → MUST use `.be-viewtabs` (text with an accent underline); MUST NOT build a box/pill strip. `.be-tabs` and the in-band `.be-lang-switch` already look the same (2026-10-08) but are migration aliases — new screens MUST NOT start on them.
- When a screen needs an on/off choice (active, MwSt-Zeile) → MUST use `.be-switch`; MUST NOT use a toggling button or a checkbox-as-button for it (`.be-choice` stays the SELECTION control, see above).
- When an on/off state is shown (a switch, an active row) → it MUST read without colour — by form (fill / outline, knob place, the ✓), by a word or by a muted row (SWITCH-NOCOLOR-001); MUST NOT tell on from off by colour alone, MUST NOT give a switch a look of its own per screen (one rule in `_switch.scss` for every switch) and MUST NOT dim a switch with its inactive row.
- When ONE page or form has sections the user switches between (the Mandant) → MUST use radio tabs (`components/_radiotabs.scss`): the radios `.be-radiotabs__radio` (one group, same `name`, `data-tab` = 1..n) inside `.be-radiotabs` BEFORE the panels `.be-radiotabs__panel` (same `data-tab`) as their siblings, the tabs `.be-viewtabs__tab be-viewtabs__tab--for` `<label for>` with the same `data-tab` (in the toolbar); the server renders `checked` on the tab to open (after a refused save: the tab of the first field error); the form SHOULD carry `novalidate` (a `required` field in a hidden panel blocks the submit silently). MUST NOT switch the panels with JavaScript, MUST NOT add screen-specific ids to the SCSS (the pattern matches by position, up to `$be-radiotabs-max` = 6), MUST NOT put two radio-tab sets on one shell page (the `:has()` rule would light both). Tabs that lead to another PAGE stay links (`.be-viewtabs__tab` `<a>`, the finance reports). **In a WINDOW** (ADR-047 — it lives outside `.be-shell`, there is no toolbar) the tab group `.be-viewtabs` MUST stand INSIDE `.be-radiotabs`, AFTER the radios (the sibling rule lights it, scoped to its own container — RADIOTABS-002), and the radio ids MUST carry the record (`<entity>-<id>-tab-n`): two open windows must not share a `for` target. (The newsletter window uses it — Inhalt · Empfänger · Versand; the order window left it with its redesign of 2026-10-17.) In Schwarz-Weiss the FIRST tab of an in-container set keeps its left padding (the active fill would otherwise start at its text and read as cut off — owner 2026-12-08); no negative margin as in the band, a window body clips it. A tab that carries a count («Empfänger 57») puts it into `.be-viewtabs__count` (`_shell.scss`: a margin as the gap — a space collapses in the tab's flex row —, the tab's colour and size a little quieter, tabular digits); MUST NOT borrow a list class (`.be-list__cell--muted`) for it.
- When a screen needs something a region already provides → MUST reuse that region's component (`.be-viewtabs` for tabs, `.be-shell-status` for state, `.be-shell-add` for several add kinds); a screen-local component MUST NOT redefine a region (no second rail, no own tab strip) — the client-project classes `.pba-tabs` and `.be-stock__nav` are the counterexamples.
- When a change to the backend's LOOK or LAYOUT comes from the designer (owner 2026-11-18) → it arrives as a decided proposal from the owner's design lab: the lab exports the running backend one-way into a clickable prototype (the real `base.css`, the real markup of every module's screens, invented data), the designer changes HER copy (CSS overrides in one block, structure marked), the lab compares the copy against its export, the owner decides rule by rule, and only an ACCEPTED rule comes here as a handoff. MUST build it into the SCSS source it belongs to (a token in `tokens/_*.scss` first, else the component in `components/_*.scss`) so that it holds for every module, with the rules above checked; MUST NOT paste the designer's override CSS or markup, MUST NOT add an override layer or a per-screen selector for it, and MUST NOT rebuild a screen for a STRUCTURAL proposal (where an action stands, what a region carries) before the rule itself is decided — that is a change of [`backend-screen.md`](../01-handbook/backend-screen.md) / ADR-033, not of a stylesheet. The lab never writes into this repository. After the build-in the lab exports again. Where the lab and its demo installation live on the maintainer's machine: `docs/_local/design-lab.md`.

## see also

- [`css-watch.md`](css-watch.md) — uniform SCSS watch/build workflow across all modules + ask-for-watcher convention at session start
- [`stylesheet.md`](stylesheet.md) — how compiled CSS is loaded into pages (asset pipeline)
- [`../01-handbook/css-conventions.md`](../01-handbook/css-conventions.md) — BEM, tokens, component patterns

## known issues

- **FIELD-MARK-ROW-001** — found and fixed 2026-12-19 (owner decision). In a quiet table row (`look.quiet`) the RED frame turned into the grey hover line while the mouse was on the field — the mixin's `:hover:not(:disabled):not([readonly])` outweighed its `[aria-invalid="true"]` — and on focus the ring was the accent's. The mixin now gives an error the red frame at rest, on hover and on focus and the red ring, as a field in a form has. Row fields without an error are unchanged.

- **ROW-MENU-CENTRE-001** — fixed 2026-12-16 (owner: on hover the ⋮ is not centred, in every list). A v2 list's cell is narrower than its track: the row's subgrid takes its `.6rem` gap (and in the first column the row's padding) out of it, so a `1.6rem` track leaves a 16px cell for the 25.6px `.be-tree__menu`, which the cell clipped on the right. Now `.be-list__cell:has(> .be-tree__menu)` centres the button and lets it reach into the gap (`@media screen` — on paper the cell is a `table-cell`). Don't assume a track width is the cell's width. Measured in Chrome with tracks 1.6 / 2 / 2.5rem, as first and second column: off-centre 3–6px before, 0 after, row height unchanged. Hub rows (`.be-tree--hub`) have their own grid and were not affected.

- **BADGE-BASELINE-001** — found and fixed 2026-12-11 (owner's screenshot, «Debitoren › Offen»:
  the status badge's word stood a few pixels above the row's other cells, «M1» after it lower than
  the word). An `inline-flex` box takes its baseline from its first flex item unless an item is
  aligned by `baseline`; the first item was the empty sign `::before`, whose synthesized baseline is
  its bottom edge — so the sign's bottom sat on the line and the word rode higher, and the taller
  line box pushed the cell's own baseline (and «M1») down. `.badge` now aligns its items by
  `baseline` and centres only the sign (`align-self: center`): the badge's baseline is its word's,
  the look is unchanged (the sign is one line high). Fixed at the root for every badge; the content
  cards' «Variante» lost its compensating `vertical-align: middle`. Checked in headless Chrome
  (list row, section header, tree row, form fact, section legend, card title): word, «M1» and the
  neighbours' text share one baseline.

- **FORM-ROW-ERROR-001** — found and fixed 2026-12-09 (owner's screenshot of the journal's one-line
  entry: the error «1021 Consors DE21 … ist inaktiv.» under «Soll» wrapped word by word inside the
  8rem column). In a `.be-form__row` a field's error now runs on to the right (`width: max-content`,
  up to 28rem, above its neighbours' free space) and the field keeps its column (`min-width: 0`).
  Users: the journal's one-line entry, the DMS edit row. Not seen in a browser yet.

- **SHELL-MOD-PANEL-001** — found and fixed 2026-12-09 (owner's screenshot of the area chooser
  at a larger font: the third column — «Kontakte», «Webseiten» — stuck out of the panel). The panel
  had a fixed `width: 22.5rem`; a long label («Auftragswesen») widened its `1fr` column past it. Now
  `width: max-content` with `min-width: 22.5rem` (the three columns stay equal), `minmax(0, 1fr)` and
  a label that may wrap (hyphens) once `max-width: 78vw` caps it. Not seen in a browser yet.

- **MODAL-CLOSE-HOVER-001** — found and fixed 2026-12-09 (owner's screenshot, the contact dialog
  in Schwarz-Weiss: «das schliessen x sieht man bei :hover nicht mehr»). The dialog's ×, ⤢ and «?»
  (`_modal.scss`) and `.be-icon-btn` (`_buttons.scss`) filled their hover with `--be-line` — in
  Schwarz-Weiss the line is `#000` like the glyph (`--be-text`), so the × vanished in a black square.
  Now `--be-accent-soft`, as the help panel's buttons. A fill behind a glyph never uses the line
  colour. Not seen in a browser yet.

- **SHELL-MENU-TOP-001** — **closed 2026-12-13: cause RAIL-ALIGN-001 of 2026-11-27, the harness followed the rule; SCSS untouched** (owner 2026-12-13). Found 2026-12-08: `tests/backend-shell-browser.php` was red with 3 checks (76 passed): «the first menu entry directly under «Dashboard»», «… at the same y with and without tabs (R1)», «… is the rail's first row» — the first entry stood about 20px lower than the harness expected (149 vs 128 / 69 vs 96 …). NOT from the work of 2026-12-08: the same 3 failed with the committed `base.css` of 9d7e6ff7, 960580c4 and 5bd8fda7. The harness still checked the geometry before RAIL-ALIGN-001 (21px = `--be-work-top` 12 + 1px + `--be-card-top` 12 − .25rem; with a tab row 39px = `--shell-tabs` + 1px), and its bare page carried a plain tree instead of the dashboard's `--sections` rail. The new checks (80 passed): D «the first menu entry's text on the line of the work side's first text line (RAIL-ALIGN-001)» (the plain page's `main` holds a list card, its header line is probed; text tops ±1px), «with a tab row the menu moves down exactly as far as the work side (R1, RAIL-ALIGN-001)», «with a rail-top selection the menu stands directly under it (the offset clamps to 0, RAIL-ALIGN-001)»; B «the first row's text on the line of «Angemeldet als …» (--dash-top)» (the bare page has the dashboard's real rail and overview header).

- **BADGE-CANCELLED-001** — added 2026-12-09 (owner's check on z77.ch: «abgeschrieben» in «Debitoren ›
  Bezahlt» read bold with ⓘ — the look of «offen»; debtor.md DEBTOR-WRITTEN-OFF-001). Don't assume
  `badge--muted` looks grey or different from `--info` / `--primary` / the base: since
  STATUS-SIGNS-001 the three have no rule of their own — one ⓘ sign, one semibold word. A state
  that must not read as neutral needs a sign of its own. `_badges.scss` gained `.badge--cancelled`
  (`--be-sign-cancelled`, the lab's ring with a slash, drawn 2026-11-27 for «storniert», no user
  until now — no new graphic); first users «abgeschrieben» on Debitoren and in module-order's list
  and window. **Owner to confirm the sign**; the other `muted` badges (inaktiv, abgeschlossen,
  gesperrt …) are unchanged. Not seen in a browser.

- **LIST-DROP-WIDE-001** — added 2026-12-08 (the debtor open items, owner's screenshot at ~1440px,
  debtor.md DEBTOR-OP-OVERFLOW-001). **The drop stages fired only below 40rem**, so a list of
  twelve columns (81.5rem of tracks) did not drop between 40rem and its own width: the frame's
  safety-net scroll (LIST-DROP-STAGES-001 (c)) hid the trailing columns and the last button stood
  cut off at the card's edge. `_list.scss` now offers the opt-in `.be-list__table--drop-wide`
  (with `--drop`): the SAME two stages moved up — priority 3 drops below **84rem**, priority 2
  below **64rem**; the 40rem / 28rem stages follow and change nothing more. Its selector is
  (0,2,0) so the 40rem block cannot put the stage-1 track list back below 40rem. Fixed numbers
  because a container query cannot read a custom property — a list's own breakpoint would need the
  server to pick a modifier from its tracks (`ListDefinition`, kernel — not done). First user:
  `OpenItemListing` (83 / 63.5 / 43rem). **Not adopted elsewhere** — the invoice list «Verbucht»
  (~60rem with its payment columns) is a candidate. Verified on the demo, headless Chrome at
  1920 / 1600 / 1440 / 1280px (no horizontal scroll, no cut cell); not seen by the owner.
  **Since 2026-12-08 (list-columns C1) it applies only WITHOUT a column choice:** the user's
  chosen set is shown as chosen — the template leaves `--drop-wide` out while
  `$definition->isChosen()`, a list wider than its pane scrolls sideways inside `.be-list__frame`,
  the phone stages of `--drop` (40rem / 28rem) stay (LIST-COLUMNS-001).

- **LIST-COLUMNS-001** — added 2026-12-08 (owner: «man wählt was man sehen möchte», table rule 7;
  list-columns-bauplan C1). **The column chooser «Spalten»** (`_list.scss` `.be-list__columns`,
  kernel `partials/listColumns`, listing.md): a quiet text button at the header's left (the size
  and ink of «Zurücksetzen», the shared link hover LINK-HOVER-001), «Spalten (9 von 11)» while the
  choice hides something; the pop-up an HTML `popover` like the column search (top layer, centred a
  little high, `max-height` with its own scroll for a long list, one column of `be-choice` — fits
  390px), the action row «Übernehmen» (+ «Standard wiederherstellen», `be-btn--quiet`) under the
  title, a bottom line under it, the muted note last. In a header without a title the button
  leads the left group and «Zurücksetzen» follows beside it (three `:has()` / sibling rules in the
  no-title block). No JavaScript: the form is a plain POST, a full page load answers it. First
  list: the debtor open items. **Not verified in a browser end to end** (the demo was not
  written to): the pop-up was shown open, the chosen state simulated in the page.

- **SWITCH-NOCOLOR-001** — resolved 2026-12-08 (owner, board «Schalter» variant A; ui-patterns-bauplan
  stage S). In Schwarz-Weiss the OFF track (`--be-line`, black there) was as filled and as black as
  the ON track (`--be-accent`): on and off differed only by the knob's side — a single switch could
  not be read without a second to compare. Now, in `_switch.scss` for every switch (no template
  change): ON = filled track, knob right, a ✓ glyph (`.be-switch__track::before`, rem-sized, like the
  `.be-choice` check) in the free part; OFF = `--be-field` track with a `--be-muted` inset outline,
  the knob `--be-muted` and scaled to .7, no ✓. The ON fill is `color-mix(--be-accent 70 %, #000)`
  in light — the light accents (Citrus 2.6:1, Coral 2.8:1, Lagune 3.0:1, Sonne 2.7:1 with white)
  carry no white otherwise — and `--be-accent` in dark; ✓ and ON knob in `--be-on-accent-page`
  (white in light, the dark ground in dark). Contrast computed for all 8 palettes × light/dark: ✓ on
  the fill ≥ 5.0:1, OFF outline / knob on the card ≥ 4.4:1 (3:1 needed for a graphic). The focus
  ring keeps the outline (both shadows in the focus rule); a disabled switch keeps `opacity: .45`
  and still reads from form. Inactive rows: the markers already existed and already dim the text
  (`.be-list__row--inactive .be-list__cell` / `.be-tree__node--inactive` name, url, route at
  `.45`); added: a v2 cell holding a `.be-switch` stays undimmed — for the «Aktiv» switch in a
  LEADING cell (backend-screen.md §4 table rule 5b — built with K1: `.be-list__cell--switch`, a
  left-aligned leading cell, in Kontakte and Adresstypen). Seen in the demo 2026-12-08
  (Schwarz-Weiss light + dark, OFF and inactive rows simulated in the DOM); the other palettes only
  computed.
- **LIST-INACTIVE-STRIKE-001** — resolved 2026-12-08 (owner decision of the same day, built with
  ui-patterns K1): the marking depends on the active-state filter. «Alle»: an inactive row is muted
  AND its name is struck through (the name cell named by a class, not `:first-of-type`).
  «Inaktive»: no row is muted or struck — every row is inactive, the marking would say nothing.
  «Aktive»: no inactive row is shown. The list states its filter on the container, the CSS keys on
  it; same in v1 and v2. **Built** (`_list.scss`): the name cell is `.be-list__cell--name`
  (`.be-list__row--inactive .be-list__cell--name { text-decoration: line-through; }`, the
  `:first-of-type` rule removed); the table states its filter as `data-active-filter="<value>"`
  (v2 `.be-list__table`, v1 `.be-tree`) and `[data-active-filter="inactive"]` undoes opacity and
  line-through (v2 cells; v1 `.be-tree__name` / `__url` / `__route`). A list WITHOUT an active
  filter shows everything and marks like «Alle». Name cells named in: Kontakte, Adresstypen,
  Artikel («Bezeichnung» — no longer «Nr.» / «Warengruppe»), Kreditoren, Bankkonten,
  Auftragsstatus, Zahlungsarten, Belegvorlagen. **Not named yet:** the API app users' row
  (module-api `ApiAppUserController/_row` and the device rows of its `edit`, another builder's
  files on 2026-12-08) — its inactive rows are muted, no name struck, until the cell carries the
  class. Seen in the demo 2026-12-08 (inactive rows simulated in the DOM). Found 2026-12-08 (stage S). The v2 inactive row strikes
  through `.be-list__row--inactive .be-list__cell:first-of-type` — `:first-of-type` counts per
  ELEMENT TYPE, so it strikes the first `<a>`, the first `<label>`, the first `<span>` … of the row,
  not the name: in Stammdaten › Artikel an inactive row strikes «Nr.» and «Warengruppe», not the
  «Bezeichnung». The owner's rule of 2026-12-08 says an inactive row is MUTED, not struck through
  (the v1 tree strikes `.be-tree__name`). Owner to decide: drop the line-through in both list
  kinds (muted only), or strike the name through a class the row names. Not changed in stage S —
  decided and built as above.

- **SWITCH-FIELD-001** — resolved 2026-12-07 (owner, UI audit of the contacts, ui-patterns U1 / P1).
  A switch in a form stood ABOVE its label, so in the contact's roles a track sat between «Debitor
  …» and «Kreditor …» and nobody could tell which it belonged to. Cause: the rule
  `.be-form__field > .be-switch { flex-direction: column }` in `_switch.scss` was written for the
  journal's one-line row (label first in the markup, caption above, track on the input line) but its
  selector caught every switch in any `.be-form__field`, and every other template writes the track
  first — so the column put the track on top. Reach: 19 switch fields in 14 templates. Now ONE
  line everywhere in a field (track `order: -1`, `align-self: flex-start`, input height, the label
  normal text); the column look only under `.be-form__row`. **Planned and dropped the same day:**
  a `margin-top: calc(1lh + .3rem)` for a switch in the two-column grid, to put it on the input
  line of a labelled field beside it (Mandant «Mehrwertsteuerpflichtig» beside «UID», Bankkonto
  «Kontoauszug einlesen» beside «Währung»). Rendered in a static mock with the built `base.css`: in
  a grid row of switches only (order status, account «Auf Belegen wählbar») it left an empty caption
  line above every switch row. So beside a labelled input the switch stands on the caption line —
  owner to decide whether that needs a rule (one option: only where the grid also holds a labelled
  input, `:has()`); not built.
- **RAIL-ALIGN-001** — added 2026-11-27 (owner, the order list as the reference). The rail's menu
  started directly under «Dashboard» (SHELL-RAIL-TOP-001), so its first entry stood about a line
  above the work side's first text line. Now its `padding-top` is ONE formula over the work side's
  own paddings (`--be-work-top`, `--be-card-top`, `--be-step-pad` in `tokens/_spacing.scss`, also
  used by `.be-list` / `.be-list__section` / `.be-list__step`) and three `:has()` flags set in
  `_shell.scss` — see the rule. Cases: a screen with tabs IN THE TOOLBAR (every tab screen today —
  orders, invoices, journals, reports …) has the same geometry as one without → aligned; a TAB ROW
  (`.be-shell-tabs`, slot `tabs` — no screen uses it today) moves the work side down by
  `--shell-tabs` + 1px and the menu follows (`--rail-tabs`) — deliberately breaking «the first menu
  entry at the same y with and without a tab row» of SHELL-RAIL-TOP-001 for the MENU («Dashboard»
  and the selection keep it); a rail-top SELECTION (the finance year) is 3rem high, more than lies
  above the work side's first line: the formula goes negative and is clamped at 0 — the menu starts
  right under the selection, 1.75rem − 1px lower than the line; aligning it would need the content to
  move, so it is left (no per-screen hack). A work area that does not start with a standard list's
  card (a form page, the Drive, an alert above the first card) gets the same offset, not measured.
  Phone: 0. Fence: `tests/backend-shell-browser.php` follows the rule since 2026-12-13
  (SHELL-MENU-TOP-001 closed) — section D checks the first entry's text on the list card's header
  line, the tab row moving menu and work side by the same amount and the menu right under a
  rail-top selection; section B the dashboard's first row on «Angemeldet als …». **Not seen in a
  browser yet.**
- **LIST-TAB-TITLE-001 / LIST-FIND-HIDE-001 / VIEWTABS-SW-001** — added 2026-11-27 (owner, the order
  list as the reference). A list with view tabs lost its section title (8 templates: orders, open
  items, documents, Faktura-Journal, Belegjournal, Kreditorenjournal, outbox, app users — the card is
  `role="region"` with the former title as `aria-label`); the header without title lays itself out
  in `_list.scss`. The column magnifier was `opacity: 0` at rest — since 2026-12-15 it is gone from the
  heads altogether, with the ↕ (LIST-SORT-SIGN-001; rules above). In Schwarz-Weiss the active view tab is a fill («Fernblau», black since 2026-12-15): the band's
  tabs get `margin-block: var(--space-2)` and no 2px line in that palette, the first tab's
  FILL stands on the edge, flush with the cards (owner 2026-12-15; before, its text did and the fill bled out). **Not seen in a browser yet.**
- **STATUS-SIGNS-001** — added 2026-11-27 (design-lab handoff «Statuszeichen, Schritt 1», owner
  decisions the same day). A status is a sign before its word — badges, dashboard tile rows, flash
  messages, field / form / dialog errors; tokens, places and decisions in [status signs](#status-signs).
  Side effects: `.be-form__field-error` is a flex row now (sign + text; in a flex-column field it was
  a block already — where it sits in a list cell after an input it moves to its own line); the
  `.badge--muted` frame and every badge ground are gone, so `--muted` / `--info` / `--primary` look
  the same (one sign, one word). **Not seen in a browser yet.**
- **PALETTE-SW-001** — added 2026-11-26 (design-lab handoff «Farbpalette Schwarz-Weiss, Schritt 1»,
  owner decisions the same day: 1 = B, 2 = yes now). An eighth palette `schwarzweiss` «Schwarz-Weiss»
  (swatch `#000000`), values only — no component, markup or font size changed, no new role; the
  seven others keep every value (compiled `base.css`: all their rules byte-identical). It is the
  DEFAULT: `UserPreferences::DEFAULT_PALETTE = 'schwarzweiss'`, first in `Palettes::all()`; the
  SCSS base stays Salbei. Values and fixed derived roles: see «backend theme tokens». Island: in
  light mode its column 1 is white with a black right-hand line (one selector group next to the six
  palette island blocks in `_shell.scss`, plus `border-right` on `.be-shell-topbar__mod` for this
  palette); in dark mode, as for every palette, there is no island — the column takes the
  palette's dark `--be-surface`, the action cell the dark accent (white) with `--be-on-accent-page`
  and the shared light `--be-confirm-island`. Deviates on purpose, for this palette only, from
  ADR-033 rev. 2026-10-08 («the island's light accent with dark ink; confirm a light green in every
  palette») and from «derived once for every palette» (ADR-051 decision 2 / ADR-033 rev.). Known
  limits, reported for the next steps, not fixed: `--be-muted` = `--be-text`, so muted text, inactive
  tabs and the crumb no longer recede; an active rail entry, area tile or palette button stands out
  only by `--be-accent-soft` (`#e4e4e3`; in dark `#2a2a2a` = the column's surface, i.e. not at
  all); success / warning / info / primary badges differ by a grey shade only (gone since
  STATUS-SIGNS-001 — a badge is a sign + word); the active language
  option (`.be-lang-switch__option--active`) is white on white in dark mode; `.be-btn--primary`
  hover (`brightness(1.1)`) does nothing on black. Users who saved any preference before
  2026-11-26 keep the palette stored then (see «backend theme tokens»). **Not seen in a browser yet.**

- **FONT-FLAT-001** — owner decision 2026-11-26 (afternoon), REPLACES the root, the range and the tiered sizes of FONT-SCALE-LINEAR-001 below (its «slider acts once, on the root» stays): step back to ONE measure. The root is `calc(1rem * var(--be-font-scale))` = 16px at 100 % (was 14px); the slider runs 85–115 %, step 5, default 100 in the middle (7 stops; was 80–120); EVERY font size is 16px at 100 % — all six `--font-size-*` tokens are `1rem`, the raw sizes in the backend SCSS, the DMS (`--dms-font-size-*` = `1rem`, `_media.scss`) and the upload component became the token or `1rem`, and the inline `font-size` in backend-rendered templates is gone (text inherits 16px); the cap left `.be-btn`; the heights and widths that hold text are rem (band/top bar 3rem, crumb 2rem, tab row 2.375rem, rail 15.5rem — `split.js` resolves a rem width for the shell's grid-overlay handle —, the rail's node and filter 2rem (were 26px, sized for ~12px text), the service panel 20rem (was `280px × slider`, a second slider factor; 320px at 100 % for the larger text), the module panel 22.5rem, the window and help title-bar buttons, the help trigger 1.875rem, the window title bar's «Hilfe» 2rem (was 24px)). The exceptions (glyphs, avatar initials, the environment pill) are listed under «Font sizes and the font slider» above. Resolves the pending «font sizes in px» of the morning: the two px sizes were glyphs (the assistant trigger's ✦ `13px`, the help trigger's «?» badge `12px`) and are rem now, so they follow the slider; no px font size is left in the backend SCSS. Stored values are not migrated: 0.80 (stored under the 80–120 range) reads 0.85, above 1.15 reads 1.15. The tiers come back with the owner (`## pending`). Fence: `tests/backend-shell-browser.php` section F (16px × slider for body, badge, list name and an uncapped button; the capped INFO 16 × min(slider, 1); band 48px × slider; panel 320px × slider) and section P (the clamp).
- **FONT-SCALE-LINEAR-001** — fixed 2026-11-26 (design-lab handoff, theme T2, accepted by the owner the same day); root, range and sizes superseded the same afternoon by FONT-FLAT-001 above — what follows is the morning's state. The font slider counted TWICE: `html { font-size: var(--font-size-md) }` made the root 14px × slider, and the tokens were `calc(<rem> × slider)` resolved against that root — slider² (measured: 1.4 = +96 % instead of +40 %). The token comments («12px / 13px / 14px …») held only for a 16px root; at 1.0 the real sizes were 10.5 / 11.4 / 12.25 / 13.1 / 15.75 / 17.5px. Now the root is `calc(0.875rem * var(--be-font-scale))` (unchanged 14px at 1.0, so spacing and the ~350 other rem values keep their layout) and the tokens are bare rem of that root: 12 / 13 / 14 / 15 / 18 / 20px at 1.0 — every token text about 14 % larger than before, the spacing the same. The slider runs 80–120 % (was 100–140), step 5, default 100 in the middle; `UserPreferences` clamps the stored value to 0.80–1.20 on read and write (was 1.0–1.4). The first build shipped 85–125 %, whose middle was 105 % (the owner measured a list cell of 13.65px with the slider in the middle) — corrected to 80–120 the same day. Stored values are NOT reset (owner decision 2026-11-26: leave them, the clamp is enough); an old 1.05–1.2 keeps its number (now linear — about the size it gave before: old 1.2 = body 17.6px, now 16.8px) and 1.25–1.4 read as 1.2. Measured with the real skeleton and `base.css` in headless Edge (`tests/backend-shell-browser.php` section F): body 11.2 / 14 / 16.8px and the smallest text 9.6 / 12 / 14.4px at 0.8 / 1.0 / 1.2, a list's name cell 10.4 / 13 / 15.6px, a capped button 10.4 / 13 / 13px, the capped service-panel INFO 9.6 / 12 / 12px; band, tab row, crumb, rail, badge keep one line, nothing clipped. Side effect: the action-cell menu's 24rem cap (SHELL-ADD-WIDTH-001) now holds about 14 % fewer characters before an item wraps. Not part of it (lab, not decided): one font family with tabular figures, one button height, single areas one step larger.
- **DARK-NATIVE-001** — fixed 2026-11-12 (owner's browser test, dark theme: the option list of the order window's STATUS select — «Terminauftrag» … — white on white, readable only on hover). What the BROWSER draws — the option list of a native `<select>`, the date/time picker, a control's default ground and ink, scrollbars — does not take page CSS; it follows `color-scheme`, and the backend declared none, so it was drawn light under the dark theme. A select whose text inherits the theme's light ink without an option rule of its own (`.be-status-field select`: `color: inherit; background: transparent`; only `select.be-input option` named both) then showed light text on the light list. Root cause in `tokens/_colors.scss` (no `color-scheme` with the theme), not in the select. Fix: `color-scheme: light` on `.be`, `dark` on `[data-be-theme="dark"]` — the same element and attribute the server renders and `appearance.js` switches, so the theme switch follows without a reload; the light theme's dark island (`_shell.scss`) declares `dark`, its light card (`shell-card`) `light` again. There is no «system» theme in the backend (`UserPreferences::isDarkMode()` is light or dark), so `prefers-color-scheme` has nothing to answer here. Verified: `tests/core-js-windows-browser.mjs` section 5 (computed `color-scheme` of the status select and a date input, dark and after the switch to light).
- **ROWS-001** — added 2026-10-18 (first user: the order's positions, owner decisions 2026-10-18,
  `order.md` «Positions block»). Don't build row add / remove / reorder per screen: `components/_rows.scss`
  (`.be-rows` on a standard list table — `__handle` with the ⋮⋮ `__grip` and the ⇥ `__indent` toggle,
  `__text`, `__wide` over `--be-rows-span` tracks, `__rate` (a value shown as text), `__end` / `__remove`,
  `__row--text` tinted with `--be-row-tint`, `__adders`) goes with core.js «rows» (`[data-rows]`,
  `[data-row]`, `[data-row-grip]`, `[data-row-indent]`, `[data-row-no]`, `[data-row-remove]`,
  `template[data-row-template]`, `[data-row-add]`, `[data-rows-enter]` — Enter moves on and never saves, order.md ORDER-ENTER-001 — the contract in the core.js header), «autosize»
  (`textarea[data-autosize]`; `="title"` paints the first line as a title through a mirror
  `[data-autosize-mirror]` over the field — colour only, a bolder face would move the caret) and
  «line sums» (`[data-sum]`, display only) and — since 2026-10-18 — «price mode» (`[data-price-mode]`: a price-mode switch re-converts the rows in place, the hidden `[data-price-mode-shown]` tells the server the mode the prices are in; ADR-043 addendum 2026-10-18 «the debtor carries the price mode») and — since 2026-12-19 — «balance» (`[data-balance]`: the new stock balance of a row while its quantity is typed, display only; article.md «manual stock movements»). The indent is visible without the script (`:has()` on the
  checkbox), the grip is rendered `hidden` and revealed by the script. **Deviation, recorded**: the ⇥
  indent is a checkbox shown as a toggle button, against the rule «on/off → `.be-switch`» — the owner
  asked for an indent control at the far left of each row (2026-10-18); a switch per row would weigh
  more than the row's data. Tokens only (both themes, every palette). Not seen in a browser yet
  (drag, mirror alignment, touch). **Shared markup since 2026-11-12** (owner: the invoice editor looks
  like the order window): don't write a row's handle or text cell by hand — the handle is kernel
  `partials/rowHandle` (grip only when movable, the ⇥ checkbox `{name}[child]`), the text cell kernel
  `partials/rowText` (the line code as the `__eyebrow` above the textarea in `__body`, `title` / `wide`
  / `textAttrs`), the foot debtor's `partials/documentTotals`; the order window and debtor's invoice
  editor render them. «line sums» counts an empty quantity as 1 in a row whose selected option is
  `[data-sum-single]` (the invoice's lump sum; `tests/core-js.mjs` S1). No SCSS change. **The group head** (owner 2026-12-22, ADR-043 addendum 2026-12-22): `__row--group` (with `__row--text`: the title upright and bold); its closing row «Total {Titel}» is kernel `partials/rowTotal` (`__row--total` bold, `__total` from the Text column to the one before the amount — `lead` empty cells before it —, the sum in the amount cell, no field, no `[data-row]`), hidden while rows are dragged (`.be-rows:has([data-row-dragging]) > [data-sum-group-total]`). «line sums» rebuilds it on every change from `template[data-sum-group-template]` (the head marked `[data-sum-group]` — an `<option>` only while selected —, its text `[data-sum-title]`; textContent only; `tests/core-js.mjs` S3–S4); without the template the server's rows stay.
- **RADIOTABS-001** — added 2026-10-08 (owner: «ja gerne Mandant mit Reiter»; first user: Stammdaten › Firma › Mandant, [`mandator.md`](mandator.md)). A reusable pattern for tabs over sections of ONE page: `components/_radiotabs.scss`. The radios are visually hidden (absolute, 1px, `opacity: 0` — focusable, arrow keys switch them like any radio group) and come BEFORE the panels, so `.be-radiotabs__radio[data-tab="N"]:checked ~ .be-radiotabs__panel[data-tab="N"] { display: block }` shows one panel. The tabs are `<label for>` in the toolbar — not siblings of the radios — so the active underline and the focus ring come through the shell: `.be-shell:has(.be-radiotabs__radio[data-tab="N"]:checked) .be-viewtabs__tab--for[data-tab="N"]` (and `:focus-visible` → a 2px accent outline on the label). Both generated by an SCSS `@for` up to `$be-radiotabs-max: 6`. `:has()` is in every current browser; without it the panels still switch, only the underline does not follow (no server-side `is-active` fallback — it would stay on the first tab after a switch, which is worse than none). Matched by POSITION, not id, so the SCSS knows no screen — hence one set per shell page. Phone: `.be-shell-band__slot--2 .be-viewtabs` scrolls sideways (`overflow-x: auto`, no scrollbar, tabs `flex: none`) instead of wrapping or pushing the action square — the band stays one line, the square stays at the right end (`_shell.scss`, mobile block; also covers the five finance-report tabs).
- **RADIOTABS-002** — added 2026-10-14 (first user: the order window, module-order — Auftrag · Verlauf · Belege, the owner's board). Don't assume the RADIOTABS-001 underline reaches a window: core.js appends windows to `body`, outside `.be-shell`, so `.be-shell:has(…)` never matches there. `_radiotabs.scss` gained the IN-CONTAINER variant: `.be-radiotabs > .be-viewtabs` after the radios — `.be-radiotabs__radio[data-tab=N]:checked ~ .be-viewtabs .be-viewtabs__tab--for[data-tab=N]` (and `:focus-visible`) light the label without `:has()`, scoped to the container, so several windows with radio tabs side by side do not light each other; the group gets a bottom rule (`--be-line`), the tabs a vertical padding (they have no band to stretch in), the first tab's text on the edge. The panels switch as before. `base.css` rebuilt (`npm run build:backend`). Not verified in a browser. ⚠️ Since the order window's redesign (2026-10-17, `order.md`: «Verlauf und Belege» is a collapsed card, no radio tabs) the in-container variant has NO user; the Mandant page is the only radio-tab screen.
- **HIDDEN-RESET-001** — fixed 2026-10-08. `[hidden]` did not hide a button: the UA rule `[hidden] { display: none }` weighs one attribute and loses against any class that sets `display` — `.be-icon-btn` (flex), `.be-btn` (inline-flex) — so the Drive's folder tools (`list.hc2`, `drive.js` sets `hidden`) and the content editor's add/remove buttons (`editor.js`) stayed visible. Now ONE reset in `base/_normalize.scss`: `[hidden] { display: none !important; }`, global in base.css — safe because base.css is the backend's only stylesheet and frontend / member load their own bundles. Checked before: no backend template or script sets `hidden` while expecting the element to show (all users toggle the attribute: `panel-toggle.js`, `core.js` layer, `appearance.js`, `cache.js`, `editor.js`, `drive.js`); the six component-level `&[hidden] { display: none }` patches (`_shell.scss` ×3, `_shell-banner.scss`, `_service-panel.scss`, kernel `_windows.scss`) are redundant now but harmless — left in place. ⚠️ Consequence: an element that should be shown by a CSS class must not carry `hidden` — remove the attribute instead.
- **ACTION-CELL-ISLAND-001** — built 2026-10-08 (owner, after the live look; developer canvas
  board «Aktionszelle: Farben und Auswahl», variant A «Insel-Akzent»). The flush, page-accent
  button read as a coloured block glued to the rail. Now (`_shell.scss` «Action cell»): the cell
  has padding `7px 8px`, the button radius 7px; create = the island's own light `--be-accent` +
  dark `--be-on-accent` (each palette's island block); dark mode (no island) = the theme accent +
  `--be-on-accent-page` — the global `--be-on-accent` is white and unreadable on the light dark
  accents (the PALETTE-WERKBANK-001 contrast note, solved here for the cell only). Confirm in the
  cell = `--be-confirm-island` / `--be-on-confirm-island`; `--be-confirm` stays for confirm
  outside the island. Hover = `color-mix(… 86%, #fff)`. New tokens on `.be` (`tokens/_colors.scss`,
  resolved on `<html>` and inherited as values, so the island cannot change them):
  `--be-surface-page`, `--be-text-page`, `--be-muted-page`, `--be-line-page`,
  `--be-accent-soft-page`, `--be-on-accent-page` (white; dark ground in dark), `--be-confirm-island`,
  `--be-on-confirm-island`; `--be-accent-page` kept (panel reset, phone square). Picker panel in
  the cell: solid page card — it sets the island-local tokens back to the `--be-*-page` values, so
  items, hover and `aria-current` follow the page. The split picker `.be-shell-add--split`
  (a main part running the default + a chevron part) was retired on 2026-12-22 (ACTION-PICKER-001).
  Phone: the square is flush and takes the PAGE colours (it sits in the toolbar); a picker shows
  its caret alone; the panel anchors right,
  `max-width: calc(100vw - 16px)`. **Revised 2026-10-08** (owner, live look in lagune): the
  white card → the TINTED shell card (`@mixin shell-card`, see [action cell per area](#action-cell-per-area-target));
  the rail-top selection got «Variante B» (island accent-soft fill, accent frame, value bold in
  the accent, the action button's inset and height, no border under it) and opens the same card
  floating over the rail entries instead of inline. **Not verified live** — owner looks on 8077.
- **SHELL-ACTION-STANDARD-001** — built 2026-10-08 (owner decisions on the developer canvas,
  ADR-033 revision 2026-10-08). The FOUNDATION only — shell, components, docs; the screens follow
  (pending). (a) `--shell-band: var(--shell-bar)` — band = top bar height (was 46 vs 48px; the
  canvas draws 52px, one token if the owner wants it). (b) The action cell has no padding and
  renders its one `.be-btn` / `.be-shell-add` FLUSH (full cell, no radius, no border) —
  **superseded the same day by ACTION-CELL-ISLAND-001** (inset, island accent). ⚠️ Its
  create fill read `--be-accent-page`, not `--be-accent`: the cell is part of the dark island,
  which redefines `--be-accent` to a light variant made for text on dark — white on it is
  unreadable. `--be-accent-page` (and `--be-confirm`) are declared once on `.be` in
  `tokens/_colors.scss`; a custom property that reads `var()` is resolved on the declaring
  element (`<html>`, where the palette/theme attributes sit) and inherited as that value, so the
  island cannot change it. (c) `.be-btn--confirm`: `--be-confirm` = the palette's `--be-good`
  mixed 60% with black, white text — the dark-mode goods (lime `#a3e635` …) cannot carry white
  as they are; one rule for all six palettes × both themes, no twelve new values. (d) Phone: the
  action cell left the drawer; the band is a flex row, the cell a `--shell-band` square at its
  right end (`order: 2`), label visually hidden (`clip-path`, not `display: none` — the button
  keeps its name), a picker shows only its `.be-shell-add__chevron`. `shell.js` was not involved
  (the drawer was always CSS on `is-drawer-l`); `data-shell-act-inline` and its block are
  removed. (e) Rail-top selection: section `railSelect` (`{action}.select` in the auto-loader),
  `.be-shell-select` at the top of column 1, rendered only when non-empty; its dropdown panel was
  `position: static` there at first — **revised the same day** (owner, live look): the panel
  floats as the shell card (see ACTION-CELL-ISLAND-001); column 1 scrolls, but the selection sits
  at its top, so the card only overlays the menu entries and is cut at the column bottom at worst
  (`max-height: min(22rem, 60vh)` with its own scroll). The fiscal
  year moved there (`JournalControllerTrait`, `ReportControllerTrait`; harness
  `tests/module-financial.php` R35/R51/FYS8). (f) Look per kind: the base `.be-btn` and
  `--ghost` got a surface background (they were transparent — bare text), `--danger` is
  token-only (the light-only `--color-danger-*` dropped), `.be-tabs` and the in-band
  `.be-lang-switch` are underline tabs like `.be-viewtabs`. ⚠️ Expect every plain/ghost button
  backend-wide to look slightly heavier — that is the decision, not a regression. Reference
  migration: Webseiten › Inhalte («+ Inhalt» in `list.act.tpl.php`, language tabs in hc2).
  **Not verified live** (built without a browser; the 8077 project was refreshed).

- **WIN-UI-001** — built 2026-10-10 (owner at the live look of the journal window: «im Modal
  ist die Ausrichtung des Forms nicht richtig und das Icon ‹i› sollte einfach ‹Hilfe› heissen»).
  The window body stood flush on the window's edge: `.be .z77-window__body` now keeps the
  head's side padding (`--space-3`), and `.z77-form-actions` inside it bleeds back out
  (negative margin, same padding) so the action row runs edge to edge under the title bar as
  the dialog's row does. The help trigger in the title bar says the word: core.js
  `_helpButton` writes the translated label («Hilfe») instead of «i», `.be .z77-help-open` /
  `.me .z77-help-open` are a small ghost button (24px, line, surface) instead of the round
  accent badge — the icon rule of the day (an icon only where the word has no room; the title
  bar has room). The badge survives only where it belongs: the phone fallback of the shell's
  «? Hilfe» trigger. **Not verified live.**
- **EDGE-001** — built 2026-10-10 (owner at the live look: «die Abstufung stimmt nicht, der
  Leerraum irritiert»). **One left edge for the work area.** Measured before: the crumb at
  12px, section titles at 32px (`.be-list` padding 2rem), hub rows at 60–120px because the
  hub grid RESERVED a toggle and a switch column for every list (translations: 90px of nothing
  before the ⋮), the first title 24px under the crumb line. Now: `--be-edge` (`var(--space-4)`,
  on `.be-shell`) is the padding-inline of the toolbar slot, the crumb slot and `.be-list`; the
  first tab in the toolbar drops its left padding so its text and underline start on the edge;
  `.be-list` keeps `--space-3` above its first title. Rows bleed past the edge by their inner
  padding (`--be-row-bleed: .5rem` on `.be-list`: `margin-inline` on `.be-tree__row`, and on
  `.be-list__frame` for the standard list — not on its rows, the frame is a scrollport; a
  `.be-list__table` WITHOUT a frame bleeds itself, `.be-list__frame > .be-list__table` resets
  it — 15 templates render a bare table, the owner caught «Total Passiven» half a step right)
  so the text stands on the edge and the hover surface keeps its air. Hub lead slots are what a list
  HAS: `be-tree--lead-switch` (switch | ⋮), `be-tree--lead-menu` (⋮), `be-tree--lead-none`,
  the unmodified `be-tree--hub` keeps toggle | switch | ⋮ for the navigation tree; a
  placeholder span a template still renders for a dropped slot is hidden. Tagged: 12 lists
  switch, 4 menu, 7 none (import, member accounts; the job list is `lead-switch` since
  JOBS-UI-ROW-001). Only a tree child indents, one step per level (`--node-depth`, unchanged).
  New row helpers: `.be-tree__tools` (trailing meta + icon buttons), `.be-tree__key`,
  `.be-tree__meta`. The empty toolbar band on a screen without tools STAYS — the action cell
  lives in the same band (owner 2026-10-08, band = top-bar height). **Not verified live.**
- **FORM-ACTIONS-002** — built 2026-10-10 (ADR-049 revision 2026-10-10, owner: «die möglichen
  Aktionen immer in einer fixierten Zeile, niemals unten oder in der Mitte»). **Every dialog's
  actions in ONE fixed row under the header.** Three pieces: (1) the first aid in
  `components/_modal.scss` — the popup content is a flex column, so `order` puts
  `.be-modal__header` (-2) and the old `.be-modal__footer` (-1) before the body — **removed
  2026-10-13** (review §4: no template renders a footer any more; `.be-modal__header {order:-2}`
  stays); (2) the shared partial `Z77\Shared`
  `partials/modalActions` → `.z77-form-actions` (in document order: submit, `kind`
  primary/danger; `extra`; `cancel` as `data-popup-close` or, in a window, `cancelHref` as
  `data-window-link` — since the [ADR-049 addendum 2026-12-08](../02-decisions/adr-049-form-action-bar.md)
  no default «Schliessen»: «Abbrechen» in a short confirm or beside a `cancelHref` with a submit,
  «Zurück» for a `cancelHref` alone, else none, and no row at all when nothing is offered;
  `errors` → `formErrorsLink`; `end` ONLY for the field-less confirm — the owner's one
  exception), placed directly after `.be-modal__header`; the host rule
  `.be .be-modal .z77-form-actions` gives it the header's side padding and `order: -1`,
  `--end` gets `order: 1` (the bottom, wherever the template wrote it) with the line on top; (3) `.be-modal__footer` is retired as the
  home of actions — `tests/form-actions.php` lints every `*.tpl.php` under `packages/` for it
  (54 dialogs on 2026-10-10 before the migration; the harness names what is left). The
  dialogs of every module moved onto the partial the same day (Content, Service, System,
  debtor, financial, contact, DMS, member — see each topic's entry of 2026-10-10). Verified:
  `tests/form-actions.php` (partial output, CSS order, the footer rule gone, lint). **Not
  verified live.**
- **FORM-ACTIONS-001** — built 2026-09-29 (ADR-049, approved the same day). **A form's action bar**: `.z77-form-actions` (geometry `kernel/shared/res/scss/components/_form-actions.scss`, the backend's surface `components/_form-actions-host.scss`, member bound in `member.scss`) — `position: sticky` at the top of the form's scroll area (a window's body, the page), `--end` at the bottom; first in the document so Enter saves. «N Fehler»: `Z77\Shared` `partials/formErrorsLink` (count + the id of the first invalid field, a `<label for>`). On a page with a toolbar «Speichern» stays in the toolbar (`form="<id>"`, ADR-033). First user: the journal's edit forms. Other forms move over as needed (owner 2026-09-29). Verified: `tests/module-financial.php` AB1–AB4. **Not verified live.**

- **SHELL-DRAWER-001** — added 2026-09-28 (owner decision, ADR-033 revision). ⚠️ **Partly
  superseded 2026-10-08** (SHELL-ACTION-STANDARD-001): the action cell is no longer drawer part
  2 — it stays visible as a square icon at the end of the band, the rail starts right under the
  area switcher, and `data-shell-act-inline` is gone. The rest below still holds. **On a phone the whole
  left side is ONE drawer**: below 767px the area switcher (`.be-shell-topbar__mod`, was simply
  `display: none` — the area could not be changed on a phone at all), the action cell
  (`.be-shell-band__slot--1`, was moved to the end of the band) and column 1 slide in together
  from the menu icon, which is now the first thing in the top bar; the crumb gap stays hidden.
  The three parts live in different rows (two of them inside the topbar and the band), so the
  drawer is not one element: each is taken out of the flow and stacked by the row tokens
  (`--shell-bar`, then `--shell-band` twice), all moved by `is-drawer-l`. No element is
  duplicated. Traps met on the way, each commented in `_shell.scss`: (a) an absolutely
  positioned GRID CHILD takes its grid AREA as containing block — column 1 keeps
  `grid-row: 5` (since 2026-11-21 `3 / -1`, the same trap), so it needs `grid-area: auto` or `top` counts from the columns row (the old
  drawer had the same latent bug); (b) the action cell stays inside the band's stacking
  context (`z-index: 3`), so the backdrop leaves the drawer's width free instead of covering
  the row; (c) the drawer's shadow is drawn only while open — closed, it bled in at the left
  edge. An empty hc1 leaves no strip: the rail moves up (`:has(… :empty)`). The tab-row
  special case of the old drawer (`.be-shell--tabs`) is gone with it — the drawer hangs on
  topbar + band, not on the rows below. **Per screen** the action cell can stay on the work
  side: `data-shell-act-inline` on any element of the screen's hc1 restores the
  SHELL-BAND-ROW-001 shape for that screen. The member got the same drawer (CSS only, see
  `member.md`). Verified in a static mock at phone width (Edge headless, closed / open); **not
  verified live**.

- **SHELL-GLOSSARY-001** — added 2026-09-28 (owner decision; survey over the framework, z77.ch
  and two client projects). **The two shells had no shared names for their regions.** ADR-033
  named four places; the shells have about twelve regions, and two words collided: `rail` was
  the TOP bar in the backend (`--be-rail`) and the LEFT column in the member (`--rail-w`);
  `band` was the backend's hc1|hc2 row, the member's state sentence (`.me-band`) and a Lottie
  band in the frontend. Projects then named what they built after slot numbers — a client project grew
  `.be-stock__hcfilter|hccount|hctools|hcswitch|hciso|hcstate`. Now: the glossary in
  [shell regions](#shell-regions-glossary) plus three rules. Exactly ONE rename:
  `--be-rail` → `--be-topbar`, `--be-rail-text` → `--be-topbar-text` (all twelve palette ×
  theme blocks and the one reader in `_shell.scss`), because `rail` is needed for the left
  column. ⚠️ **A project override that reads `var(--be-rail)` silently falls back to nothing**
  — none existed at the time of the rename (only published copies of `base.css`, refreshed by
  `composer install`). No class was renamed: `.be-shell-band__slot--1|--2` etc. stay, the
  glossary translates them. The header-slot loader additionally accepts
  `{action}.act|toolbar|crumb.tpl.php` for `hc1|hc2|hc3` (the speaking name wins when both
  exist, only one loads); nothing was migrated. `.me-band` keeps its name although the rule
  now calls that job `status` — member is the reference and is not rebuilt. **Not verified
  live.**

- **LIST-V2-001** — added 2026-08-08. `.be-list` v2 exists alongside `.be-tree--hub`; **new screens
  use v2, v1 is migration-only** (LIST-ANATOMY-001 has the inventory that motivated it). Two
  mechanisms carry it: (a) the LIST declares its columns once as `--be-list-cols` on
  `.be-list__table` and every row is a `subgrid`, so column count is a property of the list rather
  than a constant of the component — a variable matrix (translation: key × n languages) is then just
  another value; (b) fixed lead slots are opt-in via `var(--x,)` with an EMPTY fallback, which
  contributes no track at all, so the reserved-but-empty columns and the placeholder `<span>`s are
  gone. Also new: real column headers (v1 had none anywhere, which is what made a truncated cell
  unrecoverable), a real action column (retiring the `style="grid-column:6"` hacks), a full-width
  row detail (retiring the `padding-left:2.1rem` rebuilds), and `.be-pagination`.
  **All of it is CSS** — sorting/paging are server links, the row detail is a checkbox disclosure.
  Two traps worth knowing: the container query lives on `.be-list__frame`, NOT on `__table` (an
  element cannot query its own container — the first draft did and silently did nothing); and
  `<details>/<summary>` was rejected for the disclosure because a `<summary>` swallows clicks on the
  switches and submit buttons the rows carry. `.be-tree__menu` (the ⋮) is deliberately reused from
  v1 and gets renamed when v1 is deleted. **Piloted on `service/backup/list`**: its five fields
  (file / created / size / trigger / count) were one `·`-glued string and are five columns now, with
  the last two dropping on a narrow pane instead of being cut off. **Not verified live.**

- **SHELL-BAND-ROW-001** — added 2026-08-09. **The header band is its own grid row now, not one
  child per column.** Found live: `hc1` carries the PRIMARY action on all seven screens that use
  it (add button, backup picker, upload) — and as a child of column 1 it went into the mobile
  drawer with the column below 767px. The main action of the screen ended up behind the burger,
  where one looks for navigation, not for "new". CSS could not fix it: column 1 carries a
  `transform` there, and a transformed ancestor is the containing block even for
  `position: fixed`, so no child can escape it. The shell grid is therefore
  `topbar / band / columns` (`--shell-band: 46px`), the band spans both columns and mirrors the
  split with the same `--shell-c1`. Consequences worth knowing: `.be-shell-col__head*` is gone,
  the slots are `.be-shell-band__slot--1|--2`; the six dark-island palette overrides had to take
  the hc1 slot along (it left column 1, so it no longer inherits those tokens); `sticky` is gone
  (a row does not scroll); the drawer and its backdrop now start BELOW the band, so the primary
  action stays usable while the drawer is open; and below 767px the band becomes
  `auto | 1fr` with `:empty` collapsing slot 1, so screens without a primary action look
  unchanged. The band already rendered unconditionally (HEADER-BAND-ALWAYS-001) — this is the
  second half of the same insight: **it belongs to the shell, so it must not live inside a part
  of the shell that can disappear.**
  **Below 767px the primary action moves to the END of the band and drops to its glyph**
  (added 2026-08-09, after seeing it live): keeping a full-width labelled button was still too
  much on a phone. The band becomes a flex row and `order` moves the SAME element — the button
  is never duplicated into a second slot, which would be two places to keep in sync. It then
  sits with the icon actions hc2 already carries (the Drive's new-folder / trash buttons are the
  model). This is what `.be-btn__label` is for: **a bare text node cannot be hidden by CSS**, so
  every hc1 primary action wraps its word in that span — all seven were updated, and any new one
  must follow. The add-picker panel anchors right with its own `min-width` there, since it can no
  longer stretch to a ~34px trigger. The dark-island tokens still apply to the slot, so on a phone
  it reads as a small dark cap at the right edge — deliberate, but the first thing to revisit if
  it looks accidental. **Not verified live.**

- **SHELL-CRUMB-ROW-001** — added 2026-08-15 (ADR-033). **The crumb line is the shell's fourth
  row.** The shell grid is `topbar / band / crumb / columns` (`--shell-crumb: 32px`), the crumb
  row mirrors the column split like the band does, its slots are `.be-shell-crumb__slot--1|--2`
  (slot 1 is a bare cell capping the dark island — it joined the six palette selector groups the
  way the band slot did). Slot 2 renders the screen's `hc3` template, or the navigation-derived
  default crumb (`partials/shell/crumb`: section › page, from the same UI cursor the subnav
  reads). It renders ALWAYS, for the same reason the band does (HEADER-BAND-ALWAYS-001) — screens
  must not start at different heights. Division of the chrome per ADR-033: hc1 decides, hc2
  operates (tabs or tools), hc3 says where one is. The Drive was the screen that mixed the two:
  its breadcrumb pane moved from hc2 to hc3, its folder edit/move/delete buttons left the pane
  and became static hc2 buttons reading their server-built URLs off the refreshed pane's data
  attributes (`data-folder-edit-url` etc., the upload-button mechanism); drive.js mirrors URL
  presence onto their `hidden`. Below 767px the crumb row is a flex row and the empty island
  cell disappears; the mobile drawer starts below band + crumb. **Not verified live.**
  ⚠️ **Superseded in part 2026-11-21 (SHELL-RAIL-TOP-001):** the crumb row no longer mirrors
  the column split — it stands in the work column only, `.be-shell-crumb__slot--1` (and the tab
  row's `__slot--1`) are gone, the «Dashboard» link moved from that cell to the rail's first row
  (`.be-shell-home`), and the rail spans grid rows 3–5. Slot 2 and everything else above hold.

- **SHELL-RAIL-TOP-001** — added 2026-11-21 (owner, on a board of the developer canvas, after a
  measurement in an owner project: 54 backend pages at 1360×900). Don't assume the rail starts at
  the same height on every page because the band does — until this day it did not: the rail sat
  in grid row 5, under the tab row AND the crumb line, and both rows carried an island cell over
  the rail (the tab row's was always empty). On every page with tabs «Dashboard» stood at 135
  instead of 96px, the first menu entry at 167 instead of 128 (with a rail-top selection: 215).
  Fix: `.be-shell-col--1` and `.be-shell__resizer` span `3 / -1`; `.be-shell-tabs` and
  `.be-shell-crumb` stand in column 2 (column 1 below 767px) as flex rows; both `__slot--1` cells
  left the skeleton and the seven palette blocks; «Dashboard» is `.be-shell-home`, the first child
  of column 1 (sticky, `--shell-crumb` high, a line under it). Spanning the `auto` tab track does
  not size it: an item that crosses a flexible track only feeds that one, so without tabs the
  track stays 0. The same measurement found the phone grid on `1fr` (= `minmax(auto, 1fr)`): a
  wide toolbar or list made the grid wider than the screen and pushed the action square off it —
  now `minmax(0, 1fr)`. Verified in a headless browser: `tests/backend-shell-browser.php` (group
  `backend`; red on the code before the fix, 13 checks).

- **SHELL-ADD-WIDTH-001** — added 2026-11-22 (owner, seen in an owner project on the Mandant
  detail, button «Aktionen»). Don't pin the action cell's menu to the cell: with `left: 0` and
  `right: 0` the card was exactly as wide as the rail, and an item longer than that («Mandant
  endgültig löschen …») ran out of the card into the work column. The card
  (`.be-shell-band__slot--1 .be-shell-add__panel`) is AT LEAST as wide as the button
  (`min-width: 100%`) and grows with its longest item (`width: max-content`), lying over the work
  column; past the cap `min(24rem, 100vw - 16px)` the item text wraps. The phone block keeps its
  own edges (anchored right, never wider than the screen). The rail-top selection
  (`.be-shell-select`) stays pinned to the rail's width — its items are short values. Fenced in
  `tests/backend-shell-browser.php`, section A (red before the fix: 2 checks).

- **MODAL-CLIP-001** — added 2026-08-18 (found by Peter on a client project's ~2900px snippet form; any
  installation with a modal long enough to scroll is exposed). **`.be-modal` clips with `overflow: clip`, never `hidden`** — and
  **`.be-switch` is `position: relative`**. With `hidden` the dialog IS a scroll container:
  mouse scrolling is blocked, but programmatic scrolling is not, and a focus `scrollIntoView`
  scrolls EVERY ancestor scroll container, the dialog included. Since it shows no scrollbar it
  never comes back — the entire content sits above the box, clipped away: dark/white empty
  modal, content fully in the DOM, no request, no console output. The trigger in the wild was
  the switch itself: `.be-switch__input` is absolutely positioned, and with an unpositioned
  `.be-switch` it anchored to the nearest positioned ancestor (`.be-modal__inner`), ~2500px
  away from its visible track — clicking the label focused an input far outside the view and
  the browser scrolled the dialog to it. `clip` cuts off identically but creates no scroll
  container (the fix against ANY programmatic scroll source); `position: relative` on the
  label anchors the input where its track is (the fix for the focus target). `.be-modal__body`
  keeps its `overflow-y: auto` and scrolls unchanged. Deleting content in DevTools "bringing
  the modal back" is the same mechanism: the browser clamps `scrollTop` when `scrollHeight`
  shrinks. Verified live in that client project (widget-edit form, the switch works and the modal
  survives scrolling); guarded by that project's own harness against the shipped `base.css`.
  `.z77-popup__body` has `overflow: visible` today (no scroll container, not affected) — if it
  ever gains an overflow value, it must be `clip` for the same reason.

- **NORMALIZE-CHOICE-001** — added 2026-08-19 (found by Peter on a client project's stock list: the
  mark-a-row checkboxes were simply not there). **The normalize does not strip `appearance`
  from checkbox and radio.** `button, input, select, textarea { appearance: none }` is right
  for controls that get a box from a component class — a text field, a button, a select. A
  checkbox has no box of its own: stripped, it paints **nothing at all**, and the control is
  invisible while remaining fully clickable and fully in the DOM. Nothing errors, nothing
  logs; the author sees an empty cell. The workaround had already been written twice before
  the default was fixed — `.dms-file__select` restores `appearance: auto` by hand with a
  comment naming this exact cause, and `.be-form__field select` does the same for selects.
  A default that only works when every author remembers a workaround is broken, not strict.
  Now: `input[type="checkbox"], input[type="radio"] { appearance: auto; accent-color: var(--be-accent) }`
  — the native control, wearing the backend accent, following every palette and both themes
  without a rebuild. Components that deliberately rebuild the box (`.be-choice__input`) or
  hide the control (`.be-switch__input`, `.be-list__disclosure-input`) carry class rules and
  outrank the element selector — unaffected. ⚠️ Consequence to expect: any bare checkbox that
  was invisible **by accident** now shows (e.g. `.ce-field--bool` in the content editor). That
  is the bug surfacing, not a regression. **Not verified live.**

- **NORMALIZE-COLOR-001** — added 2026-08-19 (found by Peter in the snippet form's
  «Darstellung» tab, same day as NORMALIZE-CHOICE-001 and the same family). **A colour picker
  IS its swatch.** The reset takes `appearance`, `background`, `border` and `padding` from
  every control — for a text field that is right, the component class puts them back. A
  `<input type="color">` has nothing else: stripped, it is a box that paints nothing, and the
  chosen colour can only be guessed. Now: `appearance: auto`, the member's measurements
  (2.75 × 2rem) so the same choice is the same size on both surfaces, and the swatch shadow
  parts carry the padding (`::-webkit-color-swatch-wrapper`, `::-webkit-color-swatch`,
  `::-moz-color-swatch` — they are named differently per engine, so all of them). ⚠️ **The
  border is not decoration**: without it a light choice — white on `--be-surface` — disappears
  completely. **Not verified live.**

- **BE-INPUT-001** — added 2026-08-19, same finding. **`.be-input` is the standalone control**
  — a field that stands outside a form layout (a filter in a header slot, a select in a rail,
  a search box in a toolbar). It did not exist: `.be-form__field input|select` styles a control
  by its POSITION in the modal grid, and a client project's `tree.hc2` had been writing `class="be-input"`
  for a week against no rule at all. ⚠️ **A class name that matches no rule fails silently** —
  combined with NORMALIZE-CHOICE-001 the selects rendered as bare text on the band, with no
  border and no caret, and nothing said so. `.be-input` now carries border, radius, padding,
  focus ring, placeholder colour and a `--sm` modifier; `select.be-input` draws its own caret
  as a background image so it looks the same in every browser. The caret was one fixed mid grey
  (a data-URI `--be-select-caret`: an SVG in a URL cannot read `currentColor`) until 2026-12-22;
  since then it is the shared caret in the text colour, drawn as two linear gradients, which can
  read `currentColor` (SELECT-CARET-001, [rules](#rules)). The option list itself is drawn by the
  operating system — only its ground and text can be named, and only where the browser honours
  it. **Not verified live.**

- **LIST-DROP-STAGES-001** — added 2026-08-09. **One drop stage does not reach a phone.** Found
  live on the backup pilot: below ~495px the page pushed open instead of the list giving way.
  The arithmetic — `--be-list-cols-sm` `minmax(10rem,1fr) 9rem 6rem` = 400px, the `⋮` slot
  25.6px, `.be-list`'s 2rem side padding 64px — is a hard floor of ~490px, because `minmax`
  and fixed tracks stop shrinking at their minimum. Three changes, all in the component:
  (a) a **second stage at 28rem** dropping `data-priority="2"` with an optional
  `--be-list-cols-xs` track list (stage 1 at 40rem now drops priority **3** — highest number
  goes first, as the plan always specified; a list that declares no `-xs` simply keeps the
  stage-1 tracks);
  (b) `.be-list` padding drops to 1rem inside the 40rem query — 2rem per side is a quarter of a
  phone's width;
  (c) `overflow-x: auto` on `.be-list__frame` as the net UNDER the stages, so a list that
  declares too many fixed tracks or forgets a stage scrolls itself instead of pushing the page
  open. No vertical scrollbar comes with it — the frame has no height of its own.
  Backup now floors at ~300px (name + date). **When migrating a screen in step 3: two stages,
  and check the arithmetic against 320px, not against your monitor.** **Not verified live.**

- **TOPBAR-SEARCH-001** — resolved 2026-09-24 by REMOVAL. The topbar search was a button wired to
  nothing: no handler in `shell.js` or `core.js`, no command palette, and a `⌘K` badge showing the
  macOS glyph on Windows for a shortcut nothing implements — both recorded here on 2026-08-09 and
  neither fixable without building the palette. It held the most prominent place in the shell and
  promised a control. Its place now carries the INSTALLATION NAME (`.be-shell-topbar__install`,
  `installationName` from systemConfig, else the host of `canonicalBaseUrl` —
  [`bootstrap.md`](bootstrap.md)), which answers the question that place should answer: which
  project this backend belongs to. When the palette is built, it returns as an icon in the right
  cluster, next to the environment switcher — not as a field that fills the row. The collapse rule
  below 600px went with it; the name truncates instead of disappearing, being the one thing in the
  row that says WHERE you are.

- **SPLIT-NARROW-001** — added 2026-08-09. **The narrow-screen behaviour of a workspace is a
  contract of the primitive, not a per-screen decision.** Every workspace has the same three
  roles — orientation, list, detail — so a screen names its panes and inherits the rest:
  `--nav` (overlay from the LEFT below 40rem), `--grow` (the list, always visible),
  `--detail` (overlay from the RIGHT below 60rem). Below 40rem one surface remains and both
  neighbours are one tap away. The thresholds differ on purpose: a detail pane is the wider of
  the two and has to yield first. Orders and accounting get this without writing CSS.
  Two rules that are not optional:
  (a) **Every overlay brings its own trigger INSIDE the split** (`.z77-split__opener`, or any
  element with `data-z77-split-open`). A trigger in the host's chrome — the shell header band —
  cannot work: a container query cannot reach outside its container, and a frontend or member
  host has no band at all. That is precisely how the retired shell column 3 failed.
  (b) **The primitive owns the opener's `display`**, hence the two-class selector
  `.z77-split .z77-split__opener` — a host's button class carries a `display` of its own and
  would otherwise leave the trigger on screen permanently.
  Mechanics: one attribute `data-z77-split-overlay="nav|detail"` on the root (written by
  `split.js`, never by markup), so opening one closes the other. `data-z77-split-close` also
  belongs on anything that COMPLETES the overlay's job — picking a folder in the nav overlay
  shuts it. `split.js` does no width check at all: the attribute is set at any width and the
  CSS only acts on it inside its container query, so the threshold has exactly one owner.
  Replaces the old boolean `data-z77-split-detail`, and drops the unused selector value of
  `data-z77-split-open` (no markup ever used it). **Not verified live.**
  Widened 2026-08-12: **`data-z77-split-root` may sit on an ANCESTOR of `.z77-split`.** The root
  marks where the width variable and the overlay attribute are written, `.z77-split` marks where
  the panes are; usually one element, and both existing hosts keep it that way. The member shell
  needs them apart — it is ONE grid whose header cells must be exactly as wide as the pane below,
  so its handle writes the variable the GRID reads, which only works if the write lands on the
  body. The overlay rules therefore select the pane as a DESCENDANT of the attribute
  (`[data-z77-split-overlay="detail"] .z77-split__pane--detail`) instead of on the same element;
  a host that puts both on `.z77-split` matches that just as well. Verified live in the member
  area 2026-08-12.

- **SHELL-FILL-001** — added 2026-08-09. **A screen that fills the column says so itself; the shell
  does not decide it.** `.be-shell-col--2` is a flex column with a definite height and the action
  template is its direct child — so by default a screen has CONTENT height and the column is the
  scroll region. That is right for a form or a document, and wrong for a workspace: a pane's
  `overflow: auto` only ever fires if its ancestors hand down a definite height, otherwise the panes
  grow and the column scrolls (found live in the DMS Drive, see [`css-dms.md`](css-dms.md)
  DMS-FILL-001). `.z77-split` therefore carries `flex: 1 1 auto` **and** `height: 100%` — both,
  because a flex-column host and a plain block host with a definite height resolve differently — so
  a workspace placed straight into the column fills it without the screen doing anything. Removed in
  the same pass: `.be-shell-col__body` (`flex: 1; min-height: 0; overflow: auto; padding`), a class
  **no template ever rendered**. It would have solved this from the shell side, which is the wrong
  side — the screen cannot reach it. Do not revive it.

- **SPLIT-SHARED-001** — added 2026-08-08. The backend no longer owns pane resizing. New shared
  primitive `.z77-split` (`packages/kernel/shared/res/scss/components/_split.scss` +
  `res/assets/js/split.js`, both host-neutral per ADR-018 R5–R7): n panes, a handle on every
  divider, per-pane scrolling, per-pane fullscreen via the existing `[data-…-full]` attribute
  pattern, and a detail pane that becomes an **overlay** below a threshold instead of vanishing.
  The threshold is a **container query, not `@media`** — panes are drag-resizable, so a pane can be
  narrow inside a wide window and a viewport query would fire at exactly the wrong time.
  The SCSS is a partial `@use`d into `base.css` (relative cross-package path), NOT a second
  stylesheet — the backend keeps one sheet. Tokens bind in `components/_split-host.scss`.
  **`shell.js` lost its own 25-line resize block and became the primitive's first consumer**
  (`--shell-c1`, with an explicit `data-z77-split-dir` because the resizer is a grid overlay, not
  a flex sibling); its stale `shell.min.js` was rewritten to match — it still carried the old
  two-column logic and would have been served in production.
  **Pane size is a `flex-basis`, never a `width`** (corrected 2026-08-09): the positional rules
  need `.z77-split > .z77-split__pane:nth-child(n)` (0,3,0), which outranks every single-class
  modifier (0,1,0) — so `--detail` got the positional 22rem instead of its overlay
  `min(28rem, 88%)`, and `--grow` survived only because `flex-basis: 0` happens to beat a losing
  `width`. The positional rules now set nothing but `--z77-split-w`, which the ONE `flex`
  declaration on `.z77-split__pane` reads; a custom property cannot collide with a modifier, so
  `--grow` / `--detail` win on source order. **Do not reintroduce a `width` here** — any new
  modifier would silently lose to the position again.
  **The drag start is MEASURED off the pane, not parsed off the token** (corrected 2026-08-09):
  `getComputedStyle` does not resolve a custom property, so the DMS's markup-declared
  `--z77-split-1: 16rem` came back as the string `16rem` and `parseInt` made it 16 — the first
  drag jumped straight to the `min` bound and only the second one, working off the `…px` the
  drag itself had written, behaved. `split.js` now trusts a `…px` value and otherwise measures
  the target pane's box, so the variable may be declared in any unit and may also be left unset
  (the stylesheet default then applies and is measured like any other). The target pane follows
  the same neighbour rule as the drag direction, so the two cannot disagree. **Not verified live.**

- **SHELL-COL3-REMOVED-001** — 2026-08-08. Shell column 3 (preview) is **gone**: skeleton column +
  resizer, `data-col3`, the `be-shell-col3in` keyframes, `.be-shell-col--3`, the mobile right
  drawer, the `preview` body section in `layoutConfig`, and `partials/shell/preview.tpl.php`.
  It had never been in use — `data-col3` was hard-coded `"off"`, no `*.hc3.tpl.php` ever existed,
  and the mobile right drawer had **no trigger anywhere in the repo** (the only
  `[data-shell-drawer]` is the burger with `="l"`), so its close button closed something that
  could not open. Detail beside a list is the workspace's job now, so there is one mechanism for
  it instead of two. `.be-shell-preview__empty` survives renamed as **`.be-pane-empty`** (a pane
  waiting for a selection is still a real state — the DMS preview pane was meant as its first
  consumer; on 2026-11-14 no template renders it, the rule in `_shell.scss` is unused).
  **Consequence for the older SHELL-REBUILD notes below: `hc3` is retired.** The auto-loader still
  iterates `hc1|hc2|hc3`, but there is no column 3 to render it into — do not build a `*.hc3`
  partial expecting a preview column. (Since 2026-08-15 `hc3` / `{action}.crumb` fills the
  crumb line instead — SHELL-CRUMB-ROW-001.)

- **HEADER-BAND-ALWAYS-001** — resolved 2026-08-08. **Was:** `html-shell-skeleton.tpl.php` rendered
  the header band only when a slot was filled (`$hasHead = !empty($hc1) || !empty($hc2)`). The four
  screens without slots — `backup`, `job`, `import`, `member-accounts` — therefore got NO band, so
  their content started 46px higher than on every other screen: a visible jump when switching
  screens, and the reason those four read as "different" (inventory finding B6, see
  [`../03-development/arbeitsflaeche-bauplan.md`](../03-development/arbeitsflaeche-bauplan.md)).
  **Fix:** the band renders unconditionally — it belongs to the shell, not to the screen. Same pass
  filled the four empty bands with what each screen actually has, instead of inventing add buttons:
  `backup` → `.be-shell-add` picker with its three kinds (per the existing several-add-kinds rule;
  the db item stays visible but `disabled` with the reason in `title`, and the three per-section
  "Jetzt sichern" buttons were removed); `job` → runner heartbeat as `.be-shell-status` (the failure
  block stays in the body — it carries the cron line and would never fit 46px); `import` → the two
  GLOBAL plan actions, rendered only while a plan exists (per-record decisions stay per row);
  `member-accounts` → queue length ("N Konten warten auf Freischaltung"). New in this pass:
  `.be-shell-status` (`_shell.scss`), `.be-list__empty` + `.be-list__section-hint` (`_list.scss`,
  replacing the copy-pasted inline styles), `.be-shell-add__panel form { display: contents }` so a
  POSTing picker item needs no inline style. `php -l` clean on all eight touched templates, base.css
  rebuilt + deployed. **Not verified live** — wants a click-through of the four screens.

- **LIST-ACTIONS-HUB-001** — added 2026-07-04. **Since 2026-10-22 the hub is a context menu, not a modal** (owner; MENU-001 in [`fetch.md`](fetch.md), `components/_menu.scss`): the ⋮ carries `data-menu-open`, the `actions` partial renders only `.be-menu` items. `.be-actions` stays for the hub that is still a dialog (VAT); the contact's hub is gone since ui-patterns K3 (2026-12-08: the row's pencil opens the contact dialog, the addresses are cards in it — contact.md). The text below is the 2026-07 history. Supersedes LIST-ACTIONS-SWITCH-001's inline row-action model. The per-row edit/trash cluster (`.be-tree__actions`) was replaced by a single **`⋮` row-menu** (`.be-tree__menu`) that fetches a per-row `actions` endpoint rendering a shared **`.be-actions`** hub modal (edit + delete as `.be-actions__item` buttons). Opt-in via `.be-tree--hub` on the `.be-tree` container: an EXPLICIT 6-column grid `[toggle | active-switch | ⋮ menu | name | url | route]` in `components/_list.scss`, so every row aligns even when a slot is empty (views without an active toggle: navigation-group, backend-user, translation — the switch column stays reserved). Modeled on the DMS Drive hub (DriveController `actionsAction`, see [`css-dms.md`](css-dms.md)). Rolled across all 7 backend list screens: content, navigation, navigation-group, navigation-alias, metadata, translation, backend-user — each now uses `.be-tree--hub` + `.be-tree__menu` + an `actions.tpl.php` partial + a controller `actionsAction`. Auth: the six backend `actionsAction`s (and the inline `toggle-active` switch endpoints) are NOT listed per-action in `backendConfig.inc.php` — they resolve to the controller-level `AuthRole::ADMIN` via `AuthService::resolveRoleForCurrentController` (`$actionRole ?? $controllerRole`); only the Drive lists `actionsAction` explicitly. **Value-column caveat:** the hub `.be-tree__url` is `nowrap` + ellipsis, so translation's multi-language value summary truncates at narrow widths (the full text is in the edit modal). Orphaned by this change: the `.be-tree__actions` rule + its flex `order` overrides (from LIST-ACTIONS-SWITCH-001) in `_list.scss` — no template references it anymore; removal is a pending cleanup (see below). **Visual acceptance across the 7 lists is still open** — the `⋮` hub, the reserved-but-empty switch column on no-switch views (group / login / translation), and the value-column ellipsis want a live pass.

- **GUEST-SKELETON-001** — added 2026-07-04. GUEST full-page screens (login, setup) got their own chrome-less skeleton (`html-guest-skeleton.tpl.php`, `<body class="be-guest">`) instead of rendering inside the authenticated 3-column shell. New self-contained component `components/_guest.scss`: `.be-guest` (full-height flex column, own bg/color/font — does NOT depend on the media-gated `layout/*.scss`) + `.be-guest__main` (flex column so the `flex:1` `.login`/setup card fills + centers). Added to `base.scss` `@use`. Same pass fixed a real login bug: the `.login .form__control` / `.login .btn--primary` overrides in `_login.scss` were **dead selectors** left over from CSS-LIST-CONSOLIDATION-001 (`.form`→`.be-form`, `.btn`→`.be-btn`) — the inputs sat on `.login__box` (`--be-surface`) with the base control's own `--be-surface` bg, so they visually merged into the card. Fixed: `.login .be-form__control { background: var(--be-bg) }` (recess) + `.login .be-form__label { color: var(--be-text) }` (on-card readability); the redundant button + focus-ring overrides were dropped (base `.be-btn--primary` + `.be-form__control:focus` are already palette/theme-aware — the old button override even set `color:var(--be-surface)`, which would break dark mode). Mechanism/controller side: see [`backend.md`](backend.md) LAYOUT-B001.

- **PALETTE-WERKBANK-001** — 2026-07-03. The default `werkbank` palette was recast from warm cream + moss-green to a **technical indigo**: accent `#4f46e5` (light) / `#9698f5` (dark). All werkbank neutrals (`bg`/`surface`/`rail`/`rail-text`/`text`/`muted`/`line`/`accent-soft`) were harmonized into the indigo hue family (~244°) so the palette reads as one system; `good` (`#1f9d57`/`#4ec98a`) and `warn` (`#c0851c`/`#dbaa4e`) stay as separate semantics; `danger`/`on-accent` unchanged (palette-independent). ONLY werkbank changed — the other 5 palettes (`citrus`/`coral`/`lagune`/`beere`/`sonne`) are untouched. The DMS fragment was pulled to match (see [`css-dms.md`](css-dms.md) DMS-PALETTE-001). **Deferred to a later semantics/contrast pass:** in dark mode a light accent + white `--be-on-accent` is low-contrast on primary fills — this affects ALL palettes, not just werkbank (citrus/lagune dark accents are even lighter).

- **LIST-ACTIONS-SWITCH-001** — added 2026-06-14. List-/tree-row layout reworked in `components/_list.scss`. The per-row action cluster (`.be-tree__actions`) is now **permanently visible and moved to the row start** — right after the toggle, ahead of the name (was `margin-left:auto` at the right + hover-only `opacity:0`). Positioning is done via flex `order` (`.be-tree__toggle { order:-2 }`, `.be-tree__actions { order:-1 }`) so the DOM/tab order stays unchanged and the three list templates need no markup juggling; `.be-tree__url` keeps `flex:1` and fills the middle, pushing route + the inline switch to the right edge. `.be-tree__switch` is an inline `.be-switch--sm` active toggle wired via `data-fetch-toggle` (see [`fetch.md`](fetch.md)); it stays the last row child (right side). The inactive marker no longer dims the whole row (row-level `opacity` cascaded onto the now-always-visible controls and can't be overridden per child) — it dims only the label spans (`.be-tree__name/__url/__route`), keeping actions + switch fully usable; the old hover `opacity:1` overrides were removed. New `.be-modal__switches` in `components/_modal.scss`: a top-of-body flex row that collects status switches in the edit modals (the `active` switch moved there as the first body element, ahead of the form fields). Section-header actions (`.be-list__section-actions`) keep their hover-reveal behaviour — out of scope.

- **ICON-SPRITE-001** — added 2026-06-11. Backend icons were inline `<svg>` duplicated across 11 templates (48 occurrences), several Content lists even carrying a local `$svg = [...]` array of identical glyphs. Replaced by a single SVG sprite: `res/view/templates/partials/icon-sprite.tpl.php` defines every icon once as `<symbol id="icon-NAME" viewBox="0 0 24 24">` (all Lucide 24×24), loaded once per page via the layout `iconSprite` body section ($iconSprite in the skeleton). Templates now reference `<svg class="be-icon"><use href="#icon-NAME"/></svg>`. Presentation (no fill, `stroke: currentColor`, uniform `stroke-width:2`, round caps) lives once in `components/_icon.scss` (`.be-icon`); symbols carry geometry only, size via the `<svg>` width/height. Naming convention documented in [`../01-handbook/conventions.md`](../01-handbook/conventions.md) (`icon-{name}`, semantic, kebab-case). Consolidated duplicate glyphs to one per concept: `edit` = square-pen, `trash` = trash-2 (the dominant list variant — the header's two slightly different glyphs now match). Stroke widths unified to 2 (some were 1.6–2.5). To add an icon: add one `<symbol>` to the sprite — nothing else.

- **FONT-CAP-001** — added 2026-06-11. The appearance font-size slider (`--be-font-scale`, 1.0–1.4×) scales every `--font-size-*` token, which blew up dense/technical content (e.g. the service-panel INFO mono paths) and button labels at high values. Added an opt-in cap: `tokens/_typography.scss` now defines the rem base values once in a `font-size-vars($scale)` mixin (used for the global `:root` scale), plus `--be-font-scale-cap` (currently `1.0` = frozen at base size) and a `font-size-capped` mixin (`min(--be-font-scale, --be-font-scale-cap)`). Two consumers: the `.be-font-cap` utility (`base/_utilities.scss`, applied in markup — currently the service-panel INFO `<dl>`) and `.be-btn` (capped by default, covers `.be-btn--sm`). **To cap another region:** add `class="be-font-cap"` — capped regions follow the slider only up to `--be-font-scale-cap`, then hold (at 1.0 they stay at base size, ignoring the slider). The cap is configured once via `--be-font-scale-cap`. Also in this pass: `.backend-service-panel` got `max-height: calc(100vh - 72px)` + `overflow: hidden auto` (expanded sections were unreachable, no scroll), and slim backend scrollbars were added globally in `base/_elements.scss` (`scrollbar-width: thin` + 8px `::-webkit-scrollbar`, thumb `--be-line`). **Changed 2026-11-26 (FONT-SCALE-LINEAR-001):** the slider runs 0.80–1.20 (the first build of the day shipped 0.85–1.25, whose middle was 1.05; corrected the same day) and lives in the root font size, so `font-size-capped` now divides it out again — `rem × min(slider, cap) / slider`; the global set has no factor (`font-size-vars` without argument). Owner decision 2026-11-26: below 1.0 capped regions SHRINK with the slider, the cap only limits growth upwards (with the cap at `1.0`: same size as the rest at 0.8, the 1.0 size at 1.2). Before, the cap never really held: its tokens were multiplied by a root that had already grown with the slider. **Changed again 2026-11-26 afternoon (FONT-FLAT-001):** `.be-btn` is no longer capped — a button grows with the slider like every other text. The utility and the mixin stay for the dense info readouts (the service-panel INFO `<dl>` and its row badge): with the flat tokens and the 0.85–1.15 range a capped region is 16px from 100 % to 115 % and 13.6px at 85 %. The cap only reaches text sized through a `--font-size-*` token (the avatar's `.be-font-cap` was removed — its initials have a raw size, the class did nothing).

- **CSS-BACKEND-TOKENS-001** — resolved 2026-06-11. Hardcoded color values in components replaced by `--be-*` tokens. (1) Focus-rings were hardcoded to the werkbank accent `rgba(63, 90, 58, …)` / danger `rgba(220, 38, 38, …)` — they stayed green/red regardless of palette. Now `color-mix(in srgb, var(--be-accent|--be-danger) X%, transparent)` in `_forms.scss` (5×) and `_switch.scss` (1×), so they follow the active palette. (2) `_alerts.scss` `.be-modal__alert--error` rgba danger → `color-mix(var(--be-danger) …)`. (3) Service-panel logout `#a94434` unified to `var(--be-danger)` (single danger tone backend-wide). (4) New token `--be-on-accent: #ffffff` (`:root` only, palette/theme-independent) for the white switch-thumb + choice-checkmark on top of `--be-accent`. (5) Dead `var(--token, #fallback)` fallbacks removed in `_forms.scss` / `_switch.scss` (tokens are always loaded; two fallbacks were even stale). **Deliberately NOT changed:** the component-tuned inline shadows in `_modal.scss` (`0 20px 60px`), `_flash-messages.scss`, `_popup-messages.scss`, `_switch.scss` thumb — none match the 4-step `--shadow-*` scale and snapping them would visibly degrade the design (e.g. the heavy double-layer `--shadow-sm` on a 16px thumb). Do not "tokenize" these.

- **CSS-LIST-CONSOLIDATION-001** — resolved 2026-06-09. `res/assets/css/navigation/list.css` was a hand-written, non-SCSS stylesheet loaded separately by 8 controllers (`addCss('navigation/list')`). It carried the de-facto backend button (`.be-btn`, 89 uses) alongside a generic list/tree under the misleading `.be-nav-*` prefix, plus a second unused button system (`.btn`, frontend-style tokens) and dead code (`.be-tag`, `.be-children-table`). Consolidated: `.be-btn` + `.be-icon-btn` are now the single button system in `components/_buttons.scss` (old `.btn` removed, 4 login/setup uses migrated); the list/tree moved to `components/_list.scss` renamed to `.be-list` / `.be-tree` / `.be-tabs` (palette-aware `--be-*` tokens, werkbank-only `rgba()` replaced by `color-mix(--be-accent …)`). Both compile into `base.css` (always loaded), so all `addCss('navigation/list')` calls were removed and `list.css` deleted. The three list `*.js` + `*.min.js` were renamed to match. Spacing/font rem values were kept verbatim to preserve the exact list density. Visual acceptance passed 2026-06-11 (drag&drop, tree-toggle, filter/tabs, all lists + modals, buttons across palettes + dark mode, login/setup buttons). See [`../03-development/css-backend-list-review.md`](../03-development/css-backend-list-review.md).

- **APPEARANCE-PIPELINE-001** — resolved 2026-05-27. Per-User-CSS-Generierung aus `BackendAbstractController::postExecute()` entfernt; `user-preferences.css.tpl.php` gelöscht. Palette/Theme-Wechsel jetzt rein über `data-be-palette` / `data-be-theme` Attribute am `<html>` (Server-rendered initial, `appearance.js` setzt sie bei Klick um — sofortige CSS-Selektor-Aktivierung). Token-Werte einzig in `_colors.scss`. Entfernt: inline `<script>` im Skeleton zum localStorage-Sync, `TOKENS`-Hash + `_apply()` in `appearance.js` (187 → 77 Zeilen), `postExecute()`-Hook im Backend. `createCss()`-Mechanismus selbst bleibt für andere data-driven CSS verfügbar (z.B. Slider).

- **CSS-CHOICE-001** — resolved 2026-05-30. Selected radios/checkboxes were only weakly indicated (bare native control). Added the shared `.be-choice` component in `_forms.scss`: an `appearance:none` box with a `::after` checkmark on `:checked`, type-agnostic so radio and checkbox look identical; optional `.be-choice--filled` tints the whole row (`color-mix` on `--be-accent`). The `NavigationController/edit.tpl.php` group picker migrated from the old `.be-form__tag-label` chip to `.be-choice`.

- Don't assume the owner sees a framework CSS/JS change in a project before `composer install` ran there — publish to the project first, then ask him to look.

- Don't read EDGE-001's «text on the edge» literally since ADR-051 (2026-10-17): it means «card on the edge»; the text sits the card padding further in.

## pending

- **HELP-INHERIT-001 — a confirm page shows the help of the screen it comes from** (owner 2026-12-22, backend-screen.md §5):
  built 2026-12-22, shared and opt-in in the kernel's `HelpService` (ADR-048):
  `$this->help->inherit($path, $nameSpace, $context, $title)` with the origin screen's help exactly as that screen attaches it.
  Unlike `attach()` it keeps a help the answer attached itself (either order), never puts the trigger into a list toolbar (a
  confirm has none: window title bar or top bar), marks the block `data-help-inherited` and keeps the origin's topic id (the
  KI-Assistent answers from it); `isInherited()` says which. A module keeps its origin's arguments in ONE place (debtor:
  `dunningListHelp()`, `invoiceResultHelp()`, `invoiceFormHelp()`, spread into both `attach(...)` and `inherit(...)`). First
  users, module-debtor: «Alle per E-Mail senden …» / «Erneut senden …» of the booking result (`confirmMail` → `bookingResult.help`,
  «Hilfe: Fakturiert»), «Per E-Mail …» of the document window (`Backend/DocumentMail/confirm` → `form.help`), the dunning mail
  confirmations of one notice and of the ticked ones (→ the dunning `list.help`). Their warnings stay on the page. Still to adopt
  where a confirm has no help: module-order's «Per E-Mail …» (→ the order window's `edit.help`) and the other areas' confirm
  pages, each when its area is swept. Checks: `kibot-assistant` (the service), `module-debtor` BM7h, BM22h, BD2h, DS4h.
- **TEXT-DASH-001 — the dash sweep is done (2026-12-22), the harness run is owed** (owner 2026-12-22, backend-screen.md §5):
  every package swept (kernel, api, article, backend, contact, creditor, debtor, dms, financial, mailing, mandator, member,
  newsletter, order, receipt, vat), then one form each for the patterns the packages had solved differently: the mail subject
  separator « · » (debtor, DMS ZIP; a stored subject in the old «—» / «,» form is trimmed without sender), the empty choice
  «– wählen –», the action menu «Aktionen: «…»». Left on purpose: code, comments, docs, English developer messages, test
  fixtures (typed input such as a reason or a name with «—»), the short dash «–». Stale expectations were adapted without a run.
  **Owed:** the whole suite (`php tests/run.php all`): the sweep touched every area group (finance, sales, dms, content, auth,
  member, api, backend, kernel, persistence, installer, mail, kibot, js); 41 harness files carry adapted expectations. Red
  results are expected to be stale wording first, then real. A new text is written without «—» at once; a project's own
  templates and translations keep theirs.
- **Hint text into the help — the per-package sweep** (ui-patterns «Later», D4/D7; module-contact and
  the shared `_addressFields` done in U4, 2026-12-08; module-debtor and module-order done 2026-12-22). Counts of the UI
  audit 2026-12-07 (`<small>(` notes in labels / section titles and plain hint sentences, per
  package): financial 23 · creditor 17 · backend 16 · dms 13 · newsletter 10 · mandator 8 · api 7 ·
  receipt 7 · the rest together; order 0 left by the rule (kept on purpose: the warnings of its
  booking and delete confirmations, the print confirmation's state and address lines, the refusals of
  «Status ändern» and «Fakturieren»); debtor 0 left by the rule (kept on purpose: the warnings in
  its delete / discard / finalize / payment-delete confirmations, state lines such as «Mahngebühren
  werden auf Konto … gebucht», «Weitere Zahlungseingänge folgen nach dem Übernehmen», the booking
  result's e-mail count, and the `be-modal__alert` state lines). The debtor's «Mahnsperre», «Standard»
  (Zahlungskonditionen) and «Rest als Verlust ausbuchen» are `be-switch` now (P11); the v1 rows of
  Mahnstufen, Zahlungsziele and Zahlungskonditionen name their switch and ⋮ (`aria-label` «Aktiv: …» /
  «Bearbeiten: …», P15). ONE package per step, the owner picks the order; each step: every note → the help
  section of its screen (backend-screen.md §5), on/off checkboxes → `be-switch` (P11, the debtor's
  «Mahnsperre» first), `aria-label` on a v1 row's switch and ⋮ (P15), where the package renders
  `_addressFields` its help renders `_addressFieldsHelp`. No hint guard harness (D4); when a
  package's count is 0 after its sweep, a zero check without a table is one line — decide then.
  module-contact still holds, on purpose until their stage: the roles' heading notes and the role
  summary / reason sentences (U5 / U6) and «n von m angezeigt» (U7).
- **The member area's help reads as a wall of text** (ui-patterns U3, 2026-12-07): the backend help
  got its paragraph, list and heading spacing in `_help-host.scss`; the member host
  (`member.scss` `.me .z77-help__body`) has its own rule and was not changed. The same rules there,
  when the owner wants them.
- **The design lab's next export shows ui-patterns U1–U4 (2026-12-07, D8)** — the switch beside its
  label, the unstretched button, one column on a phone, the dialog's «?» and the help above the
  dialog, the help in paragraphs, the contact dialogs without hint text and the address rows on one
  line (Strasse · Nr., PLZ · Ort · Land). None came from the designer; tell the lab with the next feedback.
- **Feedback to the design lab not sent yet (2026-11-27)** — the lab's session
  `z77-framework-backend-design` waits for the commits of its handoffs: palette Schwarz-Weiss step 1
  `5474bb19` (+ rail fixes in `0de82844`), status signs step 1 `0de82844`, and the list of places hard
  to recognise in Schwarz-Weiss (PALETTE-SW-001). Owner to say when (after his look on screen).
- **Link hover in the DMS and the member area (LINK-HOVER-001)** — the backend's one grey hover
  (`components/_link-hover.scss`) is not applied there; module-dms and module-member keep their own
  (colour change / accent frame / `rgba(127,127,127,.14)`). Owner to decide whether they follow.
- **Tests owed for the work of 2026-11-26/27** (all committed without a run, owner decision «wir testen
  später»): `backend-shell-browser` (section D expects the menu directly under «Dashboard» — update it
  to RAIL-ALIGN-001 first), `backend-dashboard` and `module-order` (PHP changed: `DebtorDashboard::journalEntry()`,
  `OrderControllerTrait`), then the backend group. Ask the owner before starting any run.
- **Owner's look at stage S, the switch without colour (SWITCH-NOCOLOR-001, 2026-12-08, built, not
  committed, no harness by the owner's decision)**: a switch ON and OFF in a dialog (Kontakte ›
  bearbeiten › Rollen: Debitor ON and locked, Kreditor OFF), in a v2 list (Stammdaten › Artikel,
  «Aktiv») and a v1 list (Kontakte), each in Schwarz-Weiss light AND dark and once in a colour
  palette (Citrus or Sonne — the darkened ON fill), at slider 85 % and 115 % (the ✓ grows with the
  track); keyboard focus on a switch (ring outside, outline kept).
- **Owner's look at the list decisions of 2026-11-27** (LIST-TAB-TITLE-001, the step box, RAIL-ALIGN-001, VIEWTABS-SW-001, LIST-FIND-HIDE-001 — built, not seen in a browser): `order/order/list` (tab «Termin» with an open Faktura-Journal: the step box first in the card, the count right; a blocked journal: the red sign and «— gesperrt (neu fakturieren)»), `finance/debtor/list` (OP-Total and count right without a title), the menu's first entry on the card's first line at slider 85 / 100 / 115 %, a finance screen with the year select (the menu stays under it — not aligned, by the formula), the active tab fill in Schwarz-Weiss light and dark and the Mandant's radio tabs. Open questions for the owner: (1) ~~the magnifier on a phone~~ — settled 2026-12-15, no magnifier anywhere. (2) The step box shows in «Termin» / «Geliefert» only (where «Fakturieren …» fills the journal) — also in «Fakturiert»? (3) The menu moves by the step box's border + padding (.5rem + 1px) when switching to a tab without a step box. (4) Lists whose title still carries the tab's word plus facts — the bank movements («Bewegungen zu prüfen · Konto … · Saldo …»), the change log («Änderungsprotokoll» / «Abschlüsse und MWST» · Geschäftsjahr), the finance reports («Saldobilanz 2026 · dates», printed) — kept; drop the word, keep the facts?
- **Status signs, the next steps (design-lab handoff 2026-11-27, STATUS-SIGNS-001)** — each its own
  step, after the owner has looked at step 1 (`system/dashboard/overview`, `order/order/list`,
  `finance/debtor/list`, a form with a required-field error, a message after saving; light and
  dark, slider 85 / 100 / 115 %): danger as the lab's TWO-COLOUR image `--be-sign-danger-img`
  (white «!» on the disc, white rim in dark) once the red is decided — today it would carry a fixed
  `#991b1b` beside `--be-danger` `#dc2626`; `.be-overview__sum` (the dashboard's «2 dringend / 12
  offen» in place of the legend, theme dashboard); the list signs `.be-list__sign--open` / `--paid`
  (`.be-list__step` is built since 2026-11-27 — the step box, `partials/listStep`); `.badge--partial` (teilbezahlt, its own SVG — the debtor list shows
  «teilbezahlt» as `--info` meanwhile); the contact tree's `--be-sign-org` / `--be-sign-person`
  (`.be-tree__row--org` / `--person`). Seen while building, owner to decide: the DMS download
  notice «wird vorbereitet …» is a `flash-msg--info` and now wears the «erledigt» ring; the
  statistics error alert (`StatsController/listAction`) carries a «⚠️» in its text beside the new
  sign; `--be-sign-cancelled` is worn by «abgeschrieben» since 2026-12-09 (`.badge--cancelled`,
  BADGE-CANCELLED-001 — owner to confirm the sign).
- **Schwarz-Weiss, the next steps (design-lab handoff 2026-11-26, PALETTE-SW-001)** — each its own
  step, owner decides after looking at step 1 (`system/dashboard/overview`, `order/order/list`,
  `finance/debtor/list`, `finance/mandator/edit`, a dialog; light and dark): new roles
  `--be-active` / `--be-on-active` (light `#000000` / `#ffffff` since 2026-12-15, dark `#ffffff` / `#000000`) for
  everything active — BUILT 2026-11-27 for the active VIEW TAB only (VIEWTABS-SW-001); candidates
  still on the old look: the group tabs `.be-tabs__tab--active` (navigation / metadata lists), the
  rail's active entry `.backend-tree-node--active`, the area-select item `[aria-current]`, the active
  language option `.be-lang-switch__option--active`, the palette buttons —, `--be-control-edge` (light `#000000`, dark `#ffffff`) as the outline of
  low-contrast controls, `--be-on-danger`; danger as a FILL with white ink (`#991b1b`, filled delete
  button); status as symbols instead of coloured pills (step 1 built 2026-11-27, STATUS-SIGNS-001 —
  next steps in their own entry below), the select arrow; more letter-spacing in
  dark mode; the 2–3 high-contrast alternative palettes and dropping existing palettes. Also open:
  amend ADR-033 rev. 2026-10-08 / ADR-051 for the Schwarz-Weiss island exception, and whether users
  who carry the old default as a stored palette move to the new one.
- **Re-introduce the size tiers with the owner (heads, hints, badges, titles) — flat 16px baseline since 2026-11-26 (FONT-FLAT-001).** Every backend font size is 16px at slider 100 % until then; the token names (`--font-size-xs` … `2xl`) still mark where a tier was. Decide per tier with the owner, then set the token, not the places. The 80–120 % range and the tiered table of the same morning are void.
- **ROW-ICONS-LEAD-001 — the remaining trailing row actions** (rule of 2026-11-20, backend-screen.md §4; fixed the same day: finance journal «Beleg», posted invoice journals «Journalliste (PDF)», dunning runs ⋮). Still trailing, owner to decide whether and when: (1) the v1 trees with `.be-tree__tools` at the end — Service › Jobs «Jetzt starten» (`JobController/_job.tpl.php`), Artikel › Warengruppen «Untergruppe anlegen» (`ProductGroupController/_row.tpl.php`), Service › Import inbox «Ziel» + «Plan berechnen» (`ImportController/listAction.tpl.php`, a select + text button, not an icon); the v1 grid places `.be-tree__route` / tools by column number (`_list.scss` ~790–823), so moving them means a lead slot in the tree component, best together with the v1 → v2 migration (LIST-V2-001); (2) the window sublists with `.be-list__table--actions` (a trailing `auto` track): Kontakt addresses «Bearbeiten» / «Entfernen», MWST-Code rates «Entfernen» / «fix» — text buttons, not icons; the `--actions` slot itself is trailing by definition.
- **The other «…» confirm buttons (ADR-033 addendum 2026-10-18)** — owner to decide: the list SELECTION BARS (order and invoice list «Fakturieren …», dunning «Mahnlauf starten») still FILL (`.be-btn--confirm`) while the order window and the invoice form take `.be-btn--confirm-open`. (The second question — `cancelKind` 'quiet' for other window rows — is settled: 'quiet' is the `modalActions` default since 2026-10-22.)
- **Service › Import: «Plan berechnen» kind** — the target table says confirm, `ImportController/list.act.tpl.php` renders `be-btn--primary` with `icon-plus` (a create look for a computation). Owner to decide which one is right; then align table or template. Size XS.
- **Owner's look at ADR-051 (cards on the window ground, quiet inputs; built 2026-10-17 in 0659e9b, not seen in a browser):** an order window (Salbei light AND dark — cards, head strip, quiet position inputs, mono numbers), a plain list (Stammdaten › Artikel), a dialog (Kontakte › Adresstyp bearbeiten), the journal one-line entry, the Drive buttons, a list with badges (Mahnungen / Rechnungen), dashboard and login, Werkbank unchanged apart from the forms; the Import / Translation section headers, the Drive edit sections, the ACL grant row, the Import / Stats selects (audit point 4). Mockup: `temp/order-mask-draft.html` (owner machine).
- **ADR-051, owner's word open:** the shell island in Salbei (not in the draft); addendum point 5 (Citrus / Lagune / Sonne cards, Citrus / Sonne accents).
- **Stammdaten › Mandant: «Speichern» from `be-btn--confirm` to `primary`** (ADR-033 addendum 2026-10-16: Speichern = accent everywhere) — `MandatorController/editAct.tpl.php` still carries `be-btn--confirm`. Size XS.
- **Inline-style leftover (not audited 2026-10-17):** ~70 static inline styles in Content / MetaData / Navigation / NavigationAlias / EmailSettings / Job / BackendUser templates, the skeletons, contact / vat rows and the smaller Drive dialogs (`move`, `_folderMove`, `_bulkMove`, `_bulkConfirmDelete`, `confirmDelete`, `_trashConfirmPurge`, `FolderController/edit`) — most map onto existing classes. `.be-table` (the blocked countries of the form log) has no look of its own.
- **Forms rework (2026-10-10, FORM-ACTIONS-002, from 5c67f83; DB harnesses green 2026-10-17, 9eb5db9) — owner's browser look:** one dialog per module, a field-less confirm (bar at the bottom), the DMS edit modal, the Stats toolbar button, an in-place save (row changes, page stays), the invoice editor as a window. Inventory: [`../03-development/forms-actions-review-2026-10-10.md`](../03-development/forms-actions-review-2026-10-10.md) §4. `confirmFinalize` as a window waits on DEBTOR-WIN-002 ([`debtor.md`](debtor.md)).
- **Count badges beside lists after an inserted / removed row** — owner's word open (2026-10-10).
- **ADR-046 addendum 2026-10-10** (installer takes back its own leftovers) — built, owner approval pending. No release tag since `1.6.0` — owner to decide when to tag.
- **Look at the action standard live** (2026-10-09, `9f34c29` / `0c592b6` / `20a4f0b`; 8077, light/dark, two palettes, phone width): the inset island-accent cell, the backup split picker and its solid panel, the green confirm in dark mode, the heavier secondary buttons, the underline tabs, journal help (click Soll → «? Hilfe», F1 in Betrag); every entry marked «Not verified live» in known issues waits on it.
- **Close a picker / select on an outside click and on Escape** (core.js, open from 2026-10-09) — `panel-toggle.js` dropdowns already close on both; whether the remaining pickers / `railSelect` do is unverified.
- **Übersetzungen language tabs** — owner question open (not built; the list shows every language per row).
- **Top bar shows the area selection short on a phone** («Finanzen · 2026», canvas «Mobile») — not built: the top bar does not know the selection. Decide whether it is worth it once the drawer has been used on a phone.
- **Migrate the remaining NON-tree v1 lists (`.be-tree--hub`) to `.be-list` v2 (LIST-ANATOMY-001 → LIST-V2-001)** — 21 templates still on v1 on 2026-11-14, 19 since 2026-12-08 (contact — ui-patterns K1 — and address types — K7 — are standard lists now), 17 since 2026-12-09 (contact groups and product groups moved to the v2 tree table) (Content, MetaData, Navigation, NavigationAlias, Translation, EmailSettings, Import + `_plan`, Job + `_queue`, BackendUser, member accounts, debtor master data (profiles, dunning levels, payment targets, payment terms), accounts, tax codes, product groups). **The hierarchies are NOT migrated to a flat list** (owner 2026-12-08, backend-screen.md §4 — an exception by kind): they stay a tree and keep the leading cells, no «Spalten». Since 2026-12-09 they SEARCH like a list (owner): the chart of accounts, the contact groups and the product groups are the v2 tree table (`__table--tree`) with the column search through `TreeSearch` (listing.md); the navigation (drag and drop, slots, a script filter) and the tax codes (no parent — not a hierarchy) stay v1 for now (owner 2026-12-09: the tax codes become a standard list in a later job, the navigation gets its own board — navigation.md, vat.md). The rest move. Size L, one screen at a time. Inventory: [`../03-development/arbeitsflaeche-bauplan.md`](../03-development/arbeitsflaeche-bauplan.md).
- **Remove orphaned `.be-tree__actions` (LIST-ACTIONS-HUB-001)** — no template uses it; the rule in `components/_list.scss` (~line 750) and the flex `order` overrides of LIST-ACTIONS-SWITCH-001 are dead. Needs a `base.css` rebuild + a quick visual pass over the v1 lists.
- **Deferred from the shell rebuild:** fold the dark-band token set from `_shell.scss` into the palette file (cleanup step 5 of [`../03-development/shell-rebuild-abschluss-analyse.md`](../03-development/shell-rebuild-abschluss-analyse.md)). Known limit: `select.be-input option` keeps its own `--be-surface` ground. (The deferred «hc3 = preview column» is void: column 3 was removed — SHELL-COL3-REMOVED-001 — and `hc3` now fills the crumb line, SHELL-CRUMB-ROW-001.)
