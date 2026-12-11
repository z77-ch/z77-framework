# Review pack 07 — Finance and posting

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `FIN`

The bookkeeping core of z77 (module-financial) and every flow that writes into it: invoices,
payments, dunning fees, supplier invoices, receipts, bank movements and the VAT return. One
question carries the whole pack: **can the ledger be made inconsistent, or can a backend user
post or reverse beyond their role?**

---

## 1. Scope

Read these files. They hold the behaviour. Controllers and templates only where named. All
paths are relative to the repository root and were checked to exist on 2026-12-11.

**Ledger core (`packages/module-financial/src/`)**
- `Services/LedgerService.php` — the one write path: `post()`, `reverse()`, `amend()`, `retract()`, `postInternal()` (idempotency, rules, number, entry)
- `Services/PostingRules.php` — year/period resolution, period and VAT-freeze checks (lock-free and locked), account locks, module-only and VAT-account lock, line building
- `Services/ManualEntryService.php` — manual entries: create, edit and delete with an optimistic version and the change log
- `Ledger/PostingRequest.php`, `Ledger/PostingLine.php`, `Ledger/EntryRef.php` — the immutable posting DTOs (balance and tax all-or-none checked on construction)
- `Entities/JournalEntry.php`, `Entities/JournalLine.php`, `Entities/EntryChange.php`, `Entities/Period.php`, `Entities/FiscalYear.php` — the journal schema, unique keys, `amend()`, `snapshot()`
- `Repositories/JournalEntryRepository.php` (`findByRef`, `lockForUpdate`, `findReversalOf`), `Repositories/FiscalYearRepository.php` (`lockAll`, `shareLockAll`, `lockPeriodsOf`, `lockedPeriodState`), `Repositories/AccountRepository.php` (`lockForPosting`)
- `Services/FiscalYearService.php`, `Services/FiscalYearCloseService.php`, `Services/YearOpeningService.php` — open, close and reopen a year, and the generated opening entry
- `Services/GrossEntryBuilder.php` — the gross-to-net VAT split shared by the one-line form, receipts, creditor invoices and bank postings
- `Services/VatAccountMap.php`, `VatReturn/VatSettlement.php`, `VatReturn/VatReturnPostingService.php` — «settled» read from posted returns, «MWST buchen» / «Aufheben» with their writer lock order
- `Close/*.php` — period-close checks (unsettled VAT periods, subledger reconciliation, bank reconciliation)
- `Bank/BankStatementService.php`, `Bank/Camt053Reader.php`, `Bank/BankPostingService.php`, `Bank/BankLinkService.php`, `Bank/BankMovementStates.php` — camt.053 import, «Geschäftlich buchen», «Buchung zurücknehmen», one link per movement
- `Ui/JournalControllerTrait.php`, `Ui/VatReturnControllerTrait.php`, `Ui/BankMovementControllerTrait.php`, `Ui/FiscalYearControllerTrait.php` — only the write actions and the server-side permission checks (`journalMayCorrect()`)

**Persistence and money**
- `packages/persistence-doctrine/src/Repositories/NumberRangeRepository.php` — gapless `next()`, `lock()`, `raiseTo()`, `create()`, `dropUnused()`
- `packages/persistence-doctrine/src/Transaction/DoctrineTransaction.php` — `run()`: nesting, rollback-only and EntityManager replacement
- `packages/persistence-doctrine/src/Type/MoneyType.php` — `Money` ↔ `DECIMAL(15,2)`, never through float
- `packages/persistence-doctrine/src/OpenWork/OpenWorkChecks.php` — the open-work registry the close and the VAT return ask
- `packages/kernel/shared/src/Money/Money.php` — integer minor units, `fromDecimal`, `multiplyByRatio`, `allocate`, `roundTo`
- `packages/kernel/shared/src/Payment/Camt/CamtParser.php` — shared camt XML parsing
- `packages/module-vat/src/Calculation/VatCalculator.php`, `packages/module-vat/src/Services/VatRates.php` — tax per code at the dated rate, net and gross mode

