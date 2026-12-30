# ADR-047 — Controller-led windows: open a record, save it, update what shows it — without a page load

**Status:** `[APPROVED]` — approved by the owner 2026-09-29 («flexibility is asked for, the controller steers it»)
**Date:** 2026-09-29
**Builds on:** [ADR-003](adr-003-controller-response-objects.md) (typed responses),
`fetch.md` (envelope, commands, POPUP-CLOSE-001, FETCH-REGION-001)

---

## Context

A backend screen still reloads as a whole too often. The journal (FIN-JOURNAL-CAPTURE-001)
showed it first: a click on an entry's text opens its detail as a full page, and the capture
form above the list is gone. Order processing (P3/P4) will need the same thing everywhere: a
customer opened from an order, its address opened from the customer, a line edited in place,
and the order's totals recalculated after every save.

Pieces exist, each on its own:

- `data-fetch-get` opens ONE popup — there is exactly one `<dialog>`;
- a save answers with an envelope of commands (`replace-html`, `update-fields`, `close-modal`);
- a fetch region reloads one part of a page (FETCH-REGION-001).

Two things are missing:

- **more than one window at a time**: a customer and, next to it, that customer's address;
- **knowing where the window came from**: the same detail is opened from the journal, from an
  account statement and from an order, and each needs a different update after the save.

The owner's model (2026-09-29): **the UI controller is the master of the display** (MVC):

> I click a button → the controller assembles the data and delivers the partial → core.js shows
> it as a popup → the controller tells the form where to send it back → save → the data reach
> the controller action → validation → flush → a response with the changed data → core.js
> updates according to the controller's instructions and values.

## Decision

A framework standard, **WIN**, in five parts.

### 1. The controller leads

It renders the window's content (a partial, fetch mode — the fetch skeleton, `main` only), names
the form's target, and after the save it answers with **instructions and values**. `core.js`
carries them out and decides nothing about content. No page region subscribes to events on its
own; nothing updates unless a controller said so.

### 2. The origin travels with the request

A trigger says where it stands: `data-origin="<name>"` (the page region or the window it sits
in). `core.js` sends it with the GET; the controller writes it into the form it renders (hidden
`_origin`); the save action reads it back and answers for THAT origin — the journal list gets
its row replaced, an account statement its balance, an order its totals. One action serves
every place it is opened from, and it knows which one it is serving.

### 3. A window's identity is MASK + ENTITY + ID

A window declares what it edits: `data-window="<mask>"` and `data-window-entity="<entity>:<id>"`
(e.g. `customer-master` / `customer:42`).

- The same mask on the same record opens **once**: a second click brings the open window to the
  front.
- The same record may be open in **two different masks** at the same time (customer 42:
  master data and conditions) — **on one condition: a field that can be changed must not be in
  both.** Otherwise two windows overwrite the same value.
- The condition is **checked, not only documented**: on opening, `core.js` compares the new
  window's form field names with the open windows of the same entity. On an overlap the new
  window does not open, the open one comes to the front, and a message names the field. A
  developer's mistake shows at once, not as a lost input.

### 4. Several windows; placement is presentation

Any number of windows may be open. A window can open another (the customer's «Adresse»
button). **Where they appear — side by side, on top of each other, later draggable — is CSS
and a little presentation JavaScript; it is not part of this contract** and changes nothing in
the flow of parts 1–3. On a phone they lie on top of each other with a way back.

- The page behind is inert and dimmed while a window is open (as today). The windows among
  themselves stay usable.
- Closing a window closes the windows opened FROM it (the customer takes its address along);
  a child can be closed alone.
- Closing stays explicit — × or Esc, never a backdrop click (POPUP-CLOSE-001).

### 5. The answer vocabulary

The existing envelope commands, made origin-aware, plus a few:

| Command | Does |
|---|---|
| `replace-html` / `update-html` / `update-fields` | as today — the target is resolved INSIDE the origin (page region or window) when one is given |
| `refresh-region` | reloads a fetch region by its own URL (FETCH-REGION-001) |
| `close-window` | closes the window the save came from (and its children) |
| `open-window` | opens a further window (e.g. «saved — now the address») |

Plain values for recalculated fields (totals, VAT) travel as `update-fields`; the controller
computes, `core.js` writes them.

## Reasoning

