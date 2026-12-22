# Building a Backend Area — where every control goes

**Status:** `[CURRENT]`
**Date:** 2026-10-08

The recipe every new backend area (and every new screen in an existing one) follows. It
collects the owner decisions of 2026-10-07/08 in one place so a new module does not
re-derive them. Each rule links the doc that owns the detail.

**Draw the screen first.** Before a new area is built, its screens are drawn — a sketch on
paper, a mockup, a board — with the action cell of every navigation entry written in, and
agreed on with whoever decides about the screen. Only then is it built. The drawing is the
working instrument; this file and the topic docs are the binding text. The reference for the
drawing: the rules below, [`shell-regions.svg`](shell-regions.svg) and an existing screen of
the same kind (the worked examples: [`../topics/order.md`](../topics/order.md),
[`../topics/creditor.md`](../topics/creditor.md)).

> **The owner's practice.** In the owner's own projects the drawing is a board on his private
> developer canvas — the maintainer's canvas (link in `docs/_local/`) (one board for the
> rules, one per area for desktop, one for the phone, the action-cell colours and the help
> access). There a new area gets its board BEFORE it is built, the owner looks at it, then it
> is built — for his projects this is mandatory. The canvas is not public; outside his
> projects, any drawing the decision-maker has agreed on does the same job.

---

## 0. Where the files go — the mount

A backend screen of a module that has no layout of its own (every business module) is split
in two (`module-order`, `module-creditor` as the worked examples):

| Piece | Lives in | File |
|---|---|---|
| Logic: actions, services, fetch regions | the module | `src/Ui/{X}ControllerTrait.php` |
| The list's columns | the module | `src/Ui/{X}Listing.php` → `definition()` ([listing.md](../topics/listing.md)) |
| Templates (page, `.act`, the `toolbar` fragment, `.help`, rows, dialogs) | the module | `res/view/templates/Backend/{X}Controller/…` |
| Host controller — nothing but `use {X}ControllerTrait;` | `module-backend` | `src/Ui/Controllers/{Group}/{X}Controller.php` extends `BackendAbstractController` |
| Host layout config — pins `body.main` to the module's `listAction` | `module-backend` | `src/Ui/Config/{Group}/{x}ControllerConfig.inc.php`, one line returning the module's layout helper (e.g. `CreditorLayout::journal()`); without it the LayoutManager looks for the template in the host namespace |
| ACL | `module-backend` | `src/App/Config/backendConfig.inc.php` → `controllers` → group; the module role is `ADMIN`, list only deviations |
| Menu entries | the module | the navigation seed (§6) |

In a project, the host controller and its layout config go to the same paths under
`override/z77/module/backend/src/` (CE override) — `vendor/` stays untouched. A screen of
`module-backend` itself keeps controller and templates in `module-backend`
([`create-page.md`](create-page.md) §2–3).

**The toolbar of a module screen** (owner 2026-12-08) is a module fragment `toolbar.tpl.php`,
added by the trait with `addPartials('toolbar', …, 'hc2')` and skipped on a fetch of the list
region (`ListDefinition::isFetch()`, listing.md); only a screen of `module-backend` itself uses
`{action}.hc2.tpl.php`.

## 1. The regions — one job each

```
┌──────────────────┬───────────────────────────────────────────────┐
│ Bereichswähler   │ Kopfleiste     [✦ KI-Assistent] [🔔] [Profil] │
├──────────────────┼───────────────────────────────────────────────┤
│ Aktionszelle     │ Werkzeugzeile: Reiter, dann Werkzeuge          │  ← band, same height as the top bar
├──────────────────┼───────────────────────────────────────────────┤
│ Dashboard        │ (Reiterzeile — only on a screen with tabs)     │
│ Auswahl ▾        ├───────────────────────────────────────────────┤
│ Schiene          │ Krumenzeile: nur «wo bin ich», feste Höhe     │
│                  ├───────────────────────────────────────────────┤
│                  │ Arbeitsfläche: Standard-Liste oder Formular    │
└──────────────────┴───────────────────────────────────────────────┘
```

**The rail starts directly under the action cell** (owner 2026-11-21, SHELL-RAIL-TOP-001):
tab row and crumb line belong to the work side only, so the rail has no empty height on their
line. «Dashboard» (the way back) is its first row, then the selection, then the menu — at the
same place on every screen, with tabs or without; the action cell is as high on every screen,
empty or not. The one exception is the dashboard itself: no band, the rail starts under the top
bar (owner 2026-10-22). The MENU under «Dashboard» starts lower, so its first entry's text stands on
the line of the work side's first text line — the first line inside the first card (owner
2026-11-27, RAIL-ALIGN-001; computed from the shared paddings, css-backend.md). Until 2026-11-21 an empty «Krumenlücke» cell sat over the rail on the
crumb line (and one on the tab row), and every screen with tabs started its rail lower.