**Posting flows**
- `packages/module-debtor/src/Services/InvoicingService.php` — `issue()` / `finalize()` (document numbers, the dunning fee posted at once), `revise()`, `delete()`, `openAmount()`
- `packages/module-debtor/src/Services/JournalPostingService.php` — «Journal verbuchen» of the Faktura-Journal: one unit of work, every document or none
- `packages/module-debtor/src/Invoicing/PostingBuilder.php`, `Invoicing/TaxShares.php`, `Payments/PaymentPostingBuilder.php` — invoice and payment entries, the tax split per line
- `packages/module-debtor/src/Accounting/LedgerAccountingGateway.php` — the port into the ledger (post / amend / retract)
- `packages/module-debtor/src/Services/PaymentService.php` — record, update and delete payments, discount and loss
- `packages/module-debtor/src/Services/BankImportService.php`, `Payments/CamtReader.php`, `Entities/BankTransaction.php` — camt.054 import and «Verbuchen»
- `packages/module-debtor/src/Services/DunningService.php` — the dunning run and its fee documents
- `packages/module-creditor/src/Services/CreditorJournalPostingService.php`, `Services/CreditorInvoiceService.php`, `Posting/DirectPosting.php` — supplier invoices: posting run, reverse-charge tax entry, amend and retract
- `packages/module-receipt/src/Services/ReceiptJournalPostingService.php`, `Services/ReceiptPostingBuilder.php`, `Api/ReceiptsService.php` — the receipt run and the phone capture (EDITOR scope)
- `packages/module-order/src/Services/OrderService.php` (the calls into `InvoicingService` only), `Services/OrderInvoicePostedListener.php` — order status moved inside the posting unit of work
- `packages/module-backend/src/App/Config/backendConfig.inc.php` lines 177–216 — the finance role pins

The harnesses below show what is already tested. You do not need to run them; they need MariaDB:
`tests/module-financial.php`, `tests/persistence-doctrine-tx.php`, `tests/money.php`,
`tests/financial-vat-lock.php`, `tests/financial-vat-return-posting.php`, `tests/financial-bank.php`,
`tests/module-debtor.php`, `tests/module-creditor.php`, `tests/module-receipt.php`.

**Out of scope:** report presentation and PDFs, CSS, sign-in and session mechanics (pack 01),
CSRF and the dispatcher (pack 03), upload handling (pack 04), escaping (pack 05).

---

## 2. Context to read first

- `docs/topics/financial.md` — `## entry`, the mental model's «Part 2 — journal, LedgerService, manual entries» (post, reverse, amend/retract, race contract, concurrency of manual edits), the P5 part 2 sections on the freeze, «MWST buchen», lifting a return and the lock of the VAT accounts; `## rules`, `## known issues`
- `docs/topics/persistence-doctrine.md` — mental model (transaction port, `NumberRange`, open-work registry), `## rules`, `## known issues` (DOCTRINE-TX-*, DOCTRINE-NR-*)
- `docs/topics/money.md` — whole file (short)
- `docs/topics/debtor.md` — «The accounting port», «The Faktura-Journal», «Corrections in the Faktura-Journal», «Number ranges», «P4 part 1/2» (payments, camt.054), «P4 part 3» (dunning), `## rules`, `## known issues`
- `docs/topics/bank.md`, `docs/topics/creditor.md`, `docs/topics/receipt.md`, `docs/topics/vat.md`, `docs/topics/order.md` — mental model, `## rules`, `## known issues`
- `docs/01-handbook/vat-return.md` — §4 the life of a period, §6 the lock of the VAT accounts, §7 the correction entry, §8 the two date rules