- **The controller is the one place that knows the data AND the view** — MVC as the owner
  describes it. A subscription model (regions listening for «customer changed») was proposed
  and rejected: it moves decisions into markup, where nobody finds them.
- **The origin is what makes one action reusable.** Without it the save action either guesses
  or grows one branch per page that might open it.
- **Mask + entity + id is the real identity.** The owner allows two masks per record; the field
  rule keeps that safe, and checking it in `core.js` costs one comparison per open.
- **Placement outside the contract** keeps the door open (side by side today, draggable
  tomorrow) without touching a controller.

## Consequences

- `core.js`: a window manager replaces the single `<dialog>` — open / focus / close with
  children, the identity and field-overlap check, the origin on requests, origin-scoped command
  targets, the new commands. The contract is data attributes only (module-agnostic, Rule 8);
  JavaScript is justified by Rule 7: fetching and swapping content is not CSS.
- Controllers: a window action renders a partial, writes `_origin` into its form, and answers a
  save with commands for that origin. A thin helper on the fetch response keeps it one line
  per instruction.
- Existing popups keep working: a `data-fetch-get` without `data-window` is a window without an
  identity (no uniqueness check), the single-popup behaviour is the special case of one window.
  _(Never built this way — the shared popup stayed beside the windows; see the addendum
  2026-12-30.)_
- First users: the journal entry detail as a window (FIN-JOURNAL-CAPTURE-001, owner
  2026-09-29) — built the same day (`fetch.md` WIN-001); then order processing.
- Addition 2026-09-29 ([ADR-048](adr-048-help-service.md) part 5): the WIDTH is the
  controller's — `data-window-width` on the content root (the owner: «der Controller weiss,
  wie gross das Fenster sein soll»).