| Region | Carries | Template / slot |
|---|---|---|
| **Aktionszelle** | the MOST FREQUENT action of the selected navigation entry — exactly one control, or empty | `{action}.act.tpl.php` (hc1); a fragment: `addPartials(…, 'hc1')` |
| **Dashboard** (first row of the rail) | the way back to the dashboard — written by the shell, never by a screen | `crumbRoot` (skeleton) |
| **Auswahl** (top of the rail, under «Dashboard») | a choice that holds for the WHOLE area (the fiscal year) | `{action}.select.tpl.php` / section `railSelect` |
| **Werkzeugzeile** | first the tabs (language, mode, view), then tools in secondary form — no primary button; on a LIST with help «KI-Assistent» (or «Hilfe», §5) at its right end (HELP-003) | a module: the fragment `toolbar.tpl.php`, `addPartials('toolbar', …, 'hc2')`, skipped on a fetch of the list region; a screen of `module-backend`: `{action}.hc2.tpl.php` (§0); the trigger written by the shell |
| **Krumenzeile** | the position only — fixed height, no buttons, no help icon | default crumb or `{action}.crumb.tpl.php` |
| **Kopfleiste** | «✦ KI-Assistent» (or «? Hilfe», §5) — only on pages that carry help and are not a list (a list's stands in its toolbar) | written by the shell |
| **Arbeitsfläche** | the content; buttons only when bound to a selection or inside a dialog | the action template |

Names and classes: [css-backend.md → shell regions](../topics/css-backend.md#shell-regions-glossary);
placement rule: [ADR-033](../02-decisions/adr-033-shell-action-placement.md) (revision 2026-10-08).

## 2. The action cell — decide it first

For every navigation entry of the new area, write down ONE line: *what does a user do here most
often?* That is the action cell. The target table of the existing areas is in
[css-backend.md → action cell per area](../topics/css-backend.md) — add the new area's rows there.

| The most frequent action … | Action cell |
|---|---|
| creates something | «+ Neu» — `be-btn be-btn--primary` with the plus icon: «+ Kontakt», «+ Rechnung» |
| saves a form | «Speichern» — `be-btn be-btn--primary` (accent), submitting through `form="…"` (ADR-033 addendum 2026-10-16) |
| books / finalises (a capture that writes into the books) | `be-btn be-btn--confirm` (green, check icon), submitting through `form="…"`: «Buchen», «Verbuchen» |
| has several kinds | picker `.be-shell-add` «+ Newsletter ▾», «↓ Sicherung ▾» — the label names WHAT is made, a click only opens the menu, the everyday kind stands first in it. There is no split button: a part that starts a kind by itself left the user guessing which one (owner 2026-12-22, ACTION-PICKER-001) |
| does not exist (a report, a log, a settings list) | leave the cell EMPTY |

- Never two buttons in the cell; never own padding, radius or colours — the shell renders the
  control inset in the palette's island accent (create) or light green (confirm) — Schwarz-Weiss
  light: black and dark green, both with white ink (no dark island there, owner 2026-11-26).
- The control is left-aligned: its glyph stands on the line of the menu entries below it
  (owner 2026-12-15, ACTION-CELL-LEFT-001) — automatic, nothing to build.
- On a phone the same control becomes a square icon at the right end of the toolbar (`+`, `✓`,
  `▾`) — automatic, nothing to build.

## 3. Controls — one look per kind

| Kind | Use | Never |
|---|---|---|
| Create | `be-btn--primary` + «+» — action cell only; besides it, a card of a card list may carry the dashboard tile's «+» (`.be-tile__new`) with its group preset (owner 2026-12-10, K10 — §4 «the card list») | in the toolbar or at the end of a list |
| Confirm | `be-btn--confirm` (green) — something is written | for navigation or «open» |
| Secondary | `be-btn--ghost` (surface + border): Drucken, Neuer Ordner | bare text buttons |
| Danger | `be-btn--danger`, red border, label ends with «…» (a confirmation follows) | filled red |
| Tabs | `.be-viewtabs` — text with accent underline: language, mode, view; in the Schwarz-Weiss palette the active tab is a black fill with white text instead, as the primary button (owner 2026-12-15, VIEWTABS-SW-001) | boxes or pills |
| On/off | `be-switch` — the ONLY on/off form; a switch for a CSS reveal is a `<label for>` of the checkbox (`.be-switch--for`). Track and label on ONE line, track left, also in a form; only in a one-line form row (`.be-form__row`, the journal's «MwSt») the label is the caption above (owner 2026-12-07, SWITCH-FIELD-001). On / off reads WITHOUT colour: ON = filled dark track, knob right, a ✓; OFF = light outlined track, knob left, empty; an inactive list row's text is muted (owner 2026-12-08, SWITCH-NOCOLOR-001) | checkbox links, text toggles; a track above or below its label; on / off told by colour alone |
| Area choice | the rail-top select (`railSelect`) — a floating tinted card | a dropdown in the toolbar |
| List filter over a long tree | the tree picker in the toolbar (`Z77\Shared` `partials/treePicker`) — a field with the chosen path, search over all levels, one level at a time | the rail-top select (it is not an area choice) |
| Choice of a node of a long tree in a FORM (the «Verweis» of a navigation entry; the article's «Warengruppe», the group's «Übergeordnete Gruppe», 2026-12-18; the parent of a contact group and of an account, the target of a navigation alias, the newsletter's «Gruppe», the target folder of the Drive's dialogs — `partials/folderField` of module-dms, one partial for all four —, 2026-12-20) | the tree picker as a form field (`partials/treePicker` with `name`) — the same field and popover, a choice sets the value; without JS the partial's `<select>` (owner 2026-12-18, NAV-REF-PICK-001) | a flat `<select>` of a long tree, a search of its own |
| List filter (a few values) | links in the toolbar through `Z77\Shared` `partials/listFilter` — the tree picker with a FLAT list over a list extra («Aktive ▾», «Rolle ▾»); the extra's default is its value at rest, «×» returns to it (owner 2026-12-08, table rule 6, ui-patterns K1) | a `<select>`, a field of the list's search form, a search field, a script of its own |
| Caret of a select-like control | the ONE caret (`tokens/_caret.scss`): 1rem, 2px, the text colour, as far from the right border as the text from the left — a `<select>` through the mixin `caret.select`, markup as `<span class="be-caret" aria-hidden="true">` (owner 2026-12-22, [css-backend.md](../topics/css-backend.md) SELECT-CARET-001) | the OS arrow, a typed «▾» / «▼», a caret sized or coloured per screen |
| Sections of a long form | radio tabs (`.be-radiotabs` + `.be-viewtabs__tab--for` in the toolbar), one form, one save; the first tab with an error opens | separate pages per section |

**A form has no mode select that makes another field irrelevant** (owner 2026-12-08, from the bank
window — [ADR-061 addendum 2026-12-08](../02-decisions/adr-061-bank-driven-bookkeeping.md)): the
special cases are ordinary values of the one field (the private account and the transfer account
are entries of «Gegenkonto», no «Buchen als»), and the server checks the rule at the entity, not
at a mode.

**An icon stands for a word only where there is no room for the word, or where the layout
prescribes one** (owner 2026-10-10). Next to its own label an icon repeats it and adds a second
thing to read. Where an icon does take over, the label is hidden VISUALLY (`clip-path`, as the
action cell does it) — never `display: none`, which would leave a button without a name for a
screen reader. The leading kind glyph of an action («+» create, «↑» upload, «✓» confirm) is not
this case: it marks the KIND, it does not replace the word. **The help trigger is the icon
alone** (owner 2026-11-27, a layout that prescribes it): a square with a ringed «?» on every
screen size — in the top bar, at a list toolbar's end and in a dialog's corner; its name and
tooltip stay «Hilfe (F1)». The KI-Assistent variant is its «✦» alone; a window's title bar keeps
the word «Hilfe» ([css-backend.md → buttons, tabs, switch](../topics/css-backend.md#buttons-tabs-switch)).

Shared building blocks (`Z77\Shared` partials) — use them, never hand-write the markup:

| Block | Use | Source |
|---|---|---|
| `partials/upload` | The upload component, written out of an `UploadPolicy` in three shapes: `cell` (one button for the action cell), `drop` (zone in the work area), `field` (one file inside a form). Each file goes on its own request with its own progress and outcome; `UploadPolicy::$before` opens a preparation window before the file dialog. The server check is the policy's | [`fetch.md`](../topics/fetch.md) (UPLOAD-001) |
| `partials/treePicker` | A long tree as a field with the chosen path, a search over all levels and one level at a time. As a list FILTER (toolbar) every node is a link; with `name` it is a FORM FIELD whose choice writes the id into the partial's `<select>` (the control without JS, posted as before; `emptyValue` / `required` / `selectId` / `invalid` for a «none» of its own, a mandatory field, the form's `<label for>` and the error; `selectAttrs` for further attributes of the select, e.g. `form`). Nodes with `pick: false` only group | [`navigation.md`](../topics/navigation.md) (NAV-REF-PICK-001), `packages/kernel/shared/res/view/templates/partials/treePicker.tpl.php` |
| `partials/listFilter` | A filter of a standard list in the toolbar: one single select over a list EXTRA, its options as links (`ListState::query()`), drawn as the tree picker with a flat list; the extra's default is the value at rest. Up to three side by side (table rule 6) | [`listing.md`](../topics/listing.md), `packages/kernel/shared/res/view/templates/partials/listFilter.tpl.php` |
| `partials/listPicker` | A selection window «… wählen»: a whole standard list with the ONE icon «Übernehmen» per row — the caller hands the page read by `ListPicker::read()`, the list's definition and the cells; optional «+ Neu …», a toolbar filter, the quick search | [`listing.md`](../topics/listing.md) «The picker», `packages/kernel/shared/res/view/templates/partials/listPicker.tpl.php` |
| `partials/listColumns` | The column chooser «Spalten» of a standard list (table rule 7): a quiet button at the left of the list's header before «Zurücksetzen», a pop-up with one checkbox per titled column (fixed ones ticked and disabled), «Übernehmen» a plain POST to the shared endpoint; the controller renders with `ColumnChoice::apply()`, the rows wrap each choosable cell in `$definition->shows()` | [`listing.md`](../topics/listing.md), `packages/kernel/shared/res/view/templates/partials/listColumns.tpl.php` |
| `partials/listStep` | The open STEP at the top of a list's card: status sign, bold title, one line, «→», the whole box a link to where the waiting work is done; the controller hands title, text, href and the weight (`Severity`, the owning module's decision — the same as its dashboard entry) | [`listing.md`](../topics/listing.md), `packages/kernel/shared/res/view/templates/partials/listStep.tpl.php` |
| `partials/uploadField` | ONE file that travels WITH its form — no request of its own. `[data-upload-inline]` shows the chosen name with «entfernen», takes a dropped file. Never a bare `<input type="file">` in a backend window; the server check stays the policy's | [`fetch.md`](../topics/fetch.md), `packages/kernel/shared/res/view/templates/partials/uploadField.tpl.php` |
| Form grid | `.be-form__grid`: columns `minmax(0, 1fr)`, fields `min-width: 0` — a window never grows past its edge. Do not use plain `1fr` | [`css-backend.md`](../topics/css-backend.md) (rules), `packages/module-backend/res/scss/components/_forms.scss` |

Details and selectors: [css-backend.md → button / tab / switch vocabulary](../topics/css-backend.md).

**Every action that goes to the server shows that it waits** (owner 2026-11-20, PENDING-001):
the control that sent it is locked with a small spinner beside its text, the part that will be
replaced is inert and fades after 300 ms, a thin bar runs at the top edge after 300 ms — also
for a full page load. `core.js` does it for every fetch control, window, fetch region, link and
form; a screen builds NO variant of its own (no «Wird gesendet …», no own spinner, no
disable-on-submit). A link or form that answers a FILE in the same tab carries
`data-no-pending`. → [`fetch.md` → pending state](../topics/fetch.md)

## 4. The work area

- **Blocks are cards on the window ground** (ADR-051): a form section, a list, a totals block
  sits on its own `--be-surface2` card with a 1px line on `--be-bg`; inputs on `--be-field`;
  inputs inside a table borderless until hover / focus. What belongs together sits on one card.
- **The table rule** (owner 2026-12-08 — a rule with exceptions: an area that departs from it,
  e.g. the Drive or the contact's addresses (cards in the contact dialog — one to three entries
  read as a letter address, contact.md), names the exception and its reason in its topic doc). Reference: the order list.
  **An exception by kind — hierarchies stay a tree, permanently** (owner 2026-12-08): a hierarchy
  (entries with a parent) is shown as the hub tree, not in columns — contact groups, product
  groups, navigation, chart of accounts, tax codes; it keeps the leading cells of rule 5 and has
  no «Spalten». It is not migrated to the standard list. **It searches like a list** (owner
  2026-12-09, first the chart of accounts — «einheitlich, eine Regel die wir eigentlich schon
  haben»): no search field; a click on an entry's number or name opens the search of that field
  (the column-search popup of the standard list), the hits shown within the open tab with their
  path. Status 2026-12-09:
  built for the chart of accounts, the contact groups and the product groups (the tree table of
  the standard list, `TreeSearch` — listing.md). Decided by the owner the same day: the tax codes
  are no hierarchy (no parent) and become a standard list in a later job (vat.md); the navigation
  stays as it is for now and gets its own board later (navigation.md).
  **A named exception — the card list** (owner 2026-12-10, board «Inhalte-Karten» K2; first user
  Webseiten › Inhalte, content.md «The content cards»): where a screen is READ as groups and
  ordered BY HAND (the website's order: the start page first, the AGB last, the shop as one
  block), its entries stand as ONE CARD PER GROUP in the dashboard tile's look (`.be-tile`,
  band, «+» `.be-tile__new` with the group preset, a fold arrow remembered per user), each card a
  small standard-list table — the shared block `partials/cardList` (listing.md «The card list»).
  What it keeps: the leading cells of rule 5 with the GRIP ⠿ before them (below), the ⋮ context
  menu, the column search (rules 2–4) — ONE search over all cards from a card's column head,
  cards without hits stand with «0»; the toolbar filters (rule 6). What it drops: rule 1 (cards,
  not one table), the column sort (the own order IS the sort), «Spalten» (rule 7 — «an area
  that is not a table of columns»), paging. Its cards follow the config order; a row moves only
  inside its card (the group changes in the dialog); no ordering during a search.
  1. A list is ALWAYS shown in columns — the standard list below. **A date is a column, not a
     group heading** (owner 2026-12-08, on the dunning runs: «wann gemahnt wurde ist eigentlich ein
     spalten datum und keine überschrift») — group headings break sorting, column search and paging
     of the standard list.
  2. A click into a column's cell opens the search of that column (the cell is a `<label for>` of
     its column search); 3. a column head shows no magnifier and no
     arrow pair — only the column the list is sorted by carries ↑ or ↓ (owner 2026-12-15,
     LIST-FIND-HIDE-001 / LIST-SORT-SIGN-001).
  4. No separate search field above or beside the list — searching is per column.
  5. The LEADING cells of a row, in this order, each only when the list has it: **(a) selection
     checkbox** (a selection-bound action exists, e.g. booking orders) · **(b) «Aktiv» switch**
     (the entry can be switched on/off) · **(c) the row action**: exactly ONE action → its icon
     directly (the state icon: pencil = open / edit, lock = read-only — it opens the row's editor:
     a window (ADR-047), or the row's modal dialog where the area's topic doc says so — the
     contact, owner 2026-12-08: closing returns to the exact place, a save refills only the row);
     SEVERAL actions → the ⋮ context menu instead. **The count is per ROW** (owner 2026-12-08): in
     a list whose rows differ, a row with several actions shows the ⋮ and a row with one shows its
     state icon — in the same leading cell. Then the data columns. **(0) The grip ⠿** comes
     before (a) where the list has an order of its own — today only the card list (owner
     2026-12-10, K5): drag, Alt+↑ / Alt+↓, and the ⋮ «Nach oben» / «Nach unten» as the way without
     a mouse; no grip during a search and on a phone (and then no empty slot).
  6. **Filters vs. tabs.** A FILTER narrows which entries are shown without being a column
     (active state, group, role …); it stands in the toolbar — up to THREE filters as single
     selects side by side («Aktive ▾», «Gruppe ▾», «Rolle ▾»; a long tree through the tree picker),
     from FOUR on one button «Filter» that opens a panel and shows the number of active filters
     («Filter (2)»). Where entries can be inactive, the active-state filter is one of them and
     starts on «Aktive». VIEW TABS only when the list itself changes — other columns or other
     actions (the order phases: «Fakturiert» has a payment column). Text search stays per column
     (rule 2). **Settled items are never mixed with open ones** (owner 2026-12-08): a work list
     keeps done / settled items (paid, closed) out of the open view — they get their own LAST tab
     (or are left out); a tab «Alle» that mixes open and settled is not used (the debtor open
     items: «Alle» became the last tab «Bezahlt» 2026-12-09, debtor.md).
  7. **The columns are the user's choice.** Every standard list offers «Spalten» in its header,
     beside «Zurücksetzen»: one checkbox per data column. Each user chooses per list which columns
     he sees; the choice is stored with his account and rendered by the server — it follows him to
     every computer. Always shown: the leading cells (rule 5 — not offered at all, they are no data
     column) and the column that identifies the row (the name; the number of a document — listed
     as fixed, greyed). A list at rest shows its
     default set and drops columns by width; a chosen set is shown as chosen — on a desktop
     nothing drops from it and a list wider than its pane scrolls sideways; only on a phone it
     still drops to its essentials. «Standard wiederherstellen» returns to the default set. Hiding
     a column ends its search and its sort — a filter is never hidden. Exceptions, each named in
     its topic doc: an area that is not a table of columns (the Drive, the contact's address
     cards, the card list of Webseiten › Inhalte); a picker or a list inside a dialog (customer picker, article picker); a list with
     fewer than three choosable columns (address types); a hierarchy, shown as the hub tree (the
     exception by kind above). A list with a print or PDF of its rows keeps «Spalten» like any
     other (the journal report, owner 2026-12-08) — the paper prints its own fixed column set
     (listing.md `## rules`). → [listing.md](../topics/listing.md) (owner
     2026-12-08; the lists move in stages — the debtor open items first,
     [list-columns-bauplan](../03-development/list-columns-bauplan.md) §8)
