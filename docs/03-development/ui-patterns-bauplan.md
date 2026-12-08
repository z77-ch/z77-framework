# UI patterns — fix the backend faults of the contact audit at their source — build plan

**Status:** `[REVIEWED]` — 2026-12-07, written from the UI audit of the same day and the owner's
decisions (§0), reviewed the same day (below). **U1, U2, U3 are buildable now** (no owner input, no
board, no file of the contact-groups data side). **U4 and U5 are buildable without a new owner
decision, but only AFTER the contact-groups data side is committed** (§4). U6–U8 wait for the
board «Kontakte» and Q1 / Q2 (§3). **U1, U2, U3 built 2026-12-07** (committed `5bd8fda7`), **U4
built 2026-12-08** (not committed, not seen by the owner — its status line and «Build notes U4»);
U5–U8 not built. **2026-12-08: U5–U8 superseded** by «Stages after the walkthrough (2026-12-08)»
below (K1–K8, from the owner walkthrough of the board `KontakteLayout`); U4 stays as their first
stage.
**Date:** 2026-12-07
**Source:** [`../temp/ui-audit-contact-2026-12-07.md`](../temp/ui-audit-contact-2026-12-07.md) (patterns
P1–P16, 62 findings; `docs/temp/` is gitignored — what must stay is in this plan).

## Owner walkthrough of the board «KontakteLayout» (2026-12-08)

Change of approach (owner 2026-12-08): not text shortening but a layout rethought for a
first-time user, drawn first as before/after on the board `KontakteLayout` (canvas), then
decided view by view with the owner, then built. Decisions so far:

