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

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Regions subscribe to change events, the controller only announces «X changed» | Owner, 2026-09-29: the UI controller is the master of the display; decisions belong to it, not to markup |
| One `<dialog>` with a stack inside | Cannot show two windows side by side; placement would leak into the contract |
| `<iframe>` per window | A full document per window — heavy, and every window loads the whole backend chrome again |
| Uniqueness per entity id only | Too strict: the owner wants two masks per record, with the field rule instead |