- **Every table is a standard list** — `Z77\Shared\Listing`: columns declared once
  (`{X}Listing::definition()`), sort and search per column in the database, 50 per
  page, a fetch region. Write only the rows. → [listing.md](../topics/listing.md)
- **A picker** (a selection window, «… wählen») is a standard list in a window, written with the
  shared `partials/listPicker` ([listing.md](../topics/listing.md) «The picker»). **A click into the
  list ALWAYS opens the search of that column — the name too; an entry is taken ONLY with the ONE
  icon «Übernehmen» in the leading cell** (owner 2026-12-19: «simpler, and understandable when it is
  the same everywhere»; until then the name was a second trigger and kept a magnifier). Title,
  count, «Zurücksetzen», column search, sort and pages as in every list. Its action row holds at
  most «+ Neu …»; the × closes. Named exception to «no separate search field» (4): the article
  picker keeps its quick search in the toolbar for the keyboard (typing, ↑/↓, Enter) — beside the
  column searches, never instead of them.
- The row action of the table rule (5c) is the **state icon** that opens the row as a **window**
  (ADR-047) — or the row's modal dialog where the area's topic doc says so (the contact, owner
  2026-12-08: closing returns to the exact place, a save refills only the row) — when it is the
  row's only action, the ⋮ when there are several; the data cells are
  `<label for>` of their column's search field.
