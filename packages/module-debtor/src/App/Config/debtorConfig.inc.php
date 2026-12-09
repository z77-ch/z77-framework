<?php
namespace Z77\Module\Debtor\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Debtor\Accounting\LedgerAccountingGateway;
use Z77\Module\Debtor\Close\InvoicingInProgressCheck;
use Z77\Module\Debtor\Close\ReceivablesReconciliation;
use Z77\Module\Debtor\Close\UnbookedTransactionsCheck;
use Z77\Module\Debtor\Entities\BankMessage;
use Z77\Module\Debtor\Entities\BankTransaction;
use Z77\Module\Debtor\Entities\DebtorProfile;
use Z77\Module\Debtor\Entities\DunningNotice;
use Z77\Module\Debtor\Entities\DunningRun;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Module\Debtor\Entities\InvoiceJournalPosting;
use Z77\Module\Debtor\Entities\InvoiceLine;
use Z77\Module\Debtor\Entities\InvoiceRevision;
use Z77\Module\Debtor\Entities\InvoiceTax;
use Z77\Module\Debtor\Entities\Payment;
use Z77\Module\Debtor\Entities\PaymentAllocation;
use Z77\Module\Debtor\Roles\DebtorContactRole;

/**
 * Debtor module (ADR-040, plan §6) — receivables. P3 part 1: the MASTER
 * DATA — the debtor profile per contact, the payment terms, the payment
 * targets and the dunning levels. P3 part 2: `InvoicingService` — invoices
 * and credit notes (`Invoice`, `InvoiceLine`, `InvoiceTax`), the states
 * `invoicing` / `final`, and the accounting port (`accountingGateway`,
 * below). PDF / QR-bill and the document screens are part 3; payments,
 * CAMT and the dunning runs are P4.
 *
 * This module has NO routes and no view area of its own: its backend screens
 * are fragments ({@see \Z77\Module\Debtor\Ui\PaymentTermsControllerTrait},
 * {@see \Z77\Module\Debtor\Ui\PaymentTargetControllerTrait},
 * {@see \Z77\Module\Debtor\Ui\DunningLevelControllerTrait},
 * {@see \Z77\Module\Debtor\Ui\DebtorControllerTrait}) mounted by host
 * controllers in module-backend under `/backend/finance/…` next to the tax
 * codes, the chart and the journal (ADR-018 pattern). `defaultGroup` and
 * `groupDefaults` are therefore deliberately absent — `/debtor/…` resolves
 * nothing.
 *
 * Storage (ADR-039 decision 5 — announced here, nothing scans a directory):
 * `DebtorProfile`, `Invoice`, `InvoiceLine` and `InvoiceTax` are Doctrine
 * (the migrations live in `res/migrations`);
 * `PaymentTerms`, `PaymentTarget` and `DunningLevel` are file-based
 * installation master data under `data/framework/debtor/`, seeded once on
 * first install from this package's `data/**\/*.default.json` (ADR-024
 * seed-once) and referenced BY CODE (ADR-043 decision 19). The payment
 * targets carry NO seed on purpose: an IBAN cannot be guessed, and a seeded
 * placeholder would end up printed on a QR-bill.
 *
 * NO `debtorAccounts` any more (owner decision E2, 2026-09-23): the accounts
 * the receivables side posts to — receivable 1100, discount 3800, loss
 * 3805, rounding 3809 (its OWN account, owner 2026-09-22: rounding and
 * discount must stay separable in the reports), dunning fee 6950 (owner
 * 2026-09-22; with the dunned invoice's VAT since 2026-11-24, DEBTOR-FEE-VAT-001) in the KMU chart
 * — live on the MANDATOR record (`z77/module-mandator`, backend
 * `/backend/finance/mandator`), edited there and checked against the chart
 * on save. The reader is unchanged: {@see \Z77\Module\Debtor\Services\DebtorAccounts}
 * stays the ONE access point (Rule 2) and refuses AT THE POINT OF USE, in
 * German, naming the key and the mandator, when a number is missing or the
 * bookkeeping will not take a posting on it — never at boot. A
 * `debtorAccounts` key still present here (a project override copied before
 * the move, BOOT-CONFIG-001) is REFUSED loudly by `DebtorAccounts`, never
 * read as a second source.
 *
 * ⚠️ Today a project override of this file REPLACES it (first source match)
 * — it must carry the FULL config, not just the key it changes. Known
 * framework-wide gap, BOOT-CONFIG-001 (`docs/topics/bootstrap.md`).
 */
