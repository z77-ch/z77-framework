# List columns — the column chooser «Spalten» of every standard list — build plan

**Status:** `[APPROVED]` — 2026-12-08. Written from the owner's decision of the same day, checked once
against the code (§10). Q1–Q4 DECIDED by the owner without a board (2026-12-08: «ja zu allen
vier» — all four recommendations of §9). C0 (the board) SKIPPED — the owner decided without it.
**C1 BUILT 2026-12-08** (the shared block + the debtor open items; tests ran green 2026-12-09, see C1). **C2 BUILT
2026-12-08** (documents, Faktura-Journal, orders, order statuses, articles; tests partly owed, see C2). **C3
BUILT 2026-12-08** (creditors, creditor journal, bank, change log, journal report, VAT entries, receipts;
tests partly owed, see C3). **C4 BUILT 2026-12-09** (contacts, outbox, newsletters, subscribers + Sperrliste,
app users; tests ran green 2026-12-09, see C4) — every stage built.
**Date:** 2026-12-08
**Owner decision (2026-12-08), verbatim:** «2. find ich super das wäre genau das was man braucht
bei allen listen, man wählt was man sehen möchte perfekt. das wäre eine regel mehr».

## 0. Target

The debtor open-items list has twelve columns. Since 2026-12-08 it drops priority-3 columns below
84rem and priority-2 columns below 64rem (`be-list__table--drop-wide`, css-backend.md
LIST-DROP-WIDE-001). At 1440px «Re-Datum» (priority 3) is gone — but the owner searches by name
and then sorts by «Re-Datum». A fixed drop order cannot know which column a user needs.

**Each user chooses which columns he sees, per list; the choice is stored with his account and
rendered by the server.** A shared building block of `Z77\Shared\Listing` (Rule 9), a new rule 7
of the table rule in backend-screen.md §4 (§7 below). First list: the debtor open items.

## 1. What the code gives today (checked 2026-12-08)

- **A column has no stable name.** `Column::search()` has its key (`f_date`); `Column::plain()` and
  `Column::slot()` have none (`Column.php`). The chooser needs one per choosable column.
- **The head is shared, the rows are not.** `partials/listHead` loops over
  `ListDefinition::columns()`; `tracks()` / `style()` compute the grid tracks from the same list.
  The ROW CELLS are hand-written in each module template, in column order, with `data-priority`
  per cell (27 templates render `partials/listHead`). A hidden column therefore needs a condition
  around its cell in every row template — this is the real cost and the reason for §6 (opt-in).
- **The lists are CSS grids** (`--be-list-cols`, `-sm`, `-xs`) — there is no `<colgroup>`; the
  widths ARE the track lists.
- **User preferences exist**: `Z77\Shared\ValueObjects\UserPreferences` (palette, dark mode, font
  scale, and two deviation-only maps `partial_labels` / `content_edit`), stored in
  `BackendUser::$preferences`, read and written through
  `CurrentUserService::getPreferences()` / `savePreferences()` (backend.md «user preferences»).
  There is no ADR on user settings and no per-user list setting today (the page size is the
  definition's, not the user's).
- **A page-mode POST that changes a preference and returns** exists:
  `AdminPanelController` («Seite bearbeiten»): `#[Csrf]`, `savePreferences()`, 303 to a checked
  local `return` path. The chooser copies this shape.
- **The pop-up without JavaScript** exists: `partials/listFindPop` (HTML `popover`, top layer).
- **The toolbar stands outside the fetch region** — its links are built when the page loads
  (listing.md LISTING-FILTER-LINKS-001). A page can hold several lists (Kreditorenjournal: three
  definitions; newsletter: three).

## 2. UX

