# UI patterns — fix the backend faults of the contact audit at their source — build plan

**Status:** `[REVIEWED]` — 2026-12-07, written from the UI audit of the same day and the owner's
decisions (§0), reviewed the same day (below). **U1, U2, U3 are buildable now** (no owner input, no
board, no file of the contact-groups data side). **U4 and U5 are buildable without a new owner
decision, but only AFTER the contact-groups data side is committed** (§4). U6–U8 wait for the
board «Kontakte» and Q1 / Q2 (§3). **U1, U2, U3 built 2026-12-07** (committed `5bd8fda7`), **U4
built 2026-12-08** (committed `960580c4`, not seen by the owner — its status line and «Build notes
U4»); U5–U8 not built. **2026-12-08: U5–U8 superseded** by «Stages after the walkthrough (2026-12-08)»
below (K1–K8, from the owner walkthrough of the board `KontakteLayout`); U4 stays as their first
stage. **K1 built 2026-12-08** (not committed, no harness run — owed runs in contact.md `## pending`;
its status line and «Build notes K1» below). **K2 built 2026-12-08** (not committed, no harness run —
owed runs in contact.md / debtor.md `## pending`; its status line and «Build notes K2» below).
**Date:** 2026-12-07
**Source:** [`../temp/ui-audit-contact-2026-12-07.md`](../temp/ui-audit-contact-2026-12-07.md) (patterns
P1–P16, 62 findings; `docs/temp/` is gitignored — what must stay is in this plan).

## Rules written 2026-12-08 (audit D1–D5)

The owner accepted an audit's recommendations the same day («D1 bis D5 ja, wie empfohlen»). Written
into the binding docs (docs only, nothing built):

| | Rule | Written where | Pending (to build) |
|---|---|---|---|
| D1 | Settled items never mixed with open ones — their own LAST tab (or left out), no mixed «Alle» | backend-screen.md §4 table rule 6 (+ checklist 5) | debtor.md: the open items «Alle» → «Bezahlt»; the dunning screen (board «Mahnungen», not decided) |
| D2 | Hierarchies stay a tree, permanently — an exception by kind | backend-screen.md §4 table rule (head) and rule 7; listing.md `## rules`; css-backend.md `## pending` (v1 migration: non-tree lists only) | — |
| D3 | «Ungespeicherte Änderungen verwerfen?» only after a real change, every window AND dialog with a save form | backend-screen.md §4; fetch.md (attribute table, `## rules`, POPUP-ESC-001 amended); ADR-047 addendum 2026-12-08 | fetch.md: the shared popup asks, the contact dialog first, then the rest by module |
| D4 | The picker rule — ONE icon «Übernehmen» + the name; action row at most «+ Neu …»; the article picker keeps its search field | backend-screen.md §4 «A picker»; debtor.md (customer picker = reference) | article.md (article picker), newsletter.md (`choose.tpl`) |
| D5 | The journal report keeps «Spalten»; a print / PDF keeps its own column set | listing.md `## rules` (the «Open (owner)» line resolved); list-columns-bauplan §9 | — |
| — | A date is a column, not a group heading | backend-screen.md §4 table rule 1; listing.md `## rules` | (debtor.md: the dunning runs) |
| — | Rule 5c: the count is per ROW (⋮ and state icon in the same leading cell) | backend-screen.md §4 table rule 5c | — |
| — | A form has no mode select | backend-screen.md §3 (ADR-061 addendum 2026-12-08) | — |
| — | The «Schliessen» criterion in one sentence | backend-screen.md §4 «The × closes»; ADR-049 addendum 2026-12-08 | — |
| — | The toolbar fragment `toolbar.tpl.php` via `addPartials('toolbar', …, 'hc2')` | backend-screen.md §0, §1 | — |
| — | Mandant: the two hints in the help, to be judged live | — | mandator.md |

**The debtor open items' action cell** (DEBTOR-OP-OVERFLOW-001: ⋮ on an open row, lock on a paid one
in the mixed «Alle»): superseded by D1 — «Alle» becomes the last tab «Bezahlt», each tab has one kind
of row, the mixed leading cell disappears (debtor.md `## pending`, to build). Rule 5c's per-row count
stays the general answer for a list whose rows differ.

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
6. The «aktiv» switch always at the left, next to the ⋮ menu. **Applied to every list
   2026-12-08** (owner: «der switch gehört links neben das bearbeiten icon»; «ja, auch Bankkonten
   nach vorne»): the v2 lists Artikel, Auftragsstatus, Kreditoren, Bankkonten, Belegvorlagen,
   Zahlungsarten moved it from the last column into the leading cell; the v1 tree lists already had
   it left of their ⋮ (no change). Runs owed in each topic's `## pending`.
7. (Contacts) the group filter as drawn — good.
8. ~~Tabs «Aktiv» / «Inaktiv» above the list.~~ Replaced the same day (owner): active state,
   group and role are FILTERS in the toolbar (≤ 3 single selects, from 4 a «Filter» panel with
   the count), the active-state filter starts on «Aktive»; view tabs only when columns or
   actions change. Contact list: no tab row; toolbar «Aktive ▾» · «Gruppe ▾» · «Rolle ▾».

View 1 (contact list): the board's open-circle «öffnen» icon at the row start is replaced by the
⋮ menu (rule 5); the «Aktiv» column moves from the end to the left next to ⋮ (rule 6); the
search field goes (rule 4); ~~tabs Aktiv / Inaktiv~~ → the filter «Aktive ▾» (rule 8 as replaced).
No «Rollen» column: a role filter «Rolle» (Alle · Debitor · Kreditor · ohne Rolle — singular, open
point 1) in the toolbar next to the group filter (owner 2026-12-08). Columns: switch · ⋮ · Name (with contact person) · Ort · E-Mail · Telefon.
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

## Review 2026-12-08 (Fable) — stages S, K1–K8

Checked against the code at `960580c4`, the walkthrough, the five decided points, backend-screen.md
§4 and `tests/`. The stages below are already corrected; this is what changed and why.

**Errors (would have broken at build or contradicted a decision)**

1. **K5 contradicted decision 5.** It said debtor's «+ Kontakt» keeps its name fields and
   `module-debtor` is not owed. Decided: it takes the name too, WITH K5. And that window is not
   only the invoice's: module-order's `OrderControllerTrait::newContactAction()` renders the same
   debtor template with its OWN `new ContactForm(…)` — a constructor flag set in two of the three
   callers would have refused every new contact from the order window («Name» missing). Now: no
   flag — `ContactForm` takes the name from the contact when the posted address block carries no
   name field; the template decides (`withName: false`). K5 owes `module-order` (20 s) too.
2. **K2 breaks `tests/module-debtor.php` W12** — a source guard on module-contact's
   `toggleRoleAction` / `removeRoleAction`, `/remove-role?id=` in `_roles` and «`_roles` after
   `</form>`». K2 removes all of it, so the long harness is touched at K2, not only at K6.
3. **K3 breaks `form-actions`**: its check «contact and VAT hubs stay dialogs» asserts
   `/actions?id=` in the contact `_row`. K3 edits that check and runs `form-actions`.