**Rule for every backend table** (owner 2026-12-08; exceptions such as the Drive) — WRITTEN into
`backend-screen.md` §4 «The table rule» the same day, refined by the owner: the row's leading
cells are selection checkbox and/or «Aktiv» switch and/or the row action (ONE action → its icon
directly, e.g. the pencil; several → ⋮), each only when the list has it. The first notes:
1. A list is always shown in columns (the standard list).
2. A click into a column head opens the column search popup — as in the order list.
3. Hovering a column shows the magnifier — as in the order list.
4. No separate search field above the list (the board's R1 / Q7 is rejected).
5. Editing goes through the ⋮ menu, always at the LEFT of the row.
6. The «aktiv» switch always at the left, next to the ⋮ menu.
7. (Contacts) the group filter as drawn — good.
8. ~~Tabs «Aktiv» / «Inaktiv» above the list.~~ Replaced the same day (owner): active state,
   group and role are FILTERS in the toolbar (≤ 3 single selects, from 4 a «Filter» panel with
   the count), the active-state filter starts on «Aktive»; view tabs only when columns or
   actions change. Contact list: no tab row; toolbar «Aktive ▾» · «Gruppe ▾» · «Rolle ▾».

View 1 (contact list): the board's open-circle «öffnen» icon at the row start is replaced by the
⋮ menu (rule 5); the «Aktiv» column moves from the end to the left next to ⋮ (rule 6); the
search field goes (rule 4); tabs Aktiv / Inaktiv (rule 8). No «Rollen» column: a role filter
«Rolle» (Alle · Debitoren · Kreditoren · ohne Rolle) in the toolbar next to the group filter
(owner 2026-12-08). Columns: switch · ⋮ · Name (with contact person) · Ort · E-Mail · Telefon.
(After the table rule: one row action — the contact holds everything — so the pencil, not ⋮.)

View 2 (contact edit): stays a modal DIALOG, not a window (owner 2026-12-08: closing returns to
the exact place, a save refills only the contact's row — comfortable). The dialog becomes large:
«so gross wie es passt» — as wide as its two-column content needs, at most the browser width
(about 95 %); no fixed cap. Layout as on the board: left contact data + address cards, right
roles, groups (collapsed), newsletter; ONE scroll area. «Debitor/Kreditor bearbeiten …» open as a
window ABOVE the dialog (WIN-002), the dialog stays beneath. **Q1 decided: the roles take effect
only with «Speichern»** like every other field (owner 2026-12-08) — one save rule in the whole
dialog, no «wirken sofort» note; switching off a debtor/creditor that has documents makes it
inactive on save after a confirmation, one without documents is removed after a confirmation.

View 3 («+ Kontakt»): the same large dialog, empty; «Person» / «Organisation» as two radio
buttons at the top that order the form; ONE first address directly below. **Q6 decided: the first
address takes the name from the contact** (owner 2026-12-08) — company / name / first name are not
asked again there; street/no., zip/town/country, an optional addition remain; no scroll.

View 4 (roles, groups, newsletter in the dialog's right column): one line per role — switch ·
name · a short muted fact («Kundennr. 162 · 20 Tage netto») · «Bearbeiten …» link; the switch is
never locked (Q1). **Q4 / R3 rejected:** no everyday word next to «Debitor» / «Kreditor» (owner
2026-12-08). **Newsletter consent as a switch** (owner 2026-12-08): the fields «Einwilligung
(woher)» / «am» appear only when it is on. Groups collapsed with the paths in the head line
(decided 2026-12-08).

View 5 (addresses): **R2 decided — addresses as CARDS in the contact dialog, an exception to the
table rule** (owner 2026-12-08; reason: one to three addresses, read as a letter address; model:
the order window's address cards) — «+ Adresse» in the card head, «Bearbeiten» on each card. The
address dialog in three groups (Empfänger · Anschrift · Erreichbar unter); «Entfernen …» asks
first. The «Aktionen» dialog behind ⋮ goes.

View 6 (Stammdaten › Kontakte › Adresstypen): a standard list after the table rule — switch ·
pencil · Bezeichnung · number of addresses; the code out of sight. **Q5 decided: the code is
generated from the name when a type is created** (owner 2026-12-08, «Lager Ost» → `lager-ost`,
through `Naming`); existing codes never change (programs use them).

View 7 (help): every explanation moves into the help (the board's «vom Bildschirm in die Hilfe»
table); F1 in a field jumps to its section (U2). On screen in the whole area only the two warning
sentences of the board plus field errors (owner 2026-12-08: «so passt es»). **Walkthrough
complete 2026-12-08** — next: the board updated to every decision above, then the build stages
of this plan rewritten from these decisions.

**Switch on / off without colour** (owner 2026-12-08, board `Schalter`, variant A): ON = filled dark
track, knob right, a ✓ glyph in the track; OFF = light outlined track, knob left, the track empty;
in a list an inactive row's text is muted. Readable alone (no second switch to compare with), in
black/white and for colour-blind users. One rule in `_switch.scss` for every switch in the backend
(no template change) — stage S below.

## Stages after the walkthrough (2026-12-08)

Written from the walkthrough above (the binding text — the board `KontakteLayout` is the drawing)
and backend-screen.md §4 «The table rule». **Replaces U5–U8** (each marked «superseded» in §5).
Not reviewed yet.

**U4 stays — it is the first stage of this sequence: commit it as built.** It already does, for its
part, what View 7 and View 5 ask: labels without notes, every explanation in a field section, the
address rows. Nothing in it contradicts a decision of 2026-12-08. Three parts are only temporary,
none wrong: (1) its edits of the «Aktionen» dialog (`actions`) and of `editAddress` are replaced in
K3 (the dialog goes, the address editor is regrouped); (2) the Adresstyp «Code» field still shows on
«add» (K7 takes it out — Q5); (3) `list.help` still describes the search field, the ⋮ hub and the
name fields of «Erste Adresse» — true for the screens as they are; K1, K2, K3, K5 rewrite those
paragraphs. D7 (4) «a state line in place of a control» stays as a general rule; the contact roles
no longer use it (the switch is never locked, View 4).

**Every stage** as §5: the builder asks before each test run (the owner decides); `npm run
build:backend` after SCSS, `npm run build:js -- <file>` + `php tests/js-min-markers.php` after JS,
`npm run docs:check` after docs; the manual check list with the report; `composer install` in the
project for a new `base.css` / `.min.js`. **Never `--changed` in a stage that touches
`packages/kernel/*`** (TEST-RUN-001) — the harnesses are named. Durations (the runner's
`durations.json` on the maintainer's machine, last runs): `module-contact` ≈ 2 min (110 s),
`module-newsletter` ≈ 1½ min, `module-order` 20 s, the `js` group ≈ 30 s, `form-actions` /
`modal-page` < 1 s, `listing` / `navigation-seeds` offline (seconds, not measured);
**`module-debtor` ≈ 41–49 min** (2 476 s in testing.md, 2 912 s last run) and **`module-creditor`
≈ 24–27 min** — only K6 owes them.

### Order and file sequence

The most VISIBLE change first (the list, then the dialog the owner opens every day); every stage
ships alone.

| Stage | What the owner sees | Test cost (proposed) | Estimate |
|---|---|---|---|
| U4 | labels without notes, address rows — built | done (`module-contact` green) | — |
| S | every switch: ✓ in the track when on, empty when off; inactive list rows muted (`_switch.scss`, list row style) | none — look by hand (`npm run build:backend`) | ½ hour |
| K1 | the contact list as a standard list, «Aktive ▾» · «Rolle ▾», search by «Ort» | `module-contact` 2 min + `js` 30 s (+ `listing` s) | 1 day |
| K2 | the large contact dialog: two columns, one scroll area, roles with «Speichern», newsletter switch | `module-contact` 2 min + `form-actions`, `modal-page` (s) | 1 day |
| K3 | addresses as cards in the dialog, the address window in three groups, no «Aktionen» dialog, the pencil in the row | `module-contact` 2 min (+ `js` 30 s if core.js changes) | 1 day |
| K4 | Kontaktgruppen: the tree screen, «Gruppen» collapsed in the dialog, «Gruppe ▾» in the list | `module-contact` 2 min + `navigation-seeds` (s) | 1½ days |
| K5 | «+ Kontakt»: Person / Organisation, one first address that takes the contact's name | `module-contact` 2 min | ½ day |
| K6 | debtor / creditor: off = inactive (with documents) or removed (without), a short fact line, «Bearbeiten …» as a window above the dialog | **`module-debtor` 41–49 min + `module-creditor` 24–27 min** (side by side ≈ 50 min) + `module-contact` 2 min | ½–1 day + the runs |
| K7 | Adresstypen as a standard list, the code made from the name | `module-contact` 2 min | ½ day |
| K8 | newsletter: the parameter «Gruppe» | `module-contact` 2 min + `module-newsletter` 1½ min | ½ day |

Files several stages touch — in this order, never two builders at once:

- `Ui/ContactControllerTrait.php`, `ContactController/{edit,list.help}`: K1 → K2 → K3 → K4 → K5 → K6.
- `ContactController/{listAction,_row}`, `ContactRepository`, host `Contact/ContactController/list.hc2`: K1 → K3 (`_row`: ⋮ → pencil) → K4 (group filter).
- `ContactController/_addressFields`: K3 (`grouped`) → K5 (`withName`).
- `_modal.scss`, `_forms.scss` (+ `base.css`): K2 → K3 → K4.
- `Roles/ContactRoleState.php`, `ContactController/_roles`: K2 (rendering) → K6 (contract).
- K7 (`AddressTypeController*`) touches none of these and may move forward; K8 (module-newsletter, `ContactGroupRepository`) only after K4.

### K1 — the contact list as a standard list; filters «Aktive» and «Rolle» (View 1, table rule; P4, P15)

- **Files:** new module-contact `src/Ui/ContactListing.php` and `src/Repositories/ContactSearch.php`
  (the `CreditorListing` / `CreditorSearch` shape); `ContactRepository` new `find(ContactSearch,
  offset, limit)` / `countFind()` (`search()` / `countMatching()` and `contactListLimit` STAY — the
  debtor profile list reads them); `ContactController/{listAction,_row,list.help}`; the trait's
  `listAction()` / `contactRowHtml()`; host module-backend `Contact/ContactController/list.hc2`
  (the search field out, the filters in). The filter select is the first of its kind (Rule 9, a
  shared building block): `Z77\Shared` `partials/listFilter` — a labelled native `<select>` that is
  a field of the list's GET form, its value an EXTRA of the definition, the `.be-status-field`
  field look; a change submits the form — **check at build first** whether core.js already does
  that for a list form; else ONE generic hook `[data-submit-on-change]` in core.js (+ `.min.js`,
  `js-min-markers`; it only submits natively — Rule 7) and a `<noscript>` «Anzeigen».
- **Columns** (table rule 5): «Aktiv» switch (`aria-label` «Aktiv: <Name>») · ⋮ — **temporary
  until K3**: the row still has several actions, the ⋮ opens the «Aktionen» dialog as today
  (LIST-ACTIONS-HUB-001) · Name (search, sort; the contact person muted in the cell) · Ort (search
  and sort over the MAIN address — «Basel» finds who lives in Basel) · E-Mail (search) · Telefon
  (search, priority 3). Sorted by name, 50 per page, pager, «Zurücksetzen».
- **Filters** (table rule 6, toolbar, single selects): «Aktive ▾» — extra `active` = `active` |
  `inactive` | `all`, starts on «Aktive»; «Rolle ▾» — «Alle» · one option per registered role that
  implements `ListsContacts` (its `label()`) · «ohne Rolle»; the value narrows by `id IN` / `NOT IN`
  the role's `contactIds()` (bound). The registry is asked, no module named (contact.md rule). No
  search field (rule 4).
- **Known limit (record in contact.md):** a row switched inactive under «Aktive» stays until the
  next load.
- **Tests:** `module-contact` (2 min): each column search, «Ort» over the main address, the sort,
  the active filter, the role filter with a stub `ListsContacts` role (in / «ohne Rolle»), the
  count; the list's E-checks adjusted. `js` (30 s) if the hook is added; `listing` only if
  `ListDefinition` changes.
- **Docs:** contact.md (list, columns, filters, `?q=` gone, the limit), listing.md (consumer; the
  first filter extra), css-backend.md (v1 list count 21 → 20; `partials/listFilter`),
  backend-screen.md §3 (the filter select as a control kind, one row), fetch.md / core.js header
  (the hook, if built). `list.help`: the list paragraph rewritten (columns, magnifier, filters).

| What | Where | Expect |
|---|---|---|
| Standard list | Kontakte | heads Name · Ort · E-Mail · Telefon, sorted by name, magnifier on hover, 50 per page |
| No search field | Kontakte, toolbar | «Aktive ▾» · «Rolle ▾» only |
| Search by town | click into an «Ort» cell, «Basel» | the contacts whose main address is in Basel |
| Active filter | «Aktive ▾» → «Inaktive» / «Alle» | the inactive / all contacts; «Zurücksetzen» back to «Aktive» |
| Role filter | «Rolle ▾» → «Debitor» / «ohne Rolle» | only debtors / only contacts without a role |
| Leading cells | any row | switch, then ⋮, then the name |
| Narrow | 1024 px and 390 px | data columns drop by priority, switch and ⋮ stay |

### K2 — the contact dialog: large, two columns, one scroll area, roles with «Speichern», the newsletter switch (View 2, View 4; P6, P7)

- **Files:** module-contact `ContactController/{edit,_roles,_contactFields,list.help}`,
  `Ui/ContactControllerTrait.php`, `Roles/ContactRoleState.php` (docblock only); module-backend
  `_modal.scss`, `_forms.scss` (+ `base.css`); `tests/module-contact.php`.
- **Size** (rule (a) below): the two-column content marks the dialog (a modifier on its body) and
  `_modal.scss` lets it grow by `:has()` — as wide as the columns need, at most 95vw; no JS. The U2
  rule beside the docked help grows with it (`max-width: calc(100vw - 28rem)` for this dialog).
  Below 900 px the columns stack (the `.be-form__blocks` breakpoint).
- **Layout:** ONE `.be-modal__body` inside the ONE form (D1); cards on the window ground
  (`.be-form__block`, ADR-051). Left: the contact data (`_contactFields`; the address cards follow
  in K3). Right: «Rollen», «Newsletter» («Gruppen» follows in K4).
- **Roles saved with «Speichern»** (Q1), on «add» AND «edit»: a hidden `roles[<key>]=0` before the
  switch `roles[<key>]=1`; one line per role: switch · name · the role's `summary` muted ·
  «<Rolle> bearbeiten …» (still `data-fetch-get` until K6). The switch is NEVER disabled —
  `switchable` / `reason` are no longer rendered; the heading note goes.
  - Trait «edit»: the posted roles against the state. An OFF whose state names `offConfirm`
    without the tick `roles_confirm[<key>]` → nothing is saved, the dialog comes back with the
    question and a `.be-choice` «Ja, <Rolle> entfernen»; with the tick → after
    `ContactService::update()` the roles are applied one by one, each in its own unit of work
    (`applyRolesToNew()` becomes the one `applyRoles()`). A refusal (`ContactRoleRefusedException`)
    → its sentence as the error of that role line; the contact's fields stay saved. **Until K6** an
    OFF of a role with documents is refused this way (the role's old sentence); K6 turns it into
    «deaktivieren».
  - Removed: `toggle-role`, `remove-role`, `rolesAnswer()`, the entity-token context
    `contactRole.<key>`.
- **Newsletter consent as a switch** (View 4): «Einwilligung» as `.be-switch--for` on a
  `.be-reveal` toggle (css-backend.md: a submitted checkbox, the server renders `checked`, no JS);
  «Einwilligung (woher)» / «am» in its panel. Switch off → source and time cleared (the existing
  `applyConsentRule()` clears the time with the source); switch on with an empty source → a field
  error (open point 4).
- **Tests:** `module-contact` (2 min): the posted roles incl. the hidden 0, the confirm without the
  tick, a refused role keeps the fields saved, the consent switch; E13h rewritten (it asserts
  `data-fetch-toggle` / `toggle-role` today). `form-actions`, `modal-page` (< 1 s — they read
  `_modal.scss`).
- **Docs:** contact.md (Roles: saved with «Speichern», the removed actions and token context; the
  rule «When a role switch is shown …» rewritten; the consent switch), backend-screen.md §4 (rule
  (a)), css-backend.md (the growing dialog), newsletter.md (one line: consent edited as a switch).
  `list.help`: the roles and newsletter sections rewritten — no «wirken sofort».

| What | Where | Expect |
|---|---|---|
| Large dialog | Kontakte › ⋮ › «Bearbeiten» | as wide as the two columns need, at most the browser; left contact data, right Rollen · Newsletter |
| One scroll area | a contact with both roles, browser 768 px high | one scrollbar; title and «Speichern» stay |
| Roles wait | «Kreditor» on, «Schliessen» | nothing changed (reopen: off) |
| … saved with «Speichern» | «Kreditor» on, «Speichern» | the role is on, its fact line shows |
| Off asks | a debtor without documents: off, «Speichern» | the question with «Ja, Debitor entfernen»; tick + «Speichern» removes it |
| Never locked | a contact with invoices | the switch moves; off + «Speichern» → the refusal on the role line (until K6) |
| Newsletter switch | «Einwilligung» on / off | «woher» / «am» appear / disappear; off + «Speichern» clears both |
| Beside the help | «?» in the dialog, 1440 px | the dialog narrows beside the help, × reachable |
| Phone | 390 px | one column |

### K3 — addresses as cards, the address window in three groups, the «Aktionen» dialog goes (View 5; P5)

- **Files:** module-contact `ContactController/{edit,editAddress,confirmRemoveAddress,_addressFields,_addressFieldsHelp,_row,list.help}`,
  new `_addressCards.tpl.php`, `actions.tpl.php` deleted; `Ui/ContactControllerTrait.php`
  (`actionsAction()` gone; the address actions answer `close-window` + `refresh-region` of the
  cards); `tests/module-contact.php`; core.js only if the check below needs it.
- **Cards** (exception to the table rule — rule (b) below; model: the order window's
  `.be-form__card`): in the dialog's left column under the contact data, one card per address —
  type (and «Bezeichnung») as the card head, the address as letter lines, «Bearbeiten» on the card;
  «+ Adresse» in the block's head. The block is a fetch region inside the dialog.
- **The address editor is a WINDOW above the dialog** (WIN-002 — the shared popup holds the
  contact; another `data-fetch-get` would replace it and lose typed fields): `editAddress` gets the
  window attributes; «Speichern» → `close-window` + the cards refreshed, the contact's typed fields
  kept. «Entfernen …» in the window's action row → the question in the same window (its warning
  stays — D7 (3)); confirmed → `close-window` + refresh.
- **Three groups** (View 5) — an opt-in variable of `_addressFields` (`grouped: true`, only the
  address window; debtor's «+ Kontakt», the order's «anpassen» cards and creditor's adoption stay
  as after U4 — Rule 9): «Empfänger» (Anrede, Titel, Firma, Vorname, Name, Adresszusatz,
  Briefanrede) · «Anschrift» (the U4 rows) · «Erreichbar unter» (E-Mail, Telefon); type and
  «Bezeichnung» on top.
- **Row:** the ⋮ becomes the pencil (one action — it opens the contact dialog; rule (c) below).
  Route and action `actions` gone.
- **Check at build:** a `refresh-region` sent from a window that refreshes a region INSIDE the
  modal dialog (no screen does it yet), and `close-window` leaving the dialog open. If core.js must
  change → `js` (30 s), never `--changed`.
- **Tests:** `module-contact` (2 min): the address actions' answers, `actions` gone, `_addressFields`
  with and without `grouped`, D27e still green.
- **Docs:** contact.md (the cards, the window, the hub and URL `actions` removed, the exception and
  its reason), css-backend.md (LIST-ACTIONS-HUB-001: contact resolved), backend-screen.md §4 (rules
  (b), (c)). `list.help`: «⋮ öffnet die Aktionen …» → pencil and cards.

| What | Where | Expect |
|---|---|---|
| Pencil | a list row | a pencil instead of ⋮; it opens the contact dialog |
| Address cards | the dialog, left | one card per address, written like a letter address; «Bearbeiten» on each, «+ Adresse» above |
| Window above | type into «Telefon» of the contact, then «Bearbeiten» on a card | a window above the dialog in three groups; after «Speichern» the card shows the change, the typed phone is still there |
| Remove asks | address window › «Entfernen …» | the question with the warning; confirmed → the card is gone |
| No «Aktionen» | anywhere | the «Aktionen» dialog no longer exists |
| Others unchanged | invoice «+ Kontakt», order «anpassen» | the address block as after U4, no group headings |

### K4 — Kontaktgruppen: the tree screen, «Gruppen» in the dialog, the group filter (contact-groups stage 1 screens + stage 3)

- **Files and behaviour:** [`contact-groups-bauplan.md`](contact-groups-bauplan.md) §6.2 (the tree
  screen — trait, layout, templates, host, config, action cell, navigation seed) and §6.3 (the
  collapsed «Gruppen» section — `_groupFields`, `chosenGroups()`, one render line in `edit` — now
  in the dialog's RIGHT column under «Rollen»; the checkbox indent in `_forms.scss`), and its stage
  3 on the K1 list: a `groupIds` field of `ContactSearch` over the subtree, the tree picker
  `partials/treePicker` in `list.hc2` as the third filter «Gruppe ▾» (table rule 6), the count on a
  group row a link to the filtered list. Stage 3's fallback (extend `search()` /
  `countMatching()`) is NOT built.
- **Collapsed** (owner 2026-12-08): closed on «add» and «edit», head line «Gruppen: keine» / the
  paths; the mechanism from css-backend.md's checkbox disclosures, never `<details>` (check at
  build); an empty tree → no section and no filter. Ticks are saved with «Speichern» (the K2 save
  rule).
- **Known limit:** unticking the filtered group in a dialog leaves the row until the next load.
- **Tests:** `module-contact` (2 min): `chosenGroups()`, the group filter (subtree, with the active
  filter and a column search), the count link; `navigation-seeds` (seconds — the seed changed).
- **Docs:** as contact-groups stage 1 «Docs» and stage 3; contact-groups-bauplan status → built.

| What | Where | Expect |
|---|---|---|
| Tree screen | Stammdaten › Kontakte › Kontaktgruppen | «+ Kontaktgruppe», the tree; ⋮ «Bearbeiten» · «Untergruppe anlegen» · «Löschen …» |
| Delete rules | a group with sub-groups / with members | refused / the question naming the number |
| Groups in the dialog | a contact, right column | «Gruppen: keine», closed; open, tick two, «Speichern» → the head line shows both paths |
| Discard | tick, «Schliessen» | nothing saved |
| Group filter | Kontakte › «Gruppe ▾» «Kunden › Schweiz» | its contacts incl. sub-groups; together with «Aktive» and an «Ort» search |
| Count link | Kontaktgruppen › «12 Kontakte» | the contact list filtered by that group |
| Fresh deploy | after `composer install` | the entry «Kontaktgruppen» under Stammdaten › Kontakte |

### K5 — «+ Kontakt»: Person / Organisation, one first address with the contact's name (View 3, Q6)

- **Files:** module-contact `ContactController/{edit,_contactFields,_addressFields,list.help}`,
  `Ui/ContactForm.php`, the trait's `addAction()`; `tests/module-contact.php`.
- **Change:** the K2 dialog, empty. «Person» / «Organisation» as two radio buttons on top (`kind`),
  they order the form (Organisation: Firma, then the contact person; Person: Vorname, Name) —
  check at build that CSS (`:has(:checked)`) is enough; no new JS. ONE first address below:
  `_addressFields` with the opt-in `withName: false` (Strasse / Nr., PLZ / Ort / Land, an optional
  Adresszusatz). `ContactForm` gets an opt-in `addressNameFromContact`: on save the address takes
  Firma / Vorname / Name from the contact. Only the contact dialog sets it — debtor's «+ Kontakt»
  keeps its own name fields (open point 5). The address stays optional (open point 2). No scroll at
  1440 × 900.
- **Tests:** `module-contact` (2 min): the copied name (person, organisation), an empty address =
  none, a refusal re-renders both parts. `module-debtor` is not owed (`ContactForm`'s defaults
  unchanged — the owner decides).
- **Docs:** contact.md (the new-contact form, the two opt-ins), `list.help` «Erste Adresse».

| What | Where | Expect |
|---|---|---|
| Radios | «+ Kontakt» | «Person» / «Organisation» on top; the fields follow the choice |
| Short first address | same | only Strasse / Nr., PLZ / Ort / Land, Adresszusatz; no scrollbar at 1440 × 900 |
| Name taken over | save «Muster AG», Zürich | the address card of the new contact reads «Muster AG» and the address |
| Without address | leave the address empty | the contact is saved without an address |
| Invoice unchanged | Rechnung › «+ Kontakt» | its name fields as before |

### K6 — debtor / creditor: off = inactive or removed, a fact line, the editors as windows (View 2, View 4; old U5)

The ONE stage with PHP in module-debtor and module-creditor — their long harnesses are owed once,
here.

- **Files:** module-contact `Roles/ContactRoleState.php` (contract), `ContactController/_roles`,
  `list.help`, new `ContactController/_contactFieldsHelp.tpl.php` (the contact field sections out
  of `list.help`, contact.md pending); module-debtor `Roles/DebtorContactRole.php`,
  `DebtorProfileController/{edit,_row}`, `Ui/DebtorProfileControllerTrait.php`, a help for
  `InvoiceController/newContact`; module-creditor `Roles/CreditorContactRole.php`, a help for
  `CreditorJournalController/adopt`; `tests/module-debtor.php`, `tests/module-creditor.php`,
  `tests/module-contact.php`.
- **The role contract** (both roles):
  - `on` = a profile exists AND is active. ON with an INACTIVE profile reactivates it
    (`setActive(true)`, the customer number kept — open point 3); without a profile it opens one as
    today. ON refusals (an inactive contact, no «Standard» terms) stay a
    `ContactRoleRefusedException`, shown at the save (K2).
  - OFF without documents → removed (`delete()`, as today); OFF WITH documents → deactivated
    (`setActive(false)`). `offConfirm` names which («Debitor deaktivieren? … hat 3 Belege …» /
    «Debitor entfernen? …») — the role decides, the dialog only asks.
  - `switchable` / `reason` removed from `ContactRoleState`.
  - `summary` = facts only: «Kundennr. 162 · 20 Tage netto» (« · inaktiv» with an inactive
    profile), `''` without a profile; no everyday word (Q4 / R3 rejected). The exceptions' messages
    elsewhere are not changed.
- **Editors as windows (D5):** `_roles` renders `data-window-open` for a `linkUrl`; the debtor
  profile editor becomes a window everywhere (the creditor editor's shape: `data-window`,
  `data-window-entity="debtorProfile:<id>"`, save → row + `close-window` — never `close-modal`, it
  would close the contact dialog; its own list opens it with `data-window-open`). Known limit: the
  fact line in the open dialog shows a change made in the window only after reopening.
- **The two windows without help** (contact.md pending): debtor's «+ Kontakt» and creditor's
  «Kreditor übernehmen …» attach a help that renders `_contactFieldsHelp` and `_addressFieldsHelp`.
- **Tests — the owner decides:** `module-debtor` **41–49 min**: W2, W7, W9, W11, W12 assert
  `switchable`, «nur deaktiviert» and `toggle-role` — rewritten; they lie BEFORE the first
  checkpoint (BM), so `--from` does not help: a full run. `module-creditor` **24–27 min**, no
  checkpoints: M4, M34 assert `switchable`, «nur deaktiviert», «IBAN» in a new creditor's summary.
  `module-contact` 2 min. Side by side ≈ 50 min wall. «kein Test» → recorded as owed in debtor.md /
  creditor.md `## pending`.
- **Check at build:** the debtor editor's row answer when opened from the contact dialog (no row on
  that page — a no-op); a debtor check of the profile dialog's `close-modal`.
- **Docs:** contact.md (the role contract), debtor.md (DEBTOR-ROLE-001 built; off = inactive with
  documents; the editor a window; the rules on the role), creditor.md (the role;
  CREDITOR-ROLE-LINK-001 resolved). newsletter.md unchanged (`contactIds()` = active profiles).

| What | Where | Expect |
|---|---|---|
| Off with documents | a contact with invoices: «Debitor» off, «Speichern» | «Debitor deaktivieren? …»; tick → off; Stammdaten › Debitoren shows him inactive |
| On again | the same contact: on, «Speichern» | active again, the SAME customer number |
| Off without documents | a debtor without documents: off | «Debitor entfernen? …» → removed |
| Fact line | a debtor, a creditor | «Kundennr. 162 · 20 Tage netto» — no sentence, no menu path |
| Editor above | «Debitor bearbeiten …» / «Kreditor bearbeiten …» | a window ABOVE the dialog; closing returns to it, typed fields kept |
| Debitoren list | Stammdaten › Auftragswesen › Debitoren › a row | the debtor opens as a window; «Speichern» closes it, the row updates |
| Help in two windows | Rechnung › «+ Kontakt»; Kreditorenjournal › «Kreditor übernehmen …» | F1 in «Firma» shows its section |

### K7 — Adresstypen as a standard list, the code from the name (View 6, Q5)

- **Files:** module-contact new `Ui/AddressTypeListing.php`, `Ui/AddressTypeControllerTrait.php`,
  `Services/AddressTypeMasterData.php` (the code is made where the type is created — server side),
  `AddressTypeController/{listAction,_row,edit,list.help}`; `tests/module-contact.php`.
- **List** (table rule): switch · pencil · Bezeichnung (search, sort) · Adressen (the count,
  `countByTypeCode()`); no code column.
- **Code:** made on CREATE from the label by `Naming::toSlug()` («Lager Ost» → `lager-ost`), cut to
  16, a leading non-letter prefixed (`typ-`), a taken code gets `-2`, `-3` …; the code field leaves
  the dialog. Existing codes never change (the validator's rule stays — programs use them).
- **Tests:** `module-contact` (2 min): «Büro» → `buero`, the length, a collision, a leading digit,
  the code unchanged by a rename.
- **Docs:** contact.md (address types), css-backend.md (v1 list count −1), `list.help` (the «Code»
  section says what the code is, no input rules).

| What | Where | Expect |
|---|---|---|
| Standard list | Stammdaten › Kontakte › Adresstypen | switch · pencil · Bezeichnung · Adressen, no code |
| Code made | «+ Adresstyp» «Lager Ost» | saved without asking for a code; usable on an address |
| Rename | «Lager Ost» → «Lager Bern» | addresses of that type keep it |

### K8 — the newsletter parameter «Gruppe» (contact-groups stage 2)

- As [`contact-groups-bauplan.md`](contact-groups-bauplan.md) §7 / stage 2, unchanged; after K4.
- **Tests:** `module-contact` (2 min, `contactIdsIn()`), `module-newsletter` (1½ min, section O).

| What | Where | Expect |
|---|---|---|
| Parameter | Newsletter › a draft › source «Kontakte» | «Gruppe» after «Rolle», «Alle Gruppen» preselected |
| AND | «Rolle: Debitor» + a group | only the debtors of that group |
| Deleted group | delete the chosen group, open the send | «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.» |

### Rules not yet in backend-screen.md — proposed wording (written by the stage named)

- **(a) Dialog size and one scroll area** — backend-screen.md §4, after the bullet «A dialog or
  window shows its actions …» (K2):
  > - **A dialog is as large as its content needs** (owner 2026-12-08): a one-column dialog keeps
  >   the standard width; a dialog whose form is laid out in two columns (the contact) grows to the
  >   width its columns need, at most the browser width (95vw) — no fixed cap below that. It has
  >   ONE scroll area: the title and the action row stay, everything else scrolls together; no
  >   second `.be-modal__body` with controls (ui-patterns D1). Below 900px the columns stack.
- **(b) The address cards as an exception** — the table rule's first line names it (K3):
  > … an area that departs from it, e.g. the Drive **or the contact's addresses (cards in the
  > contact dialog — one to three entries read as a letter address, contact.md)**, names the
  > exception and its reason in its topic doc …

  and contact.md (`## rules`): «When the contact dialog shows the contact's addresses → MUST show
  them as cards (owner 2026-12-08, an exception to the table rule: one to three addresses, read as
  a letter address; model the order window's cards); MUST NOT turn them into a list».
- **(c) The pencil may open a dialog** — table rule 5c (K3):
  > … (the state icon: pencil = open / edit, lock = read-only — opens the row as a window, **or
  > as its dialog where the area's topic doc says so — the contact, owner 2026-12-08: closing
  > returns to the exact place, a save refills only the row**); …

  ADR-047's addendum 2026-10-10 already allows «a window or a modal» — no ADR change.

### Open points for the owner (small — each has a recommendation)

1. **«Rolle ▾» options** read the role's label in the singular («Debitor», «Kreditor»); the board
   draws «Debitoren». The plural needs one more method on the role (module-debtor / creditor — K6
   at the earliest). Recommended: singular. **DECIDED 2026-12-08 (owner): singular.**
2. **«+ Kontakt»:** the first address stays OPTIONAL (empty = a contact without address), as today.
   Recommended: yes. **DECIDED 2026-12-08 (owner): optional.**
3. **A deactivated role switched on again** reactivates the old profile with its customer number
   (no new number). Recommended: yes. **DECIDED 2026-12-08 (owner): the old profile, same number.**
4. **Newsletter switch on with an empty «woher»:** refused with a field error (consent is «given»
   when the source is not empty). Recommended: yes. **DECIDED 2026-12-08 (owner): refuse the save
   with the field error.**
5. **Debtor's «+ Kontakt»** in the invoice editor: also take the name from the contact (Q6)?
   Recommended: not now (its own window and harness). **DECIDED 2026-12-08 (owner): yes, WITH K5**
   — K5 then also owes `module-debtor` (≈ 41–49 min).

## Review 2026-12-07 (Fable)

Checked against the code and docs the plan cites. The source claims of P1, P3, P6, P7, P12, P13,
P14 hold (read in `_switch.scss`, `_forms.scss`, `_modal.scss`, `_help-host.scss`, core.js, the
skeleton, `_roles`, `edit.tpl.php`, `_addressFields`). Changed:

- **Error — the plan broke its own coordination rule.** U2 listed `contact.md` as a doc to edit
  and U4 changes `tests/module-contact.php` (check D27e asserts «Guten Tag Herr Meier» in
  `_addressFields`, which U4 removes) — both files are uncommitted work of the contact-groups data
  side. Now: U1–U3 touch none of them (the `contact.md` sentence moved to U4); U4 and later start
  after that commit.
- **Error — the «module-contact ceiling 1» of the hint guard was wrong** (after U4 the package
  still holds the roles' heading note, the role reason, the role summary and «n von m angezeigt»).
  **The guard `tests/ui-hint-guard.php` is cut**: a table of per-package ceilings is one more thing
  to maintain and its regex is fragile. Recorded instead: when a package's count is 0 after its
  sweep, a zero check without a table is one line — decide then.
- **Error — U2 as written would have covered the dialog's own ×.** The docked help is 26rem wide
  and the dialog is centred: below about 1600 px the help lies over the dialog's right edge (at
  1440 px over ×, ⤢ and the new «?»). U2 now carries ONE rule that moves the dialog beside the
  docked help.
- **Error — `--changed` must not be used for U2**: core.js lies under `packages/kernel/*`, so
  `--changed` picks the long finance harnesses (TEST-RUN-001). The harnesses are named.
- **Missing in U1:** where a switch stands in a two-column grid beside a labelled input (Mandant,
  account, article …) its line must sit on the INPUT line, not on the caption line — one rule
  added. The muted caption look of the label is dropped outside a form row (beside its switch the
  label is normal text).
- **Stages re-cut by what they cost to test.** The role TEXTS and the role editors as WINDOWS (both
  PHP in module-debtor / module-creditor, the two long harnesses) left U4 and the old U6a and form
  one stage U5 — so U4 is templates and help only, and the long harnesses are owed once. The owner
  already said «yes» to the window (review M4, debtor.md DEBTOR-ROLE-001); only the technical
  blocker named there is gone since WIN-002.
- **Simpler:** the debtor editor gets NO second «window mode» — it becomes a window everywhere
  (its own list too; the creditor editor's shape, backend-screen.md §4). U3 without the hairline
  above each field section (382 sections — spacing does the job). No new browser section for U1.
  The old U8 (Adresstypen as a standard list) is out — it stays with LIST-V2-001; only its dialog
  title rides in U4. The contact as a window with tabs (old U6b) is now the LAST stage and
  optional; the list rebuild (U7) no longer depends on it.
- **Open questions: two, both shown on the one board.** Nothing else blocks.

## 0. Target (owner 2026-12-07 — fixed, not reopened here)

1. **Fix at the SOURCE** — the shared SCSS rule, partial or component — so every module benefits; never
   screen by screen.
2. **Order:** first the shared causes with big reach and a small change — P1 (switch beside its
   label), P3 (help behind the modal / dialogs without help), P14 (help text wall). Then the
   on-screen explanations into the help (P2 / P8): module-contact and the shared `_addressFields`
   first, the other packages later. Then the contact dialog (P6, P7, P12, P13) and the contact list
   as a standard list (P4) — the list TOGETHER with stage 3 of
   [`contact-groups-bauplan.md`](contact-groups-bauplan.md) (group filter).
3. **It must not get too complicated — a human must still be able to handle it.** Small stages,
   each shippable on its own, each with a manual check list.

## 1. The audit against the code (checked 2026-12-07)

Read in the code: every pattern's SOURCE claim. Not re-run: the browser measurements and screenshots.

| # | Claim | Result |
|---|---|---|
| P1 | `.be-form__field > .be-switch { flex-direction: column }` puts the track above the label, because templates write the track first | **verified** (`_switch.scss`, last block). Reach: 19 switch fields in 14 templates — contact roles, creditor IBAN «Aktiv», article, navigation alias (2), creditor journal adopt + edit, DMS upload, account (2), bank account (2), order status (3), Mandant «Mehrwertsteuerpflichtig», logo «Ein Logo für alle» (label first), API app users, and the journal's «MwSt» (`oneLine`, the ONLY one inside a `.be-form__row`, label first — the case the column look was made for) |
| P2 | hints as `<small>(…)` in labels / section titles, `be-form__hint`, role sentences as data | **verified** for module-contact (15 places, listed in U4 / U5); the per-package counts of the audit were not re-counted |
| P3 | the help (`<aside>` in `<body>`, z-index 260) lies under the modal `<dialog>` (top layer); dialogs have no help trigger | **verified** (core.js `help._build()` appends to `document.body`; the popup's corner has only ⤢ and ×). A dialog that attaches its OWN help (the backend user's 2FA dialog, `twoFactor.help`) still gets the PAGE's help on F1: `_templateIn(null)` returns the first template outside a window, and the page's stands before the popup in the document |
| P4 | contact list is a v1 hub tree; search without address | verified (`_row.tpl.php`); `ContactRepository::search()` / `countMatching()` and `contactListLimit` are also used by the debtor profile list — they stay |
| P5 | ⋮ has three meanings | verified for contact (hub dialog) and address types (direct edit) |
| P6 | two `.be-modal__body` each with `overflow-y: auto` | **verified** (`edit.tpl.php`, `_modal.scss`). The audit's fix (scroll on `.z77-popup__body`) is rejected: it would scroll the title and the action row away (ADR-049). Cure: ONE body per dialog (U6) |
| P7 | mixed save semantics | verified (`_roles.tpl.php`: «edit» `data-fetch-toggle`, «add» form field) |
| P8 | a hint in a label pushes the input down | verified. The audit's fix (`align-items: end`) is rejected: it misaligns as soon as one field shows an error under its input. Cure: labels without hints (U4) |
| P9 | the form grid is two columns on a phone | verified (`_forms.scss`, no phone rule) |
| P12 | a button in a `.be-form__field` stretches | verified. Reach: 5 places — contact role links, the report filter «Anzeigen» (`partials/postConfirm`), API app user «Wählen», creditor adopt «Suchen», dunning «Liste aktualisieren» |
| P13 | «a window cannot open above the modal `<dialog>`» (contact.md, debtor.md, creditor.md) | **outdated since WIN-002 (2026-11-11):** core.js opens a window INSIDE the open modal dialog (`windows._topHost()`, harness `core-js-windows-browser.mjs` section 1). The creditor editor is a window template and can open above the contact dialog today; the debtor editor is a modal template |
| P14 | help: `p` / `ul` / `h4` without margin | verified (`_help-host.scss`). A larger `h4` is not possible — every `--font-size-*` is 1rem (FONT-FLAT-001). Spacing only |
| P10, P11, P15, P16 | read-only look, checkbox on/off, aria-labels, uppercase query, doc drift «Hilfe» | not re-checked one by one; doc drift verified (backend-screen.md §3 vs `_help-host.scss` «icon alone», owner 2026-11-27) |

## 2. Decisions of this plan (with the reason — the owner may overrule)

- **D1 — a dialog has ONE scroll body** (P6). Content that is no field of the form does not get a
  second `.be-modal__body` with controls. New line in backend-screen.md §4 (with U6). The other
  two-body templates are short confirms without controls — left as they are.
- **D2 — the phone grid is a media query, not a container query** (P9): `@media (max-width: 767px)`,
  the shell's phone line. A container query would need a `container-type` on every dialog and
  window body.
- **D3 — the help follows the top layer** (P3): it is placed where `windows` already places its
  windows (WIN-002 — the open modal `<dialog>`, else `<body>`). The same function, no second
  mechanism. The dialog's «?» always opens the CLASSIC help (as F1 does), also with the
  KI-Assistent configured — the assistant's panel above a modal is not checked and not built.
- **D4 — no hint guard now** (review above). The rule stands in backend-screen.md §5; each
  package's sweep records its count in css-backend.md `## pending`.
- **D5 — role editors open as WINDOWS** (P13; owner «yes», review M4): `_roles` renders
  `data-window-open`; the debtor profile editor becomes a window everywhere — ONE mode, the
  creditor editor's shape — also from its own list.
- **D6 — the «Gruppen» section stays with contact-groups stage 1** (§6.3 there: the partial
  `_groupFields` inside the one form body, saved with «Speichern», `.be-choice`, no hint text — it
  already follows every rule of this plan). This plan never changes that partial; U8 only moves it
  into its tab.
- **D7 — what may stand on a screen** (the sharper wording U4 writes into backend-screen.md §5 —
  the owner's rule of 2026-11-17, spelled out): (1) the label — a noun, no parenthesis; (2) a field
  error or a refusal where it happens; (3) a warning when an action is irreversible or costs money;
  (4) a state line in place of a control (`.be-modal__alert--info`, existing css-backend.md rule);
  (5) a placeholder with an EXAMPLE value («CH», «Lager Ost») — never a sentence. Everything else
  goes into the field's help section.
- **D8 — no design-lab handoff.** Nothing here comes from the designer; every rule is the owner's
  critique of 2026-12-07 or waits for his answer. After U1–U3 the lab's next export shows them (one
  line in css-backend.md's pending «Feedback to the design lab»).
- **D9 — board.** U1–U5 change the look or the text of EXISTING controls and build no new screen:
  no board. Flagged honestly: U2 adds one new control (the «?» in the dialog corner — the shell
  trigger's look, the place beside ⤢) and U5 turns the debtor editor from a dialog into a window
  (the creditor editor's shape); the owner sees both in the manual check. U6, U7, U8 change what a
  screen IS — they wait for the board «Kontakte» (§4).

## 3. Open questions (owner) — both are answered at the board «Kontakte»

**Answered 2026-12-08** (walkthrough above): Q1 = yes (roles saved with «Speichern»); Q2 = no —
the contact stays a modal DIALOG, large, with its addresses as cards (View 2, View 5).

- **Q1 — Should «Debitor» / «Kreditor» in the contact only take effect when you click «Speichern»?**
  Today in «Bearbeiten» the switch acts the moment you click it, while the name and the other
  fields wait for «Speichern» — that is why the dialog needs the note «wirken sofort …». In
  «Kontakt anlegen» the same switch already waits for «Speichern».
  **Recommended: yes.**
  - Yes → one rule for the whole dialog: nothing happens before «Speichern», «Schliessen» discards
    everything. The note disappears, the second scroll area disappears, and it is the rule the new
    «Gruppen» section follows too. Switching off a role that deletes something («Debitor» deletes
    the debtor profile) asks at the save, with a box «Ja, Debitor entfernen» to tick. Cost: about
    one day (U6).
  - No → the switches keep acting at once. They then get their own tab «Rollen» without
    «Speichern»; the dialog keeps two save rules and more to explain. About the same cost; U6 is
    re-planned.
- **Q2 — Should the contact open as a WINDOW with tabs «Kontakt · Adressen · Rollen» (like
  Kreditor, Artikel, Auftrag), with its addresses managed inside it?**
  **Recommended: yes — as the last stage (U8), after you have seen U1–U7.**
  - Yes → the contact works like every other record: «Hilfe» in its title bar, three tabs instead
    of one long form, the addresses inside the contact, so the separate «Aktionen» dialog behind ⋮
    disappears. Cost: 1–1½ days.
  - No → the plan ends after U7. The dialog stays (it has help since U2, one scroll area since U6);
    the addresses stay behind ⋮. A recorded deviation from backend-screen.md §4 in contact.md.

## 4. Coordination with contact-groups (its data side is built, NOT committed)

**Superseded 2026-12-08:** the data side is committed (`5695be8e`); the order and the file
sequence are now those of «Stages after the walkthrough» (its table «Order and file sequence»).

| Files | Owner of the change | When |
|---|---|---|
| `module-contact/src/{Entities,Repositories,Services,Validators}/ContactGroup*`, migration `Version20261207150000`, `contactConfig.inc.php`, `tests/module-contact.php`, `docs/topics/contact.md`, `tree.md`, module README | contact-groups stage 1, data side | uncommitted now — **U1–U3 touch none of them; U4 and later start only after that commit** (U4 edits `tests/module-contact.php` and `contact.md`) |
| `_switch.scss`, `_forms.scss`, `_help-host.scss`, `_modal.scss`, core.js (+ `.min.js`), `html-shell-skeleton.tpl.php`, `tests/js-min-markers.php`, `tests/core-js-windows-browser.mjs` | U1–U3 | now — parallel-safe with the data side |
| `_forms.scss` again | U4 (two grid modifiers) and contact-groups stage-1 screens (the checkbox indent) | one after the other |
| `ContactController/{edit,_contactFields,_addressFields,_roles,list.help,…}`, `ContactControllerTrait` | U4, U5, U6, U8 — and contact-groups stage-1 SCREENS (`_groupFields`, `chosenGroups()`, one render line in `edit.tpl.php`) | **never in parallel.** Recommended: U4 → U5 → U6 → contact-groups stage-1 screens → U7 → U8. If Q1 is still open, the group screens go before U6 — they do not depend on it |
| `ContactRepository` (new list query), `listAction`, `_row`, hc2 | U7 = contact-groups stage 3 | after the group screens |

- **ONE board «Kontakte»** on the developer canvas, before U6 and the contact-groups stage-1
  screens: the contact dialog for «add» and «edit» with roles per Q1 and «Gruppen» (a long group
  tree), the Kontaktgruppen screen (contact-groups §6.1), the contact list as a standard list with
  the group picker, and — for Q2 — the contact as a window with tabs. The owner looks once.
- **contact-groups stage 3 is built as U7.** Its fallback detail («extend `search()` /
  `countMatching()`») is replaced by a field of the new list query; the old two methods stay for
  the debtor profile list. When U7 is approved, the pointer in contact-groups-bauplan.md stage 3
  is updated to this plan.

## 5. Stages

Every stage: the builder asks before each test run (CLAUDE.md — the owner decides what is tested),
runs `npm run build:backend` after an SCSS change, `npm run build:js -- <file>` +
`php tests/js-min-markers.php` after a JS change (JS-BUILD-003), `npm run docs:check` after a doc
change, and reports the manual check list. A deploy needs `composer install` in the project for a
new `base.css` / `.min.js` (INST-ASSET-DIFF-001). Every stage is a release point of its own.

### U1 — Form controls: the switch beside its label, buttons not stretched, one column on a phone (P1, P12, P9) — BUILDABLE NOW

**Status: built 2026-12-07** — with ONE deviation by the plan's own check: the grid rule
(`margin-top: calc(1lh + .3rem)`) was dropped. Rendered with the built `base.css` in a static
mock, it left an empty caption line above every grid row of switches only (order status, account);
so beside a labelled input (Mandant «UID», Bankkonto «Währung») the switch stands on the caption
line — recorded in css-backend.md SWITCH-FIELD-001, owner to decide. Added: the label beside its
switch is normal weight (it inherited the field label's 500).

- **Files:** `packages/module-backend/res/scss/components/_switch.scss`, `_forms.scss` (+ the built
  `base.css`). No template, no PHP, no JS.
- **Change `_switch.scss`** — the last block («A switch as a field of a form row») is replaced by:
  - Everywhere in a form field — ONE line, track left, label right, whatever order the template wrote:
    `.be-form__field > .be-switch { align-self: flex-start; }` (the click target is the line, not the
    whole field width) and `.be-form__field > .be-switch .be-switch__track { order: -1; margin-block: .42rem; }`
    (the line is as high as an input). The label keeps the normal `.be-switch__label` look — the
    muted caption look is removed here.
  - In a two-column grid the line stands on the INPUT line of the neighbour field:
    `.be-form__grid > .be-form__field > .be-switch { margin-top: calc(1lh + .3rem); }` (one caption
    line + the field gap; label and caption share the flat font size, FONT-FLAT-001).
  - Only in a one-line form row — today's look, unchanged, with the label forced first:
    `.be-form__row > .be-form__field > .be-switch { flex-direction: column; align-items: flex-start; gap: .3rem; }`,
    `… .be-switch__label { order: -1; font-weight: 500; color: var(--be-muted); }`,
    `… .be-switch__track { order: 0; margin-block: .42rem; }` — the journal's «MwSt».
- **Change `_forms.scss`:** `.be-form__field > .be-btn { align-self: flex-start; }` (P12);
  `@media (max-width: 767px) { .be-form__grid:not(.be-form__grid--fill) { grid-template-columns: minmax(0, 1fr); } }` (P9).
- **Reach:** the 19 switch fields of §1 P1; the 5 buttons of §1 P12; every `.be-form__grid` on a phone.
- **Board:** no (D9). **Tests:** none automated — `npm run build:backend` must compile; the look is
  checked by hand. (`backend-shell-browser` is NOT extended: its section D is owed an update to
  RAIL-ALIGN-001 and is red until then, css-backend.md pending.)
- **Check at build (browser):** a grid that holds ONLY switches (order status: three) — if the
  caption-line offset looks loose there, drop the grid rule and report it; do not invent a variant.
- **Docs:** backend-screen.md §3 row On/off («track and label on ONE line, also in a form; only in a
  one-line form row the label is the caption above»); css-backend.md (what-goes-where line of
  `_switch.scss`; `## rules`: the phone grid; `## known issues` SWITCH-FIELD-001 with the cause).

| What changed | Where | Expect |
|---|---|---|
| Switch beside its label | Kontakte › «Bearbeiten» (Rollen); Stammdaten › Kreditoren › a creditor (IBAN «Aktiv»); an order status; an account; DMS upload | track left, text right on one line; a click on the text switches |
| Switch beside an input | Stammdaten › Firma › Mandant («Mehrwertsteuerpflichtig» beside «UID»); an article | the switch stands on the line of the input beside it |
| Journal unchanged | Finanzen › Journal, one-line entry «MwSt» | caption above, switch on the input line, as before |
| Buttons not stretched | contact «Bearbeiten» (role links); a report's «Anzeigen»; Kreditorenjournal «Kreditor übernehmen …» › «Suchen»; Mahnwesen «Liste aktualisieren» | a button as wide as its text, not a full-width bar |
| Phone | any dialog at 390 px («+ Kontakt») | one field per line, no cut values |

### U2 — Help in dialogs: «?» in the dialog's corner, the help opens ABOVE the dialog (P3) — BUILDABLE NOW

**Status: built 2026-12-07** as written; `core-js-windows-browser` section 10 written, not run.
Two small additions in core.js: the dialog's «?» takes the dialog's help even when a field of a
window behind it was focused last, and the last-field key counts only a field inside the open
dialog. Checked in a static mock (Edge headless, 1000 / 1280 / 1416 px): the help is not cut by the
dialog's `overflow: clip`, the dialog stands beside it, × hit, the field's section marked, the 2FA
own help wins, the help goes back to `<body>` on close. Recorded beside the plan: kibot.md pending
(the assistant's panel above a modal, D3).

- **Files:** `packages/kernel/shared/res/assets/js/core.js` (+ `core.min.js`),
  `packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php`,
  `packages/module-backend/res/scss/components/_modal.scss`, `tests/js-min-markers.php`,
  `tests/core-js-windows-browser.mjs`. The bare skeleton (the page editor's iframe page) gets no
  «?» — core.js must work without the button.
- **Change core.js** (four small edits; everything by node and attribute, nothing as HTML — Rule 7):
  1. `_Z77.core.windows` exports `topHost` (today the private `_topHost()`).
  2. `_Z77.core.help`: a private `_place()` — `host = windows.topHost()`; the help window is
     appended to `host` when it is not there; for a `<dialog>` host a `close` listener is added
     ONCE (a flag on the element, as the windows layer does) that moves the help back to `<body>`,
     still open (ADR-048: closing a form does not close the help). `_build()` no longer appends;
     `open()` calls `_place()`. The help stays live there: `windows._inert()` already skips
     `[data-z77-help]`.
  3. `help._templateIn(null)`: FIRST the templates inside `windows.topHost()` when that is a dialog
     (its own help — the 2FA dialog), then the document's as today; both skip a template inside a
     window. The stale content of a CLOSED popup is not a host and is not preferred.
  4. `help` exports `follow()` (`_place()` when the help is open) and `appliesTo(root)` (a help
     template applies AND `root` holds a field by the existing `_isField()`); `popup.show()` calls
     `follow()` after `showModal()` and sets `hidden` of `[data-popup-help]` from `appliesTo(body)`
     — a field-less confirm shows no «?» (backend.md «no help on purpose»). The button carries
     `data-help-open`: the existing click handler opens the help at the last field's section.
  The header comment of core.js gets `[data-popup-help]`.
- **Change skeleton:** a third corner button BEFORE ⤢ in `#z77-popup`:
  `<button type="button" class="be-modal__help" data-help-open data-popup-help hidden aria-label="Hilfe (F1)" title="Hilfe (F1)"><span aria-hidden="true">?</span></button>`
  (no `data-kibot-open` — D3).
- **Change `_modal.scss`:** `.be-modal__help` joins the selector lists of `.be-modal__close` /
  `.be-modal__fullscreen` (base look and hover); `.be-modal__help { right: 4.6rem; }`,
  `.be-modal__help[hidden] { display: none; }`; its `<span>` is the ringed «?» with the shell
  trigger's values (`_help-host.scss`: 1.25rem, `border: 1.5px solid currentColor`, round,
  `.8125rem`); `.be-modal__header` right padding 4.9rem → 6.9rem. And the one rule that keeps the
  dialog usable beside the DOCKED help (default width 26rem):
  `@media (min-width: 768px) { .be-modal:has(> .z77-help.is-docked:not(.is-full)) { margin-right: 27rem; max-width: min(760px, calc(100vw - 28rem)); } }`.
- **Known limits (recorded in backend.md, not built):** a help the user dragged wider than 26rem
  can still cover the dialog's edge (he moved it; drag or close it); on a phone the help is full
  screen and is closed to return to the dialog; a help already open in `<body>` when a dialog of
  the MEMBER area opens joins it only at the next F1 (only the shared popup calls `follow()`).
- **Reach:** every modal dialog with fields on a backend page with help (nearly every list, HELP-003).
- **Board:** no (D9 — the «?» is flagged for the owner's look).
- **Tests** (named — NEVER `--changed` here, core.js is under `packages/kernel/*`, TEST-RUN-001):
  `php tests/run.php js` (4 harnesses, needs Chrome / Edge; `kernel` + `js` together ran in 11 s) —
  `core-js-windows-browser` gets a new section «the help over the shared popup»: F1 in a popup
  field puts the help inside the open dialog, a hit test lands in it, the field's section is
  marked; the «?» is hidden without help and in a field-less popup; a popup with its own template
  shows that one; closing the dialog leaves the help open in `<body>`; `js-min-markers` gets the
  marker `data-popup-help`. Plus `form-actions` and `modal-page` (they read the skeleton and
  `_modal.scss`; offline, seconds — not measured).
- **Check at build (browser):** the fixed help inside the dialog (`overflow: clip`) is not cut —
  the windows layer proves the same placement, the help is not yet tested there; the 2FA dialog is
  the shared popup.
- **Docs:** backend-screen.md §5 («a dialog with fields shows «?» in its corner; the help opens
  above it»); ADR-048 addendum (one paragraph); backend.md `## help` (+ the limits); fetch.md (the
  help contract, `data-popup-help`); debtor.md (the sentence «the help window cannot be used while
  one is open»). The matching sentence in contact.md waits for U4 (§4).

| What changed | Where | Expect |
|---|---|---|
| «?» in the dialog corner | Kontakte › «Bearbeiten» | a ringed «?» left of ⤢ and × |
| Help above the dialog | same dialog: click «?», or F1 in «Einwilligung (woher)» | the help stands on the right, readable, at that field's section; the dialog moves left beside it, ×, fields and «Speichern» stay usable |
| Help stays after closing | close the dialog with the help open | the help is still there, beside the list |
| No «?» on a plain question | a delete / remove confirm | no «?» |
| Own help of a dialog | System › Benutzer › «Zwei-Faktor-Schutz» | F1 shows «Hilfe: Zwei-Faktor-Schutz», not the list's help |
| Narrow screen | the same at 1024 px | the dialog gets narrower beside the help, nothing is covered |

### U3 — The help reads in paragraphs (P14, P16 doc drift) — BUILDABLE NOW

**Status: built 2026-12-07.** The check at build found the reset takes the lists' markers too, not
only the indent: `padding-left: 1.25em` as planned plus `list-style: disc` / `decimal`. The rules
stand in `:where()` so the addition's heading (`.z77-help__addition-title`, a later class rule)
keeps its own margin.

- **Files:** `packages/module-backend/res/scss/components/_help-host.scss` (+ `base.css`).
- **Change** — inside `.be .z77-help__body`, BEFORE the existing first / last-child rules (they
  stay and win): `p, ul, ol { margin: 0 0 .6em; }`, `li + li { margin-top: .2em; }`,
  `h3 { margin: 0 0 .5em; }`, `h4 { margin: 1.2em 0 .3em; }`, `[data-help-field] { margin-top: 1em; }`.
  **No size change** (FONT-FLAT-001), no line above the sections (382 of them — if the owner wants
  one after the look, it is one more declaration).
- **Check at build:** whether the reset removed the list indent (`ul` / `ol` padding) — if the
  bullets stand on the edge, add `padding-left: 1.25em` in the same rule.
- **Reach:** every help text of every backend module (also what «Hilfetext anzeigen» of the
  KI-Assistent shows). The member area's help (`member.scss` `.me .z77-help__body`) is NOT changed —
  recorded as pending.
- **Board:** no. **Tests:** none — a look by hand.
- **Docs:** css-backend.md (help-host line; pending: member help); backend-screen.md §3 — the
  «Hilfe» paragraph corrected to «the help trigger is the icon alone» (P16 doc drift).

| What changed | Where | Expect |
|---|---|---|
| Paragraph spacing | Kontakte › «?» in the toolbar; Finanzen › Journal › «?» | space between paragraphs and list items, sub-headings and field sections set off |
| Unchanged sizes | same | text and headings as large as before |

### U4 — module-contact: explanations into the help, address rows (P2, P8, P9) — buildable without owner input, AFTER the data-side commit and after U2

**Status: built 2026-12-08**, with the deviations in «Build notes U4» below. `module-contact`
harness run once (owner pre-approved for U4). Before / after screenshots of every touched screen
(1440 × 900, 1024 × 768) were taken on the local demo; the demo's `public/assets` are stale copies
(INST-ASSET-DIFF-001), so both sets were shot with the framework's built `base.css` / `core.min.js`
served in their place — «before» = HEAD with U1–U3.

Templates and help text only — no PHP class, no other module's code.

- **Files (module-contact):** `ContactController/{_contactFields,_addressFields,edit,actions,editAddress,list.help}.tpl.php`,
  new help partial `ContactController/_addressFields.help.tpl.php`,
  `AddressTypeController/{edit,list.help}.tpl.php`; `_forms.scss` (two grid modifiers);
  `tests/module-contact.php` (check D27e).
- **Labels and hints** — each sentence becomes (or joins) a `<section data-help-field="…">`:
  - `_contactFields`: «Firma», «Name», «Sprache» without `<small>` → sections in `list.help`
    (the existing list items of «Kontakt anlegen und bearbeiten» become the sections).
  - `_addressFields`: «Bezeichnung», «Name», «Adresszusatz», «Land», «E-Mail» without `<small>`; the
    Briefanrede paragraph removed; «Land» gets the placeholder «CH», «Bezeichnung» the placeholder
    «Lager Ost». Its controls carry `data-help-key="address_<field>"` (one key whatever the prefix —
    `address_`, `bill_addr_`, `ship_addr_`). The sections live ONCE in the new partial
    `_addressFields.help`, rendered by contact's `list.help`.
  - Layout of the block: street row `.be-form__grid--street` (`minmax(0, 1fr) 5rem`), place row
    `.be-form__grid--place` (`6rem minmax(0, 1fr) 5rem`), «Adresszusatz» inside a
    `.be-form__grid--single` (gets its margin). On a phone U1's media query makes them one column.
  - `edit.tpl.php`: «Erste Adresse» without its note; «Adressen werden im ⋮-Menü der Zeile
    verwaltet.» removed. **The roles' heading note stays until U6** (the only sign that the
    switches act at once — Q1 removes the cause).
  - `actions.tpl.php` «Adressen» without its note; the `editAddress` hint removed; the copy
    sentence stays ONLY in `confirmRemoveAddress` (D7 (3)).
  - «n von m angezeigt» of the list stays until U7 (the pager replaces it).
  - Adresstyp: «Code» without its note (→ `AddressTypeController/list.help`); the dialog title
    names the label («Adresstyp «Hauptadresse» bearbeiten»), not the code.
- **Other screens that render `_addressFields`** (debtor's «+ Kontakt», creditor's «Kreditor
  übernehmen …», the order's «anpassen» cards): they lose the notes too. Where their help template
  exists, it gets the ONE line that renders `_addressFields.help` (check at build — a template
  line, no PHP); else F1 shows that help's general part, as today.
- **Reach:** the contact dialog, the address dialog, the «Aktionen» dialog, Adresstypen, and the
  three screens above.
- **Board:** no (D9 — text leaves; the address rows keep their fields and order, only the widths change).
- **Tests:** `tests/module-contact.php` (group `sales`, MariaDB; duration not measured — ask the
  owner): D27e is changed to assert the Briefanrede default in `_addressFields.help` instead of the
  field template. No other harness has PHP of its own changed. The screens have no render harness
  (contact.md pending) — by hand.
- **Docs:** backend-screen.md §5 (D7); css-backend.md (`.be-form__grid--street` / `--place`;
  `## pending`: the per-package sweep with the audit's counts, D4); contact.md (the sentence «the
  dialogs … carry no help» corrected; rule: `_addressFields` help keys and the shared help partial).

| What changed | Where | Expect |
|---|---|---|
| Labels without notes | «+ Kontakt», «Bearbeiten», «Adresse bearbeiten», Adresstyp «Bearbeiten» | short labels, the inputs of a row on one line |
| Explanations in the help | F1 in «Bezeichnung», «Briefanrede», «Land», «Sprache», «Code» | the help opens above the dialog at that field's section |
| Address rows | «Adresse bearbeiten» | Strasse wide + Nr. narrow; PLZ narrow · Ort wide · Land narrow on one line; «Adresszusatz» with space below |
| Other screens with the address block | invoice window «+ Kontakt», order «anpassen», «Kreditor übernehmen …» | the same short labels and rows |
| Adresstyp title | Adresstypen › «Bearbeiten» | «Adresstyp «Hauptadresse» bearbeiten» |

#### Build notes U4 (2026-12-08)

- **The help partial is `_addressFieldsHelp.tpl.php`, not `_addressFields.help.tpl.php`.** The
  KI-Assistent's index (`HelpKnowledge::discover()`) takes every `*.help.tpl.php` as a help topic of
  its own — the partial would have been a second, headless topic and a target of «Hilfe ergänzen».
  As a plain partial it is indexed as part of the helps that render it.
- **The link fields' keys are `address_link_type` / `address_link_title`.** «address_<field>» for the
  link's `title` would be `address_title` — already the key of the address's «Titel».
- **«Briefanrede» and «Adresszusatz» stand one per line** (`--single`): without its hint the
  Briefanrede had an empty half row; a greeting is up to 120 characters.
- **Placeholders keep «z.B.»** where the block already had it («z.B. Lager Ost», «z.B. Sehr geehrter
  Herr Meier») — a bare example in grey reads like a filled value. «Land» gets the bare «CH» (the
  field is 5rem; it is prefilled almost everywhere). D7 (5) in backend-screen.md says «example value».
- **Also trimmed** (same rule, not listed above): the empty state of the «Aktionen» dialog
  («Noch keine Adresse.» — the reason stands in `list.help`); the Adresstyp help paragraph order.
- **Two windows lost their notes without getting a help:** debtor's «+ Kontakt» (`newContact`) and
  creditor's «Kreditor übernehmen …» (`adopt`) attach no help, so F1 shows nothing there — the plan's
  «else F1 shows that help's general part» does not hold. Attaching one is PHP in module-debtor /
  module-creditor (their harnesses) — recorded in contact.md `## pending`, proposed with U5.
- **The order «anpassen» card** was checked by putting the block into the card in the browser (a
  submit was not allowed on the demo): the place row fits the card down to 1024 px (Ort ≈ 110 px).
  The creditor adopt window was not seen (no invoice without creditor in the demo).

### U5 — Roles: short texts, role editors as windows above the contact (P2 role sentences, P13) — buildable without a new owner decision (M4 «yes»), after U4

**Superseded 2026-12-08** by K6 (role contract: off = inactive or removed, facts only, editors as
windows) — kept below as history.

The one stage that changes PHP in module-debtor and module-creditor — so their long harnesses are
owed ONCE.

- **Files:** module-contact `ContactController/_roles.tpl.php`, `Roles/ContactRoleState.php`
  (docblock), `list.help`; module-debtor `Roles/DebtorContactRole.php`,
  `DebtorProfileController/{edit,_row}.tpl.php`, `Ui/DebtorProfileControllerTrait.php`;
  module-creditor `Roles/CreditorContactRole.php`; `tests/module-creditor.php`.
- **The role contract** (`ContactRoleState` docblock, both roles): `summary` = facts only, `''`
  while the role is off (`CreditorContactRole::NEW_SUMMARY` and `DebtorContactRole::newSummary()`
  → `''`); `reason` = ONE short line without the contact's name and without a menu path («Hat
  Belege — nur deaktivierbar», «Hat Rechnungen — nur deaktivierbar»), written in the role — the
  exceptions' messages are NOT changed (they are refusals elsewhere). contact's `list.help` gets
  one generic sentence (no module named, contact.md rule): a role already used in documents can
  only be deactivated in its own list.
- **Role links as windows (D5):** `_roles` renders `data-window-open` (with the `href`) for a
  `linkUrl`; `ContactRoleState::linkUrl` is documented as «answers window content». The creditor
  editor already does. The debtor profile editor becomes a window: `edit.tpl.php` gets the window
  attributes (`data-window`, `data-window-entity="debtorProfile:<id>"`, title, width — the creditor
  editor as the model), the save answers the row + `close-window` (never `close-modal` — that
  would close the contact dialog behind it), and its own list row opens it with `data-window-open`.
- **Known limit (recorded):** the role's fact line in the open contact dialog shows a change made
  in the role window only after the dialog is opened again.
- **Board:** no (D9 — flagged: the Debitoren list's editor changes from a dialog to a window).
- **Tests — the owner decides:** `tests/module-creditor.php` must be adapted (M34 asserts «nur
  deaktiviert» in `reason`; the check at line 692 asserts «IBAN» in a new creditor's `summary`) —
  24 min (1 435 s), no checkpoints. `tests/module-debtor.php` (41 min, `--from=<SECTION>`
  possible): whether it asserts the role texts or the profile dialog's `close-modal` — check at
  build. «kein Test» → both recorded as owed in debtor.md / creditor.md `## pending`.
- **Check at build:** the row answer of the debtor editor when it was opened from the contact
  dialog (no such row on that page — the replace must be a no-op).
- **Docs:** contact.md (the role contract; the M4 sentence «a window cannot open above …» removed);
  debtor.md (DEBTOR-ROLE-001: built; the editor is a window); creditor.md (CREDITOR-ROLE-LINK-001
  resolved).

| What changed | Where | Expect |
|---|---|---|
| Role short line | a contact with invoices / creditor invoices, «Bearbeiten» | one short line «Hat Belege — nur deaktivierbar», no name, no menu path |
| No explanation in the label | a contact without the creditor role | «Kreditor», nothing in brackets |
| Role editor above | «Kreditor bearbeiten …» / «Debitor bearbeiten …» | a window opens ABOVE the contact dialog with title, × and «Hilfe»; closing it returns to the contact, typed fields kept |
| Debitoren list | Stammdaten › Auftragswesen › Debitoren › ⋮ | the debtor opens as a window; «Speichern» closes it and updates the row |

### U6 — The contact dialog: roles are saved with «Speichern», one scroll body (P7, P6) — needs Q1 and the board

**Superseded 2026-12-08** by K2 (large two-column dialog, one body, roles with «Speichern», never a
locked switch — the state line for a fixed role below is dropped) — kept below as history.

Written for **Q1 = yes**; with «no» this stage is re-planned.

- **Files:** module-contact `ContactController/{edit,_roles}.tpl.php`, `Ui/ContactControllerTrait.php`,
  `list.help`; `tests/module-contact.php`.
- **Change:**
  - `_roles`: on «add» AND «edit» a form field — a hidden `roles[<key>]=0` before the checkbox
    `roles[<key>]=1` (so an «off» is posted). The section stands INSIDE the form's one
    `.be-modal__body`; the second body goes; the heading note goes.
  - A role that cannot be switched now: no disabled switch — a state line
    `.be-modal__alert--info` (the facts + the short reason) in place of the control (css-backend.md
    rule «a fixed STATE … MUST NOT disable the control»); its link button stays.
  - Trait «edit»: posted roles compared with the current state. An «off» whose state names
    `offConfirm` without the tick `roles_confirm[<key>]` → nothing is saved, the dialog comes back
    with the question and a `.be-choice` «Ja, <Rolle> entfernen»; with the tick → after
    `ContactService::update()` the roles are applied one by one, each in its own unit of work — the
    «add» path (`applyRolesToNew()` becomes the one `applyRoles()`); a refused role → the error
    flash as on «add».
  - `toggle-role`, `remove-role`, `rolesAnswer()` and the entity-token context `contactRole.<key>`
    are removed (no caller left).
- **Tests:** `tests/module-contact.php` (the posted-roles parsing, the confirm-without-tick
  refusal; E13h rewritten — it asserts `data-fetch-toggle` / `toggle-role` today).
- **Docs:** contact.md (mental model «Roles …», the removed actions, the owner decision Q1);
  backend-screen.md §4 (D1).

| What changed | Where | Expect |
|---|---|---|
| Roles wait for «Speichern» | «Bearbeiten»: switch «Kreditor» on, then «Schliessen» | nothing changed (reopen: off) |
| … and are saved with it | switch on, «Speichern» | the creditor role is on |
| Off with a question | a debtor without documents: switch off, «Speichern» | the question with «Ja, Debitor entfernen»; tick + «Speichern» removes it |
| One scroll area | a contact with both roles, window 768 px high | one scrollbar; «Kreditor» reachable |
| Fixed role | a contact with invoices | an info line with the facts and «nur deaktivierbar», no grey switch |

### U7 — The contact list as a standard list, with the group filter (P4, P15; = contact-groups stage 3) — needs the board; after the contact-groups stage-1 screens

**Superseded 2026-12-08** by K1 (list, «Aktive» / «Rolle» filters, other columns) and K4 (group
filter) — kept below as history.

- **Files:** new `module-contact/src/Ui/ContactListing.php` and `Repositories/ContactSearch.php` (the
  `CreditorListing` / `CreditorSearch` shape), `ContactRepository` (new `find(ContactSearch, offset,
  limit)` / `countFind()` — `search()` / `countMatching()` stay for the debtor profile list),
  `ContactController/{listAction,_row}`, the trait's `listAction()`, hc2.
- **Columns:** state icon (opens the contact editor AS IT IS THEN — the dialog, or the window after
  U8; one attribute) · ⋮ (the address hub as today — it goes with U8; LIST-ACTIONS-HUB-001 already
  names it) · Name (search, sort; contact person muted in the cell) · E-Mail (search, priority 2) ·
  Ort (search over the main address — «Basel» finds the four) · Adressen (numeric, priority 3) ·
  Art (priority 3) · Sprache (priority 3) · Aktiv (switch, `aria-label` «Aktiv: <Name>»). Sorted by
  name, 50 per page with the pager. The group filter: `partials/treePicker` in the toolbar, its
  value a field of `ContactSearch` (`id IN (SELECT contact_id FROM contact_group_member …)` over
  the subtree); the count on a group row in Kontaktgruppen links here.
- `contactListLimit` / `ContactService::listLimit()` stay (the debtor profile list reads them).
- **Tests:** `tests/module-contact.php` (the new query: each column search, the town over the main
  address, the group subtree combined with a name, the count); `tests/listing.php` (offline) if the
  definition is checked there.
- **Check at build:** the picker in the host's hc2 template or `addPartials(…, 'hc2')`
  (contact-groups §8); the width of the toolbar with picker.
- **Docs:** contact.md (list, the search), css-backend.md (v1 list count 21 → 20),
  contact-groups-bauplan.md stage 3 pointer, listing.md (a user).

| What changed | Where | Expect |
|---|---|---|
| Standard list | Kontakte | column heads, sort by name, magnifier per column, 50 per page |
| Search by town | magnifier «Ort», «Basel» | the contacts living in Basel |
| Group filter | toolbar picker «Kunden › Schweiz» | its contacts incl. sub-groups |
| Narrow / phone | 1024 px and 390 px | columns drop by priority, nothing runs over the edge |

### U8 — The contact as a window with tabs «Kontakt · Adressen · Rollen» (Q2 = yes; P5, P6) — optional, last, needs the board

**Superseded 2026-12-08 — not built:** Q2 = no, the contact stays a dialog; its addresses become
cards in it (K3) — kept below as history.

- **Files:** module-contact `edit.tpl.php` (window attributes, radio tabs), new `edit.help` (the
  dialog's sections move out of `list.help`), `actions.tpl.php` / the `actions` action removed, the
  address dialogs' answers, `ContactControllerTrait`, `_row` (no ⋮), `ContactDashboard` («+ Neuer
  Kontakt»); module-backend `list.act`.
- **Change:** the creditor editor's window shape. Radio tabs inside the window (RADIOTABS-002 — its
  first user, «not verified in a browser»): «Kontakt» (contact fields, Newsletter, `_groupFields`
  unchanged — D6), «Adressen» («add»: the first address; «edit»: the addresses with «+ Adresse»,
  «Bearbeiten», «Entfernen …» opening the existing address dialogs above the window; the tab a
  fetch region their answers refresh), «Rollen». The first tab with an error opens.
- **Tests:** `tests/module-contact.php` where PHP changed; by hand otherwise.
- **Check at build:** the address dialog's answer refreshing a fetch region INSIDE a window.
- **Docs:** contact.md (screens, the window, the removed hub), css-backend.md (RADIOTABS-002 has a
  user; LIST-ACTIONS-HUB-001: contact resolved).

| What changed | Where | Expect |
|---|---|---|
| Contact as a window | Kontakte: state icon / «+ Kontakt» / dashboard «+ Neuer Kontakt» | a window with title, «Hilfe», ⤢, × and three tabs |
| Addresses inside | tab «Adressen»: add, edit, remove | the address dialog opens above; after saving the tab shows the change |
| Error opens its tab | save with an empty «Firma» while on «Rollen» | the tab «Kontakt» opens with the error |
| No ⋮ | a list row | only the state icon; the «Aktionen» dialog is gone |

### Later — the per-package sweep (P2, P8, P11, P15 in the other packages)

Not a stage of this plan and not planned in detail; recorded in css-backend.md `## pending` by U4.
ONE package per step (the owner picks the order; by the audit's counts: debtor 31 · financial 23 ·
creditor 17 · backend 16 · dms 13 · newsletter 10 · mandator 8 · api 7 · receipt 7 · order 7 · the
rest together). Each step: every `<small>(` note and plain hint → the help section of its screen
(D7); on/off checkboxes → `be-switch` (P11 — the debtor's «Mahnsperre» first); `aria-label` on a v1
row's switch and ⋮ (P15); where the package renders `_addressFields`, its help renders
`_addressFields.help`. Manual check: every changed screen, F1 in each changed field. The package's
harness only if PHP changed (the owner decides).

## 6. Triage of the remaining patterns

| Pattern | Decision | Where recorded |
|---|---|---|
| P5 ⋮ meaning | contact → U8; address types, VAT tax codes hub and the «⋮ = edit» lists → with their v2 migration | css-backend.md LIST-ACTIONS-HUB-001 |
| P4 / P16 Adresstypen (v1 list, code first, count as a status sign) | with LIST-V2-001, one screen at a time — not in this plan; only the dialog title rides in U4 | css-backend.md pending (the v1 migration list) |
| P10 read-only looks editable | **owner rule first** — proposed: «a value that cannot be changed here is shown as text, not as a field», then one rule in `_input-look.scss` (32 inputs in 11 packages) | css-backend.md pending, new READONLY-LOOK-001 |
| P16 uppercase section title with the user's query | **owner rule first** — proposed: «no text-transform on data the user typed or the record holds» | css-backend.md pending |
| P14 the docked help covers the LIST's right column | **owner rule first** — a shell layout question (does the work area shrink when the help is docked?). The dialog case is solved in U2 | css-backend.md pending |
| Finding 26 «Art» steers nothing; «Vorname / Name» is the contact person for an organisation | contact-specific, with the usability review A2 | contact.md pending |
| Finding 51 removing an IBAN = empty the field | module-creditor's own change | creditor.md pending |
| KI-Assistent panel above a modal | not checked (D3) | kibot.md pending |
| Member area's help spacing | the same rules as U3, its own host | css-backend.md pending (member) |

None of these blocks a stage; the three «owner rule first» lines are asked when their turn comes.

## 7. Not in this plan

- The other v1 lists (LIST-V2-001) — one screen at a time, as today.
- A hint guard harness (D4); a small «i» next to a control (backend-screen.md §5 «possible later»).
- Size tiers for headings (FONT-FLAT-001, the owner's tier decision).
- Bulk assignment of groups, the debtor profile list as a standard list, the creditor IBAN row action.

**Estimate:** U1 2 h · U2 ½ day · U3 1 h · U4 ½–1 day · U5 ½ day (+ the harness time) · U6 1 day ·
U7 1 day (incl. the group filter) · U8 1–1½ days · the sweep ½ day per package. (U5–U8 superseded
2026-12-08 — the estimate of K1–K8 stands in «Stages after the walkthrough».)