- **Row icons and row actions stand at the START of the row (left), never as a trailing column**
  (owner 2026-11-20: «Symbole als Zeilen-Aktion immer links am Anfang der Zeile anordnen»). The
  order of the leading cells is the table rule's (5): selection · switch · row action (one icon or
  ⋮); a document / PDF / start icon follows them in its own narrow leading cell. A row that lacks one keeps the cell EMPTY so the columns stay
  aligned; the column exists only when the list can have the icon at all. On a narrow pane the
  leading cells stay; data columns drop (`data-priority`). First users: the finance journal
  (state · Beleg), the posted invoice journals (Journalliste PDF), the dunning runs (⋮).
- Per-row on/off: a `be-switch` in the leading cell (table rule 5b, head «Aktiv») — the left-aligned `be-list__cell--switch`, never the right-aligned action cell; an inactive row is muted and its name cell (`be-list__cell--name`) struck through, except under the filter «Inaktive» (the table states its filter, `data-active-filter` — css-backend.md LIST-INACTIVE-STRIKE-001). Several per-row actions: the ⋮, which
  ALWAYS opens the row's actions as a **context menu** hanging at the ⋮ — no dialog, no header,
  no «Schliessen», no ×; Esc or a click outside closes it (owner 2026-10-22). Markup
  `data-menu-open` on the ⋮, the `actions` action renders only `.be-menu` items →
  [fetch.md → context menu](../topics/fetch.md). An item opens its dialog as before.
