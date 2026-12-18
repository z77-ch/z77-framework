# P7b — stock management (Lagerbewirtschaftung): the journal behind the stock seam

**Status:** `[CONCEPT]` — draft 2026-12-18; the owner answered Q1–Q12 the same day (§13, Q12 against the recommendation). **Nothing is built, nothing
is decided beyond the owner decisions of 2026-12-17 (§2).** The plan becomes `[APPROVED]` when §13
is answered ([`triage.md`](triage.md): data model defined, open questions decided, effort estimated).
**Basis:** [`p7-order-plan.md`](p7-order-plan.md) §5 (lock order), §8 (the stock seam: 8.1 contract,
8.2 what P7b adds, 8.3 calls, 8.4 wdv findings), §12;
[`order-debtor-financial-bauplan.md`](order-debtor-financial-bauplan.md) §4b «Stock: one write path
(A7)»; [ADR-043](../02-decisions/adr-043-order-status-and-stock-movements.md) decisions 8–18 and the
addenda 2026-10-14 (position changes trigger), 2026-10-15 (phases carry the behaviour), 2026-12-04
(`stock_exempt`); [ADR-040](../02-decisions/adr-040-business-module-cut.md) (one write path per
quantity); [`article.md`](../topics/article.md) «stock seam», [`order.md`](../topics/order.md);
[`backend-screen.md`](../01-handbook/backend-screen.md) (area recipe, board before building).
**Code read 2026-12-18 (as built):** `packages/module-article/src/Stock/*` (`StockLedger`,
`StockRequest`, `StockLineTarget`, `StockConfirmation`, `StockResult`,
`StockReasonRequiredException`, `PendingStockLedger`, `StockLedgers`),
`packages/module-order/src/Entities/OrderPhase.php`, `Stock/OrderStockTargets.php`,
`Services/OrderService.php` (`syncStock()` and its callers), `Repositories/SalesOrderRepository.php`
(`lockIds()`), `packages/module-article/src/Entities/AbstractProduct.php` (`stock_relevant`).
**Legacy:** wdv is read-only reference; its findings are in `p7-order-plan.md` §8.4 and are not
repeated here. No wdv code was read again for this plan, none is copied.

---

## 1. Goal and scope

Replace `PendingStockLedger` by a ledger that journals: every order write already ends in ONE call
of `StockLedger::bringTo()`; P7b gives that call a body, adds the manual movements, the stocktake
and the screens. **P7b changes `module-article` only** for the booking itself (plan §8.1); what it
needs from `module-order` is listed in §6.5 (two small additions, no change of the write path).

**In P7b:** the movement journal; reservation and consumption as the difference against it; the
reversal with reason; manual movements (goods receipt, correction, write-off, opening balance);
the stocktake; stock figures on the article list and in the order window; the screens «Bestand»,
«Bewegungen», «Inventur»; the dated balance list; go-live of an installation that already has
orders.

**Not in P7b:** storage places (prepared only, §10); purchase orders and supplier deliveries as
documents (a goods receipt is a manual movement); minimum stock and reorder proposals; batches,
serial numbers, best-before dates; part lists (A7 «later»); stock valuation and any ledger posting
(§9); the import of legacy stock (the project's matter, §2); a line-level delivery status (ADR-043
decision 8).

---

## 2. Decisions that bind this plan

### Owner decisions 2026-12-17 (binding)

| # | Decision |
|---|---|
| S1 | **The PHASE of an order controls reservation and stock, never its status.** Eröffnet (`new`) = neither · Termin (`confirmed`) = reserved · Geliefert (`delivered`) = consumed, not reserved · Abgeschlossen (`closed`) = consumed, not reserved · Abgelegt (`cancelled`) = neither. A project status such as «Vorgemerkt» reserves only if the project places it under the phase Termin. |
| S2 | **Storage places are PREPARED, not built** — the interfaces must not block a later stock in several places (shop, cellar, external store). Recorded in `p7-order-plan.md` §8.2; carried out in §10 below. |
| S3 | **The import of legacy data is the project's matter, not the framework's.** Discrepancies are booked to a special account; nothing is reconstructed. (What «special account» means in stock terms: question Q8.) |

**S1 verified 2026-12-18 against three places — identical:** the table of the ADR-043 addendum
2026-10-15 point 2 (names of the addenda 2026-10-16 and 2026-11-13), `OrderPhase::reservesStock()`
(`Confirmed` only) and `OrderPhase::consumesStock()` (`Delivered`, `Closed`), and
`OrderStockTargets::of()` (reserved = quantity if the phase reserves, consumed = quantity if it
consumes, else `0.000`). No status code and no status flag takes part.

