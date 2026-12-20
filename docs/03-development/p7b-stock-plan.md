# P7b — stock management (Lagerbewirtschaftung): the journal behind the stock seam

**Status:** `[APPROVED]` — 2026-12-18. Drafted the same day; the owner answered Q1–Q12 (§13, Q12
against the recommendation); the answers are recorded in the
[ADR-043 addendum 2026-12-18](../02-decisions/adr-043-order-status-and-stock-movements.md#addendum-2026-12-18--p7b-stock-owner)
and worked into this plan; §14 is worked off. **Stage 1 built 2026-12-18** (the journal ledger —
§12 «Settled while building»); **stage 2 built 2026-12-18** (figures, cost price, Lager › Bestand /
Bewegungen, the article list and window, the measurement; its
readings in §12 «Settled while building», for the owner's look); **stage 3 built 2026-12-19**
(manual movements, the window «Lagerbewegung», the help texts); **stage 4 built 2026-12-19**
(go-live, «Lager in Betrieb nehmen») — both approved by the owner 2026-12-19, stage 3 with a guard
until the go-live step is done (§12 stage 3 point 9); **stage 5 built 2026-12-19** (the stocktake);
**stage 6 built 2026-12-19** (the «verfügbar» hint, «Bestand per Stichtag»); **stage 7 (close): docs,
help, upgrade note and a walk through a whole installation done 2026-12-20** — open are the owner's
live test and the release. As built: [`article.md`](../topics/article.md) «stock in short». Triage
([`triage.md`](triage.md)): data model defined (§4), questions decided (§13), dependencies built
(P7 slim's seam, §3), effort estimated (§12). **One item stays open, deferred:** what «erledigt,
nicht lagerwirksam» for collective orders means (ADR-043 addendum 2026-12-04 point 8) — described
with the collective order, not part of P7b (Q11).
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
the stocktake with its valued list; the cost price on the variant (Q12); stock figures on the
article list and in the order window; the screens «Bestand», «Bewegungen», «Inventur»; the dated
balance list; go-live of an installation that already has orders.

**Not in P7b:** storage places (prepared only, §10); purchase orders and supplier deliveries as
documents (a goods receipt is a manual movement); minimum stock and reorder proposals; batches,
serial numbers, best-before dates; part lists (A7 «later»); any ledger posting and any valuation
beyond the valued stocktake list (§9); the import of legacy stock (the project's matter, §2); a
line-level delivery status, a partial delivery, the collective order (ADR-043 decision 8, Q11).

---

## 2. Decisions that bind this plan

### Owner decisions 2026-12-17 (binding)

| # | Decision |
|---|---|
| S1 | **The PHASE of an order controls reservation and stock, never its status.** Eröffnet (`new`) = neither · Termin (`confirmed`) = reserved · Geliefert (`delivered`) = consumed, not reserved · Abgeschlossen (`closed`) = consumed, not reserved · Abgelegt (`cancelled`) = neither. A project status such as «Vorgemerkt» reserves only if the project places it under the phase Termin. |
| S2 | **Storage places are PREPARED, not built** — the interfaces must not block a later stock in several places (shop, cellar, external store). Recorded in `p7-order-plan.md` §8.2; carried out in §10 below. |
| S3 | **The import of legacy data is the project's matter, not the framework's.** Discrepancies are booked to a special account; nothing is reconstructed. («Special account» in stock terms: a stock movement kind with a note, no ledger account — Q8, ADR-043 addendum 2026-12-18 point 8.) |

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

### Owner answers 2026-12-18 (binding)

Q1–Q12 of §13, recorded in the ADR-043 addendum 2026-12-18 (points 1–12 follow the questions).
In short: journal only (Q1); negative stock allowed, shown red (Q2); every article line journalled,
«führt Bestand» decides what is shown and counted (Q3); a negative reservation counts as zero (Q4);
always on with the step «Lager in Betrieb nehmen» (Q5); goods receipt as a kind (Q6); the stocktake
warns, one open at a time, scope all or one product group, uncounted lines untouched (Q7); legacy
differences as a stock kind (Q8); the group «Lager» under Auftragswesen (Q9); the «verfügbar» hint
in the order window (Q10); partial delivery and collective order later (Q11); a cost price on the
variant and a valued stocktake list (Q12).

### Build design of this plan

P1 is the owner's answer to Q1. P2–P8 are build design inside ADR-043 — not owner questions; each
stage's review against ADR-043 checks them.

| # | Design | Why |
|---|---|---|
| P1 | **The journal is the only truth; no balance row, no counter** (Q1 — owner, 2026-12-18). Balance and reservation are `SUM()` over `stock_movement`. | Owner O5 («sums of a movement journal, never counters»), ADR-043 decision 15, plan §8.2 («a cached balance row only if a measured need appears»). The wdv balances drifted because they were counters (§8.4). |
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
| `stocktake_line` | `id`; `stocktake_id` (FK, cascade); `variant_id` (FK); `place_code`; `counted` DECIMAL(12,3) NULL (null = not counted); `note`. The expected quantity is computed, never stored before booking; at booking it is written to the line (`expected`) as the record of what the difference was taken against, and so is the variant's cost price of that moment (`cost_price` money NULL) — a booked list keeps its value when the article's cost price changes later (§4.4). |
| `article_variant` (existing, one column added) | `cost_price` money (`MoneyType`, DECIMAL(15,2)) NULL — the cost price («Einstandswert») of the variant, null = none entered (§4.4). |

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

### 4.3 Journal only, or a running balance (Q1 — decided: journal only)

**Decided: journal only (P1; owner Q1, and Q2 = allowed, so nothing forces the balance row).** The write path of an order needs only what the journal holds
for THIS order, and that is protected by the order's own row lock (§6.1). Nothing has to be locked
or kept in step per article, so nothing can drift and no stock row enters the lock order.

The alternative — a `stock_balance` row per (variant, place), updated with every movement — is
needed in exactly one case: when a write must judge the CURRENT balance under concurrency, i.e.
when negative stock is REFUSED (Q2). Under InnoDB's REPEATABLE READ a plain `SUM()` inside the
order's unit of work reads the snapshot taken at the order's re-read and can miss a movement
committed meanwhile; only a locking read of one balance row is exact. Q2 was answered «allowed»,
so the balance row is not built. (Kept for the record: a later refusal would bring it, locked by
variant id at the place §5 of `p7-order-plan.md` reserves — after debtor's chain, before the
order's own writes — with a harness and a project-health check proving row = sum.)

Cost of journal only: every figure is an aggregate. Stage 2 measures it (list page of 50 articles,
sort by stock, dated list) on a journal of 500 000 rows; the limit and the result are recorded in
`article.md`. The balance row is added then only on a measured need — as plan §8.2 says.

### 4.4 The cost price (Q12)

Owner 2026-12-18: the VARIANT carries a cost price («Einstandswert») — where its stock (the journal
is keyed by variant id) and its sales price (`Price` → `Variant`, table `article_price`) are.

- **Field:** `AbstractVariant::$costPrice` (`?Money`, column `article_variant.cost_price`,
  `MoneyType` — DECIMAL(15,2) in the base currency, ADR-042 decision 3), null = not entered. A
  standard field, so it lives in the mapped superclass; the empty `Variant` stays empty (a project
  override repeats nothing new). It is master data, not a stock figure — ADR-043 decision 10 is
  untouched.
- **Write path:** the one article save — `ArticleDraft` carries it, `ArticleValidator` checks it
  (optional; not negative, two decimals, «'» grouping — the price field's rule), `ArticleService`
  writes it on the default variant through a method only the service calls (as `identify()`).
  The article window shows ONE field «Einstandswert» beside the price (the mask is flat, the default
  variant is hidden — owner Q2 of P6 slim); variants with options are not built, so there is no
  per-variant mask yet.
- **Migration:** module-article, schema only (`ALTER TABLE article_variant ADD cost_price
  NUMERIC(15, 2) DEFAULT NULL`), no data step — existing variants have none. `z77-db diff` clean.
- **Build defaults, shown on board B5 for the owner's look (not asked in §13):** ONE current value,
  no history (the sales price has one because an order line snapshots it by date; the cost price is
  read only by the stocktake, which snapshots it itself — §4.1 `stocktake_line.cost_price`); no
  price mode — the amount as the company carries the goods in its books (the help says: without
  input tax when the company reclaims it); not shown on the article list by default (a choosable
  column under «Spalten»).
- **What reads it:** only the valued stocktake list (§6.3, B4). It blocks, corrects and posts
  nothing; no stock movement carries a value.

---

## 5. Reservation and consumption from the phase

### 5.1 The algorithm of `JournalStockLedger::bringTo()`

1. Read what the journal holds for (`sourceType`, `sourceRef`): per (line ref, variant id, place)
   the sums `reserved` and `consumed` (consumed = −Σ `quantity_delta` of that source line).
2. Build the targets from the request: per line (line ref, variant id, `main`) → reserved,
   consumed. Every key the journal holds and the request does not name gets the target zero.
3. Apply the reservation rule for negative quantities (Q4): a negative reserved target counts as
   zero. There is NO stock-keeping rule here (Q3): every article line is booked whatever
   «führt Bestand» says — the ledger does not read the flag.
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
| Line with a NEGATIVE quantity (a return) in Geliefert | stock + quantity (an inflow); in Termin no reservation (Q4) |
| Line of an article without «führt Bestand» (a service) | booked like any article line — never shown or counted (Q3) |
| Text line, old free line; `stock_exempt` order | nothing (not sent) |
| The same write twice (reload, second click) | nothing |

### 5.3 Partial delivery

**The order model has none** (checked): the phase is per order, lines move together, a partial
delivery is an order split (ADR-043 decision 8) — and neither a split nor a copy action is built
(`order.md` lists the copy as an owner question). P7b therefore builds nothing for it: stock follows
whatever orders exist. A delivered-quantity column per line would be a schema change on the order
AND the journal key — a decision of its own, not hidden in P7b. **Decided (Q11): later**, with the
order split / the collective invoice; the «erledigt, nicht lagerwirksam» for collective orders is
described then (the one open item, status above).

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
- The slot «stock rows by variant id» of §5 stays EMPTY (Q1 journal only, Q2 negative allowed —
  ADR-043 addendum 2026-12-18 point 1).

### 6.2 Manual movements

`Stock\StockBook::record(StockDocumentDraft): StockDocument` — a DTO in, no `Request`; validates
before the unit of work (kind, note, at least one line, known variant, quantity ≠ 0); one unit of
work: the document, then its movements through `MovementWriter`. No lock (a new document, inserts
only). A double submit is caught by the form token of the window, as elsewhere in the backend.

### 6.3 Stocktake

`Stock\StocktakeService` — `open()`, `enter()` (version checked), `book()` (version checked),
`discard()`. Lock: the `stocktake` row EXCLUSIVE by id, then reads, then inserts. **At most one
open stocktake** per installation (refused otherwise; owner Q7) — two open counts of the same
article would each take their difference against a balance the other is about to change. **Scope**
(Q7): all stock articles, or ONE product group with its sub-groups.

Before counting, the open orders in Termin that hold stock articles are LISTED — a warning, not a
block (Q7, ADR-043 addendum 2026-12-18 point 7; the check of §6.5 point 2).

Booking: per counted line, expected = Σ `quantity_delta` with `effective_at` ≤ count time;
difference = counted − expected; one movement `kind` `stocktake`, `effective_at` = count time.
Movements booked after the count time (an order delivered at noon) do not disturb the result — the
formula of ADR-043 decision 17. **Lines not counted are left untouched** (Q7) — no movement.

**The valued stocktake list (Q12).** The list of a stocktake shows per line the quantity × the
variant's cost price (§4.4) and the total; at booking the cost price is written to the line, so the
booked list keeps its value. Build defaults for board B4 (not asked in §13): the quantity is the
counted one, an uncounted line shows its expected quantity marked «nicht gezählt»; a line without
cost price shows «–» and the total says how many lines have none; a negative quantity gives a
negative value (red). The value blocks nothing, corrects nothing, posts nothing — the fiduciary
takes the total into the books and writes down a share (the goods reserve).

### 6.4 Known limits (to be written into `article.md` at build)

- A lock conflict is answered like everywhere: «nichts gespeichert, neu laden und nochmals
  versuchen» (`LockConflict::is()`), no retry.
- «Verfügbar» on a screen is a figure of the moment it was read, not a promise — nothing refuses on
  stock (Q2: negative stock allowed, shown red).

### 6.5 What P7b needs from module-order (small, no change of the write path)

1. **A resync for go-live** (§11): `OrderService::resyncStock()` — every order in phase Termin or
   Geliefert that is neither deleted nor `stock_exempt`, each in its own unit of work under its row
   lock, through the same `syncStock()` with trigger `resync`. Idempotent. Article reaches it
   through a registry it declares and order fills (`stockSources` in the config, the model of
   `openWorkChecks` and `invoicePostedListeners`) — article still never names order.
2. **The stocktake warning** (Q7 — a warning, not a block): a check class registered under
   `openWorkChecks` scope `stocktake` (plan §8.2), listing the orders in Termin that hold stock
   articles.

---

## 7. Articles without stock keeping

A service is an article with `stock_relevant` off (the default of a new article; the flag is a
column of the PRODUCT, `AbstractProduct::isStockRelevant()`).

**Decided (Q3 = b, ADR-043 addendum 2026-12-18 point 3):** the journal records every article line;
«führt Bestand» decides only what is shown and counted. The reasoning, kept for the record —
plan §8.1 and `article.md` said: a non-stock variant is treated as target ZERO, so switching the
flag off releases what the journal holds. Thought through against the code, that has two flaws:

- Switching «führt Bestand» OFF while an order sits in Geliefert makes that order's next write
  (e.g. «Fakturieren») want to bring consumed stock back → the user is asked for a «Grund der
  Rückbuchung» for something nobody moved. Orders already Abgeschlossen are never written again
  and keep their consumption — the article ends with a remainder nobody can explain.
- Switching it ON reserves nothing for the orders already in Termin until each is saved again.

**So: the journal records EVERY article line; «führt Bestand» decides only what is shown and
counted** (stock list, stocktake, warnings, the dated list). Switching the flag then books nothing
and breaks nothing; an article that starts keeping stock is counted once (opening balance) and has
its reservations right from the first minute. Cost: movement rows for services that nobody looks
at. This changes one sentence of the documented contract (nothing in code — the pending ledger
never implemented it); recorded in the ADR-043 addendum 2026-12-18 point 3, `article.md` follows
at stage 1.

---

## 8. Screens — items, boards owed

**Board answers (owner 2026-12-18)** — the eleven questions on the boards LagerBestand, LagerBewegungen, LagerInventur,
LagerArtikel, LagerAuftrag (drawn 2026-12-18, not on the canvas yet), each the drawn option:
1. Bestand: the row's leading cell is a ⋮ (Bewegungen · Artikel öffnen · Wareneingang … · Korrektur …).
2. «Bestand per Stichtag» also shows Einstandswert, Wert per line and the total.
3. The lock of an order movement opens the order (module-order registers the resolver).
4. The action cell of Bewegungen is the same as in Bestand.
5. No Einstandswert in the goods receipt — only in the article.
6. Soll and Differenz are shown in the count window; the printed count list has no Soll.
7. Uncounted articles are on the valued list with the stock at the count time, marked.
8. **Answered 2026-12-18 (owner):** the booked stocktake is FROZEN — its lines keep quantity, expected quantity and
   the cost price of the closing day, so its valued list never changes; the dated balance list (B7) is computed on every
   call with today's cost price and is a working tool, not the year-end list. «Booking» writes quantity differences into
   the STOCK journal only; the fiduciary posts the change of inventory by hand (decision 18). The owner's way of working,
   which the design must carry: a rolling count over the year (manual corrections or a stocktake of one product group);
   in January a stocktake «all» with the count time 31.12. in the PAST, only the corrections entered, closed = frozen.
   **A later correction** (bottles forgotten) is a NEW stocktake with the same count time; when two booked stocktakes
   have the same count time, the older one is shown «ersetzt durch Inventur <n>» — readable, no longer valid; the
   fiduciary gets the newest. A booked stocktake is never reopened. The button is «Inventur abschliessen» (owner: «abschliessen oder einfrieren»; «abschliessen» matches the tab «Abgeschlossen»), never «buchen»
9. «Führt Bestand» moves into the new section «Lager» of the article window.
10. The cost price is one value, no history.
11. The «verfügbar» hint shows only when the quantity exceeds it.

Every screen follows [`backend-screen.md`](../01-handbook/backend-screen.md); each gets a board on
the developer canvas BEFORE it is built, checked item by item against the checklist and against
the existing board of the same kind (the order list for a list, the order window for a window).
Nothing is drawn here. Placement in the navigation (Q9, decided): an own group «Lager» in the
area Auftragswesen — Bestand · Bewegungen · Inventur.

| # | Board | Content to decide on the board |
|---|---|---|
| B1 | **Lager › Bestand** (list) | Standard list of the stock articles: Nr., Bezeichnung, Warengruppe, Einheit, Bestand, Reserviert, Verfügbar — a negative figure red (Q2); product-group filter (the shared picker); a filter «negativ»; action cell = the most frequent action (proposal: «+ Wareneingang»); row action opens the article's movements; the announced step «Lager in Betrieb nehmen» until done (§11). |
| B2 | **Lager › Bewegungen** (list) | The journal, newest first: Datum, Artikel, Art, Menge, Reserviert, Auslöser (order number as text — article does not know order, so a link needs a resolver registered by order; decide on the board), Grund, Wer. Filters: article, kind, period. Read-only; action cell empty or «Korrektur …». |
| B3 | **Window «Lagerbewegung»** | One window for Wareneingang · Korrektur · Schwund · Bruch · Eröffnungsbestand (the kind is chosen by the action that opens it, not by a mode select — recipe §3): mandatory note, article rows with quantity through the existing article picker; save in the action row. |
| B4 | **Lager › Inventur** (list + window) | List of the stocktakes (settled ones in their own last tab); «+ Inventur» (scope: all or a product group — Q7; refused while one is open); the count window: the count list with expected (shown only if the owner wants it visible while counting), counted, difference; the warning list of Q7 on top (a warning, no block); «Zählliste drucken» (PDF); «Inventur buchen …» with confirmation; **the valued list** (Q12, §6.3): per line quantity × Einstandswert and the total, as a screen column and as «Bewertete Inventurliste drucken» (PDF) — the build defaults of §6.3 on the board as questions. |
| B5 | **Article list and article window** (change of existing screens) | The column «Bestand» shows the figure instead of «ja / nein»; the article window gets a read-only block Bestand · Reserviert · Verfügbar with a link to the movements, and the field **«Einstandswert»** beside the price (Q12, §4.4 — with its help section); «Einstandswert» a choosable list column. Deviations from the existing article board and the build defaults of §4.4 are stated as questions on the board. |
| B6 | **Order window** (change of an existing screen) | Per article line a quiet hint when the quantity exceeds «verfügbar» (Q10, decided — a hint, never a refusal); the existing «Grund der Rückbuchung» stays as built. |
| B7 | **Bestand per Stichtag** | A tool in the toolbar of B1 (date → PDF / CSV of quantity per article); no screen of its own. |

Help: a `list.help` per list, `edit.help` with field sections per window, and the two existing
guides and help texts that say «Lager: noch nicht verfügbar — folgt» (article list, article window,
order list, order window, status window, `Backend/Guide/orderFlow.help`, both READMEs) are
rewritten. Action-cell rows go into `css-backend.md`.

---

## 9. The bookkeeping link — none; a valued list

**Out of scope, by ADR-043 decision 18:** stock never posts; `module-article` gets no dependency on
`module-financial`. P7b owes the books two things: the quantity per article at a date (B7), and —
owner Q12, ADR-043 addendum 2026-12-18 point 12 — the **valued stocktake list** (quantity × the
variant's cost price, the total; §4.4, §6.3, B4). The fiduciary takes the total, writes down a share
of it (the Swiss tax practice of the goods reserve) and enters the result as a manual journal entry.
The list blocks, corrects and posts nothing.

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

Decided (Q5 = a, ADR-043 addendum 2026-12-18 point 5): the journal is always on, no setting; the
sequence below is offered as the announced step «Lager in Betrieb nehmen» on B1 until done:

1. The update brings the journal ledger; from then on every order write books.
2. «Lager in Betrieb nehmen»: runs the resync of §6.5 — reservations of Termin and consumption of
   Geliefert are in the journal (balances may be negative now; that is expected).
3. The opening stocktake: count, enter, book — the counted quantities become the balance.

**Legacy data (S3):** the framework ships no stock import. A project that takes figures over writes
them through `StockBook::record()` with kind `opening` — the one write path, no SQL (ADR-043
consequences); a difference found at the takeover is such a movement with a note saying so (Q8 —
a stock kind, no ledger account). Reservations are never imported: they follow from the open orders (plan §8.4).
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
| same, I | DB | stocktake: expected at count time with movements before and after; uncounted lines untouched; second open stocktake refused; scope of one product group with its sub-groups; version conflict; the valued list — quantity × cost price, the total, a line without cost price, the cost price written at booking and kept after a later change |
| `tests/module-article.php` A / B (extended) | offline / DB | the cost price: validator (optional, not negative, two decimals), the save writes it on the default variant, the migration + `diff` clean |
| same, R | DB, two processes | two orders consume the same article in parallel — both commit, the sum is exact, no deadlock (model: `persistence-doctrine-tx`) |
| same, V | DB | the measurement of §4.3 (500 000 rows) — reported, with a limit |
| `tests/module-order.php` M (extended) | DB | the REAL ledger behind `OrderService`: create → Termin → Geliefert → «Fakturieren» → back with reason → «Löschen»; quantity edits in Termin and Geliefert; `stock_exempt` books nothing; `resyncStock()` idempotent |
| `tests/module-order.php` C (extended) | offline | the stocktake check lists what Q7 decides |
| screens | offline | listing definitions, help present and within its length limit, the navigation seed (`tests/navigation-seeds.php`) |

A new harness is registered in `tests/groups.php` and follows the harness contract (`testing.md`).

### Docs

`article.md` (entry, file map, a section «stock journal», the cost price, rules, pending — the
«target zero» sentence of «stock seam» rewritten at stage 1), `order.md` (the «Stock — NOT built»
pending, concurrency limit 3), `p7-order-plan.md` §8.1 / §8.2 at stage 1, both READMEs,
`CHANGELOG.md`, the roadmap row. `npm run docs:check` green after every stage. **Done 2026-12-18:**
the [ADR-043 addendum 2026-12-18](../02-decisions/adr-043-order-status-and-stock-movements.md#addendum-2026-12-18--p7b-stock-owner)
(all twelve answers, the place key) and the pointers in `article.md` / `order.md` / `p7-order-plan.md`.

### Stages

Each stage: own commit, a review against ADR-043, topic doc updated, the manual check list for the
owner's deploy. Effort: S = up to a day, M = a few days, L = a week or more.

| # | Stage | Delivers | Effort |
|---|---|---|---|
| 0 | Decisions | §13 answered (done 2026-12-18); ADR-043 addendum written (done 2026-12-18); boards B1–B7 on the canvas, checked against the rules, owner look | S |
| 1 | The journal ledger | `stock_movement`, `MovementWriter`, `StockDifference` (Q4's zero rule; no stock-keeping rule — Q3), `JournalStockLedger`, `StockLedgers::default()` switched; the `StockLineTarget` comment (§14 item 7); harness K / N / J / R; order M with the real ledger. **No screen** — the journal fills, the reason flow of the order screens becomes live | M |
| 2 | Figures and cost price | Read model (`StockFigures`: on hand, reserved, available, per date); **the cost price** (§4.4: migration `article_variant.cost_price`, `AbstractVariant`, draft / validator / service, the field «Einstandswert» in the article window, harness article A / B); B5 (article list and window), B1 (Bestand), B2 (Bewegungen); the measurement V | M |
| 3 | Manual movements | `stock_document`, `StockBook::record()`, window B3, harness U; the help texts «noch nicht verfügbar» replaced | M |
| 4 | Go-live | `stockSources` registry, `OrderService::resyncStock()`, the step «Lager in Betrieb nehmen» | S |
| 5 | Stocktake | `stocktake` tables (with `stocktake_line.cost_price`), `StocktakeService`, B4 with the count list PDF and **the valued stocktake list** (screen + PDF, §6.3), the order check under scope `stocktake` (a warning), harness I | L |
| 6 | Order window hint and dated list | B6, B7 | S |
| 7 | Close | Docs complete, owner live test on his own installation (opening stocktake), release | S |

Stages 1–4 are the usable minimum (stock moves with the orders, goods come in, figures are
visible); 5–6 can follow in a later release.

### Settled while building

**Stage 1 (2026-12-18)** — `stock_movement` (migration `Version20261218150000`, schema only),
`Stock\Entities\StockMovement`, `Stock\Repositories\StockMovementRepository::heldBy()`,
`StockDifference`, `StockDelta`, `MovementWriter`, `JournalStockLedger`, `StockPlace`,
`Thousandths`; `StockLedgers::default()` returns the journal ledger; the `StockLineTarget` comment
(§14 item 7). Harness `tests/module-article.php` K17–K40 / N1–N5, `tests/module-article-stock.php`
O / J / R (new, group `sales`), `tests/module-order.php` M63–M72. Decided at build:

1. **The reversal rule for returns (P5) — confirmed by the owner 2026-12-18.** A
   reason is asked only where the journal holds a POSITIVE consumption for the key and the target
   lies below it. Read literally, P5 («consumed target lower than what the journal holds») would
   ask a «Grund der Rückbuchung» whenever a return (negative quantity) reaches Geliefert (held 0,
   target −1) or grows — nothing consumed comes back there (ADR-043 decision 14), and §5.2 books a
   return in Geliefert as a plain inflow. P5's own second sentence (a return edited down needs
   none) holds. A line edited from +2 to −1 in Geliefert asks (consumed stock comes back).
2. **Namespaces.** The entity and its repository live in `Stock\Entities` / `Stock\Repositories`
   — the repository convention (`…\Entities\X` → `…\Repositories\XRepository`) needs the
   `Entities` segment; the whole journal stays under `Z77\Module\Article\Stock` (a later
   `module-stock` is still a namespace move).
3. **The variant index.** `z77-db diff` adds Doctrine's own index for the foreign key
   (`IDX_…` on `variant_id`) beside `idx_stock_movement_variant` (`variant_id`, `place_code`,
   `effective_at`); kept, so `diff` stays clean.
4. **A movement beyond `DECIMAL(12,3)`** (a key moved from −999 999 999.999 to +999 999 999.999)
   is refused with `\RangeException` before anything is written — not split into two rows.
5. **The actor.** The movements carry the REQUEST's actor (mandatory there);
   `StockLedgers::default()` keeps its `$actor` parameter for the signature the sources call.
6. **`PendingStockLedger` stays** — as a harness double (`tests/module-debtor.php` wraps it in
   section O / F5); production never uses it.
7. **The ledger joins the caller's unit of work through the transaction port** (`run()` — nested
   joins, depth 0 opens its own) and flushes its inserts, so a second call in the same unit of work
   reads the first (harness J14). The difference is computed BEFORE anything is persisted; a
   refusal writes nothing.
8. **«Fakturieren» with the real ledger** is not driven by `tests/module-order.php` M (no payment
   set-up there); `tests/module-debtor.php` O books orders through the default ledger since this
   stage — run green 2026-12-18 (835/0).
9. **What an installation experiences before stage 4:** the journal starts empty; an order that
   stood in Termin / Geliefert before the update books its difference on its next write
   (consumption late, no reservation release) and asks no reason when moved back. Nothing is shown;
   stage 4's resync makes the journal whole. Recorded in `article.md` `## stock journal`.

**Stage 2 (2026-12-18)** — `StockFigures` / `StockFigure` (read model), `QuantityFormat`,
`StockKind`, the source-link registry `StockSourceLink` / `StockSourceLinks` (config key
`stockSourceLinks`; module-order's `OrderStockSourceLink`), `StockListRow` / `StockMovementRow`
and the screen queries in `StockMovementRepository` (`stockList()`, `movements()`, counts,
`sumsOf()`, `onHandAt()`); the cost price (migration `Version20261218170000`, `AbstractVariant`,
draft / validator / service); the screens Lager › Bestand (`Ui\StockControllerTrait`,
`StockListing`) and Lager › Bewegungen (`Ui\StockMovementControllerTrait`, `StockMovementListing`)
mounted under `/backend/order/stock` and `/backend/order/stock-movement`; the article list and
window (B5); the menu group «Lager»; `.be-list__cell--negative`. Harness `tests/module-article.php`
A25–A28, B6c, W1–W5, K40 (narrowed), S1–S12; `tests/module-article-stock.php` O3, J3a, F1–F7,
V1–V3; `tests/navigation-seeds.php` NSEED-2g / 7e (expectations updated, green 2026-12-19). Readings — the
owner confirms or corrects them at his look (none changes what is booked):

1. **Action cells stay EMPTY** on Bestand and Bewegungen — «+ Wareneingang» (B1's proposal, board
   answer 4) needs the manual movements of stage 3. The ⋮ menu of Bestand has «Bewegungen» and
   «Artikel öffnen» only; «Wareneingang …» / «Korrektur …» (answer 1) follow with stage 3, the
   step «Lager in Betrieb nehmen» with stage 4, «Bestand per Stichtag» (answer 2) with stage 6 —
   `StockFigures::onHandAt()` is built and measured, it has no screen yet.
2. **The filter «Art»** offers Alle, each source by its word («Auftrag» — answer 3's resolver
   gives the word too) and the six kinds of §4.1. The board's «Übernahmedifferenz» is NOT a kind
   of §4.1 (Q8 names it as the second name of the opening kind) — left out; to decide with stage
   3. The opening kind reads «Anfangsbestand» as on the board (B3 and Q8 say «Eröffnungsbestand»).
3. **«Status»** keeps the order of every other list — Aktive · Alle · Inaktive (the board drew
   Aktive · Inaktive · Alle).
4. **Quantities**: a whole number without decimals («24»), any other without trailing
   zeros («14.25»), as order and invoice write it (owner 2026-12-19 — the board drew «14.250»);
   «'» groups thousands; «−».
5. **«Zeitpunkt»** in Bewegungen is `effective_at` (a stocktake difference at its count time, §4.1),
   sorted newest first with the id as the tie; the column search takes a day, a month or a year.
6. **What is shown**: Bestand and Bewegungen show only articles that «führen Bestand» (Q3); one row
   per VARIANT (today one per article). The «Art.-Nr.» search is a PART match — «Bewegungen» from
   an article (Bestand's ⋮, the article window) may also list a longer number that contains it.
7. **The cost price** is one value: an emptied field REMOVES it (the price, by contrast, keeps its
   history). «Einstandswert» stands in the new section «Lager» of the article window together with
   «Führt Bestand» (board answer 9 — the switch moved out of the tax row), not beside the price.
   The figures there show only for a SAVED article that «führt Bestand»; «Bewegungen» behind the
   separator waits while the form holds unsaved changes (it leaves the window — backend-screen.md
   §4). Lager › Bestand shows «Einstandswert» and «Wert» (Bestand × Einstandswert, red when
   negative) as columns off by default.
8. **The source link** is a registry of its own, `stockSourceLinks` (read-only words and window
   addresses), apart from stage 4's `stockSources` (the resync). A source without a link shows
   «Beleg», its type and reference; a trigger it does not answer shows as stored.
9. **Help**: the ARTICLE help («Führt Bestand», the list's «Bestand») is rewritten now — it said no
   stock is shown, false from this stage on. module-order's help texts «Lager: noch nicht verfügbar
   — folgt» stay for stage 3 as planned; its `OrderStatusController/edit.help` still says the
   article decides whether a line moves stock (wrong since stage 1, Q3) — stage 3.
10. **The measurement** (§4.3, harness V): limit 1 000 ms per list query, best of three; all
    within (the slowest, Bewegungen unfiltered with its count, 607 ms on 500 016 rows) —
    `article.md` `## stock figures and screens`. No balance row (Q1 holds); no index added.
11. **The menu**: the group «Lager» sits after «Mahnungen» under Auftragswesen (sort 6), «Bestand»
    before «Bewegungen». An installation gets the three entries from the seed `module-article.json` (the installer adds missing seed entries — navigation.md).
12. **K40** (stage 1's «no stock code reads «führt Bestand»») is narrowed to the write path: the
    repository's two screen queries filter by the flag (what is SHOWN, Q3); `heldBy()`, `sumsOf()`
    and `onHandAt()` still never read it.

**Stage 3 (2026-12-19)** — `stock_document` (migration `Version20261219110000`, schema only),
`Stock\Entities\StockDocument`, `StockDocumentRepository`, `StockBook` (`record()`, `reverse()`),
`StockDocumentDraft` / `StockDocumentLine`, `MovementWriter::forDocument()`; the window
«Lagerbewegung» and the document view (`Ui\StockDocumentControllerTrait`, `StockDocumentForm`),
mounted under `/backend/order/stock-document`; «+ Wareneingang» | ▾ on Bestand and Bewegungen,
«Wareneingang …» / «Korrektur …» in Bestand's ⋮; the help texts of §8. Harness
`tests/module-article.php` M1–M10, `tests/module-article-stock.php` U1–U15. Readings — none changes
an owner answer:

1. **B3 is drawn** (board «Lager · 3», 3a–3f) and built after it, with 3e / 3f: the document opens
   from the lock in Bewegungen and «Stornieren …» books the counter document.
2. **One column more than §4.1: `reverses_id`** (unique). Without it a document could be reversed
   twice, and the view could not name its counter document. A counter document is a Korrektur and
   can itself be reversed.
3. **Signs**: only the Korrektur takes a minus sign in the window; Schwund and Bruch are typed
   without one and deducted. The service lets an opening balance be negative (an import's
   Übernahmedifferenz, §11).
4. **What the window takes**: articles with «Führt Bestand» only — a booking on another article
   would show nowhere. An inactive one by its typed number, not in the picker. The service does not
   read the flag (Q3).
5. **The same article in two rows** is allowed; «Neu» is computed per row, each from the balance at
   the time the row was opened.
6. **An article never moved** shows Bestand «0», where the board drew «–»: zero is what the journal
   holds. The unit column is wider than drawn (4.4rem), the window 46rem wide for every kind.
7. **A double submit** books once (a one-time form key in the session); the second says so.
8. **The live «Neu»** is a small block «balance» in the kernel's `core.js` — display only.
9. **The window is approved (owner 2026-12-19), with a guard:** while the go-live step of stage 4 is
   pending (`StockGoLive::pending()`) it refuses Korrektur, Schwund, Bruch and Anfangsbestand with one
   sentence that names the step and where it is; nothing is booked. A goods receipt stays open. Built
   when stages 3 and 4 were merged: the start of `StockDocumentControllerTrait::addAction()`, GET and
   POST; the kinds are `StockKind::waitsForGoLive()`. It is the WINDOW's rule:
   `StockBook::record()` stays open for a project's import. **«Stornieren …» stays open for every
   document, whatever its kind:** a counter document repeats figures that are booked already and takes
   none from a count, so before or after the step the sum is the same — and refusing it would keep an
   error in the stock. Harness `tests/module-order.php` M76a–M77a (the real orders),
   `tests/module-article.php` M11.

**Stage 4 (2026-12-19)** — the registry `stockSources` (`StockSource`, `StockSources`,
`StockSourceDocument`, `StockResyncResult`), `StockGoLive` / `StockPendingGroup`,
`StockMovementRepository::heldByEach()`, `Ui\StockGoLiveTrait` with three templates; module-order's
`OrderStockSource`, `OrderService::resyncStock()`, `OrderPhase::holdsOpenStock()`. No migration, no
setting. Harness `tests/module-article.php` S10a, `tests/module-article-stock.php` G1–G6,
`tests/module-order.php` M73–M81. Settled while building (details: `article.md` `## stock go-live`):

1. **«Done» is derived, not stored**: the step stands while the journal misses the target of an order
   in Termin or Geliefert. A new installation never sees it; a failed order keeps it with the
   remaining count. It also returns when a status is moved to another phase in the master data —
   the effect is right (those orders are out of step), the words «noch nicht in Betrieb» are not
   quite. **Owner 2026-12-19: the wording stays**, also when the bar returns.
2. **The confirmation is a window** (`partials/postConfirm`, the rule for a batch after a last look),
   not a modal question: its result links orders, which open as windows. The partial got an
   optional `backLabel` (default «Zum Journal»).
3. **One failure does not stop the run.** A locked order is passed by without waiting; an order whose
   consumed goods would come back is named («den Auftrag öffnen, speichern und den Grund angeben»)
   — the run has no reason to give. Repeat = the same button.
4. **Web request, not a job**: 4.7 ms per order measured, 5000 orders 23 s. A run starts no new order
   after 20 s; «Weiter» takes the rest. No cron entry is needed for a one-time step.
5. **The orders are not written** — no version, no row in «Verlauf». The movements carry trigger
   `resync`, the user who clicked and the time of the run.
6. **Service lines count**: an order with only service lines is missing in the journal too (Q3 — every
   article line is journalled) and is part of the figures in the bar.
7. **Closed orders are not taken over (owner 2026-12-19)** — §6.5, §11 name Termin and Geliefert.
   One that is written later books its consumption then; that is corrected by hand.
8. **Left to stage 5 (the order of the steps: done 2026-12-19)**: the board's box «Inventur — Anfangsinventur noch nicht gebucht →» that
   follows the step (it needs the stocktake table), and the order of the steps: the count time of
   the opening stocktake must lie AFTER the go-live, else delivered orders are deducted twice.
   The window «Lagerbewegung» asks `StockGoLive::pending()` (stage 3, point 9). The ORDER of the steps is
   built with stage 5 (its point 11); the box is not built — the bar and its window name the count already.
9. **Name and screen approved (owner 2026-12-19):** «Lager in Betrieb nehmen», the bar and its window.

**Stage 5 (2026-12-19)** — `stocktake` / `stocktake_line` (migration `Version20261219130000`, schema
only), `Stock\Entities\Stocktake` / `StocktakeLine`, `StocktakeRepository`, `StocktakeReader` (the
list: live while open, frozen afterwards), `StocktakeService` (`open()`, `enter()`, `book()`,
`discard()`), `MovementWriter::forStocktake()`, the screen Lager › Inventur
(`Ui\StocktakeControllerTrait`, `StocktakeListing`, mounted under `/backend/order/stocktake`), both
prints (`Pdf\StocktakePdf`), the warning: scope `stocktake` (`StocktakeOpenWork`) answered by
module-order's `ReservingOrdersCheck` over `SalesOrderRepository::reservingVariants()`. Harness
`tests/module-article-stock.php` O4 / I1–I26, `tests/module-article.php` I1–I11 (N3, K40, B1, B3, S10
extended), `tests/module-order.php` C3 / M82, `tests/navigation-seeds.php`. Decided at build:

1. **The table.** `stocktake_line.note` is left out (no field on the board). The line also stores
   number, name and unit of the article, the stocktake the name of its scope: a closed list is read
   from its own rows ALONE, so a renamed, renumbered, regrouped or deactivated article changes
   nothing on it. `open_mark` (unique, NULL once settled) keeps «at most one open» in the database;
   `replaced_by_id` is stored when the correction is closed. A settled list references its articles:
   they can be deactivated, no longer deleted.
2. **Which articles are listed while open**: the active ones that keep stock, an INACTIVE one only
   while it had stock at the count time, and whatever was counted already — read live, so an article
   created or starting to keep stock between opening and closing is on the list (expected quantity
   0). Rows are stored for counted articles only until closing writes one for every article.
   Discarding freezes the list as well; nothing is booked, the list screen shows no value.
3. **A second stocktake with the same count time** finds the differences of the first inside its
   expected quantity (their `effective_at` IS that time) and books only what is new. It must cover at
   least what the first covered (refused on «Umfang»), so a list is valid or replaced as a whole;
   the older one always points to the NEWEST correction. The correction starts with the
   counted quantities of every closed one it replaces (owner 2026-12-19, instead of empty; an article
   counted in several: the newest wins): unchanged they give
   no difference, so only the wrong figure is typed. The opening window says it beforehand.
   **The closed list never changes, in nothing; the correction takes over its rest too** (review and owner
   2026-12-19): every article that stood there stays on the new list, also when it keeps no stock any
   more or moved to another group, and is valued with the cost price frozen there — from the newest
   replaced list that has one, from the opening on; only an article without one there takes the
   article's. A cost price wrong at that time cannot be repaired this way. Harness C11–C16.
4. **An article a LATER stocktake already counted** takes no difference at an earlier count time
   (refused per article at saving and closing): the later count set its stock, a second difference
   before it would move today's stock away from what was counted. The same quantity is accepted, and so
   is one taken over by a correction and left as it is (it books nothing).
   **Owner 2026-12-19: the refusal stays** (the alternative was a counter movement at the later count time).
5. **The count time may be ahead** (planned, printed, counted) — closing is refused until it is over.
   Closing with nothing counted is allowed: it yields the valued list.
6. **2 000 articles** (harness I21 over the 500 000 rows of V): one form with all of them would lose
   the half — PHP's `max_input_vars` (default 1000) drops the rest without an error. The count window
   shows 100 articles a page, saves the page it shows and leaves all others alone; search, pager,
   prints, closing and discarding wait while typed quantities are not saved. Measured: the list
   252 ms, saving a page 273 ms, closing 606 ms, the count list as PDF 40 ms (53 pages).
7. **Screen against board**: «abgeschlossen» / «ersetzt durch Inventur n» instead of «gebucht»; in
   the opening window the count time stands left and the scope right (the scope reloads the orders
   below it, typing the time is not interrupted); the scope is the shared group field, its entry for
   all reads «Alle Warengruppen» (owner 2026-12-19 — one wording on every filter); the closed list
   marks «nicht gezählt» in the column «Gezählt» and offers the valued print only. The count list has
   no write-in line in «Gezählt» (owner 2026-12-19): the cell is empty between the rules of its row.
8. **`Finding` carries facts** (an optional array beside the sentence) so the warning can be a table.
9. **`pdf/table`** counts the room of a row's rule before it decides on the page break: a ruled row
   at the very bottom split over two pages (the count list has a rule on every row).
10. **Known limits**: an order delivered before the count time but moved to Geliefert afterwards is
    deducted by both the count and the order — the help says to move it first, or to count the goods;
    a correction by hand after the count time that repairs the same mistake doubles it. The live
    scope follows the group tree; a stocktake whose group was deleted is replaced by one over
    everything only.
11. **Never before «Lager in Betrieb nehmen» (owner 2026-12-19)**: (a) while `StockGoLive::pending()` finds
    anything no stocktake is opened — one sentence names the step, as in «Lagerbewegung»; (b) closing asks
    again, because the step can return; (c) a count time before the step is refused: when the step booked a
    QUANTITY after it (trigger `resync`), for any article of the scope at opening, for the counted ones at
    closing. Reservations do no harm. Else delivered goods are deducted twice. So an Inventur per year end needs
    the step done before that day (said in the help). Harness `module-order` M76d, M77b;
    `module-article-stock` I20a, L1–L4. Limits: `article.md` ARTICLE-STOCKTAKE-002, -003.
12. **Never before an «Anfangsbestand» either (review 2026-12-19)**: the same refusal for a count time before
    an opening balance that is not reversed — counted and added, it doubled the stock. An article a later
    stocktake counted is exempt from 11 and 12: no difference is booked for it at the earlier time.
    Harness I20b, L5–L8.

**Stage 6 (2026-12-19)** — B6: `StockFigures::availableFor()`, module-order's `Stock\AvailabilityHints`,
`OrderControllerTrait::stockHintsAction()`, core.js «row hints». B7: `Stock\StockAtList`,
`Stock\StockAtCsv`, `Pdf\StockAtPdf`, `StockControllerTrait::atDateAction()` with its window and help.
No migration. Harness `module-article` S601–S606, `module-article-stock` F601–F604 (F601b), `module-order`
T601–T604, F601, M601–M603, `core-js` H1–H7. Built 2026-12-19, settled while building — the owner
confirms or corrects:

1. **Mark instead of a line** — the owner's decision of 2026-12-19 at his look, against the approved board «Lager · 5»
   (a grey line under the row): the QUANTITY itself is marked while typing by a frame in the warning colour — the same family
   of field marks as the red frame of an error (css-backend.md) —, «verfügbar 18 Fl.» is its hover title and its description for screen readers. A phone shows the mark
   only (no hover).
1b. **No hint without a recorded stock** (2026-12-19, proposed to the owner, who was informed; also not on the board): an article
   that has no movement of a kind other than `source` shows nothing — before the opening stocktake every row would have been
   marked. No setting, no tie to stage 4. One brought to 0 by a stocktake does get the hint. For stage 5: a count WITHOUT a
   difference writes no movement (a movement moves something, §4.1), so an article counted 0 at stock 0 stays unrecorded.
2. **Own reservation**: what THIS order holds in Termin is added back (board: «120 verfügbar inklusive
   der eigenen Reservierung»). The whole order's, not the row's: moving a quantity between two rows changes nothing.
3. **Two rows of one article share the figure**: the rows above are deducted first, so the second may
   read «verfügbar 5 Fl.» or a negative figure. Returns, empty and unreadable quantities take nothing.
4. **The phases** are a new order, Eröffnet and Termin, judged by the STORED status — a status chosen
   in the select and not saved yet changes nothing. Exempt, deleted and locked orders show none.
5. **When it refreshes**: the board says the figure comes with the article and is compared while typing.
   Built instead: the browser sends the rows (300 ms after the last key) and the server compares — Rule 7,
   and the only way two rows and the own reservation come out right. The unit is the ARTICLE's.
6. **Stichtag**: today by default, a future day refused («Der Stichtag liegt in der Zukunft — höchstens
   heute.»). For today the stock is the one of now.
7. **What is listed**: every article that «führt Bestand», also with stock 0; an inactive one only while
   it held stock that day. Without a cost price «–» (CSV empty), not in the total; the number of such
   articles stands below the total. §9's year-end wording does not apply — the note «Arbeitsliste, nicht
   die Jahresendliste. …» stands on PDF and CSV (board answer 8).
8. **Warengruppe** in the window is the module's tree field (NAV-REF-PICK-001, decided after the board),
   not the board's plain select.
9. **The PDF** uses the shared report layout `pdf/report` (title right, company left, time and page in
   the foot), not the board's drawn head; a negative figure is not red there.
10. **CSV**: there was no CSV export in the framework to follow (EXPORT-SHEET-001 is open). UTF-8 with BOM, `;`,
    title, note and product group above the head; a typed cell that would start a formula gets a leading apostrophe.

**Stage 7 (2026-12-20)** — close. The whole life of an installation walked once on a temporary
database with the real services, controllers and templates: update with open orders → «Lager in
Betrieb nehmen» → goods receipt → orders through all phases, back with a reason, deleted → opening
stocktake → correction → «Bestand per Stichtag» over five days. Every figure compared with a hand
calculation, on Bestand, Bewegungen (summed), the article list, the article window and the dated list:
all agree. One fault found and fixed: the proposed count time is the NEXT full minute (I24a).

Where the code differs from this plan's sections (the code holds):

1. §2 P5: a reason only where the journal holds POSITIVE consumption (stage 1 point 1).
2. §4.1: `stock_document` has `reverses_id`; `stocktake` has `scope_label`, `open_mark`, `replaced_by_id`
   and the settling stamps; `stocktake_line` has no `note` but number, name and unit; its rows exist for
   counted articles only until closing writes one for every article.
3. §4.4, §8 B5: «Einstandswert» stands in the section «Lager» of the article window, not beside the price; it is also read by the column «Wert» of Bestand and by «Bestand per Stichtag».
4. §4.4, §6.3: a correction is valued with the cost prices of the list it replaces, not with today's.
5. §6.5: `resyncStock()` takes Termin and Geliefert; orders closed before the update stay out (owner).
6. §8 B3: the opening kind reads «Anfangsbestand», not «Eröffnungsbestand».
7. §8 B4, §11 point 3: the stocktake is «abgeschlossen», never «gebucht»; no box for the first stocktake.
8. §8 B6: the hint is a frame on the quantity, not a line under the row (owner).
9. §11: an opening balance OR an opening stocktake, and both only after the step — the screens enforce it,
   `StockBook` does not.

---

## 13. Questions for the owner — answered 2026-12-18

Recorded in the ADR-043 addendum 2026-12-18 (point n = Qn).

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
| Q12 | Stock value: quantities only (the bookkeeper values), no cost price on the article? | (a) quantities only · (b) add a cost price and a valued list (still no posting) | **(a)** — ADR-043 decision 18; (b) is an article-master decision of its own · **Answered 2026-12-18 (owner): (b), NOT the recommendation — the VARIANT carries a cost price (Einstandswert) — where its stock and its sales price (`Price` → `Variant`) are; the stocktake list shows quantity × that cost price per line and the total. The list values only: it blocks nothing, corrects nothing and posts nothing; the fiduciary writes down a share of the value (the Swiss tax practice of the goods reserve). Amends ADR-043 decision 18 — recorded in the addendum 2026-12-18 point 12.** |

---

## 14. Contradictions with existing documents

Worked off 2026-12-18 — each recorded where it belongs (the original text of a decision stays,
marked «Amended», the addendum applies).

1. **Plan §8.1 / `article.md` «a non-stock variant counts as target zero»** — replaced (Q3 = b).
   Recorded: ADR-043 addendum 2026-12-18 point 3 (also narrows the addendum 2026-10-15 point 2);
   a pointer in `article.md` «stock seam» and `## pending`, in `order.md` «Phase» and `## pending`,
   and in `p7-order-plan.md` §8.2. The sentences themselves are rewritten at stage 1.
2. **ADR-043 decision 17 «blocked while stock-relevant orders are unbooked»** — a warning (Q7 = b).
   Recorded: addendum point 7, decision 17 marked; `p7-order-plan.md` §8.2 pointer; §6.3 / §6.5.
3. **ADR-043 decision 16** — goods receipt is a sixth kind (Q6). Recorded: addendum point 6,
   decision 16 marked.
4. **ADR-043 decision 10 «own tables … for balance, reservation and movement journal»** — ONE table
   for all three (Q1 = a); the purpose (not columns on the variant) holds. Recorded: addendum
   point 1, decision 10 marked.
5. **Plan §5 lock order «stock rows (P7b, by variant id)»** — the slot stays empty (Q1 = a, Q2 = a).
   Recorded: addendum point 1; §6.1; `order.md` concurrency limit (3) pointer. `p7-order-plan.md`
   §5 is left as written — the slot is named «reserved», an empty slot contradicts nothing.
6. **Bauplan §4b A7 «no storage locations»** — already amended by plan §8.2 (owner 2026-12-17);
   §10 carries it out. Recorded: addendum point 1 (the place code).
7. **`StockLineTarget`'s class comment** still says the source computes the targets «from its own
   status flags»; since the addendum 2026-10-15 it is the phase. Code, not docs — stage 1 (§12).
8. **ADR-043 decision 18 «quantities only»** — a cost price on the variant and a valued stocktake
   list with its total; still no posting (Q12). Recorded: addendum point 12, decision 18 marked;
   this plan §1, §4.1, §4.4, §6.3, §8 (B4, B5), §9, §12 (stages 2 and 5); `article.md` `## pending`.
