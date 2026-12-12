# Findings — 07 finance-posting

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Static source review. No posting, database harness or live requests were run.

## Findings

### EXT-FIN-01 — Direct business posting can claim a debtor collective credit

- **Severity:** high
- **Location:** `packages/module-financial/src/Bank/BankPostingService.php:213`, `:261`; `packages/module-debtor/src/Services/CollectiveCreditBankClaim.php`; `docs/topics/bank.md:233`.
- **What is wrong:** Direct business posting checks whether the movement already has an owner link, but does not consult the debtor collective-credit claim. That claim protects the private-marking path. An unlinked statement movement and debtor payment postings are separate records that can represent the same money.
- **Attack / failure scenario:** A debtor collective credit exists in the statement while the corresponding debtor payment or its bank link is pending. An operator can post the statement movement as a business transaction and the debtor flow can also record the same credit in the bank ledger. The later reconciliation check can detect the discrepancy without preventing the duplicate accounting.
- **Suggested fix:** Bring recognised debtor claims into the business-posting gate under the movement lock. Require an explicit reconciliation workflow for ownership overrides and make the debtor and bank posting paths coordinate.
- **Confidence:** certain for missing claim enforcement, likely for the end-to-end overlap

### EXT-FIN-02 — Manual matching can book a known duplicate camt credit

- **Severity:** high
- **Location:** `packages/module-debtor/src/Services/BankImportService.php:215`, `:276`, `:350`, `:443`; `packages/module-debtor/src/Repositories/BankTransactionRepository.php:163`.
- **What is wrong:** BANK-IMPORT-DUP-001 flags an earlier delivery during classification. Its unmatched state and note are not a posting-time invariant. assign() can make that row matched, and book() neither rechecks cross-message duplication nor shares an idempotency key across the messages.
- **Attack / failure scenario:** An operator manually assigns a flagged duplicate partial credit to an invoice that still has enough open balance. The second message can post it again. Concurrent imports are already documented. The additional gap is that the booking path gives no duplicate refusal or explicit duplicate override even after a duplicate is known.
- **Suggested fix:** Recheck bank transaction identity at booking, under a transaction-level guard that spans messages. If the office needs an exceptional override, record the explicit decision and evidence before posting.
- **Confidence:** certain

### EXT-FIN-03 — Money accepts an integer edge it cannot consistently process

- **Severity:** low
- **Location:** `packages/kernel/shared/src/Money/Money.php:34`, `:51`, `:66`, `:86`, `:141`, `:259`; `packages/module-receipt/src/Api/ReceiptsService.php:72`.
- **What is wrong:** Money::of() accepts PHP_INT_MIN, but magnitude and negation paths cannot represent its absolute value as an int. Decimal amounts beyond the integer limit already fail in the multiplication or addition checks. Receipt amount normalization also admits a JSON float before converting it to decimal text, outside the stated exact-decimal input contract.
- **Attack / failure scenario:** An edge amount accepted by the integer constructor later produces type or overflow errors in formatting, allocation or reversal. A floating-point receipt amount has already undergone binary numeric parsing before the decimal validator sees its string. This does not establish incorrect normal-range ledger totals.
- **Suggested fix:** Define an explicit supported minor-unit range and use it consistently before construction and arithmetic. Accept exact decimal strings or integer amounts at the receipt API boundary.
- **Confidence:** certain for the accepted types and edge inconsistency

## Challenges to decisions

- **ADR-039, advertised lock order.** Debtor journal posting and payments take invoice locks before entering the ledger. Direct bank posting takes the movement lock before the ledger draws its number. The cross-year reverse-charge correction also retracts before drawing the new entry number. No closed cross-flow wait cycle or committed sequence gap was established by this static trace. Document the actual cross-module ordering, including exceptions, and verify with the database harness before claiming a universal range-first order.
- **Phone capture authority.** The device intentionally supplies amount, date, template and payment-method selections. Posting uses stored active/eligible choices and the finance posting checks. Restrict the set of capture choices further only if the owner intends narrower per-device authority. The offline ownership gap is covered separately in package 02.

## Checked and fine

- **Collective accounts:** The fixed bank contra, receipt and creditor paths check the module-only flag, including at posting. Period-end reconciliation is detection and does not substitute for a posting gate.
- **Fiscal and VAT locking:** Ledger post and reverse run through the locked period and VAT checks. Amend and retract recheck affected periods and VAT state. Manual edits/deletes use locked period state. Fiscal close locks period rows for its state change. The VAT return writer locks the period rows in every fiscal year it touches, even though it initially locks only the later year's journal range. The earlier year's posting still needs a conflicting period lock before it can commit.
- **Rollback and idempotency:** The sampled debtor, receipt, creditor and bank refusal catches translate and rethrow within the unit of work. The inspected number draws are transaction-scoped. Cross-year creditor replacement flushes the old entry removal before the same-key lookup inside the surrounding transaction. Source-specific keys, source-row checks and the unique ledger key constrain duplicate submits. The documented same-key commit-time collision remains.
- **Posted data and roles:** The sampled write paths use the owning services for generated entries and the manual service for manual edits. No stock route was found mutating a final managed entry outside these paths. The fiscal reopen and VAT lift calls are routed through their pinned actions, and correction authority is checked through the ACL helper.
- **Rounding:** The inspected arithmetic reconciles the VAT-by-code allocation and the separately added CHF rounding line into the total. Credit-note sign handling uses exact minor-unit arithmetic in the sampled path. The documented rate and credit-limit policies remain. The order quantity float comparison is distinct from the ledger's stored amount type. No full historical invoice/credit mirror comparison was run.