### What already holds (ADR-043, built in P7 slim — not reopened)

- One service owns the balance, in `module-article`; it knows no caller (decision 9).
- Own tables keyed by variant id (decision 10); article never names `Z77\Module\Order` (harness N2).
- The source sends the COMPLETE target state; the ledger books only the difference against the
  journal; a repeated call books nothing (decisions 11, 12).
- Same unit of work as the order's write (decision 13).
- Bringing consumed stock back needs a reason and a confirmation (decision 14) — the order screens
  already ask for «Grund der Rückbuchung» when the ledger throws `StockReasonRequiredException`.
- Every movement is journalled; the sum of the movements IS the balance (decision 15).
- Corrections without an order go through the same service with a mandatory reason (decision 16).
- Stock never posts (decision 18).
- An order flagged `stock_exempt` (adopted closed legacy order) sends nothing, ever (addendum
  2026-12-04 point 8).

### Decisions proposed by this plan (confirmed only with the owner's go)

| # | Proposal | Why |
|---|---|---|
| P1 | **The journal is the only truth; no balance row, no counter** (question Q1). Balance and reservation are `SUM()` over `stock_movement`. | Owner O5 («sums of a movement journal, never counters»), ADR-043 decision 15, plan §8.2 («a cached balance row only if a measured need appears»). The wdv balances drifted because they were counters (§8.4). |
| P2 | **One movement row = two signed deltas**: `quantity_delta` (change of the stock on hand) and `reserved_delta` (change of the reservation), thousandths as integers in PHP, `DECIMAL(12,3)` in the table. Termin → Geliefert of 5 pieces is ONE row: `quantity_delta` −5, `reserved_delta` −5. | One row per fact reads as what happened; the two sums need no row kind to be told apart. No float, no new extension — the packages use no `bcmath` today. |
| P3 | **The journal key of a source line is (source type, source ref, line ref, variant id, place code).** | Plan §8.1 keys by line AND variant; the place joins the key from the start (S2). |
| P4 | **One class inserts movements** (`Stock\MovementWriter`, internal); `JournalStockLedger`, the manual movements and the stocktake all go through it. A harness check greps that `StockMovement` is persisted nowhere else. | ADR-040 «one write path»; the model of order's `syncStock()` (harness N4). |
| P5 | **Reversal rule in one sentence:** a reason is required when the consumed target of a (line, variant, place) is LOWER than what the journal holds for it. Raising a negative consumption (a return edited down) needs none. | Makes ADR-043 decision 14 computable and testable; matches the built screens. |
| P6 | **A movement carries `booked_at` (when written) and `effective_at` (when it counts).** Both are «now» for every movement except the stocktake difference, whose `effective_at` is the count time. No date field on a manual movement. | The dated balance list (ADR-043 decision 18) and the stocktake formula (decision 17) need the count time; a free date on a goods receipt would let a user rewrite a past balance. |
| P7 | **A manual movement is a document** (`stock_document` with lines), never edited or deleted; a wrong one is answered by a counter document. | The correction principle of the bauplan §1; one goods receipt with twelve articles is one entry in the journal list. |
| P8 | **A movement references the variant by foreign key.** An article with movements cannot be deleted, only deactivated — the existing `ArticleInUseException` path. | The journal must stay explainable. |

---

## 3. The seam as built — what P7b finds

Verified in the code, 2026-12-18.

- `StockLedger::bringTo(StockRequest): StockResult` — the only method. `StockRequest`: `sourceType`
  (≤ 64), `sourceRef` (≤ 128), `trigger` (≤ 128), `actor` (≤ 80), optional `StockConfirmation`
  (reason ≤ 255, confirmed), `lines` = list of `StockLineTarget` (`lineRef` ≤ 128, `variantId` ≥ 1,
  `reserved`, `consumed` as three-place decimal strings, sign kept). A line appears at most once;
  an empty list is valid.
- `StockLedgers::default(UnifiedEntityManager, actor)` returns `PendingStockLedger` (books nothing,
  never refuses). Its signature is already the P7b one.
- `OrderService` holds the only `bringTo()` call (`private syncStock()`); it is reached from
  `create()`, `update()` (also with `moveTo`), `changeStatus()`, `printConfirmation()`,
  `printDeliveryNote()`, `book()` and `delete()` (targets of phase `cancelled`, the deletion's
  reason passed as confirmation). **No stock call:** `adoptClosed()`, `reinvoice()` (same phase),
  `OrderInvoicePostedListener` (same phase), and any write of a `stock_exempt` order.