**Where (recommended — Q1):** in the list's own header `be-list__section-header`, beside
«Zurücksetzen» — not in the toolbar. Reasons: (1) «Zurücksetzen» (this list's search and sort) and
«Spalten» (this list's columns) are both about how THIS list is shown, a filter is about which
entries exist; (2) a page with two or three lists has one button per list, at its list; (3) a list
without a toolbar has it too; (4) the header is inside the fetch region, so the button always
knows the list's current state — the toolbar would inherit LISTING-FILTER-LINKS-001. Cost of the
toolbar instead: one toolbar partial per controller, and pages with several lists need a label
per button («Spalten Journal», «Spalten Verbucht»).

**What it shows.** A quiet button «Spalten ▾». While the user's choice hides something it reads
«Spalten (9 von 12)» — the same idea as «Filter (2)». It opens a pop-up (HTML `popover`, as the
column search):

```
Spalten
[Übernehmen]  Standard wiederherstellen
──────────────────────────────────────
☑ Status
☑ Re-Nr.            (fixed, greyed)
☑ KD-Nr.
☑ Name              (fixed, greyed)
☑ fakturiert
☐ bezahlt
☑ offen
☑ Re-Datum
…
Ohne eigene Auswahl blendet ein schmales Fenster Spalten aus.
```

- One checkbox per DATA column, in column order, with the column's title. No drag, no reorder,
  no width setting.
- **Fixed columns** are listed ticked and disabled, so the user sees the whole list of columns:
  the column(s) that identify the row (the name; the number of a document) and a titled column
  the list declares fixed. The leading cells (table rule 5: selection, switch, row action) have no
  title and are not listed — they always stay.
- **One «Übernehmen»**, not a reload per tick: the user ticks several, then applies once. The
  action row stands under the title (ADR-049).
- **«Standard wiederherstellen»** — shown only while a choice is stored; removes it.
- The last line (muted, one sentence) is shown only while NO choice is stored and the list has
  drop priorities. Everything else is explained in the help (`Backend/Guide/lists.help`, a new
  field section «Spalten wählen») — hint text on the screen stays the bare minimum (Rule 8).

**A search or a sort on a column the user hides (recommended): both end.** A hidden column's
search no longer narrows the list and its sort falls back to the list's default sort. A filter
the user cannot see is the worst state a list can be in («a filter is never hidden»,
LIST-FIND-HIDE-001). It costs no code: the definition the request works with no longer knows the
column (§4). When the user shows the column again, the search is not restored.

**Phone.** The button stays in the header; the pop-up is one column of checkboxes and fits 390px.
The chosen set still drops to its essentials below 40rem (§3) — a phone cannot show nine columns,
and the choice is one per user, not one per device.

## 3. Default set and the width stages — one model

**No stored choice → today's behaviour, unchanged**: every declared column, the drop stages by
width (`--drop` at 40rem / 28rem; `--drop-wide` at 84rem / 64rem).

**A stored choice wins on a desktop**: exactly the ticked columns are rendered, and the early
desktop stages no longer drop from them — the template leaves `be-list__table--drop-wide` out
while a choice is stored. A list still wider than its pane scrolls sideways inside
`.be-list__frame` (the safety net that exists, LIST-DROP-STAGES-001 (c)). The phone stages of
`--drop` (40rem / 28rem) stay and work on the chosen columns (`tracks()` is computed from them).

Why this model:

- It solves the owner's case. Merely hiding columns would NOT: without «bezahlt» and «Zahlziel»
  the open items still measure 71rem ≤ 84rem, stage 1 would still drop «Re-Datum».
- No new CSS mechanism and no «pin» concept: «applied» = «shown». One sentence explains it.
- `--drop-wide` is used by ONE template; every other list keeps its markup.
- Not chosen: «drop stages removed for everybody, a narrower default set instead» — it would take
  columns away from a user on a wide screen who has them today.

Consequence to state in the help: clicking «Übernehmen» without changing a tick already stores a
choice (all columns, no desktop dropping).

## 4. Storage

- **Mechanism:** `UserPreferences` (the existing one) — a new deviation-only map
  `list_columns`: list id → list of HIDDEN column ids.
  - key absent = no choice (default set, drop stages);
  - key present, `[]` = a choice that shows everything;
  - «Standard wiederherstellen» removes the key.
- **Hidden, not visible, is stored** (Rule 2: a scope records only its deviation): a column the
  framework adds later appears for every user without a migration.
- **List key:** `ListDefinition::$id` (`debtor-find`, `invoice-find`, …). A list whose columns
  change per view (invoice list, order list) has ONE choice for all its views — a column hidden in
  one view is hidden wherever it exists (Q4).
- **Read:** `ListDefinition::withHidden()` ignores an id it does not know (removed or renamed
  column) and an id of a fixed column (a hand-made POST). Nothing is cleaned up on read.
- **Write:** one shared endpoint, `SystemController::saveListColumnsAction()`
  (`/backend/system/system/save-list-columns`, POST, `#[Csrf]`, beside `savePreferencesAction`).
  It does not know the list's definition and does not need to — it stores inert strings the
  definition judges on read. It checks shape only: the list id is kebab-case, a column id matches
  `^[a-z][a-z0-9_]{0,39}$`, at most 40 ids per list, at most 100 lists per user (a further list
  is refused, nothing is evicted).
  - The form posts `list`, `offered[]` (every choosable id of the rendered view), `show[]` (the
    ticked ones), `return`, or `reset`.
  - New hidden set = (stored hidden − offered) ∪ (offered − show). Ids of columns that exist only
    in another view of the same list are kept that way.
  - `return` is a local path below `/backend/` (the check of
    `AdminPanelController::safeReturnPath()`, tightened to the backend); anything else → the
    backend start. Answer: 303 to `return`.
- **Must not be lost:** `UserPreferences::__construct()` reads `list_columns` and `toArray()`
  writes it when not empty — otherwise the next appearance save drops every choice. Pinned by a
  harness case.

New kernel code, complete:

| File | Change |
|---|---|
| `packages/kernel/shared/src/Listing/Column.php` | `id` (a search column: its key; `plain()`: optional named argument `id`, not `f_…`), `fixed` (named argument on `search()` and `plain()`); `isChoosable()` = has an id, is no slot, is not fixed |
| `packages/kernel/shared/src/Listing/ListDefinition.php` | ids unique; `withHidden(list<string> $ids): self` (a copy without the hidden choosable columns — `columns()`, `searchKeys()`, `sorts()`, `tracks()` follow; the DEFAULT sort stays valid even when its column is hidden); `shows(string $id): bool`; `declared(): list<Column>` (for the chooser); `isChosen(): bool` |
| `packages/kernel/shared/src/Listing/ColumnChoice.php` (new) | `apply(ListDefinition): ListDefinition` — the signed-in backend user's stored choice applied (`DI::getCurrentUserService()`), unchanged without a user or a choice; `merge(stored, offered, show)` — the write rule above |
| `packages/kernel/shared/src/ValueObjects/UserPreferences.php` | `list_columns`: `hiddenListColumns(string $listId): ?array`, `setHiddenListColumns(string $listId, ?array $ids)`, constructor, `toArray()`, the caps |
| `packages/kernel/shared/res/view/templates/partials/listColumns.tpl.php` (new) | the button and the pop-up (§2); variables `definition`, `state`, `action`, optional `keep` |
| `packages/module-backend/src/Ui/Controllers/System/SystemController.php` | `saveListColumnsAction()` |
| `packages/module-backend/res/scss/components/_list.scss` (+ `base.css`, rebuilt) | `.be-list__columns` (button, pop-up — the look of `.be-list__find-pop`, checkboxes `be-choice`) |
| `packages/kernel/shared/res/view/templates/Backend/Guide/lists.help.tpl.php` | field section «Spalten wählen» |

## 5. Server rendering

- **The request works with the chosen definition.** The controller builds
  `ColumnChoice::apply({X}Listing::definition(…))` and uses it for everything: `readRequest()`,
  the search, the template. `partials/listHead`, `partials/listFind`, `tracks()` and `style()`
  need NO change — a hidden column is simply not in `columns()`. Head cell, search pop-up and
  track are gone together; a hidden column's search value and sort are not read (§2).
- **The row template** wraps the cell of every choosable column:
  `<?php if ($definition->shows('f_date')): ?> … <?php endif; ?>`. `shows()` answers true for an
  id the list does not declare, so a typo shows a cell too many (visible at once) and never hides
  one. `{X}Listing::search($state)` needs no change (`parsed()` of a hidden column is null).
- **`--drop-wide`**: `<?= $definition->isChosen() ? '' : ' be-list__table--drop-wide' ?>` in the
  one template that has it.
- **`{X}Listing::definition()` stays pure** (no user inside): harnesses and non-request code call
  it. The cost is that every place that RENDERS must call `ColumnChoice::apply()` — a forgotten
  one gives a row with more cells than the head. Guard: a source scan in `tests/listing.php` — in
  the controller traits of a list that renders `partials/listColumns`, every
  `{X}Listing::definition(` stands inside `ColumnChoice::apply(`.

**Row refill after a window save (ADR-047, FETCH-ROW-001).** Every place that renders ONE row of a
standard list outside the list, and how it gets the choice — each already hands the definition to
the row partial (or must, from its stage on); it becomes `ColumnChoice::apply(…)`:

| List (id) | Row partial | Rendered alone by | Stage |
|---|---|---|---|
| Articles (`article-find`) | `ArticleController/_row` | `ArticleControllerTrait` (~l. 430, `replaceRow('article')`, definition at l. 435) | C2 (built) |
| Order status (`order-status`) | `OrderStatusController/_row` | `OrderStatusControllerTrait` (~l. 236, `replaceRow('orderStatus')`) | C2 (built) |
| Creditors (`creditor-find`) | `CreditorProfileController/_row` | `CreditorProfileControllerTrait` (~l. 226, `replaceRow('creditorProfile')`) | C3 |
| Bank accounts (`bank-account`) | `BankAccountController/_row` | `BankAccountControllerTrait` (~l. 209, `replaceRow('bankAccount')`) | C3 |
| Receipt templates / payment methods (`MasterDataListing`) | `ReceiptTemplateController/_row`, `PaymentMethodController/_row` | `ReceiptTemplateControllerTrait` (~l. 217), `PaymentMethodControllerTrait` (~l. 192) through `MasterDataAnswers` (l. 58) | C3 |
| Contacts (`contact-find`) | `ContactController/_row` | `ContactControllerTrait::contactRowHtml()` (l. 669; `insertRow` l. 219, `replaceRow` l. 665) | C4 |
| Address types (`address-type-find`) | `AddressTypeController/_row` | `AddressTypeControllerTrait::addressTypeRowHtml()` (l. 217) | — (exception, §7) |
| App users (`api-app-user-find`) | `ApiAppUserController/_row` | `ApiAppUserControllerTrait::appUserRowContext()` (l. 442) — how the row is refilled: verify at build | C4 |

Lists whose rows exist only inside the list template and are refreshed by a region reload — no
second place: debtor open items (C1), invoices, both invoice journals, orders (`OrderController/_row`
is included only by `listAction`), change log, close protocol, journal report, VAT return entries,
bank movements, outbox, the newsletter lists, the receipt journals, the creditor journals (verify
`CreditorJournalControllerTrait` at build).

NOT affected — v1 tree lists without a `ListDefinition` (their `_row` / `rowHtml()` stay as they
are): content, navigation aliases, e-mail settings, jobs, backend users, debtor profiles, payment
terms, payment targets, accounts, tax codes. (The bank-import transactions stood here until
2026-12-20, when they became a standard list — [`debtor.md`](../topics/debtor.md).)

## 6. JavaScript

**None.** The button is `popovertarget`, the pop-up an HTML `popover`, the choice a plain form
POST (CSRF field through `partials/csrfField`), the answer a 303 — a full page load with the
list's state in the address. No script, no inline handler, nothing for the CSP; it works without
core.js. The server decides and stores everything (Rule 7).

Deliberately not built: a region-only reload after «Übernehmen». A user changes his columns
rarely; a page load is honest. If it disturbs later: answer a fetch POST with `refresh-region`
(the command exists) — an addition, no redesign.

To check at build: the chooser's `<form>` must not be nested in another form (the list's search
form and the selection forms bind their fields through `form="…"`, so the list's card is normally
not inside a form — verify per template), and core.js must not intercept the plain submit.

## 7. Opt-in per list, and the rule

**Opt-in per list — technically forced, not a matter of taste.** The rows are hand-written; a
list whose row template has no `shows()` conditions cannot hide a column without breaking its
grid. So: the RULE says every standard list offers the chooser; the BLOCK is opt-in (Rule 9) and
the lists move in stages. A list has opted in when (1) its columns carry ids / `fixed`, (2) its
controller uses `ColumnChoice::apply()`, (3) its template renders `partials/listColumns` and
wraps the choosable cells. `partials/listColumns` renders nothing for a list with fewer than
three choosable columns.

**Inventory — every `ListDefinition` user (2026-12-08):**

| Module | Definition (id) | Columns | Stage |
|---|---|---|---|
| module-debtor | `OpenItemListing` (`debtor-find`) | 12 | **C1** |
| module-debtor | `InvoiceListing` (`invoice-find`, columns per view) | ≤ 10 | **C2** |
| module-debtor | `InvoiceJournalListing` (`invoice-journal-find`, `invoice-journal-posted`) | 2 lists | **C2** |
| module-debtor | `DunningListing` (`dunning-due`, `dunning-dunned`, `dunning-settled`) | 3 lists | new 2026-12-09 — with the chooser at once (rule 7) |
| module-debtor | `CustomerPicker` (own `ListDefinition` in `Ui/CustomerPicker.php`) | — | exception: a picker in a window |
| module-order | `OrderListing` (`order-find`, columns per view) | ≤ 11 | **C2** |
| module-order | `OrderStatusListing` (`order-status`) | 7 | **C2** |
| module-article | `ArticleListing` (`article-find`) | 10 | **C2** |
| module-creditor | `CreditorListing` (`creditor-find`) | 9 | C3 |
| module-creditor | `CreditorJournalListing` (journal, posted, intake) | 3 lists | C3 |
| module-financial | `BankAccountListing`, `BankMovementListing`, `ChangeLogListing`, `CloseProtocolListing`, `JournalReportListing`, `VatReturnEntriesListing` | 6–11 | C3 |
| module-receipt | `ReceiptJournalListing` (journal, posted), `MasterDataListing` (templates, payment methods) | 4 lists | C3 |
| module-contact | `ContactListing` (`contact-find`) | 6 | C4 (after ui-patterns K4) |
| module-contact | `AddressTypeListing` (`address-type-find`) | 4 | exception: fewer than three choosable columns |
| module-mailing | `OutboxListing` (`outbox-find`) | 9 | C4 |
| module-newsletter | `NewsletterListing` (drafts, live, sent), `SubscriberListing`, `SuppressionListing` | 5 lists | C4 |
| module-api | `ApiAppUserListing` (`api-app-user-find`) | 8 | C4 |

The finance journal (`JournalFilter`, not yet a standard list — listing.md `## pending`) gets the
chooser with its migration, not before.

**Rule text for backend-screen.md §4 — table rule 7 (final wording, written with stage C1):**

> 7. **The columns are the user's choice.** Every standard list offers «Spalten» in its header,
>    beside «Zurücksetzen»: one checkbox per data column. Each user chooses per list which columns
>    he sees; the choice is stored with his account and rendered by the server — it follows him to
>    every computer. Always shown, and listed as fixed: the leading cells (rule 5) and the column
>    that identifies the row (the name; the number of a document). A list at rest shows its
>    default set and drops columns by width; a chosen set is shown as chosen — on a desktop
>    nothing drops from it and a list wider than its pane scrolls sideways; only on a phone it
>    still drops to its essentials. «Standard wiederherstellen» returns to the default set. Hiding
>    a column ends its search and its sort — a filter is never hidden. Exceptions, each named in
>    its topic doc: an area that is not a table of columns (the Drive, the contact's address
>    cards); a picker or a list inside a dialog (customer picker, article picker); a list with
>    fewer than three choosable columns (address types); a v1 tree list until it is a standard
>    list (navigation, accounts, tax codes). → [listing.md](../topics/listing.md)

The text assumes the recommendations of §9; Q1 changes its first sentence, Q3 the sentence on
width. _(2026-12-08, owner, audit D2: «a v1 tree list until it is a standard list» no longer holds —
a hierarchy stays the hub tree permanently, an exception by kind; backend-screen.md §4 carries the
current wording.)_

## 8. Stages

Every stage: the builder asks before each test run (the owner decides); `npm run build:backend`
after SCSS; `npm run docs:check` after docs; the manual check list with the report. **Never
`--changed`** — C1 touches `packages/kernel/shared` (TEST-RUN-001). Screenshots as in
ui-patterns-bauplan («Screenshots»): `docs/temp/shots/<stage>/<key>--before.png` / `--after.png`,
1440 × 900, one at 390px where noted. The keys below use `offene-posten/…` for the open-items
list (`debitoren/liste` is taken by Stammdaten › Debitoren) — to be confirmed against the menu
word before the first shot; never renamed afterwards.

**Coordination with ui-patterns K2–K8** (one builder after the other on shared files):

- `_list.scss` / `base.css`: K2–K5 rebuild `base.css` (`_modal.scss`, `_forms.scss`) — C1 not
  beside them; `base.css` is rebuilt, never merged.
- backend-screen.md §4: ui-patterns says «nothing later than K1» for itself; rule 7 is one more
  edit, after K1's.
- `tests/module-debtor.php`: K2 (W12 out) → K6 (W rewritten); C1 / C2 add their own section,
  never in the same working tree as K2 / K6.
- `ContactController/{listAction,_row}`, `ContactControllerTrait`: K1 → K3 → K4 — the contact
  list opts in only in C4, after K4.
- `OpenItemListing`, `DebtorController/listAction` are uncommitted today (the `--drop-wide`
  work) — C1 starts after that commit.

### C0 — the board «Spalten» (Rule 8: a board before building)

On the developer canvas: the open-items list at 1440px before / after; the button at rest and
with a choice; the pop-up open; the phone. The owner answers Q1–Q4 there. No code, no tests.

### C1 — the block + the debtor open items

- **Files:** the eight kernel / backend files of §4; `packages/module-debtor/src/Ui/OpenItemListing.php`
  (ids for `Status`, `bezahlt`, `Zahlziel`; `fixed` per Q2), `DebtorControllerTrait.php`
  (`ColumnChoice::apply()`), `DebtorController/listAction.tpl.php` (chooser, `shows()`,
  `--drop-wide` only without a choice), `DebtorController/list.help.tpl.php`; `tests/listing.php`;
  `tests/module-debtor.php` (a section: a hidden set → head and row cells match, the search of a
  hidden column is ignored). Docs: backend-screen.md §4 rule 7, listing.md (mental model, rules,
  file map), css-backend.md (`.be-list__columns`; LIST-DROP-WIDE-001: applies only without a
  choice), backend.md («user preferences»: `list_columns`, the new action), debtor.md.
- **`tests/listing.php` cases (offline):** column ids unique, `fixed`; `withHidden()` — columns,
  tracks, search keys, sorts, the default sort survives its hidden column; an unknown id and a
  fixed id are ignored; `read()` drops a hidden column's search and sort; `UserPreferences`
  round trip keeps `list_columns` through `toArray()`, the caps; `ColumnChoice::merge()` (another
  view's ids kept, reset); the partial renders nothing below three choosable columns; the source
  scan of §5.
- **Tests:** ran green 2026-12-09 — `listing` 34/0, `form-post-csrf` 22/0, `state-changing-get`
  111/0, `backend-access` 82/0, `module-debtor` 818/0. (`form-actions` ran green 2026-12-08, 40/0.)
- **Screenshots:** `offene-posten/liste` (before / after, 1440; after also 390),
  `offene-posten/liste-spalten` (the pop-up open), `offene-posten/liste-auswahl` (a choice
  applied: «Re-Datum» visible at 1440).
- **Manual check:** search a name → sort by «Re-Datum»; hide a searched column → the search ends;
  «Standard wiederherstellen»; a second user keeps his own columns; palette / font change does
  not lose the choice.
- **Estimate:** 1 day.
- **Status: BUILT 2026-12-08** (the runs above ran green 2026-12-09). As planned, plus: `backendConfig.inc.php` names `saveListColumnsAction`
  EDITOR (the controller's baseline is the module role ADMIN — without the entry an editor could
  not store his own columns); `tests/backend-access.php` pins it. «Spalten» stands at the header's
  LEFT, «Zurücksetzen» beside it (a fixed place that does not move when «Zurücksetzen» appears);
  the count «(9 von 11)» counts the titled columns (the leading slot is not offered). The endpoint
  also gets `sorted` (the column the list is sorted by) so the 303 drops a newly hidden column's
  search AND sort from the address (`ColumnChoice::returnPath()`) — «shown again, the search is
  not restored» holds for the address too. Checked at build (the items «not verified» of §10):
  (1) the chooser's form is a sibling of the search form inside `be-list__section-header`, no
  enclosing form (debtor template; the demo's DOM: no ancestor form); (2) core.js does not
  intercept a plain POST form — only `form[data-fetch-region-form]` (GET), `[data-fetch-post]`,
  `form[data-window-form]` (GET) and `[target=_blank][data-submit-navigate]` are taken over; the
  page-load handler only marks the submit as pending; (3) `system/system/*` is ADMIN for every
  action not listed (AUTH-B003) — `savePreferencesAction` and now `saveListColumnsAction` are
  EDITOR, the lowest backend role, so every backend user reaches it; (4) `ColumnChoice::apply()`
  outside a backend request: it returns the definition unchanged when no `CurrentUserService`
  is registered (a harness, a stateless route); in a session-bound request a member or guest has
  no backend user → `getPreferences()` is empty → unchanged.

### C2 — debtor documents, orders, articles

- **Files:** `InvoiceListing`, `InvoiceJournalListing`, `OrderListing`, `OrderStatusListing`,
  `ArticleListing`; their controller traits (incl. the two single-row places of §5); the list /
  row templates (`InvoiceController/listAction`, `InvoiceJournalController/listAction`,
  `OrderController/{listAction,_row}`, `OrderStatusController/{listAction,_row}`,
  `ArticleController/{listAction,_row}`); their `list.help`; the harness sections.
- **Tests:** `module-debtor` (U14) and `listing` ran green 2026-12-09 (818/0, 34/0). **Still owed:**
  `module-order` ≈ 20 s, `module-article` (not measured here).
- **Screenshots:** `rechnungen/liste`, `auftraege/liste`, `artikel/liste` (+ `-spalten` once).
- **Estimate:** 1 day.
- **Status: BUILT 2026-12-08** (`module-debtor` and `listing` ran green 2026-12-09; still owed:
  `module-order` ≈ 20 s and `module-article` ≈ 15 s).
  Fixed per list (Q2: the identifying columns, plus the cells no choice may hide):
  - documents (`invoice-find`): «Nr.», «Name»; choosable Datum · Fällig (`due`) · Betrag and in
    «Verbucht» Bezahlt am (`paid_on`) · Zahlbetrag (`paid`) · Zahlziel (`target`) — one choice for
    every tab (Q4);
  - Faktura-Journal: the two tabs are two LISTS with two ids, each its own choice — «Im Journal»
    (`invoice-journal-find`): «Nr.», «Kunde» and **«Hinweis»** fixed (it carries «Neu fakturieren
    nötig», the reason the posting is locked — never hidden), eight choosable; «Verbuchte Journale»
    (`invoice-journal-posted`): «Verbucht» fixed, von · Dokumente · Nummern · Total choosable;
  - orders (`order-find`): «Nr.», «Kunde»; the other data columns choosable («Zahlung» =
    `payment`) — one choice for every tab (Q4);
  - order statuses (`order-status`): «Bezeichnung» and the switch **«Aktiv»** (table rule 5b — a
    leading cell by its kind, though it still trails the row) fixed; Code · Phase · Sortierung ·
    Wird gesetzt durch choosable — «Phase» is the default sort and keeps the ladder order hidden;
  - articles (`article-find`): «Nr.», «Bezeichnung», **«Aktiv»** fixed; Warengruppe
    (`group_path`) · Einheit · Preis · MWST · Konto · Bestand choosable.

  Beyond the plan: (1) **a column id is never an extra's or a reserved key** — `ListDefinition`
  refuses it (listing.md E1b). Found at build: the article's «Warengruppe» would have been `group`,
  the key of the group filter; hiding the column would have dropped the filter from the address
  (`ColumnChoice::returnPath()` unsets the ids it hides). (2) The order status `_row` built its own
  `OrderStatusListing::definition()` for the region name; it now gets the chosen definition from
  both renderers (the list and the switch's row answer). (3) The source scan (`tests/listing.php`
  E9) also catches a bare `…Listing::postedDefinition(` and a definition built inside a list / row
  TEMPLATE, and requires the six adopters by name. The single-row places of §5 are done: articles
  (`articleRowAnswer()`), order statuses (`orderStatusRowAnswer()`); the order `_row` is rendered by
  the list only. Harness sections: module-debtor U14, module-order W, module-article W.
  Screenshots (before / after, 1440 × 900) kept outside the repository this time (keys `rechnungen/liste`,
  `rechnungen/verbucht`, `faktura-journal/liste`, `faktura-journal/verbucht`, `auftraege/liste`,
  `auftragsstatus/liste`, `artikel/liste`, each `-spalten` open, two `-auswahl` simulated in the page).

  **Superseded the same day (table rule 5b, owner 2026-12-08: «der switch gehört links neben das
  bearbeiten icon»):** «Aktiv» no longer trails the row and is no longer fixed — it is the FIRST
  cell (`Column::plain('Aktiv', '3.5rem')`, no id, not fixed), left of the state icon, in the order
  statuses and the articles as in every v2 list with a switch (creditors, bank accounts, receipt
  templates, payment methods — the C3 lists below inherit it). The chooser lists and counts only
  DATA columns (titled, with an id or `fixed`), so the switch is neither offered nor counted
  (articles «Spalten (5 von 8)», order statuses «(3 von 5)»; `tests/listing.php` E8b).

### C3 — finance, creditor, receipt

- **Files:** `CreditorListing`, `CreditorJournalListing` (3), `BankAccountListing`,
  `BankMovementListing`, `ChangeLogListing`, `CloseProtocolListing`, `JournalReportListing`,
  `VatReturnEntriesListing`, `ReceiptJournalListing` (2), `MasterDataListing` (2); controller
  traits (incl. creditor profile, bank account, master data row places); templates
  (`CreditorJournalController/_journal`, `CreditorProfileController/{listAction,_row}`,
  `BankAccountController/{listAction,_row}`, `BankMovementController/_list`,
  `ChangeLogController/{listAction,closesAndVat}`, `ReportController/journal`,
  `VatReturnController/entries`, `ReceiptJournalController/listAction`,
  `ReceiptTemplateController/{listAction,_row}`, `PaymentMethodController/{listAction,_row}`).
- **Tests:** `module-creditor` 241/0, `module-financial` 602/0 and `module-receipt` 197/0 ran green
  2026-12-09. **Still owed:** the small finance harnesses of the screens touched (`financial-bank`,
  `financial-close-protocol`, `financial-vat-return` — not measured here).
- **Screenshots:** `kreditoren/liste`, `kreditorenjournal/liste`, `belegjournal/liste`,
  `bank/bewegungen`.
- **Estimate:** 1½ days. May be split per module; each part ships alone.
- **Status: BUILT 2026-12-08** (`listing`, `module-receipt`, `module-financial` and `module-creditor`
  ran green 2026-12-09; still owed: `financial-bank` ≈ 14 min, `financial-close-protocol` and
  `financial-vat-return-ledger` (not measured here)). Fixed per list
  (Q2: the identifying columns, plus the cells no choice may hide); the «Aktiv» switch is the
  leading cell (table rule 5b), neither offered nor counted:
  - creditors (`creditor-find`): «Kreditor»; UID · IBAN · Konto (`account`) · MWST (`vat`) ·
    Bezahlt mit (`paid_with`) · Rechnungen (`invoices`) choosable;
  - creditor journal, «Im Journal» / «Gesperrt» (`creditor-journal-find`, one choice for both tabs,
    Q4): «Kreditor», «Rechnungs-Nr.» and **«Zustand»** fixed (it carries «zu prüfen» / «Doppel?» —
    what blocks the posting, as «Hinweis» in C2); Datum · fällig (`due`) · Betrag · Konto · MWST ·
    bezahlt am (`paid_on`) · Erkannt (`recognized`) choosable; «Verbuchte Journale»
    (`creditor-journal-posted`): «Verbucht» fixed, von · Rechnungen · Total choosable; «Nicht
    eingelesen» (`creditor-journal-intake`) has no data column with an id — the chooser stays away
    (fewer than three choosable), the list still goes through `apply()` (the scan);
  - bank accounts (`bank-account`): «Bezeichnung»; IBAN · Konto · Kontoauszug choosable;
  - movements (`bank-movement`): «Datum», «Text»; Betrag · FW (`foreign_amount`) · Stand
    (`status`, mixed accounts only — the filter key is `state`) · Zuordnung (`assignment`) · Saldo
    (`balance`) choosable;
  - change log (`change-log-find`): «Zeitpunkt», «Nr.»; Art (`kind`) · Text · Wer choosable;
    «Abschlüsse und MWST» (`close-protocol-find`): «Zeit», «Was»; Wer · Betrifft · Grund / Angaben
    (`detail`) choosable;
  - journal report (`journal-report-find`): «Nr.», «Text» (it carries the total's label); Datum ·
    Konto · MWST (`vat`) · Soll · Haben (`credit`) choosable — the entry, line and total rows each
    render only the shown cells; the PDF keeps every column;
  - VAT entries (`vat-return-entries`): «Nr.», «Text»; Datum · Konto (`ledger_account` — the
    filter key is `account`) · Code · Satz · Umsatz · Steuer · Herkunft (`source` — the filter key
    is `origin`) choosable;
  - Belegjournal (`receipt-journal-find`): «Datum», «Text», **«Zustand»** fixed; Betrag · Soll ·
    Haben · MWST · Vorlage · Bezahlt mit · Erfasst von choosable; «Verbuchte Journale»
    (`receipt-journal-posted`): «Verbucht» fixed;
  - receipt templates (`receipt-template`) and payment methods (`payment-method`): «Name» fixed.

  Beyond the plan: (1) the single-row places of §5 (creditor, bank account, receipt template,
  payment method) pass the CHOSEN definition to `_row`, and the bank account / master data `_row`
  take the region from it instead of building `…Listing::definition()` themselves. (2) The scan
  (`tests/listing.php` E9) now strips comments before it looks (a docblock may name
  `…Listing::definition()`), also catches `MasterDataListing::templates()` / `paymentMethods()`,
  scans every template of an adopter that renders `partials/listColumns`, and requires the ten C3
  controllers by name. (3) The chooser's form carries the session CSRF token
  (`partials/csrfField`): the harness doubles of `CsrfService` that render these lists got
  `getToken()` (module-creditor's `$useJournal`, module-financial's `$wireDi`,
  financial-close-protocol, financial-vat-return-ledger). (4) The journal report PDF reads its state
  through `apply()` too — a hidden column's search no longer narrows the PDF either, while the PDF
  still prints every column (owner 2026-12-08, §9). Harness sections: module-creditor SP, financial-bank SP,
  module-financial SP, financial-close-protocol S14, financial-vat-return-ledger F11b, module-receipt
  SP1–SP3. Screenshots kept outside the repository (keys `kreditoren/liste`,
  `kreditorenjournal/{liste,verbucht}`, `bankkonten/liste`, `bank/bewegungen`,
  `aenderungsprotokoll/{liste,abschluesse}`, `auswertungen/journal`, `belegjournal/{liste,verbucht}`,
  `belegvorlagen/liste`, `zahlungsarten/liste`, each `-spalten` open); the VAT entries are not
  reachable in the demo (no VAT method set) — not shot.

### C4 — contacts, mailing, newsletter, app users

- **After ui-patterns K4** (the contact list's files).
- **Files:** `ContactListing`, `OutboxListing`, `NewsletterListing` (3), `SubscriberListing`,
  `SuppressionListing`, `ApiAppUserListing`; controller traits (incl. `contactRowHtml()`, the app
  user row); templates (`ContactController/{listAction,_row}`, `OutboxController/listAction`,
  `NewsletterController/{listAction,_delivery,_live}`, `SubscribersController/{listAction,blocked}`,
  `ApiAppUserController/{listAction,_row}`).
- **Tests:** ran green 2026-12-09 — `module-contact` 253/0, `module-newsletter` 352/0,
  `module-newsletter-subscribers` 84/0, `module-mailing` 157/0, `module-api-app-users-ui` 72/0.
- **Screenshots:** `kontakte/liste` (key exists), `postausgang/liste`, `newsletter/liste`.
- **Estimate:** 1 day.
- **Status: BUILT 2026-12-09** (owner 2026-12-09: «die Kontaktliste hat keine Spalten»; `listing` E9,
  `module-contact` C4-1–C4-3, `module-newsletter` Y7b–Y7d, `module-mailing` I22–I24,
  `module-newsletter-subscribers` Q12–Q14 and `module-api-app-users-ui` G6b–G6c ran green 2026-12-09). Fixed per list (Q2);
  the leading cells (switch, state icon, pencil, ⋮) are neither offered nor counted:
  - contacts (`contact-find`): «Name»; Ort · E-Mail · Telefon choosable (their search keys) —
    exactly three, the rule's least;
  - outbox (`outbox-find`): «Empfänger», «Betreff»; Erstellt · Quelle · Status (`status`) ·
    Versuche (`attempts`) · Fehler (`error`) choosable — one choice for every tab (Q4);
  - newsletters (`newsletter-find`): «Titel»; Betreff · Empfänger · Status (`status`) · Geändert
    (`updated`) choosable — one choice for every tab;
  - subscribers (`newsletter-subscribers`): «E-Mail»; Name · Sprache (`language`) · Status ·
    Einwilligung choosable; Sperrliste (`newsletter-suppressions`, its own choice): «E-Mail»; Grund ·
    Seit (`since`) · Herkunft (`origin`) choosable;
  - app users (`api-app-user-find`): «Verknüpfte Person», «App-E-Mail»; Funktionen (`functions`) ·
    Geräte (`devices`) · Zuletzt angemeldet (`login`) · Status (`status`) choosable — one choice for
    both tabs.

  **Not opted in — the two lists IN THE NEWSLETTER WINDOW** (the live list `newsletter-live`, the
  recipients of a send `newsletter-sent`; the plan named `_delivery` / `_live`): taken as table rule
  7's «a list inside a dialog». «Übernehmen» is a page-mode POST answered by a page load (§6), which
  closes the window — and a NEW newsletter is not written before its first «Speichern» (Weg 1,
  2026-12-08), so the page load would lose it entirely; `newsletter-sent` also has fewer than three
  choosable columns. Their Name / E-Mail (and Status) are `fixed`, the others carry no id, so nothing
  of them is choosable (a hand-made POST cannot hide a cell their rows always render); the trait still
  wraps all three definitions in `apply()` (the scan). **Owner to confirm** — the alternative is the
  fetch answer of §6 (`refresh-region`), an addition to the shared endpoint.

  Beyond the plan: (1) the single-row places of §5: the contact row (`contactRowHtml()`) passes the
  chosen definition, and `ContactController/_row` no longer builds `ContactListing::definition()` as
  a fallback; the app user row is verified to be rendered by the list only (a window's save answers
  `refresh-region`) — `appUserRowContext()` builds a context, no row. (2) The scan
  (`tests/listing.php` E9) finds a controller trait one folder below `src/Ui/`
  (`Subscribers/SubscribersControllerTrait.php`) and requires the five C4 controllers by name. (3) The
  harnesses that render these lists register a `CsrfService` double (the chooser's token) — the
  newsletter, subscribers, mailing and contact harnesses reset the container with `$wireDi()`, so the
  double is set right before the render. Screenshots: not taken this stage.

## 9. Risks and open questions

**Questions for the owner — all DECIDED 2026-12-08 (owner: «ja zu allen vier», the recommendation each):**

1. **Q1 — Where does «Spalten» sit: in the list's header beside «Zurücksetzen», or in the
   toolbar beside the filters?** Recommendation: the list's header (§2 — one button per list, also
   on pages with several lists or without a toolbar, always the current state). The toolbar is
   possible; it costs a toolbar partial per controller and a label per list on multi-list pages.
2. **Q2 — Which columns are fixed?** Recommendation: the leading cells and the identifying
   column per list — for the open items «Re-Nr.» and «Name»; «Status» choosable. One line per
   list, changed in a minute later.
3. **Q3 — A chosen set wider than the window: scroll sideways (recommended) or keep dropping?**
   Recommendation: scroll on a desktop — «what I ticked is there»; the phone still drops (§3).
4. **Q4 — Lists with view tabs (invoices, orders): one choice for the list, or one per tab?**
   Recommendation: one per list — simpler to understand and to store; per tab only when a real
   case asks for it (the key would become `{id}:{view}`).

**Risks:**

- **A forgotten `ColumnChoice::apply()`** at a single-row place → a refilled row with more cells
  than the head. Guard: the source scan (§5) and the table of §5 per stage.
- **A full page load on «Übernehmen» closes open windows** (ADR-047) and loses what is typed in
  them. Accepted: the chooser is used at the list, rarely. Mitigation later: the fetch answer (§6).
- **«Ticked but not visible» before the first «Übernehmen»** (a narrow window drops a ticked
  column). Answered by the one muted line in the pop-up and the help; the board must show whether
  that is enough for a first-time user.
- **`ColumnChoice::apply()` outside a signed-in backend request** (a harness, a job): must return
  the definition unchanged — `CurrentUserService::getBackendUser()` answers null outside the
  backend realm; verify in the CLI harness bootstrap in C1.
- **Preferences are saved as a whole** (`savePreferences()` writes the user's whole map): two
  saves of the same user in the same moment — the last one wins. As today for palette and font;
  accepted.
- **The journal report PDF and a hidden column (C3, DECIDED owner 2026-12-08):** the PDF keeps
  printing every column — «journal pdf ist einfach 7 spalten da macht das ausschalten fast keinen
  sinn». The PDF reads the list's state through `ColumnChoice::apply()`, so the search of a hidden
  column narrows neither the list nor the PDF; the paper itself is not trimmed to the chosen set. **The journal list keeps its button** (owner 2026-12-08, audit D5 «wie empfohlen»): rule 7 stays uniform, the threshold «fewer than three choosable columns» stays — the journal report has five; the rule for a list with a print is in listing.md `## rules`.
- **Help texts that name columns** stay true (they describe the default set); each stage adds one
  sentence to the list's help, the explanation lives once in `Guide/lists.help`.

**Not in this plan:** column order and width per user; optional columns that are OFF by default
(the storage would need a second «shown» list — added when the first such column exists; built
2026-12-09 with the contact list's «Gruppen» and «Kundennr.»: `Column::$offByDefault`,
`list_columns_shown` — `listing.md`); an
installation-wide default set chosen by an admin; a choice per device.

## 10. Self-review against the code (2026-12-08)

What a first draft got wrong or overbuilt, and what this text does instead:

- **«Automatic for every `ListDefinition`» is not possible** — the head is shared, the row cells
  are hand-written per module. Hence opt-in and four stages (§7).
- **Hiding alone does not bring «Re-Datum» back** at 1440px (71rem ≤ 84rem still drops priority
  3). Hence «a choice switches `--drop-wide` off» (§3) instead of a separate pin flag per column.
- **No change to `partials/listHead` / `listFind`**: a reduced copy of the definition
  (`withHidden()`) instead of a «visible» parameter threaded through every partial.
- **The default sort must survive its hidden column** — `ListDefinition` refuses a default sort
  no column carries; `withHidden()` keeps it instead of forcing that column fixed.
- **No registry of lists for the endpoint**: it stores checked strings, the definition judges
  them on read — which the «ignore unknown keys» requirement needs anyway.
- **A view-dependent list would lose the other views' hidden ids** on save — hence `offered[]`.
- **`definition()` is not made user-dependent** (first idea: apply the choice inside
  `{X}Listing::definition()`): harnesses and non-request code call it; the explicit call plus a
  source scan is the safer trade.
- **No JavaScript and no region reload** — the toolbar-plus-fetch variant needed a new core.js
  path for no daily gain.
- Not verified, named for the builder: nesting of the chooser form per template; whether core.js
  intercepts a plain POST form; the row refill of the app users and the creditor journals; the
  access rule of `system/system/*` for every backend role; the durations marked «not measured».