4. **K1's filter could not be «a field of the list's GET form».** `partials/listFind` already
   posts every extra as a hidden field (`ListState::hiddenState()`) — a select of the same name
   posts twice; the toolbar (hc2) stands outside the list's fetch region; and the one toolbar
   filter that exists (the article list's group picker) is LINKS built with `ListState::query()`.
   Now: links, no form field, no new core.js hook, no `<noscript>` — K1 touches no kernel JS.
   Also wrong: «Zurücksetzen back to «Aktive»» — `partials/listReset` drops search and sort, the
   extras (the filters) stay.
5. **K6 missed the third opener of the debtor editor**: «Debitor anpassen» in the head of the
   order window and the invoice editor (`CustomerPicker/_debtorEdit`, `data-fetch-get` +
   `data-popup-refresh="<prefix>-terms"`). A window template loaded into a popup posts as a page
   (CREDITOR-ROLE-LINK-001 is that fault), and core.js has no window counterpart of
   `data-popup-refresh`. K6 now names the opener and the answer; it owes `module-order` (20 s).
6. **Test cost.** `modal-page` does not read `_modal.scss` (only `form-actions` does) — dropped.
   `module-financial` O12e pins literal strings of `_switch.scss`, `_forms.scss` (`.be-reveal`)
   and `base.css`, `module-creditor` one of `_switch.scss` — stage S and K2 keep them
   (a grep, no run) or owe those harnesses. A new `Z77\Shared` partial lies under
   `packages/kernel/*` — never `--changed` then.
7. **K7's code rule was incomplete**: a code needs 2–16 characters and must not end in «-»;
   `Naming::toSlug()` splits capitals («GmbH» → `gmb-h`) — accepted, the code is out of sight.
   CONTACT-SEED-001 tells an existing installation to type the code `newsletter` — after K7 the
   instruction is «name it «Newsletter»» (the slug is the same); K7 rewrites that entry.
8. **An address has no «Firma» field** (`_addressFields`: Anrede, Titel, Vorname, Name,
   Briefanrede, Adresszusatz, …) — K3's group «Empfänger» listed one, and K5's «takes Firma /
   Vorname / Name» had no target for the company. Now: an organisation's name goes into «Name»
   (open point 9). The cards' letter lines need `Address::lines()` — the entity has only
   `oneLine()`; added to K3.

**Decisions — all reflected after the fixes.** Dialog not window (K2) · roles with «Speichern»,
never locked (K2) · no everyday word (K2 shows a summary only for a role that is ON, so the
roles' old sentences leave the screen at once; K6 makes them facts) · consent switch, refused
without source (K2) · address cards (K3) · first address takes the name, optional (K5) · the old
profile with the same number (K6) · invoice «+ Neuer Kontakt» with K5 · «Rolle ▾» singular, filters
in the toolbar, no tab row, no search field (K1) · the pencil for one action (K3, K7).

**Simplified**

- K1: the filter by links (above); «Ort» is searched, NOT sorted (a contact may hold several main
  addresses — sort by town when someone asks).
- K3: the cards are replaced in place (`replaceRow`, the way the roles section is today) — no
  fetch region inside the dialog, no new GET action.
- K5: no `addressNameFromContact` option on `ContactForm` (above); the radios are `_contactFields`'
  ONE look — every form that renders it gets them, no variant.
- **The long harnesses once.** K2 (W12 removed), K5 (debtor's template) and K6 all touch
  `module-debtor`. Proposed: K2 and K5 edit, `php -l tests/module-debtor.php`, the run recorded as
  owed in debtor.md `## pending`; ONE run of `module-debtor` + `module-creditor` + `module-order`
  after K6 (≈ 50 min wall) instead of three (≈ 2½ h). K3 / K4 between touch no debtor file. The
  owner decides (open point 6); open points 7–9 are three small ones of the same kind.
- The three rule texts (a)–(c) are decided, not build results: all written into backend-screen.md
  with K1, in one edit.
- Not merged: K4 stays one stage (screen → dialog section → filter, in that order inside), K7 and
  K8 stay small and separate. K8 is no contact screen — it is contact-groups stage 2 and only
  listed here for the order.

**Order.** Unchanged — list, dialog, addresses, groups, «+ Kontakt», roles; K5 and K6 stay
neighbours (the joint run). Strictly ONE builder after the other: every stage edits
`tests/module-contact.php`, contact.md and `ContactController/list.help` — K7 «may move forward» in
the order, never in parallel. A stage with SCSS starts after stage S is merged; `base.css` is
rebuilt from the merged SCSS, never merged by hand.

**Progress the owner can see.** New: every stage ends with before / after screenshots of ONLY its
changed screens, by stable screen key («Screenshots» below; the keys of
[`ideas/illustrated-help.md`](ideas/illustrated-help.md)).

**Check at build, not verified by running:** how wide «as wide as the columns need» comes out (rule
(a) — a fluid grid has no width of its own, the form must declare its column measures); the tree
picker with three flat options (K1); a `replaceRow` sent from a window into the dialog beneath
(K3); F1 inside the address window (K3).

## Stages after the walkthrough (2026-12-08)

Written from the walkthrough above (the binding text — the board `KontakteLayout` is the drawing)
and backend-screen.md §4 «The table rule». **Replaces U5–U8** (each marked «superseded» in §5).
Reviewed 2026-12-08 (above).

**U4 stays — it is the first stage of this sequence (committed `960580c4`).** It already does, for its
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
`packages/kernel/*`** (TEST-RUN-001; a `Z77\Shared` partial and core.js both lie there) — the
harnesses are named. Durations (the runner's `durations.json` on the maintainer's machine, last
runs): `module-contact` ≈ 2 min (110 s), `module-newsletter` ≈ 1½ min, `module-order` 20 s, the
`js` group ≈ 30 s, `form-actions` < 1 s, `listing` / `navigation-seeds` offline (seconds, not
measured); **`module-debtor` ≈ 41–49 min** (2 476 s in testing.md, 2 912 s last run; section W
lies before the first checkpoint — always a full run), **`module-creditor` ≈ 24–27 min** (no
checkpoints), `module-financial` ≈ 9 min (owed only if a pinned SCSS string changes — next
paragraph).

**SCSS strings pinned by harnesses** — keep them, or the harness is owed: `module-financial` O12e
(`.be-reveal__toggle:checked ~ .be-reveal__panel { display: block; }` in `_forms.scss`; the two
`.be-reveal__toggle:… ~ * .be-switch--for .be-switch__track` selectors in `_switch.scss`; in
`base.css` `.be-switch--for .be-switch__thumb{transform:translateX(1rem)}`; no `:has(.be-reveal`
anywhere) and `module-creditor` (`.be-switch__label-more { display: none; }` in `_switch.scss`).
While they stand, a grep after the build is enough — stage S and K2.

### Screenshots — what the owner sees after each stage

- Each stage ends with **before / after pictures of ONLY the screens it changed**, in its report:
  «before» = the stage's parent commit, «after» = the built stage; the same demo data, 1440 × 900
  (one more at 390 px only where the check list has a «Phone» row). A new screen has only «after».
- Made as for U4: the local demo, headless Chrome (the UI-audit script), the framework's built
  `base.css` / `core.min.js` served in place of the demo's stale copies (INST-ASSET-DIFF-001).
- Files: `docs/temp/shots/<stage>/<key>--before.png` / `--after.png` (the «/» of the key is a
  folder; `docs/temp/` is gitignored). The report shows a table key · before · after. A state the
  demo cannot reach is reported «not shot» — never faked.
- **Keys** — `<area>/<screen>[-<state>]`, lower-case kebab, the words of the menu; ONE key per
  screen and state, never renamed once used (they become the manifest of
  [`ideas/illustrated-help.md`](ideas/illustrated-help.md)):

| Key | Screen and state | Stages |
|---|---|---|
| `kontakte/liste` | Kontakte, the list at rest | S, K1, K3, K4 |
| `kontakte/liste-filter` | «Inaktive» chosen, «Rolle ▾» open | K1 |
| `kontakte/liste-suche` | the column search of «Ort» open | K1 |
| `kontakte/liste-gruppe` | filtered by a group | K4 |
| `kontakte/bearbeiten` | the contact dialog, a contact without a role | S, K2, K3, K4 |
| `kontakte/bearbeiten-debitor` | the contact dialog of a debtor | K2, K6 |
| `kontakte/bearbeiten-rolle-aus` | the question after a role «off» + «Speichern» | K2, K6 |
| `kontakte/bearbeiten-hilfe` | the dialog beside the docked help | K2 |
| `kontakte/bearbeiten-gruppen` | «Gruppen» opened | K4 |
| `kontakte/adresse` | the address editor (before: the dialog; after: the window above the contact) | K3 |
| `kontakte/adresse-entfernen` | its «Entfernen …» question | K3 |
| `kontakte/neu` | «+ Kontakt», «Person» | K5 |
| `kontakte/neu-organisation` | «+ Kontakt», «Organisation» | K5 |
| `rechnung/neuer-kontakt` | Rechnung › «Kunde wählen …» › «+ Neuer Kontakt» | K5, K6 |
| `kontakte/debitor-fenster` | «Debitor bearbeiten …» above the contact dialog | K6 |
| `kontakte/kreditor-fenster` | «Kreditor bearbeiten …» above the contact dialog | K6 |
| `debitoren/liste` · `debitoren/bearbeiten` | Stammdaten › Debitoren: the list, a row's editor | K6 |
| `kontaktgruppen/liste` · `kontaktgruppen/bearbeiten` · `kontaktgruppen/loeschen` | Stammdaten › Kontakte › Kontaktgruppen: the tree, the dialog, the delete question | K4 |
| `adresstypen/liste` · `adresstypen/neu` | Stammdaten › Kontakte › Adresstypen: the list, «+ Adresstyp» | K7 |
| `newsletter/quelle-kontakte` | a newsletter draft, source «Kontakte» with its parameters | K8 |

### Order and file sequence

The most VISIBLE change first (the list, then the dialog the owner opens every day); every stage
ships alone; ONE builder after the other.

| Stage | What the owner sees | Test cost (proposed) | Screen keys shot | Estimate |
|---|---|---|---|---|
| U4 | labels without notes, address rows — built | done (`module-contact` green) | — | — |
| S | every switch: ✓ in the track when on, empty when off; inactive list rows muted (`_switch.scss`, list row style) | no run — look by hand; grep the pinned strings | `kontakte/liste`, `kontakte/bearbeiten` | ½ hour |
| K1 | the contact list as a standard list, «Aktive ▾» · «Rolle ▾», search by «Ort» | `module-contact` 2 min | `kontakte/liste`, `kontakte/liste-filter`, `kontakte/liste-suche` | 1 day |
| K2 | the large contact dialog: two columns, one scroll area, roles with «Speichern», newsletter switch | `module-contact` 2 min + `form-actions` (< 1 s); `module-debtor` owed (W12 removed) — open point 6 | `kontakte/bearbeiten`, `kontakte/bearbeiten-debitor`, `kontakte/bearbeiten-rolle-aus`, `kontakte/bearbeiten-hilfe` | 1 day |
| K3 | addresses as cards in the dialog, the address window in three groups, no «Aktionen» dialog, the pencil in the row | `module-contact` 2 min + `form-actions` (< 1 s) (+ `js` 30 s if core.js changes) | `kontakte/liste`, `kontakte/bearbeiten`, `kontakte/adresse`, `kontakte/adresse-entfernen` | 1 day |
| K4 | Kontaktgruppen: the tree screen, «Gruppen» collapsed in the dialog, «Gruppe ▾» in the list | `module-contact` 2 min + `navigation-seeds`, `form-actions` (seconds) | `kontaktgruppen/liste`, `kontaktgruppen/bearbeiten`, `kontaktgruppen/loeschen`, `kontakte/bearbeiten-gruppen`, `kontakte/liste-gruppe` | 1½ days |
| K5 | «+ Kontakt»: Person / Organisation, one first address that takes the contact's name — also in «+ Neuer Kontakt» of the invoice and the order | `module-contact` 2 min + `module-order` 20 s; **`module-debtor` 41–49 min owed** (decision 5) — open point 6 | `kontakte/neu`, `kontakte/neu-organisation`, `rechnung/neuer-kontakt` | ½ day |
| K6 | debtor / creditor: off = inactive (with documents) or removed (without), a short fact line, «Bearbeiten …» as a window above the dialog | **`module-debtor` 41–49 min + `module-creditor` 24–27 min** (side by side ≈ 50 min) + `module-contact` 2 min + `module-order` 20 s — the ONE long run, also for K2 and K5 | `kontakte/bearbeiten-debitor`, `kontakte/bearbeiten-rolle-aus`, `kontakte/debitor-fenster`, `kontakte/kreditor-fenster`, `debitoren/liste`, `debitoren/bearbeiten`, `rechnung/neuer-kontakt` | 1 day + the run |
| K7 | Adresstypen as a standard list, the code made from the name | `module-contact` 2 min | `adresstypen/liste`, `adresstypen/neu` | ½ day |
| K8 | newsletter: the parameter «Gruppe» | `module-contact` 2 min + `module-newsletter` 1½ min | `newsletter/quelle-kontakte` | ½ day |

Files several stages touch — in this order, never two builders at once:

- `tests/module-contact.php`, contact.md, `ContactController/list.help`: EVERY stage K1–K8 — the
  reason there is no parallel builder. K7 may move forward in the order (its screen files are its
  own), not beside another stage.
- `Ui/ContactControllerTrait.php`, `ContactController/edit`: K1 → K2 → K3 → K4 → K5 → K6.
- `ContactController/{listAction,_row}`, `ContactRepository`, host `Contact/ContactController/list.hc2`: K1 → K3 (`_row`: ⋮ → pencil) → K4 (group filter).
- `ContactController/_addressFields`: K3 (`grouped`) → K5 (`withName`); `_contactFields`: K2 (consent switch) → K5 (radios).
- `_modal.scss`, `_forms.scss` (+ `base.css`, rebuilt — never merged by hand): stage S first, then K2 → K3 → K4 → K5.
- `Roles/ContactRoleState.php`, `ContactController/_roles`: K2 (rendering) → K6 (contract).
- `tests/module-debtor.php`: K2 (W12 out) → K6 (W rewritten). `tests/form-actions.php`: K3 → K4.
- backend-screen.md: stage S (running) → K1 (the rules (a)–(c), the filter row in §3) — nothing later.
- K8 (module-newsletter, `ContactGroupRepository`) only after K4.

### K1 — the contact list as a standard list; filters «Aktive» and «Rolle» (View 1, table rule; P4, P15)

**Status: built 2026-12-08** (not committed; no harness run — the owner decides; owed: `module-contact`
≈ 2 min, `form-actions` < 1 s, `listing` seconds; before / after shots made). Build notes:

- **The filter = a new shared partial `Z77\Shared` `partials/listFilter` OVER `partials/treePicker`**
  (Rule 9 — every list reuses it): state + extra key + options + list URL in, a tree picker with a
  flat node list out; the extra's DEFAULT is the picker's «all» entry and its value at rest, «×»
  returns to it («Aktive» for the status, «Alle» for the role). The field's label is «Status» /
  «Rolle». If the owner finds three options wrong in the tree picker's popover (a search field and
  «n weitere» for three entries), only this partial changes.
- **The ⋮ stays** (the row still has several actions until K3); the switch moved into a new LEFT
  leading cell `be-list__cell--switch` (`_list.scss`), also in Adresstypen.
- **«Ort» searchable, not sortable** (open point 7, the recommendation taken): zip and town of the
  first MAIN address; the search matches town, zip or «zip town» of ANY main address.
- **«ohne Rolle»** is the value `_none` — a role key starts with a letter, so no role can take it.
- **Repository names**: `findBySearch()` / `countBySearch()` (`find()` is Doctrine's by-id lookup).
- **The toolbar** is module-contact's `ContactController/toolbar`, added to the hc2 slot by the
  trait on a page load (as K7 does); the backend host file `list.hc2` is deleted (owner 2026-12-08).
- **LIST-INACTIVE-STRIKE-001** built with it (css-backend.md): `data-active-filter` on the table, the
  name cell `be-list__cell--name` in eight lists (not yet the API app users — another builder's files).
- Known limits written down: contact.md CONTACT-LIST-FILTER-001, listing.md LISTING-FILTER-LINKS-001.

- **Files:** new module-contact `src/Ui/ContactListing.php` and `src/Repositories/ContactSearch.php`
  (the `CreditorListing` / `CreditorSearch` shape); `ContactRepository` new `find(ContactSearch,
  offset, limit)` / `countFind()` (`search()` / `countMatching()` and `contactListLimit` STAY — the
  debtor profile list and creditor's adoption search read them);
  `ContactController/{listAction,_row,list.help}`; the trait's `listAction()` /
  `contactRowHtml()`; host module-backend `Contact/ContactController/list.hc2` (the search field
  out, the filters in).
- **The filter control is LINKS, not a form field** (review error 4): each option is a link to the
  list built with `ListState::query(['active' => …])` (the page starts at 1 again) — the address
  carries the filter, the definition validates it, exactly as the article list's group picker.
  To the user it is the single select of table rule 6. **First choice: the shared
  `partials/treePicker` with a flat node list** (label «Status» / «Rolle», its «×» = «Alle») — no
  new partial, no JS, and the three filters look alike («Gruppe ▾» of K4 IS a tree picker). Only
  if three options look wrong in it (the owner sees the shot): ONE new shared partial
  `Z77\Shared` `partials/listFilter` — the options as links under a `<details>` in the
  `.be-status-field` look; that file lies under `packages/kernel/shared`. No native `<select>`, no
  `[data-submit-on-change]`, no `<noscript>`.
- **Columns** (table rule 5): «Aktiv» switch (`aria-label` «Aktiv: <Name>») · ⋮ — **temporary
  until K3**: the row still has several actions, the ⋮ opens the «Aktionen» dialog as today
  (LIST-ACTIONS-HUB-001; `form-actions` asserts exactly that until K3) · Name (search, sort; the
  contact person muted in the cell) · Ort (SEARCH over the main address — «Basel» finds who lives
  in Basel; not sortable, open point 7) · E-Mail (search) · Telefon (search, priority 3). Sorted
  by name, 50 per page, pager, «Zurücksetzen» (search and sort only — the filters stay,
  `partials/listReset`).
- **Filters** (table rule 6, toolbar): «Aktive ▾» — extra `active` = `active` | `inactive` | `all`
  (the first is the default); «Rolle ▾» — «Alle» · one option per registered role that implements
  `ListsContacts` (its `label()`, singular — open point 1) · «ohne Rolle»; the value narrows by
  `id IN` / `NOT IN` the role's `contactIds()` (bound). The registry is asked, no module named
  (contact.md rule). No search field (rule 4).
- **Known limits (record in contact.md):** a row switched inactive under «Aktive» stays until the
  next load; what a filter chosen AFTER a column search keeps (the toolbar's links are built at
  page load — whatever the article list's picker does is accepted here; look once, write it down).
- **Tests:** `module-contact` (2 min): each column search, «Ort» over the main address, the sort
  by name, the active filter, the role filter with a stub `ListsContacts` role (in / «ohne
  Rolle»), the count; the list's E-checks adjusted. `listing` only if `ListDefinition` changes;
  `js` only if core.js changes (not expected).
- **Docs:** contact.md (list, columns, filters, `?q=` gone, the limits), listing.md (consumer; the
  filter extras), css-backend.md (v1 list count 21 → 20), **backend-screen.md: the rules (a)–(c)
  below in ONE edit, and in §3 one row «List filter» (links in the toolbar; the tree picker)**.
  `list.help`: the list paragraph rewritten (columns, magnifier, filters).
- **Shots:** `kontakte/liste`, `kontakte/liste-filter`, `kontakte/liste-suche`.

| What | Where | Expect |
|---|---|---|
| Standard list | Kontakte | heads Name · Ort · E-Mail · Telefon, sorted by name, magnifier on hover, 50 per page |
| No search field | Kontakte, toolbar | «Aktive ▾» · «Rolle ▾» only |
| Search by town | click into an «Ort» cell, «Basel» | the contacts whose main address is in Basel |
| Active filter | «Aktive ▾» → «Inaktive» / «Alle» | the inactive / all contacts; choosing «Aktive» goes back («Zurücksetzen» keeps the filter) |
| Role filter | «Rolle ▾» → «Debitor» / «ohne Rolle» | only debtors / only contacts without a role |
| Leading cells | any row | switch, then ⋮, then the name |
| Narrow | 1024 px and 390 px | data columns drop by priority, switch and ⋮ stay |

### K2 — the contact dialog: large, two columns, one scroll area, roles with «Speichern», the newsletter switch (View 2, View 4; P6, P7)

**Status: built 2026-12-08** (not committed; no harness run — the owner decides; owed: `module-contact`
≈ 2 min, `form-actions` < 1 s; `module-debtor` 41–49 min once after K6 — W12 removed, `php -l` only;
no `js` run, core.js unchanged; before / after shots made, the POST paths not exercised in a browser).
Build notes:

- **Width as planned:** `fit-content` + the declared measures `minmax(0, 36rem) minmax(0, 28rem)` —
  measured 1062 px at 1440 and 1920 px (before: 760 px), 973 px at 1024 px, 992 px beside the docked
  help; one body, no inner scroller.
- **The draft:** `ContactService::draftOf()` (clone + `mapFromArray`) serves `update()` and the
  trait's pre-check, so the trait keeps exactly one `->mapFromArray(` (E13b). The consent field
  error goes through the new `ContactValidator::flagFieldError()`.
- **«add» with a refused role** — the contact is saved, so the dialog comes back as «bearbeiten»
  of the new contact (the refusal on the role line) and the row is inserted by a command.
- **The interim refusal** (a role with documents, until K6) is returned at once, the contact's
  fields of the same «Speichern» ARE saved — like a refusal from the role itself.
- **`_contactFields` `withFields`:** the right column renders only the newsletter part of the same
  partial (`withFields: false, newsletter: true`) — no second partial.
- **`tests/form-actions.php` unchanged** — its patterns still hold; only its run is owed.
- **Shots:** contact 13 for `kontakte/bearbeiten` (the demo has no contact without a role; 13 is
  creditor only); «Rolle aus» simulated in the DOM; extra widths 1024 / 1920 / 390.

- **Files:** module-contact `ContactController/{edit,_roles,_contactFields,list.help}`,
  `Ui/ContactControllerTrait.php`, `Ui/ContactForm.php` (the consent switch),
  `Roles/ContactRoleState.php` (docblock only); module-backend `_modal.scss`, `_forms.scss`
  (+ `base.css`); `tests/module-contact.php`; **`tests/module-debtor.php` — W12 goes** (it guards
  module-contact's `toggleRoleAction` / `removeRoleAction` and «`_roles` after `</form>`»; its
  subject moves into the rewritten E13h of `tests/module-contact.php`).
- **Size** (rule (a) below): today `.be-modal` is `width: 95vw; max-width: 760px`. The two-column
  form marks the dialog (a modifier on its body) and declares its column measures
  (`--be-form-blocks`); `_modal.scss` lets that dialog be as wide as the two measures and the gap,
  at most 95vw, by `:has()` — no JS, no pixel cap of its own in `_modal.scss`. **Check at build**
  that it comes out content-wide (a fluid grid has no width of its own — without declared measures
  the dialog is simply 95vw, also on a 2560 px screen). The U2 rule beside the docked help grows
  with it (`max-width: calc(100vw - 28rem)` for this dialog). Below 900 px the columns stack (the
  `.be-form__blocks` breakpoint).
- **Layout:** ONE `.be-modal__body` inside the ONE form (D1); cards on the window ground
  (`.be-form__block`, ADR-051). Left: the contact data (`_contactFields`; the address cards follow
  in K3). Right: «Rollen», «Newsletter» («Gruppen» follows in K4).
- **Roles saved with «Speichern»** (Q1), on «add» AND «edit»: a hidden `roles[<key>]=0` before the
  switch `roles[<key>]=1`; one line per role: switch · name · the role's `summary` muted — **only
  for a role that is ON** (the roles' old «what you will get» sentences leave the screen now, View
  4 / View 7) · «<Rolle> bearbeiten …» (still `data-fetch-get` until K6). The switch is NEVER
  disabled; the heading note goes.
  - Trait «edit»: the posted roles against the state. An OFF whose state names `offConfirm`
    without the tick `roles_confirm[<key>]` → nothing is saved, the dialog comes back WITH THE
    POSTED VALUES (as after a refused save), the question and a `.be-choice` «Ja, <Rolle>
    entfernen»; with the tick → after `ContactService::update()` the roles are applied one by one,
    each in its own unit of work (`applyRolesToNew()` becomes the one `applyRoles()`). A refusal
    (`ContactRoleRefusedException`) → its sentence as the error of that role line; the contact's
    fields stay saved.
  - **Until K6** the server still reads `switchable` / `reason` (never rendered as a lock): an OFF
    of a state with `switchable: false` (a role with documents) is refused with its `reason` at
    once — WITHOUT the «entfernen?» question, which would promise a delete that cannot happen. K6
    turns it into «deaktivieren».
  - Removed: `toggle-role`, `remove-role`, `rolesAnswer()`, the entity-token context
    `contactRole.<key>`.
- **Newsletter consent as a switch** (View 4): «Einwilligung» as `.be-switch--for` on a
  `.be-reveal` toggle (css-backend.md: a submitted checkbox, the server renders `checked`, no JS);
  «Einwilligung (woher)» / «am» in its panel. The switch is a field of the FORM, not of the
  entity: `ContactForm` maps it — off → source and time emptied whatever the hidden panel posts
  (the existing `applyConsentRule()` clears the time with the source); on with an empty source → a
  field error on «woher», nothing saved (open point 4). `ContactValidator` and the import path are
  unchanged (consent = a source). Only the contact dialog renders the section.
- **Tests:** `module-contact` (2 min): the posted roles incl. the hidden 0, the confirm without the
  tick (nothing saved, the posted values back), a refused role keeps the fields saved, the consent
  switch (off clears, on without source refused); E13h rewritten. `form-actions` (< 1 s — it reads
  `_modal.scss`). Grep the pinned `.be-reveal` strings (above). `tests/module-debtor.php`: W12
  removed, `php -l` — its run (41–49 min) now, or owed until the run after K6 (open point 6).
- **Docs:** contact.md (Roles: saved with «Speichern», the removed actions and token context; the
  rule «When a role switch is shown …» rewritten; the consent switch), css-backend.md (the growing
  dialog), newsletter.md (one line: consent edited as a switch), debtor.md `## pending` (the owed
  run, if so decided). `list.help`: the roles and newsletter sections rewritten — no «wirken
  sofort».
- **Shots:** `kontakte/bearbeiten`, `kontakte/bearbeiten-debitor`, `kontakte/bearbeiten-rolle-aus`,
  `kontakte/bearbeiten-hilfe` (+ `kontakte/bearbeiten` at 390 px).

| What | Where | Expect |
|---|---|---|
| Large dialog | Kontakte › ⋮ › «Bearbeiten» | as wide as the two columns need, at most the browser; left contact data, right Rollen · Newsletter |
| One scroll area | a contact with both roles, browser 768 px high | one scrollbar; title and «Speichern» stay |
| Roles wait | «Kreditor» on, «Schliessen» | nothing changed (reopen: off) |
| … saved with «Speichern» | «Kreditor» on, «Speichern» | the role is on, its fact line shows |
| Off asks | a debtor without documents: off, «Speichern» | the question with «Ja, Debitor entfernen», the typed fields still there; tick + «Speichern» removes it |
| Never locked | a contact with invoices | the switch moves; off + «Speichern» → the refusal on the role line, no question (until K6) |
| Newsletter switch | «Einwilligung» on / off | «woher» / «am» appear / disappear; off + «Speichern» clears both; on without «woher» → the field error |
| Beside the help | «?» in the dialog, 1440 px | the dialog narrows beside the help, × reachable |
| Phone | 390 px | one column |

### K3 — addresses as cards, the address window in three groups, the «Aktionen» dialog goes (View 5; P5)

**Status: built 2026-12-08** (not committed; no harness run — the owner decides; owed: `module-contact`
≈ 2 min, `form-actions` < 1 s; no core.js and no SCSS change — no `js` run, `base.css` untouched by K3;
`module-order` not owed — `_addressFields` stays ungrouped by default; before / after shots made, the
POST paths of the window not exercised in a browser). Build notes:

- **Check at build (1) holds** — run client-side in the demo (the answer's commands handed to
  core.js from the window's context, nothing posted): the `replace-html` of
  `[data-entity="contactAddresses:<id>"]` finds the block inside the modal dialog beneath, and
  `close-window` leaves the dialog open, its typed fields kept, nothing inert. **(2) holds with a
  help of its own**: a window never falls back to the page's help (core.js `_templateIn(win)`), so
  the address window attaches `editAddress.help` (a short general part + `_addressFieldsHelp`) —
  F1 in «PLZ» opens «Hilfe: Adresse» at the section «PLZ», above the dialog.
- **No new core.js hook, no new SCSS**: the cards are the order window's `.be-form__card` /
  `-card-head` / `-card-label` / `-card-action` / `.be-form__address` / `.be-form__fact`; the
  groups are `.be-form__section` headings. The window posts as before (`data-fetch-post`, JSON) —
  a `data-fetch-post` form inside a window posts with the window as its context, so a refusal
  re-renders the window and `close-window` closes it; the trait's body reading is unchanged.
- **`Address::lines()` + `contactLine()`** (the card's letter lines, e-mail · phone — the shapes
  of debtor's `AddressSnapshot`). **`addressesAnswer()`** = `contactRowAnswer()` + `replaceRow(
  'contactAddresses', …)` + `close-window`, used by add / edit / remove (E13c: 5 → 3
  `contactRowAnswer(` calls, 3 `addressesAnswer(`).
- **The confirm** loads into the same window (`data-window-link`), «Abbrechen» loads the editor
  again (`cancelHref`), the row stays at the end (`'end' => true`, E13d).
- **The pencil** is the address types' `be-list__state--editable` button with `data-fetch-get`
  (a modal, rule (c)); the listing slot is named «Bearbeiten».
- **An address is saved in its own window, at once** — the one part of the dialog that does not
  wait for «Speichern» (the help says so; contact.md CONTACT-ADDRESS-WINDOW-001).
- **Help check:** «F1 in «Strasse»» below reads «F1 in «PLZ»» — the shared help has no section
  `address_street` (nothing to explain there); F1 in a field without a section opens the top.
- **Shots:** `kontakte/liste`, `kontakte/bearbeiten`, `kontakte/adresse`, `kontakte/adresse-entfernen`
  (before = the dialogs, after = the window above the dialog), `kontakte/bearbeiten-390`; new
  (after only): `kontakte/bearbeiten-390-adressen`, `kontakte/adresse-390`. The demo's contacts
  hold one address each — the shots show one card.

- **Files:** module-contact `ContactController/{edit,editAddress,confirmRemoveAddress,_addressFields,_addressFieldsHelp,_row,list.help}`,
  new `_addressCards.tpl.php`, `actions.tpl.php` deleted; `Entities/Address.php` (`lines()`
  beside `oneLine()` — the card's letter lines; debtor's `AddressSnapshot::lines()` is the model,
  contact cannot call it); `Ui/ContactControllerTrait.php` (`actionsAction()` gone; the address
  actions' answers below); `tests/module-contact.php`; **`tests/form-actions.php`** (its check
  «contact and VAT hubs stay dialogs» asserts `/actions?id=` in the contact `_row` — the contact
  half goes); core.js only if a check below needs it.
- **Cards** (exception to the table rule — rule (b) below; model: the order window's
  `.be-form__card`): in the dialog's left column under the contact data, one card per address —
  type (and «Bezeichnung») as the card head, the address as letter lines, «Bearbeiten» on the
  card; «+ Adresse» in the block's head. The block is ONE node
  `data-entity="contactAddresses:<id>"` — replaced in place, the way the roles section is today;
  no fetch region, no new GET action.
- **The address editor is a WINDOW above the dialog** (WIN-002 — the shared popup holds the
  contact; another `data-fetch-get` would replace it and lose typed fields): `editAddress` (add
  and edit) gets the window attributes; «Speichern» answers `replaceRow('contactAddresses', …)` +
  the contact's list row (`contactRowAnswer()` — its «Ort» follows) + `close-window`, never
  `close-modal`; the contact's typed fields are kept. «Entfernen …» in the window's action row →
  the question in the same window (its warning stays — D7 (3)); confirmed → the same answer.
- **Three groups** (View 5) — an opt-in variable of `_addressFields` (`grouped: true`, only the
  address window; the «+ Neuer Kontakt» window of invoice and order, the order's «anpassen» cards
  and creditor's adoption stay as after U4 — Rule 9): «Empfänger» (Anrede, Titel, Vorname, Name,
  Briefanrede, Adresszusatz — an address has no «Firma» field, an organisation's name stands in
  «Name») · «Anschrift» (the U4 rows) · «Erreichbar unter» (E-Mail, Telefon); type and
  «Bezeichnung» on top.
- **Row:** the ⋮ becomes the pencil (one action — it opens the contact dialog; rule (c) below).
  Route and action `actions` gone.
- **Check at build:** (1) a `replaceRow` sent from a window that replaces a node INSIDE the modal
  dialog beneath, and `close-window` leaving the dialog open (no screen does it yet); (2) F1 and
  «Hilfe» in the address window reach the `address_*` sections — if a window does not fall back
  to the page's `list.help`, the window attaches a help that renders `_addressFieldsHelp` (else it
  is a third window without help, contact.md pending). If core.js must change → `js` (30 s),
  never `--changed`.
- **Tests:** `module-contact` (2 min): the address actions' answers, `actions` gone,
  `Address::lines()`, `_addressFields` with and without `grouped`, D27e still green.
  `form-actions` (< 1 s).
- **Docs:** contact.md (the cards, the window, the hub and URL `actions` removed, the exception and
  its reason — rule (b)'s contact.md line; the rule on `_address` names the card shape too),
  css-backend.md (LIST-ACTIONS-HUB-001: contact resolved). `list.help`: «⋮ öffnet die Aktionen …»
  → pencil and cards.
- **Shots:** `kontakte/liste`, `kontakte/bearbeiten`, `kontakte/adresse`, `kontakte/adresse-entfernen`.

| What | Where | Expect |
|---|---|---|
| Pencil | a list row | a pencil instead of ⋮; it opens the contact dialog |
| Address cards | the dialog, left | one card per address, written like a letter address; «Bearbeiten» on each, «+ Adresse» above |
| Window above | type into «Telefon» of the contact, then «Bearbeiten» on a card | a window above the dialog in three groups; after «Speichern» the card shows the change, the typed phone is still there |
| Town follows | change the town of the main address, close the dialog | the row's «Ort» shows the new town |
| Remove asks | address window › «Entfernen …» | the question with the warning; confirmed → the card is gone |
| Help | F1 in «PLZ» of the address window | «Hilfe: Adresse» at the section «PLZ» |
| No «Aktionen» | anywhere | the «Aktionen» dialog no longer exists |
| Others unchanged | Rechnung › «Kunde wählen …» › «+ Neuer Kontakt», order «anpassen» | the address block as after U4, no group headings |

### K4 — Kontaktgruppen: the tree screen, «Gruppen» in the dialog, the group filter (contact-groups stage 1 screens + stage 3)

**Status: built 2026-12-08** (not committed; no harness run — the owner decides; owed:
`module-contact` ≈ 2 min (new section K4, E13d and K1-13 adjusted), `navigation-seeds` and
`form-actions` (seconds); no core.js change — no `js` run; `base.css` rebuilt by
`npm run build:backend`; `listing` not owed — `ListDefinition` unchanged; the POST paths not
exercised in a browser). Build notes:

- **The tree screen** = the Warengruppen shape: `ContactGroupControllerTrait` (list · actions ·
  add · edit · confirm-delete · delete), `ContactGroupLayout` (region `contact-group-list`), host
  `Contact/ContactGroupController` + config + action cell «+ Kontaktgruppe»; every write through
  `ContactGroupService`, answered by `close-modal` + `refresh-region`. The row: ⋮ (the ONE lead
  slot, `be-tree--lead-menu`) · the name (bold with sub-groups) · «n Kontakte». Entity token
  `contactGroup`. `memberTotals()` feeds the rows and the delete question (its production caller).
- **The count link** opens `Kontakte?active=all&group=<id>` — «Alle», so the number on the row and
  the rows behind the link agree (the tree counts inactive members too).
- **The filter** is the shared `partials/listFilter` with a new optional `parents` map (value →
  parent value), which turns its picker into a tree — the K1 filters are unchanged. The extra
  `group` is a PATTERN extra (`/^[1-9][0-9]{0,9}$/`, default ''); an id that is no group (any
  more) is ignored by `ContactListing::groupIds()` (the list unfiltered), never an error.
  `ContactSearch::groupIds` → an `EXISTS` over `contact_group_member` (one row per contact, also
  when it sits in a group AND its sub-group).
- **«Gruppen» collapsed** with the `.be-reveal` checkbox — the toggle carries NO name (not posted,
  not counted by the dirty check) and is never checked on render; the head line «Gruppen» + the
  paths (or «keine»). A refused «Speichern» re-renders the POSTED ticks (head line included).
  `groupIdsOf()` gives the stored ticks (its production caller). Saved with «Speichern»:
  `setGroups()` after the contact's save, BEFORE the roles; the section not posted (empty tree)
  leaves the memberships untouched.
- **Shots:** the group parts rendered OFFLINE from a fixture (9 groups) with the real templates
  and injected into the real demo pages (the demo has no group — read-only); `kontakte/liste-gruppe`
  additionally narrowed in the DOM. The navigation entry is not in the demo (its navigation was
  not re-seeded).

Built in this order inside the stage: the tree screen → the dialog section → the filter.

- **Files and behaviour:** [`contact-groups-bauplan.md`](contact-groups-bauplan.md) §6.2 (the tree
  screen — trait, layout, templates, host, config, action cell, navigation seed) and §6.3 (the
  collapsed «Gruppen» section — `_groupFields`, `chosenGroups()`, one render line in `edit`; the
  checkbox indent in `_forms.scss`), and its stage 3 on the K1 list. **Where this plan overrules
  that one:** the section stands in the dialog's RIGHT column under «Rollen» (not «directly after
  `_contactFields`»); the filter is the third toolbar filter «Gruppe ▾» — the tree picker
  `partials/treePicker` in `list.hc2`, its links built with `ListState::query(['group' => …])` as
  in K1 (extra `group`, a pattern extra), a `groupIds` field of `ContactSearch` over the subtree;
  the count on a group row is a link to the filtered list. Stage 3's fallback (extend `search()` /
  `countMatching()`, «the search form carries `group`») is NOT built.
- **A tree, not a table:** the tree screen is the backend's one tree UI (`.be-tree--hub`, the
  Warengruppen shape) — contact.md names it as an exception to the table rule (indented levels,
  no columns to search). Its ⋮ is a context menu (three actions — table rule 5c);
  `tests/form-actions.php` lists the new hub in `$menus`.
- **Collapsed** (owner 2026-12-08): closed on «add» and «edit», head line «Gruppen: keine» / the
  paths; the mechanism from css-backend.md's checkbox disclosures, never `<details>` (check at
  build); an empty tree → no section and no filter. Ticks are saved with «Speichern» (the K2 save
  rule).
- **Known limit:** unticking the filtered group in a dialog leaves the row until the next load.
- **Tests:** `module-contact` (2 min): `chosenGroups()`, the group filter (subtree, with the active
  filter and a column search), the count link; `navigation-seeds` and `form-actions` (seconds).
- **Docs:** as contact-groups stage 1 «Docs» and stage 3; contact-groups-bauplan status → built.
- **Shots:** `kontaktgruppen/liste`, `kontaktgruppen/bearbeiten`, `kontaktgruppen/loeschen`,
  `kontakte/bearbeiten-gruppen`, `kontakte/liste-gruppe`.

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
  `Ui/ContactForm.php`, the trait's `addAction()`; module-debtor
  `InvoiceController/newContact.tpl.php` (decision 5 — the ONE «+ Neuer Kontakt» window of the
  customer picker, used by the invoice editor AND by module-order's order window); a small rule
  in `_forms.scss` (+ `base.css`); `tests/module-contact.php`.
- **Radios:** «Person» / «Organisation» as two radio buttons on top (`kind`), they order the form
  (Organisation: Firma, then the contact person; Person: Vorname, Name) — check at build that CSS
  (`:has(:checked)`) is enough; no new JS. This is `_contactFields`' ONE look (Rule 8): the
  contact dialog on «add» and «edit», the «+ Neuer Kontakt» window and creditor's «Kreditor
  übernehmen …» all get it — no variant.
- **First address:** ONE block below — `_addressFields` with the opt-in `withName: false` (Strasse
  / Nr., PLZ / Ort / Land, an optional Adresszusatz; no Anrede, Titel, Vorname, Name,
  Briefanrede). **`ContactForm` fills the address's name from the contact when the posted block
  carries NO name field** — the template is the one switch; no constructor option, so none of the
  three callers (`ContactControllerTrait`, debtor's `InvoiceControllerTrait`, order's
  `OrderControllerTrait`) changes and none can forget it. An address has only «Vorname» and
  «Name»: a person → first name / last name; an organisation → «Name» = the company, «Vorname»
  empty — its contact person is not copied (open point 9). The contact dialog and
  `newContact.tpl.php` pass `withName: false`; creditor's adoption keeps its name fields (not
  decided — it posts them, so nothing changes there). In the contact dialog the address stays
  optional (open point 2); in «+ Neuer Kontakt» it stays required (a document needs one). No
  scroll at 1440 × 900.
- **Tests:** `module-contact` (2 min): the name filled (person, organisation), a block WITH name
  fields untouched, an empty address = none, a refusal re-renders both parts. `module-order` 20 s
  (the same window from the order). **`module-debtor` 41–49 min owed** (owner decision 5; its V
  checks post the name fields and must stay green) — now, or once after K6 (open point 6).
- **Docs:** contact.md (the new-contact form, `withName`, the name rule of `ContactForm`; the
  usability-review item A2 resolved), debtor.md (DEBTOR-CONTACT-001: the window without name
  fields; the owed run), `list.help` «Erste Adresse».
- **Shots:** `kontakte/neu`, `kontakte/neu-organisation`, `rechnung/neuer-kontakt`.

| What | Where | Expect |
|---|---|---|
| Radios | «+ Kontakt» | «Person» / «Organisation» on top; the fields follow the choice |
| Short first address | same | only Strasse / Nr., PLZ / Ort / Land, Adresszusatz; no scrollbar at 1440 × 900 |
| Name taken over | save «Muster AG», Zürich | the address card of the new contact reads «Muster AG» and the address |
| Without address | leave the address empty | the contact is saved without an address |
| Invoice | Rechnung › «Kunde wählen …» › «+ Neuer Kontakt», save «Beispiel GmbH», Bern | no name fields in the address; the invoice's address reads «Beispiel GmbH», Bern |
| Order | the same from a new order | the same |
| Creditor unchanged | Kreditorenjournal › «Kreditor übernehmen …» | radios on top; its address block with the name fields as before |

### K6 — debtor / creditor: off = inactive or removed, a fact line, the editors as windows (View 2, View 4; old U5)

The ONE stage with PHP in module-debtor and module-creditor — their long harnesses are run once,
here (and with them what K2 and K5 owe, open point 6).

- **Files:** module-contact `Roles/ContactRoleState.php` (contract), `ContactController/_roles`,
  `Ui/ContactControllerTrait.php` (the K2 interim on `switchable` goes), `list.help`, new
  `ContactController/_contactFieldsHelp.tpl.php` (the contact field sections out of `list.help`,
  contact.md pending); module-debtor `Roles/DebtorContactRole.php`,
  `DebtorProfileController/{edit,_row}`, `Ui/DebtorProfileControllerTrait.php`,
  **`CustomerPicker/_debtorEdit.tpl.php`** (the third opener), a help for
  `InvoiceController/newContact`; module-creditor `Roles/CreditorContactRole.php`, a help for
  `CreditorJournalController/adopt`; `tests/module-debtor.php`, `tests/module-creditor.php`,
  `tests/module-contact.php`.
- **The role contract** (both roles):
  - `on` = a profile exists AND is active. ON with an INACTIVE profile reactivates it
    (`setActive(true)`, the customer number kept — open point 3; today `switchOn()` refuses with
    «ist bereits Debitor»); without a profile it opens one as today. ON refusals (an inactive
    contact, no «Standard» terms) stay a `ContactRoleRefusedException`, shown at the save (K2).
  - OFF without documents → removed (`delete()`, as today); OFF WITH documents → deactivated
    (`setActive(false)`). `offConfirm` names which («Debitor deaktivieren? … hat 3 Belege …» /
    «Debitor entfernen? …») — the role decides, the dialog only asks.
  - `switchable` / `reason` removed from `ContactRoleState`.
  - `summary` = facts only: «Kundennr. 162 · 20 Tage netto» (« · inaktiv» with an inactive
    profile), `''` without a profile; no everyday word (Q4 / R3 rejected — creditor's «Lieferant:
    …» line goes). The exceptions' messages elsewhere are not changed.
- **Editors as windows (D5):** `_roles` renders `data-window-open` for a `linkUrl`; the debtor
  profile editor becomes a window everywhere (the creditor editor's shape: `data-window`,
  `data-window-entity="debtorProfile:<id>"`, save → row + `close-window` — never `close-modal`, it
  would close the contact dialog). It has THREE openers, all switched to `data-window-open`:
  the role link, its own list's row, and «Debitor anpassen» in the head of the order window and
  the invoice editor (`_debtorEdit`). That third one reloads the terms region when the popup
  closes (`data-popup-refresh="<prefix>-terms"`) — a window has no such attribute: its URL names
  the host (`terms=order` | `invoice`, nothing else accepted) and the save adds `refresh-region`
  `<prefix>-terms` with the request's origin. Known limit: the fact line in the open contact
  dialog shows a change made in the window only after reopening.
- **The two windows without help** (contact.md pending): «+ Neuer Kontakt» and creditor's
  «Kreditor übernehmen …» attach a help that renders `_contactFieldsHelp` and `_addressFieldsHelp`.
  Rides here only because the long harnesses are run here anyway.
- **Tests — the owner decides:** `module-debtor` **41–49 min**: W2, W7, W9, W11 assert
  `switchable` and «nur deaktiviert» — rewritten (W12 went in K2); they lie BEFORE the first
  checkpoint (BM), so `--from` does not help: a full run. `module-creditor` **24–27 min**, no
  checkpoints: M4, M34 assert `switchable`, «nur deaktiviert», «IBAN» in a new creditor's summary.
  `module-contact` 2 min, `module-order` 20 s («Debitor anpassen» in the order window). Side by
  side ≈ 50 min wall. «kein Test» → recorded as owed in debtor.md / creditor.md `## pending`.
- **Check at build:** the debtor editor's row answer when opened from the contact dialog or from
  the order window (no such row on that page — a no-op); the terms region after «Debitor
  anpassen» › «Speichern».
- **Docs:** contact.md (the role contract), debtor.md (DEBTOR-ROLE-001 built; off = inactive with
  documents; the editor a window, its three openers; the owed runs of K2 / K5 cleared), creditor.md
  (the role; CREDITOR-ROLE-LINK-001 resolved), order.md (one line: «Debitor anpassen» opens a
  window). newsletter.md unchanged (`contactIds()` = active profiles).
- **Shots:** `kontakte/bearbeiten-debitor`, `kontakte/bearbeiten-rolle-aus`,
  `kontakte/debitor-fenster`, `kontakte/kreditor-fenster`, `debitoren/liste`,
  `debitoren/bearbeiten`, `rechnung/neuer-kontakt` (with the help open).

| What | Where | Expect |
|---|---|---|
| Off with documents | a contact with invoices: «Debitor» off, «Speichern» | «Debitor deaktivieren? …»; tick → off; Stammdaten › Debitoren shows him inactive |
| On again | the same contact: on, «Speichern» | active again, the SAME customer number |
| Off without documents | a debtor without documents: off | «Debitor entfernen? …» → removed |
| Fact line | a debtor, a creditor | «Kundennr. 162 · 20 Tage netto» — no sentence, no menu path |
| Editor above | «Debitor bearbeiten …» / «Kreditor bearbeiten …» | a window ABOVE the dialog; closing returns to it, typed fields kept |
| Debitoren list | Stammdaten › Auftragswesen › Debitoren › a row | the debtor opens as a window; «Speichern» closes it, the row updates |
| «Debitor anpassen» | an order and an invoice draft › «Debitor anpassen», change the terms, «Speichern» | a window; after the save the document's «Zahlungskonditionen» show the new terms |
| Help in two windows | «+ Neuer Kontakt» (invoice); Kreditorenjournal › «Kreditor übernehmen …» | F1 in «Firma» shows its section |

### K7 — Adresstypen as a standard list, the code from the name (View 6, Q5)

- **Files:** module-contact new `Ui/AddressTypeListing.php`; existing
  `Ui/AddressTypeControllerTrait.php`, `Services/AddressTypeMasterData.php` (the code is made
  where the type is created — server side), `AddressTypeController/{listAction,_row,edit,list.help}`;
  `tests/module-contact.php`.
- **List** (table rule): switch · pencil · Bezeichnung (search, sort) · Adressen (the count,
  `countByTypeCode()`); no code column. The pencil opens the type's DIALOG as today (rule (c);
  open point 8).
- **Code:** made on CREATE from the label by `Naming::toSlug()` («Lager Ost» → `lager-ost`), then
  made valid for `[a-z][a-z0-9-]{1,15}`: a leading non-letter or an empty result → prefix `typ-`;
  cut to 16 and never ending in «-»; a single letter gets `-1`; a taken code gets `-2`, `-3` … (the
  base cut so the suffix fits). The code field leaves the dialog. Existing codes never change (the
  validator's rule stays — programs use them). Accepted: `toSlug()` splits capitals («GmbH» →
  `gmb-h`) — the code is out of sight.
- **Tests:** `module-contact` (2 min): «Büro» → `buero`, «Newsletter» → `newsletter`, the length, a
  trailing «-», one letter, a collision, a leading digit, the code unchanged by a rename.
- **Docs:** contact.md (address types; **CONTACT-SEED-001 rewritten**: an existing installation
  adds the type by NAMING it «Newsletter» — the code can no longer be typed), css-backend.md (v1
  list count −1), `list.help` (the «Code» section says what the code is, no input rules).
- **Shots:** `adresstypen/liste`, `adresstypen/neu`.
- **K7's interim filter is gone (K1, 2026-12-08):** the plain GET form with «Anzeigen» in
  `AddressTypeController/toolbar` is replaced by the shared `partials/listFilter`; the «Aktiv»
  switch sits in the left leading cell `be-list__cell--switch`.

| What | Where | Expect |
|---|---|---|
| Standard list | Stammdaten › Kontakte › Adresstypen | switch · pencil · Bezeichnung · Adressen, no code |
| Code made | «+ Adresstyp» «Lager Ost» | saved without asking for a code; usable on an address |
| Rename | «Lager Ost» → «Lager Bern» | addresses of that type keep it |

### K8 — the newsletter parameter «Gruppe» (contact-groups stage 2)

No contact screen — listed here for the order only; the text is contact-groups-bauplan's.

**Status: built 2026-12-08** (not committed; no harness run — the owner decides; owed:
`module-contact` ≈ 2 min (J19 `contactIdsIn()`), `module-newsletter` ≈ 1½ min (O2 adjusted, O12–O18);
no shots made — `newsletter/quelle-kontakte` owed with the manual check). Build notes:

- **`ContactGroupRepository::contactIdsIn(list<int>)`** — DISTINCT, ascending, one query, `[]` →
  `[]` without one; inactive contacts included (the source filters through `activeMailRows()`).
- **`ContactSource`**: `GROUP = 'group'`, the select after «Rolle» (`all` «Alle Gruppen» + `<id>` ⇒
  `ContactGroupTree::path()` in `rows()` order), offered when module-contact has `ContactGroup` AND
  `contactIdsIn()` (an older module-contact has neither — no fatal) — also with an empty tree. The
  tree is read once per instance (shared by `parameters()`, `problems()`, `recipients()`). Without a
  group the cost is unchanged; with one +2 queries (O15).
- **Deviation from §7 — the refusal path:** `ContactSource` implements `ChecksParameters`; a stored
  group that is no group of the tree (or no id) → `GROUP_GONE` «Die gewählte Gruppe gibt es nicht
  mehr — bitte eine andere wählen.» — the clean sentence, blocking in the recipient card, the send
  dialog and the due freeze (not prefixed «Empfängerliste konnte nicht berechnet werden: …»).
  `recipients()` throws the same sentence for a caller that does not ask `problems()` first.
- **Addition — the window's select** (`_params.tpl.php`, generic for every source): a stored select
  value that is no option any more stays SELECTED as «— nicht mehr vorhanden —». Without it the
  browser posts the first option and ANY «Speichern» of the draft (content too) would silently store
  «Alle Gruppen» — the widening §7 forbids. Now the save refuses it («Empfänger: «Gruppe» ist keine
  gültige Auswahl.») until another group is chosen.
- **The send dialog's summary** («Empfänger: Kontakte · Rolle: … · Gruppe: <path>») takes the label
  from the field's options — no code change (`newsletterParameterSummary()`); not in a harness
  (manual check below).

- As [`contact-groups-bauplan.md`](contact-groups-bauplan.md) §7 / stage 2, unchanged; after K4.
- **Tests:** `module-contact` (2 min, `contactIdsIn()`), `module-newsletter` (1½ min, section O).
- **Shots:** `newsletter/quelle-kontakte`.

| What | Where | Expect |
|---|---|---|
| Parameter | Newsletter › a draft › source «Kontakte» | «Gruppe» after «Rolle», «Alle Gruppen» preselected |
| AND | «Rolle: Debitor» + a group | only the debtors of that group |
| Deleted group | delete the chosen group, open the send | «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.» |
| Deleted group in the window | the same draft, tab «Empfänger» | «Gruppe» shows «— nicht mehr vorhanden —», the list the sentence above; «Speichern» refused until another group is chosen |
| Summary | «Senden …» with a group | «Empfänger: Kontakte · Rolle: … · Gruppe: Kunden › Schweiz» (the path, not an id) |
| Help | F1 on «Gruppe» | the section «Gruppe» |

### Rules not yet in backend-screen.md — final wording (to be written into backend-screen.md with stage K1, all three in one edit)

They are owner decisions of 2026-12-08, not results of a build — so they go in before the first
stage that leans on one, after stage S has finished with that file.

- **(a) Dialog size and one scroll area** — backend-screen.md §4, a new bullet after «A dialog or
  window shows its actions …» (built by K2):
  > - **A dialog is as large as its content needs** (owner 2026-12-08): a one-column dialog keeps
  >   the standard width; a dialog whose form is laid out in two columns (the contact) is as wide
  >   as its two columns need — the form declares their measures — and never wider than the
  >   browser (95vw). No pixel cap of the dialog itself; ⤢ still maximises. It has ONE scroll
  >   area: the title and the action row stay, everything else scrolls together — no second
  >   `.be-modal__body`, no inner box with a height or `overflow` of its own (ui-patterns D1).
  >   Below 900px the columns stack.
- **(b) The address cards as an exception** — the table rule's first line names it (built by K3):
  > … an area that departs from it, e.g. the Drive **or the contact's addresses (cards in the
  > contact dialog — one to three entries read as a letter address, contact.md)**, names the
  > exception and its reason in its topic doc …

  and contact.md (`## rules`, written by K3 when the cards exist): «When the contact dialog shows
  the contact's addresses → MUST show them as cards (owner 2026-12-08, an exception to the table
  rule: one to three addresses, read as a letter address; model the order window's cards); MUST
  NOT turn them into a list».
- **(c) The pencil may open a dialog** — table rule 5c (built by K3 for the contact, K7 for the
  address types):
  > … (the state icon: pencil = open / edit, lock = read-only — it opens the row's editor: a
  > window (ADR-047), **or the row's modal dialog where the area's topic doc says so — the
  > contact, owner 2026-12-08: closing returns to the exact place, a save refills only the
  > row**); …

  The same half sentence in the two other places that say «window»: §4's bullet «The row action
  of the table rule (5c) is the state icon that opens the row as a window …» and checklist item 5
  («one action → its icon, opens the window»). ADR-047's addendum 2026-10-10 already allows «a
  window or a modal» — no ADR change.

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

Added by the review 2026-12-08 — all DECIDED 2026-12-08 (owner: «ja zu allen»):

6. **The long harnesses once?** K2 (W12 removed), K5 (debtor's «+ Neuer Kontakt» template) and K6
   each touch `module-debtor`. Recommended: K2 and K5 are committed with `php -l` on the harness
   and the run recorded as owed (debtor.md `## pending`); ONE run of `module-debtor` +
   `module-creditor` + `module-order` after K6 (≈ 50 min wall). Risk: for the days of K3 / K4 the
   debtor harness is not proven green (they touch no debtor file). The other way: a run at K2, at
   K5 and at K6 (≈ 2½ h in all). **DECIDED: once, after K6.**
7. **«Ort» in the contact list:** searchable, not sortable (a contact can hold several main
   addresses; the list is sorted by name). Recommended: yes — sorting by town when it is missed. **DECIDED: yes.**
8. **Adresstypen:** the pencil opens the type's dialog as today (it stays a modal dialog, rule
   (c)) — not a window. Recommended: yes. **DECIDED: yes.**
9. **First address of an organisation:** the address has one name line — it gets the company; the
   contact person («Hans Muster» at «Muster AG») is NOT written into the address. Who wants
   «z. Hd.» adds it in the address window. Recommended: yes. **DECIDED: yes.**

Hint sweeps 2026-12-08, Mandant (owner: «so lassen, ich muss es erst live sehen»): the two hints
the owner had kept on the page on 2026-10-22 (harness G5b / G5c — rule of thumb letterhead /
payment term, «Hinweis ohne MWST») now stand in `edit.help` (D7), and the example values stay in
the help only (G5 forbids placeholders on that page). To be judged live; a rollback is simple.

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
