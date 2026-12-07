# UI patterns — fix the backend faults of the contact audit at their source — build plan

**Status:** `[REVIEWED]` — 2026-12-07, written from the UI audit of the same day and the owner's
decisions (§0), reviewed the same day (below). **U1, U2, U3 are buildable now** (no owner input, no
board, no file of the contact-groups data side). **U4 and U5 are buildable without a new owner
decision, but only AFTER the contact-groups data side is committed** (§4). U6–U8 wait for the
board «Kontakte» and Q1 / Q2 (§3). **U1, U2, U3 built 2026-12-07** (not committed, not seen by the
owner, harnesses not run — each stage's own status line); U4–U8 not built.
**Date:** 2026-12-07
**Source:** [`../temp/ui-audit-contact-2026-12-07.md`](../temp/ui-audit-contact-2026-12-07.md) (patterns
P1–P16, 62 findings; `docs/temp/` is gitignored — what must stay is in this plan).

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

### U5 — Roles: short texts, role editors as windows above the contact (P2 role sentences, P13) — buildable without a new owner decision (M4 «yes»), after U4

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
U7 1 day (incl. the group filter) · U8 1–1½ days · the sweep ½ day per package.