- **Selection-bound actions** («Buchungsdruck …» of the invoices — «Verbuchen …» / «Definitiv stellen» until 2026-10-10 —, «Mahnlauf starten») stand in a bar ABOVE the
  list, green, never at its end.
- **A pending step must be visible**: when data waits for a follow-up step, the top of the page
  says so and offers the green button («5 zugeordnet · noch nicht verbucht — Verbuchen»). When the
  step is done on ANOTHER screen (the orders invoiced here wait in the Faktura-Journal), the list's
  card starts with the step box `partials/listStep` — sign, «Faktura-Journal», «1 Rechnung nicht
  verbucht», «→» — never a muted link beside the selection bar (owner 2026-11-27).
- **A list with view tabs has no title** (owner 2026-11-27, LIST-TAB-TITLE-001): the active tab
  already says what the list shows; a section title repeating it («TERMIN» under the tab «Termin»)
  goes. The header keeps «Zurücksetzen» and the count; the card is a named region (`role="region"`,
  `aria-label`). A list without tabs keeps its title.
- **A column head is words, plus ONE arrow** (owner 2026-12-15, LIST-FIND-HIDE-001 /
  LIST-SORT-SIGN-001; until then a magnifier on hover and ↕ on every sortable title): no magnifier,
  no ↕. The arrow ↑ / ↓ stands at the column the list is sorted by — every list has a default sort,
  so it shows from the start. The search opens by a click on a cell of the column; an active search
  shows its value after the title (a filter is never hidden), and a click on the value opens it
  again. No exception: a cell of a searching column does nothing else on a click (owner 2026-12-19).