- Tests: the identity and overlap rule, origin round trip, close-with-children — in the shared
  JS harness and per module in PHP (the controller's answer for an origin).

## Decided with the owner (2026-09-29) — no rule, the controller steers

- **Read first or edit at once** — there is no rule; it depends on the situation, and the
  controller decides per window: it renders a read view with «Bearbeiten» (a further GET into
  the same window) or the edit form directly.
- **Closing with unsaved changes** _(replaced by the addendum 2026-12-08: the dirty form is the
  standard; the mark below stays only for the controller's own question)_ — also the
  controller's call, per window: it may mark the
  window so that closing asks first (`data-window-confirm-close="<question>"`); without the mark
  the window closes. What no controller can reach: a closed browser tab — then everything is
  gone, by the nature of the web, and no `beforeunload` trick is attempted.
- The motto for the whole standard: **flexibility — the controller steers, and we program the
  controller.** The framework offers the mechanics; which of them a screen uses is decided in
  its controller, not fixed in `core.js`.

## Addendum 2026-10-10 — a window or a modal is the default; a page only where a reload is needed (owner decision)

The owner, 2026-10-10: «wenn immer möglich soll ein Fetch-Modal aufgehen, nur dort, wo ein Reload
zwingend nötig ist, kann eine eigene Seite angezeigt werden». The review of the same day
(`docs/03-development/forms-actions-review-2026-10-10.md`) found 9 edits that open as a page while
the journal does the same thing in a window, and 12 backend controllers (33 call sites) that
answer a one-row save with `reload` — the page comes back, the scroll position, the open tree and
the filter do not.

**Rule.** An edit, a confirm, a small action opens as a controller-led window (this ADR) or a
fetch modal and answers with commands that change what changed — `replace-html` of the row or
pane, `update-fields`, `remove-element`, `close-window` / `close-modal`, `refresh-region`. A
page of its own, and a `reload` as the answer, are reserved for the case where the page behind
genuinely has to be rebuilt: the navigation tree changed (the shell's rail), a setting that
redraws the shell (palette, language, sign-in), a bulk operation whose result IS a new list.
«It was simpler» is not that case.

**What makes the right answer the short one.** A small `FetchResponse` helper names the row of an
entity («replace the row of `invoice:42`, close the window») so the in-place answer is one line —
`NavigationController` already answers this way by hand and is the template; the DMS answers pane
`replace-html` throughout. The 12 controllers switch as they are touched, the three per-row page
POSTs of the bank-import detail with them.

**The recipe for a page that becomes a window** is the journal's (`JournalControllerTrait`
`'window' => isFetch()`, `_origin` in the form, `open-window` + `refresh-region` as the save's
answer) — the invoice editor, the payment form and the two invoice confirms follow it first.

**Built 2026-10-10 (the same day):** `FetchResponse::replaceRow / removeRow / insertRow` on
`data-entity="<entity>:<id>"` / `data-entity-list` (`fetch.md` FETCH-ROW-001); `core.js` wires
the HTML a command inserts and keeps the keyboard focus across a `replace-html` — before that,
a replaced row arrived dead, which is the real reason every controller answered `reload`;
`close-modal` also closes a native page `<dialog>` (the member shell). Switched to in-place
answers: Content (delete, variant edit, three creates), MetaData, NavigationAlias, Navigation
(delete), Translation, Backup, E-Mail settings, form log, Import (plan section), Jobs, Stats
(flash only), backend users, VAT, contact, address types, accounts, the debtor popups, the
bank-import rows, the member devices / Konto. Windows: invoice editor, credit note, payment,
payment delete (`debtor.md` DEBTOR-WIN-001). `reload` stays, each with a code comment naming
the reason: live content save, navigation create (tree position + drag & drop), translation
new / renamed key (sorted list), publish / restore (list changes shape), fiscal years, account
group move, KMU fill, import start / apply / discard. Open: `confirmFinalize` as a window
(DEBTOR-WIN-002), count badges beside the lists do not follow an inserted row.

## Addendum 2026-12-08 — unsaved changes: the dirty form is the standard (owner)

The owner accepted the audit's recommendation D3 («D1 bis D5 ja, wie empfohlen»): **a window or
dialog asks «Ungespeicherte Änderungen verwerfen?» only after a real change — every window and
every dialog with a save form**, a new record too; untouched it closes at once; a short confirm
never asks ([`backend-screen.md`](../01-handbook/backend-screen.md) §4).

- This **replaces** the point «Closing with unsaved changes — also the controller's call» of
  «Decided with the owner (2026-09-29)» as the way to ask: the standard is the dirty form — the
  save form opts in with `data-dirty="clean"` and core.js compares it with the state it was loaded
  with (`fetch.md` «dirty forms», DIRTY-NEW-001). A screen does not choose per window whether
  unsaved changes are asked about.
- `data-window-confirm-close="<question>"` **stays only as the controller's own question** — a
  question that is not «unsaved changes» (none exists: no template uses the mark on 2026-12-08).
  When both are present, the controller's question is asked and the dirty question is not
  (`windows.close()`).
- The rollout is in stages — the shared popup learns the question, the large contact dialog first,
  then the remaining save forms by module (`fetch.md` `## pending`).
- Unchanged: a closed browser tab loses everything; no `beforeunload` trick.

## Addendum 2026-12-30 — a popup above a window above a popup: a second dialog on top (owner)

**Decided by the owner 2026-12-30; the kernel part built the same day (stage 1).** Plan and stages:
[`popup-stack-bauplan.md`](../03-development/popup-stack-bauplan.md); the defect it answers and what is
still open: `fetch.md` POPUP-STACK-001. Not built yet: the DMS scripts that assume one popup (stage 2) and
the bare page of the website's page editor (stage 3).

*Context.* A popup is the page's shared modal `<dialog>`. Since WIN-002 (2026-11-11) a window opened
while the popup is open stands in a layer INSIDE that dialog, and the popup's content is inert
behind it. An HTML answer that is not window content still goes to that one popup: it replaces the
form under the window, without the unsaved-changes question, and the new content is covered and
cannot be used. First seen: a content form (popup) → the media picker (window) → «Bild anpassen»
(popup).

*What this ADR said and what was built.* The Consequences above say «a window manager replaces the
single `<dialog>` … the single-popup behaviour is the special case of one window». That was never
built: the shared popup stayed beside the windows, and `core.js` relies on it (an HTML answer
without `data-window` is a popup). This addendum records the state as it is — one popup root in the
skeleton, windows beside it — and adds the one missing case. The Context line «there is exactly one
`<dialog>`» now reads: one popup root, and a second dialog on demand.

**The rule.**

1. **When a second dialog opens.** A popup always opens above what is on the screen. When an HTML
   answer asks for a popup while the popup in use is **covered** — it is open and a window stands
   over it — the kernel opens a second modal dialog on top and writes the answer into that one.
2. **What stays untouched.** The popup below keeps its content, its form values, its dirty state and
   its window. Nothing asks the unsaved-changes question for it, because nothing drops it. Without a
   window over the popup, nothing changes at all: the answer is written into the popup as before
   (a form re-rendered with its errors, the next step of a dialog). Every screen that never opens a
   window over a popup behaves as before.
3. **Which dialog acts.** Everything that means «the popup» means the topmost dialog:
   - `popup.show` — the topmost dialog, or a new one when the topmost is covered (point 1);
   - `popup.close`, × / `[data-popup-close]`, the full-screen toggle — the topmost;
   - `close-modal` in an answer without a window context — the topmost only; the window below it
     and the popup below that stay open. With a window context it closes that window, as before;
   - the unsaved-changes guard — asks for the dialog that is being closed, the topmost; a save's
     `close-modal` stays quiet as before;
   - a command's `[data-z77-popup-body]` (`load-script` `scope`, `bind-upload` `selector`) — the
     body of the topmost dialog.
4. **Esc closes one layer per press, the topmost** (owner 2026-12-30): first the second dialog, then
   the window, then the popup below; each asks first when its save form is dirty. While two dialogs
   are open the kernel takes the key itself and does not leave it to the browser, which may close
   both at once.
5. **Help.** «?» in the second dialog opens the help in that dialog. A second dialog that brings no
   help of its own shows the page's help (owner 2026-12-30), not the help of the popup below.
6. **Look.** The second dialog looks like the first: the same frame, the same corner controls, no
   new control. Its dark background lies over the first one's. The owner judges that at the hand
   check; a change follows only if it disturbs (owner 2026-12-30).
7. **Lifetime.** The second dialog is removed from the document when it closes. It never outlives
   the popup below: closing that one closes it too.
8. **How many.** There is no fixed upper limit (owner 2026-12-30). The decided case is two dialogs: the
   popup and one above it; the same rule holds for a third, and the kernel keeps no counter. A third request — a window stands over the second dialog and its answer asks for a
   popup — falls under point 1 again and opens a further dialog on top. Why not a cap at two: the
   kernel would have to do something with the third answer, and both ways out — write it into the
   covered dialog, or drop it — are the defect this addendum removes. A dialog is added only when a
   window covers the topmost one, so an answer that repeats (a re-render, a live listener) never
   adds a second time: after the first, the topmost dialog is not covered. No screen asks for a
   third dialog today.

**Unchanged.** Closing stays explicit — × or Esc, never a backdrop click (part 4, POPUP-CLOSE-001).
A window or a context menu that must be usable above an open modal dialog still goes INSIDE that
dialog (WIN-002, MENU-001); only a further MODAL dialog stands beside it, because `showModal()` puts
it into the browser's top layer itself. «One `<dialog>` with a stack inside» stays rejected: that
was about windows side by side; here each popup is its own dialog. The rule is the kernel's and
module-agnostic (Rule 9); the second dialog is built from cloned nodes, never from an HTML string
(Rule 7).

**What a module author must know.**

- A controller changes nothing. An HTML answer without `data-window` is still «a popup»,
  `close-modal` still means «close what this answer belongs to», and a `scope` or `selector` of
  `[data-z77-popup-body]` still means «the popup this answer filled».
- A module script MUST NOT assume one popup: it does not take the first `[data-z77-popup]` of the
  document, it asks the kernel for the topmost one. A script that waits for «its» dialog to close
  waits for that dialog's `close`.
- A window over a popup MUST NOT answer HTML without `data-window` in order to re-render the popup
  below. That answer opens above the window. To change the popup below, answer with commands aimed
  at the origin (part 2).
- A request sent from the popup below carries no context of its own. If its answer arrives while a
  second dialog is open, it acts on the topmost one. Accepted: it loses no input.
- The page editor of the website (the bare page, whose popup root is no `<dialog>`) follows the same
  rule in its own stage of the plan (owner 2026-12-30: corrected now, not later).

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Regions subscribe to change events, the controller only announces «X changed» | Owner, 2026-09-29: the UI controller is the master of the display; decisions belong to it, not to markup |
| One `<dialog>` with a stack inside | Cannot show two windows side by side; placement would leak into the contract |
| `<iframe>` per window | A full document per window — heavy, and every window loads the whole backend chrome again |
| Uniqueness per entity id only | Too strict: the owner wants two masks per record, with the field rule instead |