ADRs (`docs/02-decisions/`): **ADR-039** (Doctrine driver: «Transactions», NumberRange lock order,
no retry), **ADR-040** (module cut, one write path through a port, addenda 2026-10-14 and
2026-12-04), **ADR-041** (VAT model, rate snapshot, VAT return addenda 2026-11-24/25), **ADR-042**
(integer money, generated vs. manual entries, close states, correction by the source
2026-10-06, VAT return addenda 2026-11-24/25), **ADR-043** (order status, as a trigger only),
**ADR-054** (Faktura-Journal), **ADR-059** (creditor posting), **ADR-060** / **ADR-061** (bank
account service, bank-driven bookkeeping), **ADR-031** (job actor `cron:{jobKey}`).

Non-negotiable rules from `CLAUDE.md` that bear on this area:
- Rule 2: every setting lives in one place. The VAT, receivable and bank accounts live on the mandator record.
- Rule 4: HTTP input reaches a controller only through `Request`.
- Rule 7: logic, validation and authorization run on the server. The server re-checks everything the client sends.
- Rule 10: the topic doc is the single source of truth. An ADR takes precedence over the code; any deviation is raised, never silent.

A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

**Domain:** Swiss SME accounting. The chart is the KMU chart (Sterchi). Document totals are
rounded to CHF 0.05. VAT follows the Swiss rules of the ESTV: net method, quarterly or
semi-annual periods, reverse charge («Bezugsteuer»), and rates stored as integers in hundredths
of a percent (810 = 8.1 %). The UI and the user-facing messages are in German: «Buchung» =
journal entry, «Storno» = reversal, «MWST» = VAT, «Faktura-Journal» = invoices issued but not
yet posted, «Journal verbuchen» = post them, «Geschäftsjahr» = fiscal year.

---

## 3. Threat model

- **Actors:** a signed-in backend user with the finance screens (ADMIN by default; a project can lower a controller to EDITOR). An EDITOR employee who captures receipts with the phone app. Two users or two PHP processes posting at the same moment. A double-click or a replayed POST. A crafted or duplicated camt.053 / camt.054 file. A cron job (`cron:{jobKey}`) running while a user works.
- **What must hold:**
  - Every entry balances.
  - Journal numbers per fiscal year are gapless. The only gaps are documented ones: a deleted manual entry or a retracted generated entry, each with an `EntryChange` row.
  - Each source posts at most once.
  - A generated entry changes only through its owning module, and only while its period is open.
  - Nothing is posted into a closed period. No tax line is posted into a settled VAT period.
  - Money is never a float.
  - Reopening a year, lifting a VAT return and capturing a correction entry stay ADMIN even when a project lowers the finance screens.

---

## 4. Questions

Answer each one in your findings: as a finding if it fails, or in «Checked and fine» if it holds.