// The placeholders of a document mail (filled by `Mail\InvoiceMails::values()`), listed in the editor.
$documentPlaceholders = [
    'nummer'   => 'Belegnummer',
    'kunde'    => 'Name der Rechnungsadresse',
    'betrag'   => 'Total mit Währung',
    'datum'    => 'Belegdatum',
    'faellig'  => 'Fälligkeit (Rechnung)',
    'absender' => 'Name des Mandanten',
    // The display name of the sender identity chosen under «Senden als» (owner 2026-10-23) —
    // a line holding only this placeholder disappears when it is empty (EmailService::documentMail()).
    'anzeigename' => 'Anzeigename des gewählten Absenders («Senden als»)',
    // The greeting of the document's address (owner 2026-11-13, board «E-Mail-Standard»): its
    // «Briefanrede», else «Guten Tag Herr Meier» / «Guten Tag» (kernel LetterSalutation).
    'briefanrede' => 'Briefanrede der Adresse (leer: «Guten Tag» mit Anrede und Name)',
];

return [
    'viewArea'   => false,
    'moduleRole' => AuthRole::ADMIN,

    'doctrineEntities' => [
        DebtorProfile::class,
        Invoice::class,
        InvoiceLine::class,
        InvoiceTax::class,
        Payment::class,
        PaymentAllocation::class,
        BankMessage::class,
        BankTransaction::class,
        DunningRun::class,
        DunningNotice::class,
        InvoiceRevision::class,          // the Faktura-Journal (ADR-054, step 1)
        InvoiceJournalPosting::class,
    ],

    // The accounting port (plan §6.6): the class `InvoicingService::finalize()` posts through.
    // `LedgerAccountingGateway` books into module-financial and refuses to run without it;
    // an installation that keeps its books elsewhere names `NullAccountingGateway` here.
    'accountingGateway' => LedgerAccountingGateway::class,

    // financial's year close asks every module «anything open?» (open-work registry of
    // persistence-doctrine, scope `period-close`, plan §5.3): a document still in `invoicing`
    // dated in the year blocks the close. Payments / CAMT (P4) will add their check here.
    'openWorkChecks' => [
        'period-close' => [InvoicingInProgressCheck::class, UnbookedTransactionsCheck::class],
        // ADR-054 step 9: financial's reports warn about the unposted journal; the VAT return (P5 part 2) will be blocked by it.
        'ledger-report' => [\Z77\Module\Debtor\Close\UnpostedJournalHint::class],
        'vat-return'    => [\Z77\Module\Debtor\Close\JournalForVatReturnCheck::class],
    ],

    // financial's subledger reconciliation at the year close (owner decision 2026-10-13): debtor's open
    // items against the receivable account. Its OWN key, not under openWorkChecks — financial's
    // SubledgerReconciliationCheck is the check registered there; it asks the classes named here.
    // A ::class string loads nothing: without module-financial nobody reads this key.
    'subledgerReconciliations' => [ReceivablesReconciliation::class],

    // financial's bank account window (ADR-060 decision 3): a payment target carrying the bank
    // account's IBAN with another ledger account is hinted at there. A ::class string loads
    // nothing: without module-financial nobody reads this key.
    'bankAccountHints' => [\Z77\Module\Debtor\Services\PaymentTargetBankAccountHint::class],

    // financial's chart of accounts (owner decision 2026-12-09, «Weg 2»): the six debtor accounts on
    // the mandator and the account of an active payment target cannot be switched off. A ::class
    // string loads nothing: without module-financial nobody reads this key (`Ledger\RequiredAccounts`).
    'requiredAccounts' => [\Z77\Module\Debtor\Services\DebtorRequiredAccounts::class],

    // financial's bank check (ADR-061 stage C4): which posting on a bank's ledger account belongs to
    // which linked camt.054 entry — a payment's entry to `debtor:entry:{AcctSvcrRef}`. A ::class
    // string loads nothing: without module-financial nobody reads this key.
    'bankEntryOwners' => [\Z77\Module\Debtor\Services\DebtorBankEntryOwner::class],

    // The finance journal's document link (owner 2026-11-20): an invoice's, credit note's or fee's
    // entry opens its archived PDF. A ::class string loads nothing: without module-financial nobody
    // reads this key.
    'entryDocuments' => [\Z77\Module\Debtor\Ui\DebtorEntryDocuments::class],

    // financial's VAT return (ADR-041 addendum 2026-11-24, points 6 and 7): the origin of debtor's
    // journal entries — the display origin of «Herkunft», and which of them REDUCE the consideration
    // (field 235): a credit note, and the allocations of origin `payment` — the only ones of those
    // that carry tax data are «Skonto» and «Verlust» (a payment and «Gebühren» post no tax code).
    // Financial names no module (`VatReturn\VatReturnSources`); without module-financial nobody reads it.
    'vatReturnSources' => [
        'invoice'     => ['label' => 'Rechnungen'],
        'fee'         => ['label' => 'Mahngebühren'],
        'credit-note' => ['label' => 'Gutschriften', 'origin' => 'reduction'],
        'payment'     => ['label' => 'Skonto und Verluste', 'origin' => 'reduction'],
    ],

    // financial's «Privat» (owner 2026-11-18): the collective credit of QR payments on a payment
    // target's bank account is debtor's to link — it cannot be set private. A ::class string loads
    // nothing: without module-financial nobody reads this key.
    'bankMovementClaims' => [\Z77\Module\Debtor\Services\CollectiveCreditBankClaim::class],

    // ADR-061 stage C3b: the camt.054 entries find their camt.053 collective credit. The import of a
    // camt.054 links at once (the statement was read before); this job links when the statement
    // comes LATER — financial's import knows no owner and never calls debtor (bank.md BANK-LINK-002).
    // It ships a schedule like creditor's `creditor-intake` (same rhythm for the creditor side): it
    // deletes nothing (jobs.md), and without module-financial it reads nothing and is done.
    // The key is written as a literal (= DebtorBankLinkJob::KEY): the deploy check reads a config
    // without running it (.releases/lib.php releases_configKeys()) and sees only literal keys.
    'jobs' => [
        'debtor-bank-link' => [
            'class'           => \Z77\Module\Debtor\Jobs\DebtorBankLinkJob::class,
            'label'           => 'Debitoren-Bankabgleich',
            'runAs'           => AuthRole::CRON_JOB,
            'maxAttempts'     => 3,
            'defaultSchedule' => 'every:1m',
        ],
    ],

    // The role «Debitor» in the contact editor (owner decision 2026-10-12): module-contact's
    // registry `contactRoles` collects it — contact knows no module, this one contributes.
    // On = open the profile (customer number, default terms); off = delete it while no
    // document references the contact.
    'contactRoles' => [
        'debtor' => DebtorContactRole::class,
    ],

    // «Kundennr.» as a column of the lists of contacts — the contact list, the order list (owner
    // 2026-12-09): module-contact's registry `contactColumns` collects it, off by default in «Spalten».
    'contactColumns' => [
        'customer_number' => \Z77\Module\Debtor\Columns\DebtorCustomerNumberColumn::class,
    ],

    // Deleting a contact (owner 2026-12-09): module-contact's registry `contactUsage` asks every
    // module. A contact with an invoice or credit note (any state) stays — «Hat Rechnungen»;
    // without one its debtor profile goes with it.
    'contactUsage' => [\Z77\Module\Debtor\Usage\DebtorContactUsage::class],

    // The backend dashboard (ADR-052): this module's pending work and «+ Neu» buttons —
    // module-backend collects every module's `dashboard` list (`DashboardContributors`).
    'dashboard' => [\Z77\Module\Debtor\Dashboard\DebtorDashboard::class],

    // First-setup step 50 «Zahlungsziel mit IBAN erfassen» (project checks — module-backend's
    // ProjectHealthDashboard shows the next open ones in setup order; slot table:
    // docs/03-development/project-health-bauplan.md).
    'projectChecks' => [\Z77\Module\Debtor\ProjectHealth\PaymentTargetCheck::class],

    // Booked documents by e-mail (step 3 of the mail plan, owner 2026-10-22). Read only where
    // module-mailing is installed (debtor only SUGGESTS it): the outbox resolves the attachment
    // `invoice-pdf:<id>` at send time — the PDF from the snapshot, what the booking print printed.
    // `dunning-pdf:<notice id>` (owner 2026-11-13): the dunning notice rendered at send time.
    'mailAttachments' => [
        \Z77\Module\Debtor\Mail\InvoicePdfAttachment::TYPE => \Z77\Module\Debtor\Mail\InvoicePdfAttachment::class,
        \Z77\Module\Debtor\Mail\DunningPdfAttachment::TYPE => \Z77\Module\Debtor\Mail\DunningPdfAttachment::class,
    ],

    // The document mail kinds this module sends («Beleg-Mails», kernel DocumentMailKinds): the
    // SEED of subject, fact line and text per language (the E-Mail-Standard, owner 2026-11-13, board:
    // the bold fact line on top; the text opens with {briefanrede} and is NEUTRAL — no «Sie», no «du»,
    // one text fits every Briefanrede —; no greeting formula, no signature: the template closes the
    // mail, the layout adds the company) — the operator edits them under Service › E-Mail ›
    // Beleg-Mails (a record there wins while active). Placeholders are filled by
    // `Mail\InvoiceMails::values()`; `dunning` by `Mail\DunningMails` (sent per notice since 2026-11-13).
    // Subjects do not END in a number (mail.md, KAM_NUMSUBJECT) — hence «… — {absender}».
    'documentMails' => [
        'invoice' => [
            'label'        => 'Rechnung',
            'subject'      => ['de' => 'Rechnung {nummer} — {absender}', 'en' => 'Invoice {nummer} — {absender}'],
            'facts'        => ['de' => 'Rechnung {nummer} · {betrag} · zahlbar bis {faellig}', 'en' => 'Invoice {nummer} · {betrag} · payable by {faellig}'],
            'body'         => [
                'de' => "{briefanrede}\n\nDie Rechnung {nummer} liegt als PDF bei, mit QR-Einzahlungsschein.\n\nBesten Dank für die Zusammenarbeit.",
                'en' => "{briefanrede}\n\nInvoice {nummer} is attached as a PDF, with the QR payment slip.\n\nThank you for your business.",
            ],
            'placeholders' => $documentPlaceholders,
        ],
        // A document that REPLACED another (ADR-054 decision 23, owner decision O8 — the Faktura-Journal):
        // its own kind, the replaced number, stamp and date as placeholders. The PDF itself prints
        // «ersetzt Rechnung … (ID …)» (owner decision O11); the mail says it too.
        'invoice-replacement' => [
            'label'        => 'Rechnung (ersetzt eine frühere)',
            'subject'      => ['de' => 'Rechnung {nummer} (ersetzt Rechnung {ersetzt}) — {absender}', 'en' => 'Invoice {nummer} (replaces invoice {ersetzt}) — {absender}'],
            'facts'        => ['de' => 'Rechnung {nummer} (ersetzt {ersetzt}) · {betrag} · zahlbar bis {faellig}', 'en' => 'Invoice {nummer} (replaces {ersetzt}) · {betrag} · payable by {faellig}'],
            'body'         => [
                'de' => "{briefanrede}\n\nDie Rechnung {nummer} liegt als PDF bei, mit QR-Einzahlungsschein. Sie ersetzt die Rechnung {ersetzt} (ID {ersetzt_id}) vom {ersetzt_datum} — diese ist damit hinfällig, bitte nicht mehr bezahlen.\n\nBesten Dank für die Zusammenarbeit.",
                'en' => "{briefanrede}\n\nInvoice {nummer} is attached as a PDF, with the QR payment slip. It replaces invoice {ersetzt} (ID {ersetzt_id}) of {ersetzt_datum}, which is void — please do not pay it.\n\nThank you for your business.",
            ],
            'placeholders' => $documentPlaceholders + [
                'ersetzt'       => 'Nummer der ersetzten Rechnung',
                'ersetzt_id'    => 'ID (Fassung) der ersetzten Rechnung',
                'ersetzt_datum' => 'Datum der ersetzten Rechnung',
            ],
        ],
        'credit-note' => [
            'label'        => 'Gutschrift',
            'subject'      => ['de' => 'Gutschrift {nummer} — {absender}', 'en' => 'Credit note {nummer} — {absender}'],
            'facts'        => ['de' => 'Gutschrift {nummer} · {betrag}', 'en' => 'Credit note {nummer} · {betrag}'],
            'body'         => [
                'de' => "{briefanrede}\n\nDie Gutschrift {nummer} liegt als PDF bei.",
                'en' => "{briefanrede}\n\nCredit note {nummer} is attached as a PDF.",
            ],
            'placeholders' => $documentPlaceholders,
        ],
        'dunning' => [
            'label'        => 'Mahnung',
            'subject'      => ['de' => 'Zahlungserinnerung zu Rechnung {nummer} — {absender}', 'en' => 'Payment reminder for invoice {nummer} — {absender}'],
            'facts'        => ['de' => 'Zahlungserinnerung zu Rechnung {nummer} · offen {betrag}', 'en' => 'Payment reminder for invoice {nummer} · open {betrag}'],
            'body'         => [
                'de' => "{briefanrede}\n\nDie Rechnung {nummer} ist noch offen; die Zahlungserinnerung liegt als PDF bei. Hat sich die Zahlung mit dieser Nachricht gekreuzt, ist sie gegenstandslos.",
                'en' => "{briefanrede}\n\nInvoice {nummer} is still open; the payment reminder is attached as a PDF. If the payment has crossed with this message, please disregard it.",
            ],
            'placeholders' => $documentPlaceholders,
        ],
    ],

    // Nothing here renders a page; the host's cache policy applies to the mount.
    'cache' => [
        'enabled' => false,
    ],
];
