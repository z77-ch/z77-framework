# Bauplan — a popup above a window above a popup (the popup stack)

**Status:** `[PLAN]` — 2026-12-30. **Decided by the owner 2026-12-30 (§8, Q1–Q9). Stage 0 written, stage 1
(the kernel), stage 2 (the DMS scripts), stage 3 (the bare page), stage 4 (the upload's display) and stage 5 (the picture that is already there) built 2026-12-30.** The defect was found by reading the code; it is
reproduced in a browser since stage 1 (section 17 of `tests/core-js-windows-browser.mjs`: 26 checks red
against the code before, green after; the owner: that is enough, no hand reproduction first, Q8). Recorded in
[`fetch.md`](../topics/fetch.md#known-issues) → POPUP-STACK-001 and UPLOAD-RUN-001, with pointers in
[`documents.md`](../topics/documents.md#known-issues) and [`content.md`](../topics/content.md#known-issues).
**The base-rule check is done** (CLAUDE.md: a base rule is checked against a real project case): on
2026-12-30 the owner confirmed the case of §7 step by step, in six steps, each with «ja, der Ablauf
stimmt so» or the like — rows 1–2 · rows 3–4 (Esc) · rows 5–7 («Aus dem Drive», several pictures, video) ·
rows 9–10 (page editor) · row 8 (unchanged elsewhere) · rows 11–15 (upload bar and duplicate).
**Stage 1 goes to a project only together with stage 2** (§6 stage 1, «What stage 1 alone leaves open»).
**Touches:** [ADR-047](../02-decisions/adr-047-controller-led-windows.md) (addendum 2026-12-30, §2.3),
`fetch.md` rules POPUP-CLOSE-001, POPUP-ESC-001, WIN-002, MENU-001.
**Read in the code for this plan** (main at `c38f1729`): `packages/kernel/shared/res/assets/js/core.js`
(popup channel 207–307, `wire` 751–815, envelope handlers 973–1014, `close-modal` 1171–1181,
`load-script` 1286–1315, windows 1592–2128, help 2219–2410, pending 2596–2612, dirty 2936–2946,
menu 4616–4630), `upload.js` (whole), `_windows.scss`, `_modal.scss`, `_flash-messages.scss`,
`html-shell-skeleton.tpl.php`, `html-bare-skeleton.tpl.php`, `content/slot.js`, module-dms
`documents/image-adjust.js`, `media-pick.js`, `video-assign.js`, `Ui\MediaPickerTrait`,
`MediaSlotTrait`, `MediaVideoTrait`, `ImageAdjustTrait`, `VideoAssignTrait`, `DriveControllerTrait`,
`partials/mediaField`, `partials/upload`, `tests/groups.php`, `tests/core-js-windows-browser.mjs` (header).

---

## 1. The defect — what the code says

### 1.1 The case

A content form is open as the shared popup. A media field in it opens the media picker as a window.
The person uploads a picture in the picker (or takes one «Aus dem Drive»). The answer asks for
«Bild anpassen», which is HTML for the shared popup.

### 1.2 Statement by statement

| # | Statement of 2026-12-30 | Verdict | Where |
|---|---|---|---|
| 1 | The content form opens as the shared modal popup; `popup.show` writes `body.innerHTML = html` and calls `showModal()` only when the dialog is not open | **Right** | `core.js` 215–224; `ContentController` answers with `load-script` scope `[data-z77-popup-body]` (462, 623, 665) |
| 2 | `_topHost()` puts the picker window INSIDE the open modal dialog, layer `z-index: 250` | **Right** | `core.js` 1601–1609, 1850; `_windows.scss` 18 |
| 3 | `dms-adjust` is sent by the picker's upload and by «Übernehmen» under «Aus dem Drive»; its dialog goes to the shared popup | **Right** | `MediaPickerTrait` 178–182 (`withAdjustCommand`), `MediaSlotTrait` 95; `image-adjust.js` 436–460: `_Z77.dms.collect` calls `fetch.get(url)` without a window context, so the `html` handler (`core.js` 998–1002) calls `popup.show` |
| 4 | «Bild anpassen» lies under the picker window | **Right, and incomplete.** It is also **inert**: while a window stands in the dialog's layer, every other child of the dialog — `.be-modal__inner`, the popup's whole content — carries `inert` (`core.js` 1653–1663, 1852). It cannot be clicked or typed in at all | `core.js` `_inert()` |
| 5 | The content form with unsaved input is replaced without a question | **Right.** `popup.show` never looks at `form[data-dirty]`; only `popup.close` asks | `core.js` 215–230 against 236–243 |
| 6 | After the last «Übernehmen», `close-modal` closes the dialog and its windows, the picker is gone, the automatic choice does nothing | **Outcome right, cause imprecise.** Because of 4 the person cannot press «Übernehmen» while the picker stands. To reach «Bild anpassen» the person must close the picker by hand; only then is the popup content live. So the picker is already gone when `close-modal` runs (`ImageAdjustTrait` 146), and `choose()` returns at once (`media-pick.js` 30–34). That the dialog's `close` takes its windows along (`core.js` 1631–1633) is true, but it is not what removes the picker in this case |
| 7 | The same holds for «Video zuordnen» | **Right.** Same route: `dms-video` → `_Z77.dms.collect` → `fetch.get` → `popup.show` (`video-assign.js` 563–571); its answer also binds an upload and three scripts to `[data-z77-popup-body]` (`VideoAssignTrait` 104–110), and it closes with `core.popup.close(true)` (`video-assign.js` 439, 478) and `close-modal` (`MediaVideoTrait` 283, `VideoAssignTrait` 436) |
| 8 | «likely» the website page editor in an iframe | **Verified by reading, and worse there.** The bare page's popup root is a `<main>` (`html-bare-skeleton.tpl.php` 31), the slot form IS the popup body, and it is rendered by the same block editor partial that carries the media field (`kernel/shared` `partials/blockEditor`). A `<main>` has no `showModal()` and no `open`: `_topHost()` answers `<body>`, the picker stands in the page's layer, `popup.show` replaces the slot form under it (inert as in 4), and `popup.close` does nothing (`root.open` is undefined, 241). After «Übernehmen» «Bild anpassen» stays as the page; the form is gone. Not checked: whether a project's slot in fact carries a media field |
| 9 | It works when the picker was opened from a normal page | **Right by reading.** The popup is closed, `showModal()` lifts it into the top layer above the page's window layer; `close-modal` without a window context closes the popup only, the picker in the `<body>` layer stays, `dms-adjusted` chooses |

### 1.3 Found on the way

- **The defect is the kernel's, not the DMS's.** Every HTML answer that is not window content
  (`data-window`) goes to `popup.show` (`core.js` 998–1002) — also from a window's own request, also
  from a row menu's item inside a window (MENU-001). The comment there says «a confirmation stays a
  modal above the windows». That holds over a page. Over a popup it is false since WIN-002 (2026-11-11):
  the answer replaces the popup's content under the window.
- **`_Z77.dms.collect` assumes one popup** (`image-adjust.js` 442–444): it waits for the `close` of
  `document.querySelector('[data-z77-popup]')`. With a second dialog that is the wrong one — a run of
  pictures AND films would wait until the content form closes.
- **`image-adjust.js` line 26 documents the false assumption:** «The dialog is a popup, so over a
  window it stands above it.»
- **The bare page's Esc** (`slot.js` 55–57) asks the parent to close the editor on EVERY Escape, also
  one that a window or a popover has already used (`e.defaultPrevented` is not read). By reading, Esc
  in the picker closes the picker and the whole editor. Needs a look in a browser; fixed in stage 3.

---

## 2. The model in plain rules

### 2.1 What is what — today

1. **A popup** is the page's ONE shared modal dialog (`<dialog data-z77-popup>` with
   `[data-z77-popup-body]`, rendered by the skeleton). HTML that is not window content is written into
   its body; `showModal()` puts it into the browser's top layer, above everything, and makes the rest
   of the page inert. It closes by ×, Esc, or a save's `close-modal`; a dirty save form asks first.
   A request from inside the popup that answers HTML **replaces** the popup's content (a form
   re-rendered with its errors, the next picture of «Bild anpassen») — that is intended.
2. **A window** (ADR-047) is a `<section>` built by `core.js` in a layer `[data-z77-windows]`. Several
   stand side by side, a window opens a child. A window has an identity, an origin, a title bar.
3. **How they stack today.** Page → windows in `<body>` → popup above them (top layer). And since
   WIN-002: a window opened while the popup is open stands in a layer INSIDE the popup's dialog, the
   popup's content inert behind it.
4. **The hole.** There is no place above «a window inside the popup». The one popup is below that
   window, and it is taken.

### 2.2 The new rule

> **A popup always opens above what is on the screen. When a window stands over the popup root that
> is in use, the popup opens as a further modal dialog on top, and the one below stays untouched.**

In detail:

- **R1 — when a level is added.** `popup.show()` looks at the topmost popup root. It is **covered**
  when it is in use and a window stands over it: an open `<dialog>` root with a window in its own
  layer; or a root that is no dialog (the bare page) with a window in the `<body>` layer. Covered →
  a new level; not covered → exactly today's path (write into that root, `showModal()` if closed).
- **R2 — depth 1 is today's code path.** Without a window over the popup nothing changes: same root,
  same selectors, same listeners. Every screen that never opens a window over a popup behaves as
  before. This is the main protection for the rest of the backend.
- **R3 — what a level is.** A `<dialog data-z77-popup>` built by cloning the **chrome** of the
  pattern dialog (the base root when it is a `<dialog>`; else a closed pattern dialog the skeleton
  supplies, stage 3): its attributes and its corner controls (`?`, ⤢, ×), with an empty
  `[data-z77-popup-body]`, without the base's content, window layer, help window or menu. Nodes are
  cloned, no markup is built from a string (Rule 7). It is appended to `<body>` after the base, so
  `windows.topHost()` (last open modal dialog) finds it. No pattern → no level: today's behaviour.
- **R4 — everything popup-related acts on the topmost level:** `popup.show` (R1), `popup.close`,
  `[data-popup-close]`, ⤢, the «?», the dirty question, `close-modal` without a window context,
  `data-popup-refresh`.
- **R5 — a level never outlives the level below it,** and it is removed from the document after its
  `close` — after every `close` listener has run (the window layer's, the help's, a module's).
- **R6 — Esc closes one layer per press, the topmost** (owner 2026-12-30, Q4). While more than one level is open the kernel
  takes the Escape itself (`keydown`, `preventDefault`, then `close()` of the top level with the
  dirty question) and does not leave it to the browser. Reason: a dialog opened without a fresh user
  action (after a long upload) can be grouped with the one below by the browser's close handling, and
  one Esc would then close both. Not verified in a browser — see §5 R-3.
- **R7 — one selector, the topmost body.** While more than one level is open, a command's
  `[data-z77-popup-body]` (`load-script` `scope`, `bind-upload` `selector`) is looked up in the top
  level first, then in the document. With one level: the document, as today.
- **R8 — focus.** The browser gives the focus back to the element that had it when `showModal()` ran
  (the picker). Nothing is built for it.

### 2.3 Rules and ADRs it touches

| Rule / ADR | Relation |
|---|---|
| ADR-047 Context: «`data-fetch-get` opens ONE popup — there is exactly one `<dialog>`» | **Changed.** One popup root in the skeleton, further levels on demand |
| ADR-047 Consequences: «a window manager replaces the single `<dialog>` … the single-popup behaviour is the special case of one window» | **Never built that way** — the shared popup stayed beside the windows, and `core.js` 995–1002 relies on it («a confirmation stays a modal above the windows»). The addendum should say so in one sentence; today the ADR and the code disagree silently |
| ADR-047 Rejected: «One `<dialog>` with a stack inside» | **Not contradicted.** That was about windows side by side. Here each level is its own dialog |
| ADR-047 part 4: «Closing stays explicit — × or Esc, never a backdrop click» | Kept for every level (POPUP-CLOSE-001) |
| ADR-047 addendum 2026-12-08 (dirty form), `backend-screen.md` §4 | Kept: the topmost level asks; the level below is never dropped by a `show` |
| `fetch.md` rule «a layer usable ABOVE an open modal dialog MUST be appended INSIDE that dialog» (WIN-002, MENU-001) | Kept for windows and menus. A further MODAL dialog is in the top layer itself; the rule gets one sentence for it |
| POPUP-ESC-001 (Esc is a deliberate discard; dirty asks) | Kept, extended by R6 |
| ADR-048 / ui-patterns U2 (the help opens inside the open dialog) | Kept: `help.follow()` runs after `showModal()`; `topHost()` is the top level. Fallback order see §4 |
| Rule 9 (module-agnostic) | The stack is the kernel's; the DMS only stops assuming one popup |
| Rule 7 (JavaScript no attack surface) | Cloned nodes, no HTML from data; nothing new is trusted |

**The ADR-047 addendum is written** (owner 2026-12-30, Q2: yes): «Addendum 2026-12-30» in
[ADR-047](../02-decisions/adr-047-controller-led-windows.md) — the rule in binding sentences, the
sentence on the never-built consequence, status «decided, not built». `backend-screen.md` needs no
change — it speaks of «a dialog or window», not of how many.

---

## 3. A critical look at the direction

### 3.1 The options

| | Option | Costs | Breaks / leaves open |
|---|---|---|---|
| **A** | **The stack (proposed):** a second modal dialog when a window covers the popup | Kernel: about 80–120 lines in `core.js` (levels, per-level listeners, Esc, resolver), a browser harness section, ADR addendum. DMS: three small places. Stage 3 for the bare page | Risk in shared code every module uses — held by R2. Esc grouping must be seen in a browser (R6) |
| **B** | **«Bild anpassen» and «Video zuordnen» become windows** above the picker (children of the picker window) | Two DMS dialogs rebuilt as windows: both scripts bind to `closest('dialog')` and its `close`, close by `core.popup.close(true)` and `close-modal`, carry upload rows across by `[data-z77-popup][open]`, and the answers bind upload and scripts to `[data-z77-popup-body]`. The Drive opens the same two dialogs from a page, where they work — so either two shapes of one dialog or the Drive changes too. Look: a window has a title bar and other widths; a board is due (Rule 8) | **Leaves the kernel hole open**: the next window over a popup that answers a confirm, a refusal page or a row menu's dialog replaces the popup again. Fixes the two known users only |
| **C** | **The picker refuses what needs the popup while it sits in one:** no «Bild anpassen», the centre crop, the choice at once | Small, DMS only (the client knows it sits in a popup; the server path «without the script» exists: `MediaSlotTrait` 87–90) | Takes «Bild anpassen» away exactly where editors use it most (the content form). A video cannot be handled this way at all — «Video zuordnen» is the only way to store one. Kernel hole stays open |
| **D** | **The content form becomes a window** (ADR-047's original direction); the picker is its child, the popup is free | The block editor form is built as a popup: its own width (`.be-modal__body--blocks`, 95vw), ⤢, `load-script` scope, the re-render after a failed save, the scripts' init on the popup body. Every further popup form with a media field needs the same. A board is due | Large; the bare page is not helped (its root is the page). Kernel hole stays open for every other popup |

### 3.2 Decided: A (owner 2026-12-30, Q1)

The kernel opens a second modal dialog on top, only when a window stands over the popup in use;
without such a window today's path stays unchanged. The reasons as recommended:

- It repairs a rule the code already claims («a popup stays a modal above the windows») instead of
  adding a concept, and it repairs it for every module at once.
- B, C and D each fix the two DMS dialogs and leave the trap for the next window over a popup. The
  contact dialog, the mandator's edit form and the customer / creditor picker fields are popups or
  popup parts that open windows today (§4.3).
- The cost of A sits in one file with a browser harness that already drives popups, windows and the
  bare page with real clicks and keys.
- **What speaks against A:** a second modal dialog is a new stacking case in shared code, and Esc
  across two dialogs is browser behaviour that has to be seen. R2 (depth 1 untouched) and R6 (the
  kernel takes Esc while stacked) are there for that.
- C is worth keeping in mind only as an emergency measure, should the stack fail in a browser.

### 3.3 What A deliberately does not do

- **No request context for popups.** A window's request carries `{window: id}`; a popup's request
  carries nothing and would act on the topmost level. An answer of the BASE popup's own request that
  arrives after a level opened above it (save pressed, then picker, upload and «Bild anpassen» within
  the save's answer time) would act on the top level. Rare, loses nothing (today the same answer
  closes the form and the picker). Not built; named so that nobody assumes it.
- **No depth limit and no reuse of levels.** A level is created when needed and removed when closed.
  The owner decided the SECOND dialog (Q1); a third arises only when a window stands over the second
  one and its answer asks for a popup — no such screen was seen. The kernel keeps no counter, because
  a cap would have to write the third answer into the covered dialog or drop it, and both are the
  defect. A level is added only when the top one is covered, so a repeated answer never adds twice.
  Decided by the owner 2026-12-30 (§8, Q9).

---

## 4. Inventory

### 4.1 The popup API and its callers

| Place | Today | With the stack |
|---|---|---|
| `popup.show(html, sourceUrl)` — only caller: the `html` envelope handler (`core.js` 1001) | writes into the one body | R1: the top level, or a new one when covered |
| `popup.close(force)` — `close-modal` (1178), the root's click (284), Esc (295), `cancel` (302), `video-assign.js` 439, 478 | the one root | the top level (R4) |
| `popup.refreshOnClose(trigger)` (775) + `_refreshAfterClose` on the root's `close` | one variable, the base's `close` | the same variable, consumed by the `close` of whichever level closes next — the one the trigger opened is on top |
| `popup.bindBackdrop()` (4729) — click, `keydown`, `cancel`, `close` on the base | once, on the base | split: per-level listeners bound to the base at start and to each new level; ONE document `keydown` that looks at the top level |
| new: `popup.root()` | — | the topmost root; for scripts that must wait for «their» dialog's `close` (two daily callers in the DMS, so no convenience helper in the sense of CLAUDE.md) |

### 4.2 Places that assume exactly one popup body

| Place | Verdict |
|---|---|
| `core.js` 209–213 `_root()` / `_body()` (`querySelector`, first match) | **Changes:** base = first root that is no level; top = last level, else base |
| `close-modal` (1171–1181): with a window context → that window; else `popup.close(true)`; else the first `dialog[open]` (member shell) | **Changes** in the middle branch only (top level). Window branch and member branch unaffected |
| All PHP answers with `close-modal` (36 files: backend 10, debtor 6, dms 5, financial 5, contact 3, member 2, article, creditor, newsletter, vat, kernel 1 each) | **Unaffected** — the command keeps its meaning «close what this answer belongs to». At depth 1 identical |
| Esc: popup `keydown` (291–296), root `cancel` (299–303), window layer `cancel` on its host (1636–1638), windows `keydown` (2110–2123) | **Changes:** popup `keydown` looks at the top level and applies R6. The windows' handler needs nothing: `topHost()` is the top level, it has no window, the handler returns |
| Focus return | **Unaffected** (R8, native) |
| Unsaved changes: `dirty.confirmDiscard(root)` in `popup.close` (239), `isDirty(root)` (293, 300) | **Changes:** the root is the top level. The base is never asked because it is never dropped |
| `pending` «at work» (`dialog[open]`, 2610; `dialog:not([open])`, 2597) | **Unaffected** |
| `load-script` `scope` (1292): `document.querySelector(p.scope)` — sent with `[data-z77-popup-body]` by `ContentController` (3×), `NavigationController`, `BackendUserController` (2×), `DriveControllerTrait` (2×), `ImageAdjustTrait`, `VideoAssignTrait` | **Changes:** R7. The PHP stays as it is |
| `bind-upload` `selector` (`upload.js` 1091–1094) — `[data-z77-popup-body]` from `DriveControllerTrait` 483, `VideoAssignTrait` 110; an id from `MediaPickerTrait` 113 | **Changes:** R7, through the same resolver |
| `_Z77.dms.collect` (`image-adjust.js` 436–458) | **Changes:** waits for `popup.root()` after the answer, not for the first root |
| `image-adjust.js` 64–68, `video-assign.js` 546–550: `root.closest('dialog')` + a flag + a `close` listener per dialog element | **Unaffected** — a level is a new element each time and takes its listeners with it |
| `video-assign.js` 568: `[data-z77-popup][open] [data-z77-popup-body] .z77-upload-row--error` | **Changes:** the top root only (else rows of a popup below could be carried over) |
| `data-copy` (791–793): the wired container first, then the document | **Unaffected** |
| Help: `help.follow()` (227, 2396), `[data-popup-help]` (228), `_place()` + its `close` listener per host (2222–2238), `_templateIn()` (2254–2265), `_lastKeyFor()` | **Works unchanged:** every one goes through `topHost()` or the given root. One difference to name: a level without a help of its own falls back to the first help in the document (the page's), not to the popup's below. **Decided: it shows the page's help** (owner 2026-12-30, Q7) |
| Context menu (4624): appended to the trigger's `closest('dialog')` | **Unaffected** |
| Flash and message channels (`#flash-messages`, `#messages`, children of `<body>`) | **Unaffected, and as limited as today:** under any modal dialog they are painted behind its backdrop and cannot be clicked. Two backdrops make them darker. Not part of this plan |
| Windows `_inert()` skips `DIALOG` children (1660), `all()`, `close()`'s next focus (1992) | **Unaffected** — levels are children of `<body>`; the `<body>` layer's inert pass already leaves dialogs alone |
| `html-shell-skeleton.tpl.php` 126–143 | **Unaffected** in stage 1 (it is the pattern). Stage 3 moves its markup into a partial both skeletons render |
| The bare page: `html-bare-skeleton.tpl.php` 31–33, `slot.js` 26–30 (init on the body), 55–57 (Esc) | **Changes in stage 3:** a closed pattern dialog; R1's second case; Esc respects a used key and an open layer |
| `_modal.scss` (`.be-modal`, `::backdrop`, `:has()` rules) | **Unaffected** — a level carries the same class. The second backdrop darkens the screen further. **Decided: the same look; the owner judges the doubled dark background at the hand check, a change follows only if it disturbs** (2026-12-30, Q5) |
| Member shell (`shell.js` 180–184, native dialogs), frontend | **Unaffected** — no `[data-z77-popup]` there |
| A project's own skeleton (override) | A `<dialog data-z77-popup>` root works as the pattern without a change. A non-dialog root without a pattern keeps today's behaviour |

### 4.3 Who opens a window over a popup — not exhaustive

**Audited at the start of stage 1 — the result is §4.4.** Before it, found by reading: 60 templates carry `data-window-open` without being a window themselves; which of
them are rendered INTO the popup was not traced one by one. Certain: `partials/mediaField` (content
form, slot editor), the `cell` upload's queue window (`upload.js` `openNode`, wherever a `cell` upload
stands in a popup). Candidates: the contact dialog (`ContactController/_addressCards`, `_sections`),
`MandatorController/edit`, `CustomerPicker/_field`, `CreditorPicker/_chosen`. **Stage 1 starts with
this audit** (§6), because one pattern would change its result under R1:

> a window over a popup whose own answer carries HTML (no `data-window`) AND closes that window in the
> same answer. Today the HTML lands in the popup below and the window goes — it looks like «the popup
> was re-rendered». Under R1 the HTML would open as a level above the old form.

No such answer was seen while reading, and the audit found none (§4.4).

### 4.4 The audit (2026-12-30, stage 1, read at `e7b75a61`)

By reading, not by running. Popup content = every template with a dialog header or `partials/modalActions`
and no `data-window`; checked for `data-window-open`, the partials that carry one, `windows.open` /
`openNode` in scripts and the command `open-window`.

| Popup | Window opened over it | What that window answers |
|---|---|---|
| Content form (`ContentController/edit`, through `partials/blockEditor` → `partials/mediaField`) | the media picker (`_pick`, `_pickSlot`) | itself again with `data-window`; the choice: commands and `close-modal` (this window); **asks for a popup:** `dms-adjust`, `dms-video` — the case of this plan |
| Contact dialog (`ContactController/edit` → `_addressCards`) | the address window (`editAddress`, `confirmRemoveAddress`) | itself again with `data-window`; the save: `replaceRow` of the cards below, `close-window` |
| Contact dialog (`_sections`, a contributing module's `windowUrl`) | today only the newsletter's subscriber window (`edit`, its children `confirm`, `consent`) | itself with `data-window`; commands, `close-window` / `refresh-window` |
| «Video zuordnen» (`video-assign.js` `askOverwrite()`) | «Video ersetzen» (`openNode`, content of the client) | no request of its own; the script closes it BEFORE «Übernehmen» is sent again, so that answer meets an uncovered dialog |
| Any popup with an editable help open | «Hilfe ergänzen» (the pencil in the help window) | itself with `data-window`; `close-window` + `help-addition` |

**No hit.** No method adds `close-window` / `close-modal` to an HTML answer: every closing command is on a
`fetch()` answer, and nothing calls `FetchResponse::setHtml()`. No window in the table answers HTML
without `data-window`.

**Not popups, though named as candidates in §4.3:** the mandator's edit form is no popup (the logo window
opens over the page), the customer and the creditor picker fields stand in windows (invoice, order,
creditor invoice), no `cell` upload stands in a popup.

---

## 5. Risks for the rest of the backend

| # | Risk | How it is covered |
|---|---|---|
| R-1 | A change in the popup channel breaks every dialog of every module (finance, orders, contact, content) | R2: with one level the code path is today's. The existing sections 1, 10, 11, 12 of `core-js-windows-browser` and `core-js` must stay green unchanged; the new section adds «popup open, no window, a second `show` replaces in place» as an explicit check |
| R-2 | A flow relies on «HTML under a window» (§4.3) | The audit before any code; stop and report on a hit |
| R-3 | One Esc closes two dialogs (browser close handling groups dialogs opened without a user action); a refused `cancel` is honoured only once | R6: the kernel takes the key while stacked. Browser harness with a trusted key press after a level that was opened by script, not by a click. If it cannot be made safe: fall back to option C for the DMS and report |
| R-4 | A level stays in the document or over a closed base (orphan) | R5; harness checks: after closing, one `[data-z77-popup]` in the document; closing the base closes the levels above |
| R-5 | Listeners double up (per-level binding) | Each level is bound once at creation and removed with its listeners; the document `keydown` is bound once. Harness: × asks the dirty question once |
| R-6 | A script initialises on the wrong body (`load-script` scope, `bind-upload`) | R7 + harness check with a fake script init; manual check «Video zuordnen» from the content form (its upload zone must work) |
| R-7 | The help opens in the wrong host, or stays in a removed level | `_place()`'s `close` listener moves it before the level is removed (R5 order). Harness section 10 extended by one check |
| R-8 | `.min.js` out of step | `npm run build:js -- <file>` per changed script, `tests/js-min-markers.php` with a new marker (`data-z77-popup-level` or the name the builder chooses) |
| R-9 | Two backdrops look too dark; the level looks like the base and the person loses track | Same look on purpose (owner 2026-12-30, Q5; no new control or look without a board). Judged by the owner at the hand check (§7 row 1); a lighter backdrop for a level is a one-line SCSS rule if it disturbs |
| R-12 | Stage 5: «Bild anpassen» on a picture that is already used elsewhere changes it everywhere it is shown | Decided by the owner (Q6) — the crop of the existing picture can be set anew. Not new: the Drive's ⋮ «Bild anpassen» and «Aus dem Drive» → «Übernehmen» on a picture that is already in the folder do the same today. Gated by `manage` on the document; said in the picker's help |
| R-13 | Stage 5: a duplicate answer tells an id the person may not see, or the client chooses a picture the field must not take | The id is given only after the server's checks (§6 stage 5); the choice itself is sent by the picker's own form and judged again by `pickChoose()`; the adjust actions ask `manage` again |
| R-10 | An answer of the base popup arrives while a level is open (§3.3) | Accepted and documented; no data is lost by it |
| R-11 | The bare page: a real dialog inside the iframe behaves differently (size, Esc reaching the parent) | Own stage 3 with its own harness section and hand check; stage 1 leaves the bare page as it is |

---

## 6. Stages

One builder per stage, each in its own worktree with its own `composer install`. **Every test run is
asked for first** (owner 2026-11-26). Times: `kernel` + `js` together were measured at 11 s wall
(`testing.md`, 2026-11-17); for `dms` and `content` no wall time is recorded — the builder names the
last run's time when asking.

### Stage 0 — decide and write down (no code) — written 2026-12-30

- **Done:** the owner answered §8, Q1–Q8 (2026-12-30). ADR-047 «Addendum 2026-12-30» (the rule, the
  never-built consequence; status «decided, not built»). `fetch.md` `## rules`: one rule for the
  stack, one sentence added to the WIN-002 rule; POPUP-STACK-001 and UPLOAD-RUN-001 brought in line.
- **Done 2026-12-30, before stage 1 was built:** the case in §7 walked through with the owner in six
  steps, each confirmed (see the status above), and his word on a third dialog (§8, Q9).
- Files: `docs/02-decisions/adr-047-controller-led-windows.md`, `docs/topics/fetch.md`, this plan.
- Check: `npm run docs:check`. No harness.

### Stage 1 — the kernel stack (dialog roots) — built 2026-12-30

**Built** as planned below: `core.js` «popup channel» (`root()`, `level()`, `find()`, the further dialog
`[data-z77-popup-level]`), `upload.js` (`bind-upload` through `find()`), section 17 of
`tests/core-js-windows-browser.mjs`, two markers. The audit is §4.4 (here, not in `fetch.md`). Group `js`: 144/26 in
the browser harness before the build (all 26 in section 17), all five harnesses green after it.

**Deviations from the plan, all in the kernel:**

- **Focus (R8).** «Nothing is built for it» did not hold: the button that asked for the dialog is locked
  while its request runs (busy guard) and has lost the focus when `showModal()` runs, so the browser had
  nothing to give it back to. When the focus is not in the dialog below, the window in front gets it.
- **`[data-popup-refresh]` (§4.1).** One shared variable was wrong: a further dialog's close would have reloaded
  the region that waits for the popup BELOW, and that popup's own close would have reloaded nothing. Each
  dialog keeps its own trigger.
- **Field errors.** An envelope's `fields` without a window context are marked in the further dialog when one is open;
  the document's first field of that name can stand in the form below.
- **Help (§4.2 «works unchanged»).** On a page without a help the search would have found the help of the
  popup below; a further dialog now skips helps inside other dialogs (Q7).
- **Esc** leaves an open popover its own Esc, also in a further dialog.

**Seams for the later stages:** `popup.root()` (stage 2: the dialog a script waits for); `_covered()` and
`_pattern()` in `core.js` (stage 3: a root that is no dialog, the pattern dialog).

**What stage 1 alone leaves open — do not deploy it without stage 2:** `_Z77.dms.collect` still waits for the
close of the FIRST `[data-z77-popup]`. From inside a form that is the content form, which now stays open. So after one
«Bild anpassen» or «Video zuordnen» a further one from the same open form is not asked for until the form
closes (a second upload, a second media field, pictures and films in one run). Found by reading.

**The plan as written:**


1. **Audit** §4.3: every template rendered into the popup that opens a window, and what those
   windows answer. Result as a list in `fetch.md` POPUP-STACK-001. Stop on a hit.
2. **Reproduce first:** a new section in `tests/core-js-windows-browser.mjs` — popup with a dirty
   form, a window over it, `popup.show()` — that is RED against today's code (form replaced, content
   inert under the window). This is the missing browser reproduction.
3. **Build** in `core.js`: base / top / levels (R1, R3), per-level listeners, `close` on the top
   (R4), removal and «never outlives» (R5), Esc (R6), the resolver for `load-script` and — exported —
   for `bind-upload` (R7), `popup.root()`. `upload.js`: `bind-upload` through the resolver.
4. Harness checks (same section): the base's form and its typed value are still there; a hit test
   lands in the level; Esc closes the level only and asks when dirty; `close-modal` without a context
   closes the level only, the window still stands and is live; the level is gone from the document;
   closing the base takes the level along; depth 1: a second `show` replaces in place; a window over
   the PAGE plus a popup is one dialog as before; the help follows into the level and back.
- Files: `packages/kernel/shared/res/assets/js/core.js`, `core.min.js`, `upload.js`, `upload.min.js`,
  `tests/core-js-windows-browser.mjs`, `tests/core-js.mjs` (only if its fake DOM needs the new
  attribute), `tests/js-min-markers.php`, `docs/topics/fetch.md`, `CHANGELOG.md` (Fixed).
- Harnesses: group **`js`** (`core-js`, `core-js-windows-browser`, `js-min-markers`, `app-queue`,
  `app-viewer`) — seconds, under a minute; needs Chrome or Edge. Nothing of `finance` is needed: no
  PHP changes (do not use `--changed`, it would pick the long finance harnesses, TEST-RUN-001).
- Not covered without a real backend: the DMS flow itself (stage 2's hand check).

### Stage 2 — the DMS stops assuming one popup — built 2026-12-30

**Built** as planned below: `_Z77.dms.collect` waits for `popup.root()`, the header comment says what is true, refused
rows are carried only from the popup the video window replaces. `media-pick.js` needed no change.

**Deviations from the plan:**

- **`video-assign.js` closed the form below.** §4.1 kept its two `popup.close(true)` as «the top level». After the last
  poster of a stored video the answer's `close-modal` has already closed the dialog, so the topmost popup is the
  content form, and the call closed that. Both calls now go through `shut()`: only its own dialog, only while it is
  in front.
- **The flow is tested in a browser after all.** Section 18 of `tests/core-js-windows-browser.mjs` runs the real DMS scripts
  on the real templates (`tests/support/dms-dialogs.php`); the answers are stand-ins with the commands of the PHP actions.
  Against the scripts before the change 10 of its checks were red.
- **Runs 2026-12-30:** group `dms` 29/29 green, group `js` green three times in a row; one earlier `js` run had the known rare red of
  UPLOAD-ORDER-001 (section 8).

**Checked, nothing to change:** `drive.js`, `chunk-upload.js`, `chunk-download.js`, `upload-poster.js`, `media-field.js` and the templates look for no
popup. The six `[data-z77-popup-body]` in PHP (`DriveControllerTrait` 3, `ImageAdjustTrait` 1, `VideoAssignTrait` 2) are resolved by the kernel to the dialog in front.

**A dialog closed while its «Übernehmen» runs (owner 2026-12-30: way (a), the DMS only, no request context):** the late
answer's `close-modal` closed the popup in front, by then the content form, without a question. Changed in the three PHP places:
the picture's answer over a picker names its dialog (`dms-adjust-close {id}`); the two video answers name no closing, because
`video-assign.js` sends «Übernehmen» itself and closes its own window on the answer (`shut()`); a new video has no id yet that a
command could name. The Drive's answers keep `close-modal`. Section 18: picture and film with a delayed answer, 4 checks red
before, green after; over a page and in the Drive unchanged (green before and after).

**A dialog that arrives after its picker was closed (owner 2026-12-30: it is shown only while its picker still stands; same for
«Video zuordnen»):** no window covers the form any more, so by R1 the answer replaced the form. `image-adjust.js` now fetches these
dialogs itself (`_Z77.dms.load`) and judges on arrival: picker gone → nothing opens; another dialog or form in front → it waits
for its close. The next picture of a queue is no HTML answer any more but the command `dms-adjust-next {id, url}` (picker and
Drive); «Nächstes Bild», «Bildtyp» and the redrawn video window follow the same rule. `dms-video` carries the picker's `region`.
Section 18: 15 checks red against the scripts before (four more only because the stand-in server sends the new command), green
after. What the person sees: `documents.md` POPUP-STACK-001.

**Not closable in the DMS, left:** in the Drive a slow answer of its own forms (a re-rendered «Bearbeiten», a `close-modal`) still
goes to the popup in front, i.e. to another Drive form opened meanwhile. That is the kernel's general property (§3.3).

**The plan as written:**


- `image-adjust.js`: `_Z77.dms.collect` waits for the `close` of `popup.root()`; the comment in
  line 26 corrected. `video-assign.js`: the carried rows from the top root only. No PHP change
  expected (`close-modal`, `dms-adjusted`, `refresh-region` keep their meaning); if the hand check
  shows otherwise, report before changing an answer.
- Files: `packages/module-dms/res/assets/js/documents/image-adjust.js`, `video-assign.js`, their
  `.min.js`, `tests/js-min-markers.php`, `docs/topics/documents.md`, `CHANGELOG.md`.
- Harnesses: `dms-image-adjust`, `dms-media-picker`, `dms-video-assign`, `js-min-markers` while
  building; group **`dms`** once before the commit (29 harnesses; time: ask with the last run's
  figure). These are PHP harnesses — they check answers and markers, not the scripts' behaviour.
- **Not covered without a browser:** the whole flow picker → upload → «Bild anpassen» → choice. Hand
  check §7, rows 1–8.

### Stage 3 — the bare page (the website's page editor) — built 2026-12-30

**Built** as planned below: `partials/popupDialog` rendered by both skeletons (the shell's output is unchanged), in the bare page as
the closed `[data-z77-popup-pattern]`; `_covered()` and `_pattern()` in `core.js` know the root that is no dialog; `slot.js` closes the
editor only when nothing stands above the form. No second mechanism. Section 19 of `tests/core-js-windows-browser.mjs` drives the real
`content-edit.js`, bare skeleton, `slot.js` and DMS scripts in the iframe with trusted input (the slot form and the answers are
stand-ins): 19 of its checks red against the code before, green after.

**Deviations from the plan:**

- **`slot.js` listens on `window`.** On `document` its listener is registered before core.js's and would run first, so
  `defaultPrevented` would never be set. It also leaves the editor open while a popover is open.
- **`dms.css` on the page editor (`ContentController::slotAction`), not in the plan.** «Bild anpassen» and «Video zuordnen» have their look only
  there; without it the comparison and the crop frame do not show. The backend's content form had the same gap.
  Later the same day both dialogs moved into the backend's `base.css` and this line was removed (`content.md` CE-ADJUST-CSS-001).
- **The focus after the further dialog closes** goes to the window in front here too; the check had to know the bare page.

**Found, not built** (`content.md` CE-SLOT-ESC-001): the editor's own × lies exactly over the picker's ×, and an Esc pressed with
the focus outside the frame closes the whole editor. Both are in the website's script `content-edit.js`. Fixed 2026-12-31.


**Fixed as its own stage, built now** (owner 2026-12-30, Q3: the iframe page editor is corrected
now, not later) — after stages 1 and 2.

- The popup dialog's markup moves into ONE partial of module-backend that both skeletons render: the
  shell as its popup root (unchanged output), the bare page as a closed **pattern** dialog (marked as
  pattern, not as a root). `core.js`: R1's second case (root is no dialog, a window in the `<body>`
  layer), the pattern as chrome source. `slot.js`: Esc does nothing when the key was already used
  (`e.defaultPrevented`) or a window or a level is open.
- Files: `packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php`,
  `html-bare-skeleton.tpl.php`, a new `partials/popupDialog.tpl.php`, `core.js` + `.min.js`,
  `packages/module-backend/res/assets/js/content/slot.js` + `.min.js`,
  `tests/core-js-windows-browser.mjs` (section 3 extended), `tests/js-min-markers.php`,
  `docs/topics/fetch.md`, `content.md`, `CHANGELOG.md`.
- Harnesses: group **`js`** (seconds), `backend-shell-browser` (the shell skeleton's
  output), group **`content`** once (7 harnesses, `content-page-editor` among them; time: ask).
- **Not covered without a browser inside a real site:** the iframe (the parent's own Esc and ×, the
  dialog's size inside the frame). Hand check §7, rows 9–10.

### Stage 4 — three display fixes of the upload component (separate) — built 2026-12-30

**Built** in `upload.js`: `_settled()` is the one notion for bar, count and pending; `this.run` holds the rows added since the last
announcement, and bar, count, flash, closing line and the command filter go by it. The closing line is `[data-upload-closing]` in the
summary of `partials/upload`.

**What the line says:** nothing stored → «Nichts Neues hochgeladen: » and the parts; something stored → the parts alone. Parts, only those
that occur: «1 hochgeladen», «1 schon vorhanden», «1 nicht überschrieben», «1 abgebrochen», «1 nicht gespeichert». It stands only when a file was
already there, not overwritten or cancelled; after a plain success the flash and the rows say it, after a refusal its lasting flash and its row.

**Deviations from the plan:**

- «Nein» to «Überschreiben?» is «nicht überschrieben», not «schon vorhanden»: another file has the name.
- Where the line is not on the screen (the `cell` window closed during the run) an info flash carries its text.
- A run of refused files alone left the zone dimmed (`is-busy` was set after its end) — corrected with it.
- One file at a time: choosing the next one relabelled an earlier duplicate «abgebrochen» — `cancel()` now leaves every ended row alone.
- (c) in the Drive: a clean run after a refused one now closes the dialog (`close-modal` runs), the old refused row goes with it.
- An own harness, `tests/upload-run-browser.mjs` (group `js`), instead of checks in `core-js-windows-browser`: 21 checks, 15 red before.
  Not covered: the real picker and Drive (the commands are probes) — hand check §7, rows 11–13.
- The help of picker and Drive does not describe the bar: no change.

**The seam for stage 5:** `settle()`, the `duplicate` branch: `this.keepCommands(answer.commands)` BEFORE its `finish()` (as in the success
branch: the last file's `finish()` reaches `done()`). `done()` needs no change: a duplicate is no refusal, so its commands run. The line stays true.

**The plan as written** (line numbers of the code before):


All three verified in `upload.js`:

- **(a) Bar and text disagree after a cancel.** `paint()` (810–825): the bar adds the full size only
  for `done` / `error` / `skipped` (813) and takes `item.loaded` for a cancelled row, while the text
  counts every row that is not waiting, running or asking (817) — so a cancelled row gives «2 von 2»
  with the bar short of the end. Fix: ONE notion of «settled» for both; a cancelled row counts full.
- **(b) Nothing new stored, and only a flash says so.** `done()` (842–853): with no refusal the flash
  is `js.upload.flashMany` with the count of `done` rows — «0 Dateien hochgeladen» when every file was
  a duplicate or was cancelled — and a success flash goes after 5 s (`core.js` flash,
  `AUTO_DISMISS_MS`). Fix: a lasting closing line in the summary beside the bar, written as text,
  e.g. «Nichts Neues hochgeladen: 1 schon vorhanden, 1 abgebrochen»; no «0 Dateien» flash. A new
  element in `partials/upload` (the summary moves into the `cell` shape's window with it) and new
  keys in `kernel/shared/res/i18n/{de,en,fr}.json`.
- **(c) A refusal of an earlier run still counts.** `done()` counts `ok` and `failed` over
  `this.items` (842–843), and with `failed > 0` only `always` commands and safe `replace-html` run
  (867–873). `items` is emptied only by `reset()`, which runs only for the `cell` shape with its
  window (448, 307–311). In a `drop` upload — the picker's (`MediaPickerTrait` 470), the Drive's, the
  video window's — one refused file therefore makes every later run in the same open form lose
  `dms-adjust` and `dms-pick-fresh`: no «Bild anpassen», no automatic choice. **Narrower than
  stated:** the `cell` shape is not affected. Fix: count, announce and filter by the rows of the
  CURRENT run (the rows added since the last announcement); the old rows stay listed and readable.
  The same over-count makes the flash say «3 Dateien hochgeladen» for a run of one, and the bar's
  total spans all runs — both fall with the same fix.
- **Decided 2026-12-30 (Q6), built in stage 5:** what the picker does with a duplicate. Stage 4
  keeps the row's text «identisch, schon vorhanden» and adds only the closing line of (b).
- Files: `packages/kernel/shared/res/assets/js/upload.js`, `upload.min.js`,
  `packages/kernel/shared/res/view/templates/partials/upload.tpl.php`, the three i18n files,
  `packages/kernel/shared/res/scss/components/_upload.scss` (the line), `tests/js-min-markers.php`, `docs/topics/fetch.md`, `CHANGELOG.md`.
- Harnesses: `upload-component`, `js-min-markers`; group **`js`**. `upload.js` has no harness for its
  behaviour (the PHP harness checks the partial and the policy). If the browser harness's fixture
  server can answer a POST, three checks go into `core-js-windows-browser`; else these stay with the
  hand check §7, rows 11–13.

### Stage 5 — the picker chooses a picture that is already there (owner 2026-12-30, Q6) — built 2026-12-30

**Built** as planned below, points 1 to 6: `DuplicateUploadException::$documentId`; `storeUpload()` takes the closure `$duplicate`;
`MediaSlotTrait::pickExisting()` answers with the commands of a fresh upload, `pickExistingRefusal()` judges first; `upload.js` keeps a duplicate's commands.

**Deviations from the plan:**

- **Switch on, but no `manage` on the existing picture** (a colleague's): nothing is chosen and the row says why, «Das vorhandene Bild darfst du
  nicht anpassen. Ein Klick darauf wählt es, wie es ist.» Point 4 had it chosen without «Bild anpassen»: the picker would close and the person
  would not learn why the crop could not be set. With the switch off it is chosen. A picture that cannot be adjusted by anyone is chosen at
  once, as a fresh one is.
- **A failed check says why** under the row (`data.reason`, text), not only `duplicate {name}`: «Das vorhandene Bild ist hier nicht wählbar: …» with the reason of
  its tile. No id, no command, the picker stays.
- **The sentence about other places stands in the dialog**, not only in the help (point 7): «Dieses Bild war schon im Ordner. Was du hier änderst, gilt
  überall, wo es verwendet wird.» It is a consequence read before the click (`backend-screen.md` §5, warnings), and the help would have to be
  opened to see it. Only at a picture that was there: `dms-adjust {known: true}` → `&known=<ids>` in the dialog's address, carried through the queue; it is
  presentation, no gate reads it.
- **The read check cannot fail today:** rights add up (`AclService`), so `write` on the folder includes `read` on everything in it; an ACL of the
  document cannot take it away, as point 3 assumed. The check stays; it is tested on the method, not over HTTP.

**Several files in one run:** every duplicate that may be used counts like a fresh upload: one element → chosen, several → nothing. A duplicate that is
refused does not count, so one fresh picture beside it is chosen, as before.

**Unchanged:** a film (its own window; at the picture upload the plain answer), a picker without a slot, the Drive's upload and its
`chunk-finish`, «Aus dem Drive».

**Tests:** `dms-media-picker` (J, K, L; 11 checks red before), `upload-run-browser` D (the real scripts and templates against stand-in answers; 8 red before),
`dms-chunked-upload` (H), `upload-component`. **Not seen on a real installation:** hand check §7, rows 14–15.

**The plan as written:**


**The decision.** A picture uploaded in the picker that is already in the folder (a duplicate) is
chosen into the field; with «Bilder einzeln anpassen» switched on, «Bild anpassen» opens for it
first. The owner's reason: «es sollte ja überschrieben werden können» — the crop of the existing
picture can be set anew. The assistant had recommended choosing without opening «Bild anpassen» by
itself, because adjusting changes a picture that may be used elsewhere; the owner decided otherwise.

**What the code does today** (read at `c38f1729`):

- A duplicate is: the folder holds a live document with the same original name AND the same
  checksum (`UploadService::store()` 351–362, `findLiveByName()` 459). The same bytes under another
  name are no duplicate; they are stored as a new document.
- `DuplicateUploadException` carries only a message (`Services/DuplicateUploadException.php`, an
  empty class); the existing document is at hand where it is thrown (`$existing`, 351) and is lost
  there.
- `DriveControllerTrait::storeUpload()` 620–621 answers `duplicate {name}` — no id, no commands.
  It is shared by the Drive's `uploadAction()` and the picker's `pickUploadAction()`
  (`MediaPickerTrait` 128, 165).
- The chunked path: `ChunkedUploadTrait::chunkAnswer()` 235–237 answers `duplicate` with the message
  only. It is reached by `chunk-finish`, which only the Drive has. **The picker never gets there:**
  its chunked wire takes films alone and stages them (`MediaVideoTrait::pickVideoTransport()`
  295–303: `only` = `.mp4`, `finish` = `chunk-stage`); a picture in the picker always goes through
  `pick-upload`. A staged film is not stored yet, so no duplicate is judged for it.
- `upload.js` `settle()` 707–708: a `duplicate` answer finishes its row as `skipped` and its
  commands are **not kept** (`keepCommands()` runs only for `error` and success) — a duplicate
  answer cannot ask for anything today.
- `adjustCommand()` (`DriveControllerTrait` 305–314) gives `dms-adjust` only when
  `SaveService::adjustRequested($id)` is set, and that is set only by a save (`SaveService` 1606–
  1608). For a duplicate nothing is saved, so the helper answers null as it stands.
- «Aus dem Drive» → «Übernehmen» already does what was decided: `UploadService::copyFrom()` 239–242
  returns the document of the slot that has the same checksum instead of a copy, and
  `pickCopyAction()` (`MediaSlotTrait` 89–99) then answers `dms-pick-fresh` + `dms-adjust` for it
  when `ImageAdjustService::offers()` says yes. The upload follows that path.
- The automatic choice exists only in a picker with a slot (`withFreshCommand()` only when
  `$state['slot'] !== null`, `MediaPickerTrait` 181). A picker without a slot never chooses by
  itself; there a duplicate stays a hint, as today.

**What is built.**

1. **The exception carries the document.** `DuplicateUploadException` gets the existing document's
   id (a constructor argument, read-only); `UploadService::store()` passes `$existing->getId()`.
   Both `save()` and `saveAssembled()` go through `store()`, so the chunked path carries it too.
2. **`storeUpload()` takes an optional answer for a duplicate** (a closure, like `$success`).
   Without one: `duplicate {name}` as today — the Drive's upload and its `chunk-finish` answer stay
   as they are (no field to fill there; the id is not put into an answer that does not use it).
3. **The picker's answer for a duplicate, slot pickers only.** Before the id leaves the server:
   - the person may read the document — `readableDoc($id)` (a folder-write holder may be denied a
     document by its own ACL);
   - it lies in the slot folder, has one of its types, and is delivered as the field asks —
     `MediaField::refusal($id, ['slot' => …, 'public' => …])` (144–170), the check `pickChoose()`
     applies to a clicked tile;
   - any check fails → `duplicate {name}` as today, no id, no command.
   All pass → `duplicate {name, id}` with the grid on the page that holds the document (marked, as
   after an upload) and `dms-pick-fresh {region, id, adjust}`.
4. **«Bild anpassen» for it.** `adjust` is true, and `dms-adjust` is added, only when the request
   carries `adjust_each` (the switch) AND `ImageAdjustService::offers($existing)` holds — the folder
   has an image type and the person has `manage` on the document (`ImageAdjustService` 82–85). That
   is the right every adjust action demands again (`ImageAdjustTrait` 29, `adjustQueue()` 309–318).
   The decision is taken for the duplicate path on its own — `adjustCommand()` is not bent, because
   its `adjustRequested` mark belongs to a save. Without `manage`: chosen, no «Bild anpassen».
5. **`upload.js` keeps a duplicate answer's commands** (`settle()`, the `duplicate` branch calls
   `keepCommands()`); they run at the end of the run like a success's. An endpoint that sends none
   (the Drive) behaves as before. `media-pick.js` needs no change: `dms-pick-fresh` and
   `dms-adjusted` already choose the only element of a run, at once or after its dialog; several
   files in one run choose nothing (a click does), duplicates included.
6. **Nothing the client sends is trusted** (Rule 7): the choice is the picker's own form, judged by
   `pickChoose()` (199–220); «Bild anpassen» is fetched and applied through the adjust actions with
   their own gates. The checks of point 3 only keep the answer from naming a document it should not.
7. **Texts.** The row of a chosen duplicate keeps «identisch, schon vorhanden»; stage 4's closing
   line stays true («nichts Neues hochgeladen»). The picker's help (`pick.help`) gets the sentence
   that an existing picture is taken and that adjusting it changes it wherever it is shown — on the
   screen no hint (Rule 8).

- **Depends on:** stage 1 and 2 («Bild anpassen» above the picker from a form), stage 4 (c) (a
  refusal of an earlier run must not swallow the commands) — therefore last.
- Files: `packages/module-dms/src/Services/DuplicateUploadException.php`, `UploadService.php`,
  `packages/module-dms/src/Ui/DriveControllerTrait.php` (`storeUpload()`), `MediaPickerTrait.php`
  (`pickUploadAction()`), `packages/module-dms/res/view/templates/Documents/DriveController/pick.help.tpl.php`,
  `packages/kernel/shared/res/assets/js/upload.js`, `upload.min.js`, `tests/dms-media-picker.php`,
  `tests/upload-component.php`, `tests/js-min-markers.php` (only if a marker changes),
  `docs/topics/documents.md`, `fetch.md`, `CHANGELOG.md`.
- Harnesses: `dms-media-picker` (new checks: a duplicate in a slot answers the id and the commands;
  not readable / not of the slot's types / no `manage` → no id resp. no `dms-adjust`; the Drive's
  duplicate answer unchanged), `dms-image-adjust`, `dms-chunked-upload`, `upload-component`,
  `js-min-markers` while building; group **`dms`** once before the commit, group **`js`** for
  `upload.js`. Time: ask with the last run's figure.
- **Not covered without a browser:** the run in the picker itself. Hand check §7, rows 14–15.

---

## 7. The case, step by step — say if wrong — and the hand check

The owner's case: a page of a project in the backend, «Inhalte», an entry with a picture.

| # | What | Where to click | What to expect |
|---|---|---|---|
| 1 | The form stays | Inhalte → an entry → change a text, do NOT save → at the picture «Auswählen …» → upload one picture with «Bilder einzeln anpassen» on | «Bild anpassen» stands in front, usable. Behind it the picker, behind that the form |
| 2 | Choice into the field | In «Bild anpassen»: «Übernehmen» | «Bild anpassen» goes, the picker chooses the picture and goes, the form is back with the picture in the field AND the changed text still there. Then «Speichern» stores both |
| 3 | Esc, one layer per press | As 1, then Esc | Only «Bild anpassen» goes (it asks first when something was changed in it). Second Esc: the picker. Third: the form asks «Ungespeicherte Änderungen verwerfen?» |
| 4 | Esc after waiting | As 1 with a large picture; do not touch anything until «Bild anpassen» stands; then Esc once | Only «Bild anpassen» goes — picker and form stay |
| 5 | «Aus dem Drive» | In the picker «Aus dem Drive» → a picture → «Übernehmen» | As 1 and 2 |
| 6 | Several pictures | Upload three pictures | «Bild anpassen» «1 von 3» … «3 von 3»; afterwards the picker stays open, nothing chosen (a click chooses) |
| 7 | Video | A field that takes a video → upload an MP4 | «Video zuordnen» in front; its own upload zone takes a further file; «Übernehmen» → the video stands in the field, the form's other input intact |
| 8 | Unchanged elsewhere | Dokumente (Drive): upload a picture into an image folder; Kontakte: open a contact, change, ×; an order window: customer picker, article picker; Finanzen: one journal entry window with a confirm | Exactly as before |
| 9 | Website page editor | On the website, logged in as editor: pencil → the editor → as rows 1–2 | As rows 1–2, inside the editor frame |
| 10 | Esc in the editor frame | As 9 with the picker open: Esc | Only the picker goes; the editor stays |
| 11 | Upload: cancel | In the picker upload two large files, cancel one | The bar runs to the end when both rows are settled; text «2 von 2» |
| 12 | Upload: nothing new | Dokumente (Drive): upload a picture that is already in the folder | A lasting line beside the bar says so; no «0 Dateien hochgeladen» |
| 13 | Upload: after a refusal | Upload a file that is refused (wrong type), then, without closing the picker, a good picture | «Bild anpassen» opens and the picture is chosen; the refused row stays readable |
| 14 | Duplicate in the picker, switch off | Inhalte → an entry → at the picture «Auswählen …» → «Bilder einzeln anpassen» off → upload a picture that is already in this folder | The row says «identisch, schon vorhanden»; the existing picture stands in the field, the picker goes; no second copy in the folder |
| 15 | Duplicate in the picker, switch on | As 14 with «Bilder einzeln anpassen» on | «Bild anpassen» opens for the existing picture; «Übernehmen» sets its crop anew and the picture stands in the field. The new crop shows wherever this picture is used |

Rows 1–8 after stages 1–2, rows 9–10 after stage 3, rows 11–13 after stage 4, rows 14–15 after
stage 5. Row 1 is also where the owner judges the doubled dark background (Q5).

---

## 8. Owner decisions of 2026-12-30

| # | Question | Decided 2026-12-30 |
|---|---|---|
| Q1 | Which way: **A** a second dialog on top (kernel, for all modules), **B** «Bild anpassen» / «Video zuordnen» as windows, **C** no «Bild anpassen» from inside a form, **D** the content form as a window? | **A.** The kernel opens a second modal dialog on top, only when a window stands over the popup in use; without such a window today's path stays unchanged (§3.2) |
| Q2 | May ADR-047 get an addendum for it? | **Yes.** Written: ADR-047 «Addendum 2026-12-30» (§2.3) |
| Q3 | Is the website's page editor (iframe) part of this plan, or later? | **Now, as its own stage** (stage 3) |
| Q4 | Esc closes one layer per press — first «Bild anpassen», then the picker, then the form? | **Yes.** One layer per press (R6) |
| Q5 | A second dialog looks like the first, and the screen behind gets darker twice. | **The same look.** The owner judges the doubled dark background at the hand check; a change follows only if it disturbs (R-9, §7 row 1) |
| Q6 | The picker and a picture that is already in the folder (duplicate): only say so, or choose the existing picture for the field? | **Choose it, and with «Bilder einzeln anpassen» on, «Bild anpassen» opens for it.** The owner: «es sollte ja überschrieben werden können» — the crop of the existing picture can be set anew. The assistant had recommended choosing without opening «Bild anpassen» by itself, because adjusting changes a picture that may be used elsewhere; the owner decided otherwise. Built in stage 5 |
| Q7 | A level without a help of its own shows the PAGE's help, not that of the form below. | **Yes.** It shows the page's help (§4.2) |
| Q8 | The reproduction: a red browser-harness section, or by hand first? | **The red harness section is enough**; no hand reproduction first (stage 1, step 2) |
| Q9 | Q1 decided the SECOND dialog. If a window ever stands over that second dialog and asks for a popup: does a third open by the same rule, or is two the end? No screen does this today (§3.3) | **The same rule, no fixed upper limit.** When a window stands over the second dialog, a third opens on top |

---

## 9. Not in this plan

- A request context for popups (§3.3).
- Flash and message channels above a modal dialog (§4.2) — a limit that exists today.
- UPLOAD-ORDER-001 (answers overtaking each other) — untouched.
- Turning further popups into windows (ADR-047 addendum 2026-10-10) — goes on by its own list.