1. **Accounts restricted to module postings.** `PostingRules::assertManualAllowed()` (`PostingRules.php:597`) refuses an account marked «nur durch Module bebuchbar» only for `EntryKind::Manual`. The bank window (`BankPostingService::post()`, `Bank/BankPostingService.php:213`) posts a GENERATED entry against a contra account the user types. That account is resolved by `GrossEntryBuilder::resolve()` (`GrossEntryBuilder.php:296`), which checks postable, active and VAT-locked, but not module-only. Receipt and creditor lines name accounts the same way. Can a user post onto a collective account such as debtor receivables this way, so the ledger drifts from the subledger? Is `Close/SubledgerReconciliationCheck.php` an adequate second line?
2. **camt.054 duplicates across messages.** `BankImportService::import()` (`module-debtor/src/Services/BankImportService.php:112`) refuses only a repeated `MsgId`. `BankTransaction` is unique on `(message_id, tx_ref)` (`Entities/BankTransaction.php:41`), and the payment's reference is `camt:{MsgId}:{txRef}` (line 346). Suppose the same credit arrives again in a second message with another `MsgId`, for example a re-download or an intraday plus an end-of-day report. Can `book()` (line 272) record it as a second payment? The open-amount check catches a full payment but not a partial one.
3. **A bank movement and the debtor payments behind it.** Debtor's camt.054 payments post against the bank ledger account. The camt.053 collective credit for the same money is a `BankMovement` that the debtor link job links later (`BankEntryLinkService`, `DebtorBankLinkJob`). Before that link exists, can a user book the same movement through «Geschäftlich buchen» and debit the bank account twice? Does anything other than the period-end bank check (`Close/BankReconciliationCheck.php`) stop it? BANK-CLAIM-001 covers only «Privat».
4. **Period and VAT locks under concurrency.** `LedgerService::postInternal()` (`LedgerService.php:777`) checks lock-free, draws the number, then re-checks under share locks: `lockedPeriodState()` and `assertVatAccepts(…, locked: true)`. Verify that `reverse()`, `amend()` (230), `retract()` (299), `ManualEntryService::update()` / `delete()` and `YearOpeningService` all decide on the LOCKED state. Then check the two writers that take exclusive locks against them: `FiscalYearCloseService::close()` and `VatReturnPostingService::post()`. For the latter, see `takeWriterLocks()` (line 787): for a VAT period spanning two fiscal years it locks only the later year's journal range. Can a posting into the earlier year slip between the return's check and its commit?
5. **Lock order and deadlocks.** The documented rule is «NumberRange first» (ADR-039, DOCTRINE-NR-002). Yet `JournalPostingService::post()` (`module-debtor/.../JournalPostingService.php:149`) locks invoice rows before the ledger draws `journal-entry.{year}`. `BankPostingService::post()` inserts and flushes a `BankPosting` and locks the movement row before drawing. `PaymentService` locks the invoice before posting. Is there any path that holds `journal-entry.{year}` (or `vat-return`) and then waits on an invoice, movement, receipt or creditor row? Could two such flows deadlock in a way that leaves a number consumed or a module row out of step with the ledger?
6. **Gapless numbers on every failure path.** `NumberRangeRepository::next()` (line 80) and `DoctrineTransaction::run()` promise that a rolled-back unit of work consumes no number. The rule forbids catching `PostingRefusedException` inside `run()` and committing, because the refusal can come after the number is drawn. Check each caller for a catch that commits anyway: `JournalPostingService.php:203`, `ReceiptJournalPostingService.php:308`, `CreditorJournalPostingService.php:417`, `CreditorInvoiceService.php:1637`, `LedgerAccountingGateway.php:83/95`, `BankPostingService.php:268`. Do the same for the document ranges `document.YYMM` in `InvoicingService::issue()` (line 339).
7. **Idempotency and double submits.** The key lookup in `postInternal()` is a plain read, and a different fingerprint raises a conflict. Check the keys each source builds for collisions across source types and for reuse with different content: `{kind}:{id}:final` in `PostingBuilder::build()`, `allocation:{id}` for payments, the `BankPosting` id, `reversal:{year}/{number}`, the creditor's `…` + `TAX_KEY_SUFFIX`. In particular: what does `postInternal()` see when `retract()` and `post()` run with the SAME key inside ONE unit of work, as `CreditorInvoiceService` does around lines 1626–1632? Can a double-clicked «Journal verbuchen», receipt run, creditor run, payment or bank posting ever post twice?
8. **Immutability of posted data.** `JournalEntry::amend()` (`Entities/JournalEntry.php:325`) no longer refuses a generated entry itself; only the services guard it. DOCTRINE-TX-007 says the outermost `run()` flushes EVERY managed entity, including one changed before the unit of work started. Is there a path where a request changes a loaded `JournalEntry` / `JournalLine`, a final `Invoice` (`Entities/Invoice.php`, `post()` at 635) or a posted receipt or creditor invoice outside the guarded services, so that an unrelated unit of work flushes the change?
9. **Money and rounding.** Is there any float on a money path? Specific places to check:
   - `Money::fromDecimal()` (`Money.php:51`) casts the digit string with `(int)` before the overflow check. What happens on very long input?
   - `allocate()` and `abs()` at the int edges.
   - `ReceiptsService::handle()` accepts a JSON float `amount` and casts it to a string.
   - `OrderService.php:1630` compares quantities through `(float)`.
   
   Also check the sums. `VatCalculator::calculate()` taxes the sum per code; `TaxShares::distribute()` splits that tax per line; `InvoicingService` adds the 0.05 rounding line (`ROUNDING_STEPS`, line 123). Does Σ net + Σ tax + rounding equal the gross for invoices, credit notes (negative) and dunning fees, and does a credit note mirror its invoice to the Rappen?