- Triggers sent today: `create`, `lines`, `status:{from}>{to}`, `delete`.
- Source reference = the order ID, line reference = the line ID; `update()` rewrites lines in
  place, so a line keeps its reference across saves.
- A lump-sum article line counts as ONE unit; text lines and old free lines are not sent.
- **`stock_relevant` is a column of the PRODUCT** (`article_product.stock_relevant`,
  `AbstractProduct::isStockRelevant()`), not of the variant; the ledger reads it through the variant.
- The order screens already handle `StockReasonRequiredException` in four places (save, status
  window, the two prints, «Fakturieren»). With the pending ledger this path has only ever run
  against the harness spy.

---

## 4. Data model

All in `module-article`, namespace `Z77\Module\Article\Stock`, tables keyed by variant id (ADR-043
decision 10 — a later `module-stock` is a namespace move). Schema and data steps in separate
migrations (debtor's rule).

### 4.1 Tables

| Table | Columns |
|---|---|
| `stock_movement` | `id`; `variant_id` (FK `article_variant`); `place_code` VARCHAR(16) NOT NULL (always `main` in P7b, §10); `quantity_delta`, `reserved_delta` DECIMAL(12,3) NOT NULL; `kind` VARCHAR(16) (`source` · `receipt` · `correction` · `shrinkage` · `breakage` · `opening` · `stocktake`); `source_type` VARCHAR(64), `source_ref` VARCHAR(128), `line_ref` VARCHAR(128) (the lengths of `StockRequest`); `trigger_text` VARCHAR(128); `reason` VARCHAR(255) NULL (the reversal reason or the manual reason text); `actor` VARCHAR(80); `booked_at`, `effective_at` DATETIME. Insert only — no update, no delete, no `version`. Indexes: (`source_type`, `source_ref`) for the difference; (`variant_id`, `place_code`, `effective_at`) for balances and the dated list. |
| `stock_document` | `id`; `kind` (the manual kinds above); `note` VARCHAR(255) (mandatory free text); `actor`, `created_at`. Its lines are its movements (`source_type` `stock-document`, `source_ref` = id, `line_ref` = running line number). |
| `stocktake` | `id`; `count_time` DATETIME; `scope_group_id` (nullable — a product group and its subtree, null = all stock articles); `state` (`open` → `booked` · `discarded`); actor stamps; `version`. |
| `stocktake_line` | `id`; `stocktake_id` (FK, cascade); `variant_id` (FK); `place_code`; `counted` DECIMAL(12,3) NULL (null = not counted); `note`. The expected quantity is computed, never stored before booking; at booking it is written to the line (`expected`) as the record of what the difference was taken against. |

Exact column names are checked against `tests/schema-reserved-words.php` at build (`trigger` is a
keyword, hence `trigger_text`; order uses `change_trigger`).

### 4.2 What the figures mean

For a variant (summed over all places):

- **Bestand (on hand)** = Σ `quantity_delta`
- **Reserviert** = Σ `reserved_delta`
- **Verfügbar** = Bestand − Reserviert
- **Bestand am Stichtag D** = Σ `quantity_delta` where `effective_at` ≤ D

What one source line holds = the two sums over its key (P3). That is the «journal state» the
difference is taken against.

### 4.3 Journal only, or a running balance (recommendation for Q1)

**Recommended: journal only (P1).** The write path of an order needs only what the journal holds
for THIS order, and that is protected by the order's own row lock (§6.1). Nothing has to be locked
or kept in step per article, so nothing can drift and no stock row enters the lock order.

The alternative — a `stock_balance` row per (variant, place), updated with every movement — is
needed in exactly one case: when a write must judge the CURRENT balance under concurrency, i.e.
when negative stock is REFUSED (Q2). Under InnoDB's REPEATABLE READ a plain `SUM()` inside the
order's unit of work reads the snapshot taken at the order's re-read and can miss a movement
committed meanwhile; only a locking read of one balance row is exact. If Q2 is answered «refuse»,
the balance row comes with it (locked by variant id at the place §5 of `p7-order-plan.md` already
reserves: after debtor's chain, before the order's own writes) and a harness plus a
project-health check prove row = sum.

Cost of journal only: every figure is an aggregate. Stage 2 measures it (list page of 50 articles,
sort by stock, dated list) on a journal of 500 000 rows; the limit and the result are recorded in
`article.md`. The balance row is added then only on a measured need — as plan §8.2 says.

---

## 5. Reservation and consumption from the phase

### 5.1 The algorithm of `JournalStockLedger::bringTo()`

1. Read what the journal holds for (`sourceType`, `sourceRef`): per (line ref, variant id, place)
   the sums `reserved` and `consumed` (consumed = −Σ `quantity_delta` of that source line).
2. Build the targets from the request: per line (line ref, variant id, `main`) → reserved,
   consumed. Every key the journal holds and the request does not name gets the target zero.
3. Apply the stock-keeping rule per variant (Q3) and the reservation rule for negative quantities
   (Q4).
4. Difference per key: `reserved_delta` = target − held, `quantity_delta` = −(consumed target −
   consumed held). Both zero → no row.
5. If any key has consumed target < consumed held and the request carries no confirmation →
   `StockReasonRequiredException` with those line refs; nothing written.
6. Insert one movement per key with a difference, `kind` `source`, the request's trigger and actor,
   the confirmation's reason on the rows that bring stock back. Return `StockResult::booked(n)`.

Steps 1–5 are a pure function (`Stock\StockDifference`) — tested offline without a database.

### 5.2 What each order write does (follows from the algorithm — no special case in code)

| Write | Effect in the journal |
|---|---|
| New order in Eröffnet | nothing |
| Eröffnet → Termin (by hand, start status in Termin, or the order confirmation print) | reserved + quantity per article line |
| Termin → Geliefert (delivery note or by hand) | reservation released, stock − quantity, one row per line |
| Eröffnet → Geliefert directly | stock − quantity (no reservation in between) |
| Termin → Abgeschlossen directly («Fakturieren» of a service order, «Erledigt» by hand) | reservation released, stock − quantity |
| Geliefert → Abgeschlossen («Fakturieren», «Erledigt») | nothing (same target) |
| Posting of the invoice (Fakturiert → Gebucht) | no call (same phase) |
| **Back** Geliefert → Termin / Eröffnet (only without a posted invoice) | stock + quantity, **reason required**; to Termin the reservation is set again |
| Back Termin → Eröffnet | reservation released, no reason |
| Any phase → Abgelegt | everything to zero; from Geliefert **reason required** |
| «Löschen …» of an order | everything to zero; the deletion's reason is the confirmation (built) |
| Quantity of a line changed in Termin | reservation ± difference |
| Quantity of a line LOWERED in Geliefert / Abgeschlossen (invoice still in the Faktura-Journal) | stock + difference, **reason required** |
| Quantity raised in Geliefert / Abgeschlossen | stock − difference |
| Line deleted, or its article changed | the old (line, variant) to zero — in a consuming phase with reason; the new article booked |
| Line with a NEGATIVE quantity (a return) in Geliefert | stock + quantity (an inflow); reservation in Termin: Q4 |
| Service or text line; `stock_exempt` order | nothing |
| The same write twice (reload, second click) | nothing |

### 5.3 Partial delivery

**The order model has none** (checked): the phase is per order, lines move together, a partial
delivery is an order split (ADR-043 decision 8) — and neither a split nor a copy action is built
(`order.md` lists the copy as an owner question). P7b therefore builds nothing for it: stock follows
whatever orders exist. A delivered-quantity column per line would be a schema change on the order
AND the journal key — a decision of its own, not hidden in P7b (Q11).

---

## 6. Write paths, locking, concurrency

### 6.1 The order path — no stock lock (with P1)

Lock order as built and documented (`p7-order-plan.md` §5): `order` range → `sales_order` rows
EXCLUSIVE by id → [booking print: debtor's chain] → **stock** → the order's own writes.

With the journal-only model the stock step takes no lock of its own:

- The only data the ledger READS is the journal of this one source. Every write of that source
  runs under the order's exclusive row lock, so no other unit of work can add to it; the order's
  refreshing re-read happens after that lock, so the read view already contains every committed
  movement of the order. The rule «no plain read before the last lock» holds.
- The ledger WRITES only inserts. Two orders consuming the same article insert two independent
  rows; neither waits for the other; no deadlock is possible between them.
- The slot «stock rows by variant id» of §5 stays reserved for the balance row of Q1/Q2.

### 6.2 Manual movements

`Stock\StockBook::record(StockDocumentDraft): StockDocument` — a DTO in, no `Request`; validates
before the unit of work (kind, note, at least one line, known variant, quantity ≠ 0); one unit of
work: the document, then its movements through `MovementWriter`. No lock (a new document, inserts
only). A double submit is caught by the form token of the window, as elsewhere in the backend.

### 6.3 Stocktake

`Stock\StocktakeService` — `open()`, `enter()` (version checked), `book()` (version checked),
`discard()`. Lock: the `stocktake` row EXCLUSIVE by id, then reads, then inserts. **At most one
open stocktake** per installation (refused otherwise) — two open counts of the same article would
each take their difference against a balance the other is about to change.

Booking: per counted line, expected = Σ `quantity_delta` with `effective_at` ≤ count time;
difference = counted − expected; one movement `kind` `stocktake`, `effective_at` = count time.
Movements booked after the count time (an order delivered at noon) do not disturb the result — the
formula of ADR-043 decision 17. Lines not counted are left alone.

### 6.4 Known limits (to be written into `article.md` at build)

- A lock conflict is answered like everywhere: «nichts gespeichert, neu laden und nochmals
  versuchen» (`LockConflict::is()`), no retry.
- «Verfügbar» on a screen is a figure of the moment it was read, not a promise (unless Q2 = refuse).

### 6.5 What P7b needs from module-order (small, no change of the write path)

1. **A resync for go-live** (§11): `OrderService::resyncStock()` — every order in phase Termin or
   Geliefert that is neither deleted nor `stock_exempt`, each in its own unit of work under its row
   lock, through the same `syncStock()` with trigger `resync`. Idempotent. Article reaches it
   through a registry it declares and order fills (`stockSources` in the config, the model of
   `openWorkChecks` and `invoicePostedListeners`) — article still never names order.
2. **The stocktake warning** (Q7): a check class registered under `openWorkChecks` scope
   `stocktake` (plan §8.2), listing the orders in Termin that hold stock articles.

---

## 7. Articles without stock keeping

A service never moves stock — `stock_relevant` off (the default of a new article).

Plan §8.1 and `article.md` say today: a non-stock variant is treated as target ZERO, so switching
the flag off releases what the journal holds. Thought through against the code, that has two flaws:

- Switching «führt Bestand» OFF while an order sits in Geliefert makes that order's next write
  (e.g. «Fakturieren») want to bring consumed stock back → the user is asked for a «Grund der
  Rückbuchung» for something nobody moved. Orders already Abgeschlossen are never written again
  and keep their consumption — the article ends with a remainder nobody can explain.
- Switching it ON reserves nothing for the orders already in Termin until each is saved again.

**Recommended (Q3): the journal records EVERY article line; «führt Bestand» decides only what is
shown and counted** (stock list, stocktake, warnings, the dated list). Switching the flag then
books nothing and breaks nothing; an article that starts keeping stock is counted once (opening
balance) and has its reservations right from the first minute. Cost: movement rows for services
that nobody looks at. This changes one sentence of the documented contract (nothing in code — the
pending ledger never implemented it) and belongs into the ADR-043 addendum of §12.

---

## 8. Screens — items, boards owed

Every screen follows [`backend-screen.md`](../01-handbook/backend-screen.md); each gets a board on
the developer canvas BEFORE it is built, checked item by item against the checklist and against
the existing board of the same kind (the order list for a list, the order window for a window).
Nothing is drawn here. Placement in the navigation: Q9.

| # | Board | Content to decide on the board |
|---|---|---|
| B1 | **Lager › Bestand** (list) | Standard list of the stock articles: Nr., Bezeichnung, Warengruppe, Einheit, Bestand, Reserviert, Verfügbar; product-group filter (the shared picker); a filter «negativ»; action cell = the most frequent action (proposal: «+ Wareneingang»); row action opens the article's movements. |
| B2 | **Lager › Bewegungen** (list) | The journal, newest first: Datum, Artikel, Art, Menge, Reserviert, Auslöser (order number as text — article does not know order, so a link needs a resolver registered by order; decide on the board), Grund, Wer. Filters: article, kind, period. Read-only; action cell empty or «Korrektur …». |
| B3 | **Window «Lagerbewegung»** | One window for Wareneingang · Korrektur · Schwund · Bruch · Eröffnungsbestand (the kind is chosen by the action that opens it, not by a mode select — recipe §3): mandatory note, article rows with quantity through the existing article picker; save in the action row. |
| B4 | **Lager › Inventur** (list + window) | List of the stocktakes (settled ones in their own last tab); «+ Inventur» (scope: all or a product group); the count window: the count list with expected (shown only if the owner wants it visible while counting), counted, difference; the warning list of Q7 on top; «Zählliste drucken» (PDF); «Inventur buchen …» with confirmation. |
| B5 | **Article list and article window** (change of existing screens) | The column «Bestand» shows the figure instead of «ja / nein»; the article window gets a read-only block Bestand · Reserviert · Verfügbar with a link to the movements. Deviations from the existing article board are stated as questions on the board. |
| B6 | **Order window** (change of an existing screen) | Per article line a quiet hint when the quantity exceeds «verfügbar» (Q10); the existing «Grund der Rückbuchung» stays as built. |
| B7 | **Bestand per Stichtag** | A tool in the toolbar of B1 (date → PDF / CSV of quantity per article); no screen of its own. |

Help: a `list.help` per list, `edit.help` with field sections per window, and the two existing
guides and help texts that say «Lager: noch nicht verfügbar — folgt» (article list, article window,
order list, order window, status window, `Backend/Guide/orderFlow.help`, both READMEs) are
rewritten. Action-cell rows go into `css-backend.md`.

---

## 9. The bookkeeping link — none

**Out of scope, by ADR-043 decision 18:** stock never posts; `module-article` gets no dependency on
`module-financial`. P7b owes the books one thing only: the quantity per article at a date (B7). The
bookkeeper values it and enters the result as a manual journal entry.

A valued list is not possible today even as a convenience: the article has a SALES price history
only, no cost price. Adding one is a decision about the article master, not about stock (Q12).

---

## 10. Storage places — what stays prepared (S2)

Built in P7b, costing one column and one constant:

- `stock_movement.place_code` and `stocktake_line.place_code`, always `StockPlace::MAIN` (`main`).
  A CODE, not an id: places would be file-based master data referenced by code (ADR-043 decision 19).
- The journal key includes the place (P3); every sum is written `GROUP BY variant` over all places.
- `StockLineTarget` and the manual-movement line take an OPTIONAL place later; without it the
  default — no source changes.
- The reservation is kept on the article as a whole (sums ignore the place).

Not built and not prepared further: a place master, a place per order line, splitting a line over
places, transfers between places, a place column on any screen. Adding places later is then: the
master data, a transfer document (two movements), the place field in B3 and B4, a breakdown in B1 —
no migration of existing rows, they all sit in `main`.

---

## 11. Go-live of an installation, and legacy data

`module-order` is released and in use with the pending ledger, so an installation can hold orders
in Termin and Geliefert whose stock was never booked. Switching the journal on without a step
would leave their reservations missing and book the consumption of an already-delivered order
late — after the opening count, i.e. twice.

Proposed sequence (Q5), offered as an announced step on B1 until done:

1. The update brings the journal ledger; from then on every order write books.
2. «Lager in Betrieb nehmen»: runs the resync of §6.5 — reservations of Termin and consumption of
   Geliefert are in the journal (balances may be negative now; that is expected).
3. The opening stocktake: count, enter, book — the counted quantities become the balance.

**Legacy data (S3):** the framework ships no stock import. A project that takes figures over writes
them through `StockBook::record()` with kind `opening` — the one write path, no SQL (ADR-043
consequences). Reservations are never imported: they follow from the open orders (plan §8.4).
Adopted legacy orders stay `stock_exempt`.

---

## 12. Tests, docs, stages

### Tests (asked before every run — `CLAUDE.md` «Ask before every test run»)

| Harness / section | Kind | Proves |
|---|---|---|
| `tests/module-article.php` K (extended) | offline | `StockDifference`: every row of §5.2, idempotence, the reversal rule P5, the key with a changed variant, the rule of Q3 and Q4, thousandths arithmetic at the `DECIMAL(12,3)` limits |
| `tests/module-article.php` N (new) | offline | `StockMovement` persisted in `MovementWriter` only (grep); article names no `Z77\Module\Order`; `StockLedgers::default()` returns the journal ledger |
| `tests/module-article-stock.php` (new, group `sales`) J | DB | migrations + `diff` clean; `bringTo()` walks the phases — sums equal the targets after every step; a repeat books nothing; reversal refused without and booked with a reason; rollback with the caller's unit of work leaves no row |
| same, U | DB | manual movements per kind; a document is never updated; an article with movements is not deletable |
| same, I | DB | stocktake: expected at count time with movements before and after; uncounted lines untouched; second open stocktake refused; version conflict |
| same, R | DB, two processes | two orders consume the same article in parallel — both commit, the sum is exact, no deadlock (model: `persistence-doctrine-tx`) |
| same, V | DB | the measurement of §4.3 (500 000 rows) — reported, with a limit |
| `tests/module-order.php` M (extended) | DB | the REAL ledger behind `OrderService`: create → Termin → Geliefert → «Fakturieren» → back with reason → «Löschen»; quantity edits in Termin and Geliefert; `stock_exempt` books nothing; `resyncStock()` idempotent |
| `tests/module-order.php` C (extended) | offline | the stocktake check lists what Q7 decides |
| screens | offline | listing definitions, help present and within its length limit, the navigation seed (`tests/navigation-seeds.php`) |

A new harness is registered in `tests/groups.php` and follows the harness contract (`testing.md`).

### Docs

`article.md` (entry, file map, a section «stock journal», rules, pending), `order.md` (the «Stock —
NOT built» pending, concurrency limit 3), an **ADR-043 addendum** for what §13 changes (the
non-stock rule Q3, the reservation of a return Q4, the stocktake warning instead of the block Q7,
the kind `receipt` Q6, the place key), `p7-order-plan.md` §8.1 / §8.2 notes, both READMEs,
`CHANGELOG.md`, the roadmap row. `npm run docs:check` green after every stage.

### Stages

Each stage: own commit, a review against ADR-043, topic doc updated, the manual check list for the
owner's deploy. Effort: S = up to a day, M = a few days, L = a week or more.

| # | Stage | Delivers | Effort |
|---|---|---|---|
| 0 | Decisions | §13 answered; ADR-043 addendum written and approved; boards B1–B7 on the canvas, checked against the rules, owner look | S |
| 1 | The journal ledger | `stock_movement`, `MovementWriter`, `StockDifference`, `JournalStockLedger`, `StockLedgers::default()` switched; harness K / N / J / R; order M with the real ledger. **No screen** — the journal fills, the reason flow of the order screens becomes live | M |
| 2 | Figures | Read model (`StockFigures`: on hand, reserved, available, per date); B5 (article list and window), B1 (Bestand), B2 (Bewegungen); the measurement V | M |
| 3 | Manual movements | `stock_document`, `StockBook::record()`, window B3, harness U; the help texts «noch nicht verfügbar» replaced | M |
| 4 | Go-live | `stockSources` registry, `OrderService::resyncStock()`, the step «Lager in Betrieb nehmen» | S |
| 5 | Stocktake | `stocktake` tables, `StocktakeService`, B4 with the count list PDF, the order check under scope `stocktake`, harness I | L |
| 6 | Order window hint and dated list | B6, B7 | S |
| 7 | Close | Docs complete, owner live test on his own installation (opening stocktake), release | S |

Stages 1–4 are the usable minimum (stock moves with the orders, goods come in, figures are
visible); 5–6 can follow in a later release.

---

## 13. Questions for the owner

| # | Question | Options | Recommendation |
|---|---|---|---|
| Q1 | Balance: journal only, or a running balance row beside it? | (a) journal only — sums, no counter, no stock lock · (b) journal + balance row per article, locked on every write | **(a)** — it is what O5 and plan §8.2 say; (b) only if Q2 = refuse or the measurement of stage 2 demands it (§4.3) · **Answered 2026-12-18 (owner): (a).** |
| Q2 | Negative stock (a delivery note for more than the system has)? | (a) allowed, shown red · (b) allowed after a confirmation · (c) refused | **(a)** — the goods are in the hand, the booking lags (a goods receipt not entered yet); a refusal blocks the counter. (c) forces the balance row of Q1 · **Answered 2026-12-18 (owner): (a).** |
| Q3 | «Führt Bestand» switched off or on while orders exist (§7)? | (a) as documented: non-stock = target zero · (b) the journal records every article line, the flag decides only what is shown and counted · (c) the switch is refused while the article holds stock or open orders | **(b)** — no false «Grund der Rückbuchung», no unexplained remainder, reservations right at once · **Answered 2026-12-18 (owner): (b).** |
| Q4 | A return order (negative quantity) in Termin: does it reserve a NEGATIVE quantity (raising «verfügbar» before the goods are back)? | (a) yes, the sign is kept · (b) no — a negative reservation counts as zero, the inflow shows only at Geliefert | **(b)** — goods not yet back are not available; wdv's mixed reservation signs were its confirmed bug (§8.4) · **Answered 2026-12-18 (owner): (b).** |
| Q5 | Go-live: does the journal start with the update for every installation, or is it switched on per installation? | (a) always on, with the step «Lager in Betrieb nehmen» (resync + opening stocktake) whenever the installation starts · (b) a config switch naming the ledger class (the `accountingGateway` model), default off | **(a)** — no setting without need (Rule 2); without stock articles the journal harms nothing · **Answered 2026-12-18 (owner): (a).** |
| Q6 | Manual movement kinds. ADR-043 names stocktake, shrinkage, breakage, correction, opening balance — **goods receipt is missing**. | (a) add «Wareneingang» as its own kind · (b) also «Entnahme / Eigenverbrauch» · (c) keep the five, a receipt is a «Korrektur» | **(a)** — the most frequent manual movement must be findable in the journal; own use stays a «Korrektur» with its note until someone needs the figure · **Answered 2026-12-18 (owner): (a).** |
| Q7 | Stocktake and open orders. ADR-043 decision 17 BLOCKS while stock-relevant orders are unbooked. With phases, «unbooked» can only mean orders in Termin — and a shop always has some. | (a) block · (b) warn: the list is shown before counting, the user decides · (c) warn only for orders in Termin whose delivery date is past | **(b)** — a block makes the stocktake impossible in running business; amends decision 17. Also proposed: one open stocktake at a time, scope = all or one product group, uncounted lines untouched · **Answered 2026-12-18 (owner): (b), with one open stocktake at a time, scope all or one product group, uncounted lines untouched.** |
| Q8 | S3 «discrepancies are booked to a special account»: my reading — in the STOCK journal, a movement kind of its own («Eröffnungsbestand» / «Übernahmedifferenz») with a note, written by the project's import; no ledger account, because stock never posts. Right? | (a) yes, a stock kind · (b) no, a ledger account is meant | **(a)** — (b) would reopen ADR-043 decision 18 · **Answered 2026-12-18 (owner): (a), a stock kind.** |
| Q9 | Where do the screens live? | (a) an own group «Lager» in the area Auftragswesen: Bestand · Bewegungen · Inventur · (b) inside Stammdaten › Artikel · (c) an own area «Lager» | **(a)** — daily work next to the orders; master data stays master data. Shown on the boards · **Answered 2026-12-18 (owner): (a).** |
| Q10 | Show «verfügbar» in the order window per line (a hint when the quantity exceeds it)? | (a) yes, a quiet hint · (b) no, only on the stock screens | **(a)**, in stage 6 — it is the moment the figure is needed · **Answered 2026-12-18 (owner): (a), in stage 6.** |
| Q11 | Partial delivery stays an order split (ADR-043 decision 8) and P7b builds nothing for it — agreed? And: the «erledigt, nicht lagerwirksam» for collective orders noted for P7b in the ADR-043 addendum 2026-12-04 point 8 — what is meant, and is it part of P7b? | (a) both later, with the order split / the collective invoice · (b) part of P7b — then it needs its own description | **(a)** — neither a split nor a collective order exists in the model today · **Answered 2026-12-18 (owner): (a); what «erledigt, nicht lagerwirksam» meant stays to be described with the collective order.** |
| Q12 | Stock value: quantities only (the bookkeeper values), no cost price on the article? | (a) quantities only · (b) add a cost price and a valued list (still no posting) | **(a)** — ADR-043 decision 18; (b) is an article-master decision of its own · **Answered 2026-12-18 (owner): (b), NOT the recommendation — the VARIANT carries a cost price (Einstandswert) — where its stock and its sales price (`Price` → `Variant`) are; the stocktake list shows quantity × that cost price per line and the total. The list values only: it blocks nothing, corrects nothing and posts nothing; the fiduciary writes down a share of the value (the Swiss tax practice of the goods reserve). Amends ADR-043 decision 18 (addendum owed).** |

---

## 14. Contradictions with existing documents

To be recorded where they belong once §13 is answered — none is changed by this draft.

1. **Plan §8.1 / `article.md` «a non-stock variant counts as target zero»** — replaced if Q3 = (b).
2. **ADR-043 decision 17 «blocked while stock-relevant orders are unbooked»** — becomes a warning
   if Q7 = (b).
3. **ADR-043 decision 16** lists five correction reasons; a goods receipt is a sixth kind (Q6).
4. **ADR-043 decision 10 «own tables … for balance, reservation and movement journal»** — with Q1 =
   (a) there is ONE table for all three; the decision's purpose (not columns on the variant) holds.
5. **Plan §5 lock order «stock rows (P7b, by variant id)»** — with Q1 = (a) the slot stays empty.
6. **Bauplan §4b A7 «no storage locations»** — already amended by plan §8.2 (owner 2026-12-17);
   §10 carries it out.
7. **`StockLineTarget`'s class comment** still says the source computes the targets «from its own
   status flags»; since the addendum 2026-10-15 it is the phase. A comment fix with stage 1.
8. **ADR-043 decision 18 «quantities only»** — the owner (Q12, 2026-12-18): a cost price on the variant and a
   valued stocktake list with its total; still no posting. Needs the addendum and a stage (article field + list).