- **One title per fact** (owner 2026-12-15, LIST-TITLE-001): the same fact has the same column title
  in every list — the customer number «Kd-Nr.», the invoice number «Re-Nr.» (a supplier's too), the
  customer «Kunde» (never «Name» or «Debitor»; a list of contacts, and the window «Kunde wählen»,
  keeps «Name»), who did it «Von» («Erfasst von» where «Von» already means the posting), when it
  happened «Zeitpunkt», the manual order «Reihenfolge». The list that IS the invoices, orders or
  entries names its own number «Nr.». Forms, help texts and PDFs write the word out
  («Kundennummer», «Rechnungsnummer»). A title starts with a capital letter («Fällig», «Bezahlt am»);
  a status value in a badge stays lower case («bezahlt»).
- **Left or right — by what the column holds** (owner 2026-12-15, LIST-ALIGN-001; the running
  numbers revised by the owner 2026-12-22). RIGHT: every figure one calculates with — amounts
  («999.99»), quantities, counts, rates and percentages. LEFT: everything else — text, dates, status,
  and every number that only NAMES something: the running numbers of entries, invoices, orders,
  customers, creditors, receipts, stocktakes, newsletters («Nr.», «Re-Nr.», «Kd-Nr.», any «…-Nr.»),
  the position of a line («Pos.»), the manual order («Reihenfolge»), and the identifiers of digits
  (account, article number, IBAN, UID, VAT code). (Until 2026-12-22 the running numbers stood right;
  the owner: only amounts right.) Title and cells always share the side. The sort arrow stands on the
  inner side: RIGHT of a left-aligned title («Nr. ↓»), LEFT of a right-aligned one («↓ Betrag») — the
  title keeps the edge of its cells.
- A log or history is its **own navigation entry** (read-only list), not a toggle on another list
  («Änderungsprotokoll», not «gelöschte zeigen»).
- A form's save is in the action cell, never at the end of the body.
- **One left edge.** The crumb, the toolbar's first control, a section title, a list's head
  and its first cell all start on `--be-edge`; nothing else indents, only a tree child by one
  step per level (owner 2026-10-10, css-backend.md EDGE-001). A list declares the lead slots it
  HAS (`be-tree--lead-switch` / `--lead-menu` / `--lead-none`); it never reserves an empty one.
- **A helper action in a row is an icon.** «Jetzt starten» (▶), download, retry — a glyph
  with its name in `aria-label` and `title`, at the START of the row (rule above; until
  2026-11-20 it stood in the row's trailing `.be-tree__tools` — the v1 tree lists that still do
  are pending in [css-backend.md](../topics/css-backend.md)), never a labelled primary button
  per row (owner 2026-10-10, the jobs' «Jetzt einreihen»). A row has ONE line; a second line
  under it is a sign that something belongs in a dialog.
- **A dialog or window shows its actions in ONE fixed row directly under its title** — the
  shared partial `Z77\Shared` `partials/modalActions` (primary first, the record's actions; a
  button that leads somewhere — «Zurück», «Zur Liste», «Abbrechen» — quiet and RIGHT-aligned behind
  a thin rule), never
  at the bottom, never between two sections (ADR-049 revision 2026-10-10). The one exception,
  by the owner's word: a confirm that is a question and its answers, with no input field, may
  keep the row at the bottom (`end`). The dialog's save answers with what changed — the row,
  the pane, a field — not with a page reload (ADR-047 addendum, FETCH-ROW-001); the page
  behind stays where it was.
- **The × closes — no «Schliessen» button** (ADR-049 addendum 2026-12-08, owner: «das X würd
  doch eigentlich reichen»): a dialog and a window close by the × top right (and Esc). A row
  button whose only effect is to close is not written. **The criterion in one sentence** (owner
  2026-12-08): a confirm WITHOUT a field keeps its negative answer («Abbrechen»; «Löschen» ·
  «Abbrechen», «Ja» · «Nein»); a dialog or window WITH a field has no closing button — the ×
  closes. A dialog without anything to offer (a refusal, a picker) has no action row at all.
- **«Ungespeicherte Änderungen verwerfen?» only after a real change** (owner 2026-12-08): every
  window AND every dialog with a save form asks before × / Esc close it — but only when something
  was changed, a new record too; untouched it closes at once; a short confirm never asks. The
  mechanism is the dirty form: the form opts in with `data-dirty="clean"` (core.js «dirty forms»,
  [fetch.md](../topics/fetch.md) DIRTY-NEW-001) — no question of its own per screen; windows and
  the shared popup ask the same one. Rolled out in stages: the shared popup and the contact dialog
  built 2026-12-09, the rest by module (fetch.md `## pending`).
- **An action that works on the SAVED state waits while there are unsaved changes** (owner
  2026-12-08, «Testmail …» / «Senden …» of the newsletter window): it carries
  `data-dirty-locks="<form id>"` with its own sentence in `data-dirty-locks-title` («Erst
  speichern — …»); while the form is dirty it is quiet and its click does nothing. The server
  still checks the stored state it acts on — without the script the control stays active.
- **A dialog is as large as its content needs** (owner 2026-12-08): a one-column dialog keeps
  the standard width; a dialog whose form is laid out in two columns (the contact) is as wide
  as its two columns need — the form declares their measures — and never wider than the
  browser (95vw). No pixel cap of the dialog itself; ⤢ still maximises. It has ONE scroll
  area: the title and the action row stay, everything else scrolls together — no second
  `.be-modal__body`, no inner box with a height or `overflow` of its own (ui-patterns D1).
  Below 900px the columns stack.

## 5. Help

- **Explanations belong in the help, not on the screen** (owner 2026-11-17, general decision:
  «zuviel blabla text in den masken … es reicht wenn diese dinge sauber unter Hilfe erklärt
  werden»). A screen carries only the bare minimum of hint text: the label, a refusal or error
  where it happens, and a warning only when an action is irreversible or costs money — no
  explanatory sentences under switches, fields or lists, no intro bands. What a switch or field
  means, why and when, goes into its help section (`data-help-field`). Possible later, NOT
  built: a small «i» next to a control with one very short line and «→ mehr in der Hilfe».
- **What may stand on a screen — the rule spelled out** (owner 2026-12-07, ui-patterns D7, first
  applied to module-contact and the shared `_addressFields` in U4): (1) the **label** — a noun, no
  parenthesis, no `<small>(…)` («Firma», not «Firma (Pflicht bei Organisation)»); (2) a **field
  error or a refusal** where it happens; (3) a **warning** when an action is irreversible or costs
  money (the remove confirm's «Belege behalten ihre Kopie»); (4) a **state line** in place of a
  control (`.be-modal__alert--info`); (5) a **placeholder with an example value** («z.B. Lager
  Ost», «CH») — never a sentence. Everything else — what is required when, what a field is for,
  what an empty field means, where else a thing is managed — goes into the field's help section.
  A shared field partial gives its controls a `data-help-key` that does not depend on its name
  prefix and brings its help sections as a partial of its own, which every help of a form that
  renders it includes (`_addressFields` → `_addressFieldsHelp`, contact.md).
- **A confirm page or window without a help of its own shows the help of the screen it comes
  from** (owner 2026-12-22, HELP-INHERIT-001): «Per E-Mail senden …» of the invoices shows the
  invoices' help, no second text to maintain. A help of its own only when the page explains what
  the screen before does not. Its WARNING stays on the page («Alle Unterordner werden auch
  gelöscht.», «Der Beleg wird storniert.»): what happens now and cannot be undone is read before
  the click, never only in the help. Built (2026-12-22): the confirm's action calls
  `$this->help->inherit(…)` with the origin screen's help as that screen attaches it (`HelpService`,
  ADR-048; the trigger in the window's title bar or the top bar, never a toolbar) — keep the
  arguments in one method the screen and its confirm share (css-backend.md HELP-INHERIT-001).
- **No dash «—» in a text a user reads** (owner 2026-12-22, TEXT-DASH-001; designer's report):
  a hint, a message, a refusal, a button, a confirm, a help text, a mail or a PDF says it with a
  period or a comma («Rechnungsadresse. «Anpassen» …», not «Rechnungsadresse — «anpassen»»). A new
  text is written so at once; an existing one is changed when its area is swept (or in a dedicated
  scan). Not affected: the short dash «–» standing for an empty value or a range («1–5»), and code,
  comments and `docs/`, which no user reads.
- **A mark on a field is its frame** (owner 2026-12-19): red = an error, does not save; the warning
  colour = a hint or a value still missing, saves anyway. No tint, bar or icon of a screen's own →
  [`css-backend.md`](../topics/css-backend.md) (field marks).
- **The KI-Assistent stands where «Hilfe» stood** (owner 2026-10-25, [ADR-055](../02-decisions/adr-055-ki-assistent-instead-of-help-button.md)):
  with the assistant configured, the trigger reads «✦ KI-Assistent» and opens a chat panel
  that answers from ALL help texts, starting with the current screen's. Its discreet link
  «Hilfetext anzeigen» opens the classic help window; F1 in a field still does. Not
  configured (no key) → the trigger is «Hilfe» as described below. Every logged-in backend
  user may use it.
- **The help texts stay the single source** — the assistant only reads them (index generated
  from the templates, no hand maintenance). So everything below still applies, and a help is
  now also prompt material: a general heading (`<h3>`) before the first field section names
  the topic; buttons and fields are named exactly as on screen.
- A screen with help attaches it through the HelpService (ADR-048); the shell then shows
  the trigger in the top bar. No help → no button.
- **A list attaches its help with `toolbar: true`** (owner 2026-10-20, HELP-003): «Hilfe» then
  closes the list's toolbar at its right end and the top bar shows none — one help button per
  page. Attach it in the list action BEFORE `html()`, and only for the page (a fetch of the
  list region carries none). A window keeps «Hilfe» in its title bar. The text is a short
  `list.help.tpl.php`: what the list is for, the tabs, the main actions.
- **A dialog with fields shows «?» in its corner; the help opens above it** (owner 2026-12-07,
  ui-patterns U2): the ringed «?» left of ⤢ and F1 in a field open the help INSIDE the open modal
  dialog, at that field's section; the dialog moves beside the docked help. The dialog's own help
  wins, else the page's — so a list's help carries the sections of its dialogs' fields. A
  field-less confirm shows no «?». → [backend.md → help](../topics/backend.md), ADR-048 addendum
  2026-12-07
- Write the help as a general part plus one section per field: `data-help-field="debit"` (the
  field's `name`, or its `data-help-key`). «? Hilfe» or **F1** jumps to the section of the field
  the user is in; without a section the general part shows. The help is in the page — no fetch.
  First example: the journal. → [ADR-048](../02-decisions/adr-048-help-service.md), [fetch.md](../topics/fetch.md)

## 6. Navigation and the menu

- Ship the area's entries in the module's own seed `data/framework/routing/navigation.d/<package>.json`
  (ADR-050): a key on every area, group and leaf, the parent by `parent_key`. A key is never
  renamed. Master data of the area goes into a group under Stammdaten.
- The installer adds new entries on `composer update`, add-only.

## 7. Data behind the area

- Schema changes: change the entity, run `php vendor/bin/z77-db setup` — it writes the
  migration where the entity class lives, shows the SQL, refuses a DROP without `--allow-drop`,
  applies it. → [ADR-039 addendum 2026-10-08](../02-decisions/adr-039-doctrine-driver-behind-unified-entity-manager.md), [persistence-doctrine.md](../topics/persistence-doctrine.md)
- Master data a customer may extend: `#[ORM\MappedSuperclass] abstract class Abstract{X}` with
  every field and the logic + an EMPTY `{X}`; a project overrides only the empty class and
  migrates its columns in `override/z77/project/res/migrations/`. Built when a module needs it,
  never in advance. Variant OPTIONS (vintage, size, colour) are data, not code.

## Checklist for a new area

1. Draw the area's screens (sketch or board) with the action-cell row per entry and agree on
   them before building. In the owner's projects: a board on his developer canvas → owner look.
2. Navigation seed (area, groups, leaves; master data under Stammdaten).
3. Per entry: the action cell (§2) — or deliberately empty; rail-top selection if a choice holds for the whole area.
4. Toolbar: tabs first, tools after, nothing primary.
5. Lists as standard lists following the table rule (§4): columns, column search, no search field; leading cells selection · switch «Aktiv» · row action (one action → its icon, opens the window — or the row's modal dialog where the area's topic doc says so, the contact, owner 2026-12-08; several → ⋮ context menu, `data-menu-open`); filters in the toolbar (≤ 3 single selects, from 4 a «Filter» panel; «Aktive» as the start of the active-state filter), view tabs only when columns or actions change; settled items in their own LAST tab, never a mixed «Alle»; «Spalten» in the header (the user's columns, rule 7 — per the stages of the list-columns plan); every row icon at the START of the row, none trailing; a date is a column, never a group heading; a hierarchy stays the hub tree; a picker as in §4 «A picker»; entries ordered by hand in groups as the card list (§4, named in the topic doc).
6. Selection-bound actions in a bar above the list; pending steps announced at the top (`partials/listStep` when the step is done elsewhere); no section title that repeats the active tab.
7. Forms: save in the action cell; long forms as radio tabs; no mode select (§3); a save form in a window or dialog carries `data-dirty="clean"` (§4); no closing button in a dialog with a field.
8. Help with field sections where a field needs explaining — it is also the KI-Assistent's knowledge (ADR-055).
9. Every server action through the shared controls (fetch form, window, region, plain link / form) — no own busy look; a download in the same tab marked `data-no-pending` (§3, PENDING-001).
10. Rows added to [css-backend.md → action cell per area](../topics/css-backend.md); topic doc of the module updated; `npm run docs:check` green.