10. **Role boundaries.** Finance, debtor, creditor, receipt and bank are all `moduleRole` ADMIN. Reopening a year, «Aufheben» and «Korrigiert Periode» are pinned ADMIN in `backendConfig.inc.php` (lines 192–215), so that a project lowering the finance controllers does not hand them out. Is each pinned operation reachable only through its pinned action? For example, is the corrected period accepted server-side only when `JournalControllerTrait::journalMayCorrect()` (line 175) holds, and is there no other action or fetch endpoint that reaches `VatReturnPostingService::lift()` or `FiscalYearCloseService::reopen()`? Separately, can the EDITOR phone capture (`ReceiptsService`, scope `receipt.capture`) choose a template, payment method, date or amount that makes the later admin run post somewhere the capturer should not decide?

---

## 5. Known open issues to skip

These are documented residual risks or deliberate limits. Report them only if you find them
worse than written.

- **FIN-IDEM-001**: the idempotency lookup is a read. The same key twice in one unit of work, or in parallel, fails at commit on the unique index (loud, rolled back).
- **FIN-IDEM-002**: entry and line texts are part of the idempotency fingerprint. A rebuilt text means a conflict.
- **FIN-TX-001**, **DOCTRINE-TX-004**: an entity held across a rollback is detached and must not be written.
- **FIN-LOCK-001**: Doctrine does not version-check a DELETE. The service compares the version under a row lock.
- **FIN-LOCK-002**: a conflict message does not say what changed.
- **FIN-FY-003**: two simultaneous openings of the FIRST fiscal year deadlock; the loser rolls back.
- **FIN-CLOSE-001**: the close check is not exhaustive. The ledger's own refusal is the last line.
- **FIN-VAT-BALANCE-001**: the one-line form does not check that a VAT code makes sense on the two accounts (open by decision).
- **FIN-MODULE-ONLY-001**: a manual opening balance on a flagged collective account needs the flag switched off.
- **FIN-CLOSE-BANK-001**: driven bank accounts block the close and the VAT return per period.
- **FIN-VAT-CLOSE-001**: a VAT period that cannot be computed blocks the year close for ever (decided).
- **FIN-VAT-DATE-RULES-001**: input-tax catch-up and the reverse-charge date are two separate rules.
- **FIN-VAT-2209-LATER-001**, **FIN-VAT-VIOLATIONS-DUP-001**: the 2209 close warning counts all later movements; one selection exists twice.
- **FIN-REPORT-005**: the account statement is slow on huge accounts (performance only).
- `financial.md` `## pending`: the `type_locked` marker (FIN-TYPE-001 race window) and the journal-run extraction.
- **DOCTRINE-TX-001…008**: no savepoint recovery; `isOpen()` sees only the port; File writes are not rolled back; a deadlock surfaces inside `flush()`; report SQL is not intercepted; `run()` flushes everything managed; MariaDB 11.4 autocommit after a swallowed deadlock (fixed for `NumberRange`).
- **DOCTRINE-NR-001…003**: one range serialises its writers; lock order «NumberRange first»; the first draw of a NEW range can deadlock.
- **DOCTRINE-CUR-001**: a money column has no currency; `MoneyType` refuses non-base currencies.
- **DOCTRINE-OW-001**: open-work parameters are not validated.
- **DEBTOR-NR-001**: the first booked document of a new month can deadlock when `finalize()` is joined.
- **DEBTOR-JOIN-FLUSH-001**, **DEBTOR-FJ-ARCHIVE-001**: joined calls write only at the caller's commit; archive files can outlive a failed caller.
- **DEBTOR-PRINT-002**: a «reprint» answer does not prove that this submit booked.
- **DEBTOR-CREDIT-001**: credit notes are uncapped; the open amount may go negative (decided).
- **DEBTOR-ROUND-001**: 0.05 only for CHF, a constant (decided).
- **DEBTOR-PERIOD-001**: a service period across a rate change is not apportioned.
- **DEBTOR-PAY-001**, **DEBTOR-PAY-002**: a wrong payment is edited in place; an overpayment remainder is not a payment.
- **DEBTOR-BANKLINK-002**: a camt.054 entry arriving twice is not re-judged for the bank link.
- **DEBTOR-CAMT-001…004**: the reader is not validated against a real bank; message matching is a hint; foreign-currency credits are refused; per-message screen.
- **DEBTOR-DUN-001**, **DEBTOR-DUN-003**: fee documents are not dunned; a notice cannot be withdrawn.
- **DEBTOR-TEXT-001**, **DEBTOR-ACTOR-001**: the posting text comes from the snapshot; no actor in the CLI means a refusal.
- **BANK-ACL-001**: there is no separate «Bankkonten» right; the bank screens are ADMIN.
- **BANK-FP-001**, **BANK-SEQ-001**, **BANK-PAGE-001**, **BANK-BATCH-001**, **BANK-START-001**, **BANK-OVERLAP-001/002**: limits of camt.053 identity and chaining.
- **BANK-CLAIM-001**: collective credits are guarded against «Privat» only by transaction code and IBAN.
- **BANK-POST-001…005**: one contra account per movement; private and transfer accounts are empty until set; a voucher is write-once; the two sides of a transfer are not paired.
- **BANK-STATE-005**, **BANK-LINK-005**: a reversal (`RvslInd`) is «zu prüfen», cannot be linked, and its handling is undecided.
- **BANK-CHECK-002**, **CREDITOR-BANK-DRIVEN-002/003**: the bank check per period across retro-linked or non-driven postings.
- **CREDITOR-RC-BLOCKED-001**: a blocked reverse-charge invoice blocks «MWST buchen».
- **RECEIPT-VAT-RACE-001**, **RECEIPT-VAT-LOCK-DAY-001**: a ledger refusal after the preview has no way out; the lock day differs per document type.
- **ORDER-POSTED-001**, `order.md` pending «Concurrency — known limits»: file master data has no version; stock is not built (`PendingStockLedger`).

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | An account «nur durch Module bebuchbar» is refused as bank contra account, on receipts, templates, payment methods and creditor invoices (Soll and Haben), on save and again at posting; the account list no longer offers it (question 1) — FIN-MODULE-ONLY-001, [`financial.md`](../../topics/financial.md). |
| 2 | A camt.054 credit already imported under another message id is left unmatched, never booked twice (question 2) — BANK-IMPORT-DUP-001, [`debtor.md`](../../topics/debtor.md). |
| 3 | Changing the invoice date of an unpaid reverse-charge creditor invoice into another fiscal year moves its tax entry instead of failing — CREDITOR-RC-FY-001, [`creditor.md`](../../topics/creditor.md). |
| 4 | A receipt capture key is answered only to the device that used it — RECEIPT-CAPTURE-KEY-001, [`receipt.md`](../../topics/receipt.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/07-finance-posting.md` in this format. The
area code is `FIN`. Change nothing else.

```markdown
# Findings — 07 finance-posting

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-FIN-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-FIN-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide:

| Severity | Meaning |
|---|---|
| critical | Anonymous attacker gets code execution, another account, all data, or can forge bookkeeping |
| high | A signed-in user exceeds their role; secret or personal data leaks; a ledger rule can be broken |
| medium | Needs an unusual precondition or a second weakness; denial of service with modest effort |
| low | Defence in depth missing; hard to exploit |
| info | Observation, no direct risk |
