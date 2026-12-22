<?php
/**
 * THE mask of a document (P3 part 3; owner 2026-10-21: entry AND display in
 * one, the order window's model — the read view `detail` is gone) — a new
 * invoice, a document in `invoicing` (the editor), a FINAL document
 * (read-only), or a credit note against a final invoice. A plain form
 * (Rule 7): the positions look and work like the order window's (owner
 * 2026-11-12) — the shared core.js blocks «rows», «autosize» and «line sums»
 * and the shared row parts (kernel `partials/rowHandle`, `partials/rowText`
 * with the line code as the eyebrow, debtor's `partials/documentTotals`);
 * without the script «+ Zeile» and × are submits that come back with the
 * changed rows. `csrf_token` is the page-mode field (`#[Csrf]`); an edit
 * also carries the entity token and the VERSION it was rendered from (the
 * optimistic lock of `reinvoice()`).
 *
 * A FINAL document (`$editRefusal` set — `InvoicingService::editRefusal()`,
 * the sentence the write path refuses with): the reason on top, head and
 * positions in a DISABLED fieldset, no «Speichern»; the server refuses a POST
 * on it anyway (Rule 7). The action row carries what the document allows:
 *   - a draft: «Vorschau» (the preview PDF, a new tab), «Entwurf löschen …»
 *     (the confirmation in this window), «Buchungsdruck …» (the confirmation
 *     PAGE of this one draft — a plain link that leaves the window,
 *     DEBTOR-WIN-002);
 *   - a booked document: «PDF» (the reprint), «Per E-Mail …» (this document
 *     by e-mail, also again — the confirmation in this window), «Zahlung erfassen …» while
 *     something is open (an invoice), «Gutschrift erstellen …» (an invoice);
 *     nothing else on a final credit note.
 * Under the positions the facts of an existing document (`_facts`: ledger
 * reference, payments, open amount, dunning, credit notes, the payment part).
 *
 * An ISSUED manual document (in the Faktura-Journal, ADR-054 decision 12 — step 4)
 * is editable too: «Speichern» answers this mask with a BAND naming what the
 * change is — «neue Version mit gleicher Nummer» or «Ersatz mit neuer Nummer»
 * and why — and one button «… bestätigen» (`op=confirm`, `expect`); the posted
 * fields travel along (the form is the confirmation). An invoice may change its
 * customer (owner decision O4 — a replacement): the customer picker as for a new
 * invoice. Its action row: «PDF» (the archived file), «Rechnung löschen …» (the
 * confirmation with a mandatory reason, in this window), «Per E-Mail …» (the mail
 * of the current version, in this window).
 *
 * LAYOUT = the order window's head (owner 2026-10-19; ADR-051 «cards on the
 * ground»): the form is the window ground (`.be-form--blocks`, `_forms.scss`),
 * its parts are CARDS. A head row of three blocks —
 *   (1) Kunde: the title «Kunde 20417» + phone (debtor's shared head,
 *       `CustomerPickerTrait::customerTitleHtml()`), the customer as text with
 *       «Kunde wechseln» (`CustomerPicker::fieldHtml(showNumber: false)`; no
 *       «+ Kontakt» — the picker window offers it) or, with a fixed party
 *       (edit, credit note), the name alone (`CustomerPicker/_fixed`); the card
 *       «Rechnung» with the address the save takes, read-only (`_billAddress` —
 *       a draft has no address choice of its own; no delivery card);
 *   (2) Betreff as the lead input, «Herkunft» of an existing document (an
 *       invoice has no notes);
 *   (3) Rechnungsdatum, «Leistung von | bis», «Zahlungskonditionen» with
 *       «Debitor anpassen» beside the label (the shared `_terms` / `_debtorEdit`,
 *       reloaded when the debtor dialog closes — `data-popup-refresh`), the
 *       Zahlungsziel (an invoice; a credit note has no payment part) —,
 * then the positions as one block with «Preise» in its head and the totals at
 * its foot. «Preise» converts
 * the typed prices at once (core.js «price mode», owner 2026-10-19 — the block
 * is the scope, each row's MWST select carries its rate as `data-rate`,
 * following the service date through core.js «dated rates»); the hidden
 * `prices_mode` tells the server the mode the prices are in — without the
 * script the server converts them at the save (`InvoiceForm::toDraft()`).
 *
 * Fetched, a WINDOW (ADR-047, addendum 2026-10-10): the root declares the
 * mask `invoice-edit` (a credit note: `invoice-credit-note`) and the record —
 * draft or final, ONE mask on one record opens once —, the title moves into
 * the title bar, the form carries `_origin` back, and the window's × closes it
 * (ADR-049 addendum 2026-12-08 — no «Schliessen»; a new credit note's «Abbrechen»
 * returns to the invoice's mask). Without
 * the script the same markup is the page it always was («Zur Liste»).
 *
 * The action row (ADR-049, revision 2026-10-10; the order window's, ADR-033
 * addendum 2026-10-18) is the shared `partials/modalActions`, FIRST in the
 * form — directly under the window's title bar: Erstellen / Speichern (core.js
 * «dirty forms»: quiet while nothing changed — `data-dirty`, `_dirty_base`
 * echoed through «Weitere Zeilen» and errors) · the document's actions ·
 * «N Fehler». First in the document, so Enter saves (not «Weitere
 * Zeilen»). No explanations in the form (ADR-048) — the rules are the help
 * (`form.help`). The pickers are shared building blocks: the tax code
 * (`partials/taxCodeSelect`, module-vat — active codes plus the ones the
 * document carries) and the revenue account (`partials/accountDatalist`,
 * module-mandator — `LedgerAccountCheck::documentAccounts()`: the postable,
 * active accounts of type «Ertrag» flagged «auf Belegen wählbar» only,
 * the service refuses any other on an invoice; a credit note adds the revenue
 * accounts of the invoice it corrects, owner 2026-10-13; a stored other value still shows; a plain text field
 * without module-financial).
 *
 * @var \Z77\Module\Debtor\Ui\InvoiceForm $form
 * @var \Z77\Module\Debtor\Entities\Invoice|null $document  edit only (a draft or a final document)
 * @var string|null $editRefusal  edit only: why the document is read-only (a final document), null = editable
 * @var string|null $dateWarning  edit only: the date lies in a settled VAT period — `InvoicingService::dateWarning()`, null = none
 * @var \Z77\Module\Debtor\Invoicing\QrBill $bill  edit only — the facts block (`_facts`), with the five below
 * @var list<\Z77\Module\Debtor\Entities\Invoice> $creditNotes
 * @var \Z77\Shared\Money\Money|null $openAmount
 * @var list<\Z77\Module\Debtor\Entities\PaymentAllocation> $allocations
 * @var list<\Z77\Module\Debtor\Entities\DunningNotice> $notices
 * @var list<array<string, mixed>> $deliveries  final only — the document's outbox mails (step 3 of the mail plan)
 * @var bool $ledgerKnown
 * @var array<string, string> $states
 * @var callable $fmt
 * @var int|null $version  edit only
 * @var string $entityCsrf  edit only
 * @var string $dirtyBase  the posted `_dirty_base` echoed back (core.js «dirty forms»), '' on a GET
 * @var list<string> $subjectLabels  the «Betreffname» suggestions (SubjectLabelDefaults::suggestions())
 * @var bool $subjectLabelPrefill  a new invoice — the label follows a customer choice while untouched
 * @var string $customerField  a new invoice only — `CustomerPicker::fieldHtml()`: the chosen customer + «Kunde wählen …»
 * @var string $customerTitle  block (1)'s title — debtor's shared `CustomerPicker/_customerTitle` (`#invoice-customer-title`)
 * @var string $billAddress  the card «Rechnung» — `_billAddress` (`#invoice-bill-address`)
 * @var string $termsSelect  «Zahlungskonditionen» — the shared `CustomerPicker/_terms` (`#invoice-terms`, «wie beim Debitor — …»)
 * @var string $debtorEdit  «Debitor anpassen» — the shared `CustomerPicker/_debtorEdit` (`#invoice-debtor-edit`)
 * @var list<\Z77\Module\Debtor\Entities\PaymentTarget> $targets
 * @var list<\Z77\Module\Vat\Entities\TaxCode> $taxCodes
 * @var array<string, string> $taxRates  code → rate in percent on the service date («8.1») — `data-rate`
 * @var array<string, list<array{0: string, 1: string}>> $rateSchedule  code → [[valid from, rate], …] for core.js «dated rates»
 * @var list<array{number: string, label: string}> $accounts
 * @var string $csrfToken  provided by html()
 * @var string $actionBase
 * @var bool   $window       fetched as a window (ADR-047)
 * @var string $origin       where the window came from (WindowOrigin) — travels back as `_origin`
 * @var string $windowWidth  the window's width, the controller's call
 */
use Z77\Module\Debtor\Ui\InvoiceForm;

$actionBase = $actionBase ?? '/backend/finance/invoice';
$isCredit   = $form->kind === \Z77\Module\Debtor\Entities\InvoiceKind::CreditNote;
$isEdit     = $document !== null;
$isNew      = !$isEdit;
$editRefusal = $editRefusal ?? null;
$editable   = $editRefusal === null;
$action     = $isEdit ? $actionBase . '/edit?id=' . (int) $document->getId()
    : ($isCredit ? $actionBase . '/credit-note?of=' . (int) $form->creditNoteOf->getId() : $actionBase . '/add');
// A final document is named; a draft and a new one say what the mask does.
$title      = $isEdit ? ($editable ? $document->documentName() . ' bearbeiten' : $document->documentName())
    : ($isCredit ? 'Gutschrift zu ' . $form->creditNoteOf->documentName() : 'Rechnung erstellen');
// An issued invoice of the mask may change its customer (owner decision O4): the picker, not the fixed name.
$party      = !empty($customerChange) ? null : ($isEdit ? $document->getContact() : ($isCredit ? $form->creditNoteOf->getContact() : null));
$correction = $correction ?? null;
// The form's id is keyed per document (`invoice-form-<key>`, the order window's `order-form-<key>`): the
// `data-dirty-locks` of the action row find their form by id across the whole page, and two invoice windows
// side by side must not lock each other's buttons (DEBTOR-DIRTY-ACTIONS-001). A document has its id; a new
// credit note the invoice it credits (two may be open at once); a new invoice `new` (no locks there).
$key        = $isEdit ? (string) (int) $document->getId() : ($isCredit ? 'credit-' . (int) $form->creditNoteOf->getId() : 'new');
$formId     = 'invoice-form-' . $key;
$invalidIds = $form->invalidIds();
$fieldError = static fn(string $message): string => $message === ''
    ? ''
    : '<small class="be-form__field-error" data-z77-field-error>' . e($message) . '</small>';
$invalid    = static fn(string $message): string => $message !== '' ? 'true' : 'false';

$window  = !empty($window);
$winAttr = '';
if ($window) {
    // A new invoice has no record yet: mask only. A credit note is a mask of its own on the invoice it credits.
    $winAttr = ' data-window="' . ($isCredit && !$isEdit ? 'invoice-credit-note' : 'invoice-edit') . '"'
        . ($isEdit ? ' data-window-entity="invoice:' . (int) $document->getId() . '"' : ($isCredit ? ' data-window-entity="invoice:' . (int) $form->creditNoteOf->getId() . '"' : ''))
        . ' data-window-title="' . e($title) . '"'
        . (!empty($windowWidth) ? ' data-window-width="' . e($windowWidth) . '"' : '');
}
// The way out (owner 2026-10-21, the order window's): in the window the × closes it (the mask IS the
// document's screen, there is no read view behind it — no «Schliessen», ADR-049 addendum 2026-12-08);
// as a page «Zur Liste». A new credit note
// goes back to the invoice it corrects — its mask, inside the window (`data-window-link`).
$cancelLabel = $isCredit && !$isEdit ? 'Abbrechen' : ($window ? '' : 'Zur Liste');
$cancelHref  = $isCredit && !$isEdit ? $actionBase . '/edit?id=' . (int) $form->creditNoteOf->getId() : ($window ? '' : $actionBase . '/list');
// The document's actions in the action row (ADR-049): what a draft and what a booked document allow.
$extra = '<span class="z77-form-actions__spacer"></span>';
if ($isEdit) {
    $id     = (int) $document->getId();
    $pdfUrl = $actionBase . '/pdf?id=' . $id;
    // Every action of this row works on the SAVED document, and it leaves the window («Fakturieren …» is a
    // page), replaces it (`data-window-link`) or shows the stored document in a new tab («Vorschau», «PDF») —
    // typed changes were lost without a word and the finalize took the stored version (DEBTOR-DIRTY-ACTIONS-001,
    // owner 2026-12-11, the order window's ORDER-DIRTY-ACTIONS-001). So each waits while the form holds unsaved
    // changes: core.js `data-dirty-locks` (backend-screen.md §4), its title says why. A final document cannot
    // become dirty (disabled fieldset, no «Speichern») — its buttons carry no lock. Without the script they stay
    // active; the server reads the stored document (and `confirm-finalize` its version) anyway (Rule 7).
    $waits     = static fn(string $why): string => $editable ? ' data-dirty-locks="' . e($formId) . '" data-dirty-locks-title="' . e($why) . '"' : '';
    $dropWait  = $waits('Erst speichern oder schliessen. Die Frage ersetzt das Fenster, die Änderungen gingen verloren');
    /** A link that stays in the window (ADR-047): `data-window-link`; on a page a plain link. `$wait`: its lock. */
    $winBtn = static fn(string $href, string $label, string $title = '', string $wait = ''): string
        => '<a class="be-btn be-btn--ghost" href="' . e($href) . '" data-window-link' . ($title !== '' ? ' title="' . e($title) . '"' : '') . $wait . '>' . e($label) . '</a>';
    // «Per E-Mail …» (owner 2026-11-13): THIS document by e-mail — the confirmation in this window; sent before,
    // it says so and the button reads «Erneut senden». A document is sent again one at a time, never as a run.
    $mailBtn = $winBtn($actionBase . '/confirm-document-mail?id=' . $id, 'Per E-Mail …', 'Diesen Beleg per E-Mail senden, auch erneut', $waits('Erst speichern. Gesendet wird der gespeicherte Stand'));
    if ($editable && $document->isInJournal()) {
        // An issued document in the Faktura-Journal (ADR-054, steps 4 / 6 / 8): its archived PDF, its deletion
        // (with a reason, in this window) and the mail of its current version (the result list — a page).
        $extra .= '<a class="be-btn be-btn--ghost" href="' . e($pdfUrl) . '" target="_blank" rel="noopener" title="Das abgelegte PDF der aktuellen Version (neuer Tab)"'
            . $waits('Erst speichern. Das PDF zeigt den gespeicherten Stand') . '>PDF</a>';
        $kindWord = $document->isCreditNote() ? 'Gutschrift' : 'Rechnung';
        $extra .= $winBtn($actionBase . '/confirm-delete?id=' . $id, $kindWord . ' löschen …', 'Die fakturierte, noch nicht verbuchte ' . $kindWord . ' löschen. Sie bleibt mit Nummer und Grund unter «Gelöscht»', $dropWait);
        $extra .= $mailBtn;
    } elseif ($editable) {
        // A draft (owner 2026-10-10 / 2026-10-13): the preview, the delete, and the booking print — which leaves
        // the window for its confirmation PAGE (DEBTOR-WIN-002) and then prints into a new tab.
        $extra .= '<a class="be-btn be-btn--ghost" href="' . e($pdfUrl) . '" target="_blank" rel="noopener" title="Vorschau als PDF (neuer Tab), ohne Nummer und ohne Zahlteil"'
            . $waits('Erst speichern. Die Vorschau zeigt den gespeicherten Stand') . '>Vorschau</a>';
        $extra .= $winBtn($actionBase . '/confirm-discard?id=' . $id, 'Entwurf löschen …', 'Den Entwurf löschen. Er hat keine Nummer, nichts ist verbucht', $dropWait);
        $extra .= '<a class="be-btn be-btn--confirm-open" href="' . e($actionBase . '/confirm-finalize?' . http_build_query(['doc' => [$id . ':' . (int) ($version ?? $document->getVersion())]])) . '" title="Nummer vergeben, PDF ablegen und drucken. Ins Faktura-Journal, noch nicht verbucht"'
            . $waits('Erst speichern. Fakturiert wird der gespeicherte Stand') . '>Fakturieren …</a>';
    } else {
        $extra .= '<a class="be-btn be-btn--ghost" href="' . e($pdfUrl) . '" target="_blank" rel="noopener" title="Als PDF öffnen (neuer Tab)">PDF</a>';
        if ($document->isIssued()) {
            // A posted document is mailed (again) the same way as one in the journal (owner 2026-11-13).
            $extra .= $mailBtn;
        }
        if (!$document->isCreditNote() && isset($openAmount) && !$openAmount->isZero()) {
            $extra .= $winBtn($actionBase . '/payment?id=' . $id, 'Zahlung erfassen …');
        }
        // Only a POSTED invoice has a credit note (owner 2026-11-15): an issued one from an order (journal,
        // read-only here) and a void one (replaced / deleted) would only be refused by creditNoteAction().
        if (!$document->isCreditNote() && $document->isPosted()) {
            $extra .= $winBtn($actionBase . '/credit-note?of=' . $id, 'Gutschrift erstellen …');
        }
    }
}
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($action) ?>" class="be-form--blocks" id="<?= e($formId) ?>" autocomplete="off" data-dirty="clean">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if ($isEdit): ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf ?? '') ?>">
        <input type="hidden" name="version" value="<?= (int) ($version ?? $document->getVersion()) ?>">
        <?php endif; ?>

        <?= $this->partial('partials/modalActions', [
            'submit'      => $editable ? ($isEdit ? 'Speichern' : 'Erstellen') : '',
            'submitAttrs' => ['name' => 'op', 'value' => 'save', 'data-dirty-submit' => ''],
            'extra'       => $extra,
            'cancel'      => $cancelLabel,
            'cancelKind'  => 'quiet',
            'cancelHref'  => $cancelHref,
            'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <h2 class="be-list__section-title"><?= e($title) ?></h2>
        <?php endif; ?>

        <?php if ($editRefusal !== null): ?>
        <div class="be-modal__alert"><?= e($editRefusal) ?></div>
        <?php endif; ?>
        <?php if (($dateWarning ?? null) !== null): ?>
        <?php // The date lies in a settled VAT period (InvoicingService::dateWarning()) — «Fakturieren» refuses; the help explains. ?>
        <div class="be-modal__alert" data-invoice-vat-settled><?= e($dateWarning) ?></div>
        <?php endif; ?>
        <?php if ($isEdit && $editable && $document->isInJournal() && $correction === null): ?>
        <?php // An issued document (ADR-054 decision 12): what a save will do is decided by the server and named before it is written. ?>
        <div class="be-modal__alert" data-invoice-issued>Fakturiert, im Faktura-Journal, noch nicht verbucht<?= $document->getRevision() > 1 ? ' · Version ' . (int) $document->getRevision() : '' ?>. Speichern prüft zuerst, was die Änderung ist: gleicher Betrag, gleiche MWST, gleicher Kunde und Monat → neue Version mit gleicher Nummer; sonst Ersatz mit neuer Nummer.<?= $document->getReissueNeeded() !== null ? ' <strong>Neu fakturieren nötig:</strong> ' . e($document->getReissueNeeded()) : '' ?></div>
        <?php endif; ?>
        <?php if ($correction !== null && !$correction->isNone()): ?>
        <?php // The band of the save (step 4): the server's classification, one button confirms it with the fields as posted. ?>
        <div class="be-modal__alert<?= $correction->isReplacement() ? ' be-modal__alert--error' : '' ?>" data-invoice-correction="<?= e($correction->kind) ?>">
            <strong><?= e(ucfirst($correctionWord)) ?></strong> (<?= e($correction->summary()) ?>).
            <?php if ($correction->isReplacement()): ?>
            <?= e($document->documentName()) ?> wird <strong>ersetzt</strong> (bleibt mit Nummer unter «Ersetzt»); die neue Rechnung erhält eine neue Nummer aus dem Monat ihres Rechnungsdatums und druckt «ersetzt <?= e($document->documentName()) ?> (ID <?= e((string) $document->getDocumentStamp()) ?>)».
            <?php else: ?>
            <?= e($document->documentName()) ?> behält Nummer und QR-Referenz und wird zu Version <?= (int) $document->getRevision() + 1 ?>; Version <?= (int) $document->getRevision() ?> bleibt als PDF archiviert.
            <?php endif; ?>
            <input type="hidden" name="expect" value="<?= e($correction->kind) ?>">
            <div class="z77-form-actions"><button type="submit" class="be-btn be-btn--confirm be-btn--sm" name="op" value="confirm"><?= $correction->isReplacement() ? 'Ersetzen bestätigen' : 'Neue Version bestätigen' ?></button></div>
        </div>
        <?php endif; ?>
        <?php if ($form->generalErrors() !== []): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php foreach ($form->generalErrors() as $error): ?>
            <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php // Read-only (a final document): head and positions in a disabled fieldset, the reason above (the order window's D7). ?>
        <fieldset class="be-form__fieldset"<?= $editable ? '' : ' disabled' ?>>
        <div class="be-form__blocks">
            <?php // (1) Kunde — the customer and the address the document goes to. ?>
            <div class="be-form__block">
                <div class="be-form__block-head">
                    <?php // «Kunde 20417» + phone (debtor's shared `_customerTitle`, `#invoice-customer-title`) — «Kunde wechseln» replaces it. ?>
                    <?= raw($customerTitle) ?>
                </div>
                <div data-z77-field-wrapper>
                    <?php if ($party !== null): ?>
                    <?php // The party is fixed — the form takes it from the document, not from this field (InvoiceForm::fromPost()).
                          // A final document names the party as its SNAPSHOT printed it (the contact may be renamed since). ?>
                    <input type="hidden" name="contact" value="<?= (int) $party->getId() ?>">
                    <?= $this->partial('Backend/CustomerPicker/_fixed', ['name' => $isEdit && !$editable ? trim($document->getAddress()->getFirstName() . ' ' . $document->getAddress()->getName()) : $party->displayName()], 'Z77\Module\Debtor') ?>
                    <?php else: ?>
                    <?php // The customer field: the name, «Kunde wechseln» opens the searching picker over this window
                          // (CustomerPicker); no «+ Kontakt» here — the picker window offers it (owner 2026-10-19). ?>
                    <?= raw($customerField) ?>
                    <?php endif; ?>
                    <?= raw($fieldError($form->error('contact'))) ?>
                </div>
                <div class="be-form__card">
                    <div class="be-form__card-head">
                        <span class="be-form__card-label">Rechnung</span>
                    </div>
                    <?= raw($billAddress) ?>
                </div>
            </div>

            <?php // (2) What it is about. ?>
            <div class="be-form__block">
                <?php // «Betreffname» right before «Betreff» (owner 2026-10-21) — debtor's shared field with its datalist. ?>
                <?= $this->partial('partials/subjectLabelField', [
                    'id'          => 'invoice-subject_label',
                    'value'       => $form->header('subject_label'),
                    'suggestions' => $subjectLabels ?? [],
                    'prefill'     => !empty($subjectLabelPrefill),
                    'error'       => $form->error('subject_label'),
                ], 'Z77\\Module\\Debtor') ?>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label for="invoice-subject">Betreff</label>
                    <input type="text" class="be-form__input--lead" id="invoice-subject" name="subject" value="<?= e($form->header('subject')) ?>" maxlength="<?= \Z77\Module\Debtor\Entities\Invoice::SUBJECT_LENGTH ?>" aria-invalid="<?= $invalid($form->error('subject')) ?>">
                    <?= raw($fieldError($form->error('subject'))) ?>
                </div>
                <?php if ($isEdit): ?>
                <div class="be-form__field">
                    <span class="be-form__card-label">Herkunft</span>
                    <div class="be-form__fact be-form__fact--mono"><span class="badge badge--primary"><?= e($document->getSourceType() ?? 'Backend') ?></span><?= $document->getSourceRef() !== null ? e($document->getSourceRef()) . ' · ' : '' ?>erfasst <?= e($document->getCreatedAt()->format('d.m.Y')) ?>, <?= e($document->getCreatedBy()) ?></div>
                </div>
                <?php endif; ?>
            </div>

            <?php // (3) When, and how it is paid. ?>
            <div class="be-form__block">
                <div class="be-form__field" data-z77-field-wrapper>
                    <label for="invoice-invoice_date"><?= $isCredit ? 'Gutschriftsdatum' : 'Rechnungsdatum' ?></label>
                    <input type="date" id="invoice-invoice_date" name="invoice_date" value="<?= e($form->header('invoice_date')) ?>" required aria-invalid="<?= $invalid($form->error('invoice_date')) ?>">
                    <?= raw($fieldError($form->error('invoice_date'))) ?>
                </div>
                <div class="be-form__pair">
                    <div class="be-form__field" data-z77-field-wrapper>
                        <label for="invoice-service_from">Leistung von</label>
                        <input type="date" id="invoice-service_from" name="service_from" value="<?= e($form->header('service_from')) ?>"<?= $isCredit ? '' : ' required' ?> aria-invalid="<?= $invalid($form->error('service_from')) ?>">
                        <?= raw($fieldError($form->error('service_from'))) ?>
                    </div>
                    <div class="be-form__field" data-z77-field-wrapper>
                        <label for="invoice-service_to">bis</label>
                        <input type="date" id="invoice-service_to" name="service_to" value="<?= e($form->header('service_to')) ?>" aria-invalid="<?= $invalid($form->error('service_to')) ?>">
                        <?= raw($fieldError($form->error('service_to'))) ?>
                    </div>
                </div>
                <?php // The payment terms — «Debitor anpassen» right of the label changes the customer's
                      // standing terms; the select reloads when that dialog closes (the shared head). ?>
                <div class="be-form__field" data-z77-field-wrapper>
                    <div class="be-form__card-head">
                        <label for="invoice-terms">Zahlungskonditionen</label>
                        <?php // A final document keeps the terms it was issued with — nothing to adjust from here. ?>
                        <?= $editable ? raw($debtorEdit) : '' ?>
                    </div>
                    <?= raw($termsSelect) ?>
                    <?= raw($fieldError($form->error('terms'))) ?>
                </div>
                <?php if (!$isCredit): ?>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label for="invoice-target">Zahlungsziel</label>
                    <select id="invoice-target" name="target">
                        <option value="">kein Zahlteil</option>
                        <?php foreach ($targets as $row): ?>
                        <option value="<?= e($row->getCode()) ?>"<?= $row->getCode() === $form->header('target') ? ' selected' : '' ?>><?= e($row->getLabel()) ?> (<?= $row->hasQrIban() ? 'QR-IBAN' : 'IBAN' ?>)<?= $row->isActive() ? '' : ' (inaktiv)' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php // The positions (owner 2026-11-12: the order window's look): one block, the bar (title, «+ Zeile»,
              // «Preise») and the column head ONE sticky top (`.be-rows__top`), the totals at its foot. The rows
              // are a SORT ORDER — ⋮⋮ drags a row (its indented rows with it), ⇥ indents it beneath the row
              // above, × removes it, «+ Zeile» / «+ Gruppe» add one (core.js «rows» in place; without the script
              // they and × are submits — `InvoiceForm::applyOp()` —, the order is the rendered one). A GROUP
              // head (owner 2026-12-22) is a row of type «Gruppe»; after the last row indented beneath it
              // stands its closing row «Total {Titel}» (kernel `partials/rowTotal`, `LineGroups::ofRows` as
              // rendered, core.js «line sums» live) — display only, never posted. The totals
              // follow the typing (core.js «line sums», display only) until the save answers with the stored
              // document. «Preise» converts the typed prices at once (core.js «price mode», owner 2026-10-19).
        // The columns: handle (⋮⋮ + ⇥) · Pos. · Art · Text (the line code as its eyebrow) · Menge · Einheit ·
        // Preis · Rabatt % · MWST · Konto · Betrag · ×. Unlike the order's: the TYPE is a select of the row
        // (Leistung | Pauschale | Text | Gruppe — free lines, no article), so every row carries every cell (a changed
        // type needs no other markup), and the revenue account is typed (Konto). Without VAT (the mandator is
        // not liable, owner 2026-10-21 — `$form->withVat`) no MWST column and no rates: core.js «price mode»
        // keeps every price as it is, the service computes without VAT anyway.
        $cols = '3.6rem 2.4rem 7rem minmax(12rem, 3fr) 4.5rem 4.5rem 6.5rem 6rem' . ($form->withVat ? ' 7rem' : '') . ' 6rem 7rem 1.8rem';
        // The row's amount as typed (quantity × price less the discount; a lump sum is its price) — shown
        // only, the save decides; '' when a value is not a number yet (and always for a text row or a group head).
        $amount = static function (array $row): string {
            $num = static function (string $v): ?float {
                $v = str_replace(["'", '’', ' ', ','], ['', '', '', '.'], trim($v));
                return is_numeric($v) ? (float) $v : null;
            };
            $qty   = $row['type'] === 'lump-sum' && trim($row['quantity']) === '' ? 1.0 : $num($row['quantity']);
            $price = $num($row['price']);
            if (in_array($row['type'], ['text', 'group'], true) || $qty === null || $price === null) {
                return '';
            }
            return number_format($qty * $price * (1 - ($num($row['discount']) ?? 0.0) / 100), 2, '.', "'");
        };
        // One row of the positions — the server's rows and the <template> row share it ($i = '__i__'). The
        // handle and the text cell (the code as its eyebrow) are the shared row parts of the order window too.
        $lineRow = function (int|string $i, array $row, string $no) use ($form, $taxCodes, $taxRates, $accounts, $editable, $amount): string {
            $p    = 'rows[' . $i . ']';
            $rid  = 'invoice-row-' . $i . '-';
            $err  = static fn(string $f): string => is_int($i) ? $form->rowError($i, $f) : '';
            $bad  = static fn(string $f): string => $err($f) !== '' ? 'true' : 'false';
            $group = $row['type'] === 'group';
            // A group head looks like a text row (tinted), its title set off (`be-rows__row--group`).
            $text  = $group || $row['type'] === 'text';
            ob_start(); ?>
            <div class="be-list__item" data-row>
                <div class="be-list__row be-rows__row<?= $text ? ' be-rows__row--text' : '' ?><?= $group ? ' be-rows__row--group' : '' ?>">
                    <?= $this->partial('partials/rowHandle', ['name' => $p, 'id' => $rid, 'child' => $row['child'] !== '', 'movable' => $editable, 'invalid' => $err('child') !== ''], 'Z77\\Shared') ?>
                    <span class="be-list__cell be-list__cell--mono be-list__cell--muted" data-row-no><?= e($no) ?></span>
                    <span class="be-list__cell">
                        <?php // A lump sum has no quantity: «line sums» counts it once (`data-sum-single`); a group
                              // head opens a group whose «Total» row «line sums» keeps (`data-sum-group`). ?>
                        <select class="be-input be-input--sm" id="<?= $rid ?>type" name="<?= $p ?>[type]" data-help-key="type" aria-label="Art">
                            <?php foreach (InvoiceForm::TYPES as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $row['type'] === $value ? ' selected' : '' ?><?= $value === 'lump-sum' ? ' data-sum-single' : '' ?><?= $value === 'group' ? ' data-sum-group' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </span>
                    <?= $this->partial('partials/rowText', [
                        'name' => $p, 'id' => $rid, 'text' => $row['text'], 'code' => $row['code'] ?? '', 'codeLength' => \Z77\Module\Debtor\Entities\InvoiceLine::CODE_LENGTH,
                        'title' => !$text, 'textInvalid' => $err('text') !== '', 'codeInvalid' => $err('code') !== '',
                        // The type can change in place: every text may become a group's title (its «Total» row).
                        'textAttrs' => ['data-sum-title' => true],
                    ], 'Z77\\Shared') ?>
                    <span class="be-list__cell be-list__cell--num"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>quantity" name="<?= $p ?>[quantity]" value="<?= e($row['quantity']) ?>" inputmode="decimal" data-sum-qty aria-label="Menge" aria-invalid="<?= $bad('quantity') ?>"></span>
                    <span class="be-list__cell"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>unit" name="<?= $p ?>[unit]" value="<?= e($row['unit']) ?>" maxlength="16" aria-label="Einheit"></span>
                    <span class="be-list__cell be-list__cell--num"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>price" name="<?= $p ?>[price]" value="<?= e($row['price']) ?>" inputmode="decimal" data-price-mode-price data-sum-price aria-label="Preis" aria-invalid="<?= $bad('price') ?>"></span>
                    <span class="be-list__cell be-list__cell--num"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>discount" name="<?= $p ?>[discount]" value="<?= e($row['discount']) ?>" inputmode="decimal" data-sum-discount aria-label="Rabatt in Prozent" aria-invalid="<?= $bad('discount') ?>"></span>
                    <?php if ($form->withVat): ?>
                    <span class="be-list__cell"><?= $this->partial('partials/taxCodeSelect', [
                        'codes' => $taxCodes, 'name' => $p . '[tax_code]', 'selected' => $row['tax_code'], 'id' => $rid . 'tax_code',
                        'label' => 'MWST-Code', 'invalid' => $err('tax_code') !== '',
                        // The rate per code for «Preise» and the line sums (core.js «price mode», «line sums»); the label stays the code.
                        'rates' => $taxRates ?? [],
                        'attrs' => ['data-price-mode-rate' => true, 'data-sum-rate' => true, 'data-rate-schedule-ref' => 'invoice-vat', 'data-rate-keep-label' => true],
                    ], 'Z77\\Module\\Vat') ?></span>
                    <?php endif; ?>
                    <span class="be-list__cell"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>account" name="<?= $p ?>[account]" value="<?= e($row['account']) ?>"<?= $accounts !== [] ? ' list="invoice-accounts"' : '' ?> inputmode="numeric" aria-label="Konto" aria-invalid="<?= $bad('account') ?>"></span>
                    <span class="be-list__cell be-list__cell--num be-list__cell--amount" data-sum-amount><?= e($amount($row)) ?></span>
                    <span class="be-list__cell be-rows__end">
                        <?php if ($editable): ?>
                        <button type="submit" class="be-rows__remove" name="op" value="remove:<?= e((string) $i) ?>" formnovalidate data-row-remove title="Zeile entfernen" aria-label="Zeile entfernen">×</button>
                        <?php endif; ?>
                    </span>
                </div>
                <?php $messages = is_int($i) ? array_filter(array_map($err, ['child', 'code', 'text', 'quantity', 'price', 'discount', 'tax_code', 'account'])) : []; ?>
                <?php if ($messages !== []): ?>
                <div class="be-list__row">
                    <span class="be-list__cell be-list__cell--wrap be-list__cell--span">
                        <?php foreach (array_unique($messages) as $message): ?>
                        <small class="be-form__field-error"><?= e($message) ?></small>
                        <?php endforeach; ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
            <?php return (string) ob_get_clean();
        };
        $blank = ['type' => 'service', 'child' => '', 'text' => '', 'quantity' => '', 'unit' => '', 'price' => '', 'discount' => '', 'tax_code' => '', 'account' => '', 'code' => ''];
        ?>
        <div class="be-form__block" data-sum data-price-mode>
            <?= $this->partial('partials/accountDatalist', ['id' => 'invoice-accounts', 'accounts' => $accounts], 'Z77\\Module\\Mandator') ?>
            <?php if ($form->withVat): ?>
            <?php // The rate history for core.js «dated rates»: the rows' `data-rate` follows «Leistung von» (else the invoice date) live. ?>
            <script type="application/json" data-rate-schedule="invoice-vat" data-rate-date="service_from invoice_date"><?= json_encode($rateSchedule ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
            <?php endif; ?>
            <?php // `data-rows-enter`: Enter in a row moves on like Tab and adds a line after the last field — it never saves (core.js «rows»). ?>
            <div class="be-list__frame be-list__frame--stick">
                <div class="be-list__table be-rows" style="--be-list-cols: <?= e($cols) ?>" data-rows="rows" data-rows-enter="line">
                    <div class="be-rows__top">
                    <div class="be-form__block-head be-rows__bar">
                        <h3 class="be-list__section-title">Positionen</h3>
                        <?php if ($editable): ?>
                        <div class="be-rows__adders">
                            <?php // With the script ONE row from the template; without it a submit that comes back with more rows. ?>
                            <button type="submit" class="be-btn be-btn--add be-btn--sm" name="op" value="more" formnovalidate data-row-add="line"><span aria-hidden="true">+</span> Zeile</button>
                            <button type="submit" class="be-btn be-btn--add be-btn--sm" name="op" value="add-group" formnovalidate data-row-add="group"><span aria-hidden="true">+</span> Gruppe</button>
                        </div>
                        <?php endif; ?>
                        <?php // Without VAT the price mode changes no amount (owner 2026-10-21): the select is hidden, its value still posted. ?>
                        <div class="be-form__field" data-z77-field-wrapper<?= $form->withVat ? '' : ' hidden' ?>>
                            <label for="invoice-price_mode">Preise</label>
                            <select id="invoice-price_mode" name="price_mode" data-sum-mode data-price-mode-select aria-invalid="<?= $invalid($form->error('price_mode')) ?>">
                                <option value="net"<?= $form->header('price_mode') === 'net' ? ' selected' : '' ?>>netto (exkl. MWST)</option>
                                <option value="gross"<?= $form->header('price_mode') === 'gross' ? ' selected' : '' ?>>brutto (inkl. MWST)</option>
                            </select>
                            <?= raw($fieldError($form->error('price_mode'))) ?>
                            <input type="hidden" name="prices_mode" value="<?= e($form->header('prices_mode')) ?>" data-price-mode-shown>
                        </div>
                    </div>
                    <div class="be-list__head">
                        <span class="be-list__col"></span>
                        <span class="be-list__col">Pos.</span>
                        <span class="be-list__col">Art</span>
                        <span class="be-list__col">Text</span>
                        <span class="be-list__col be-list__col--num">Menge</span>
                        <span class="be-list__col">Einheit</span>
                        <span class="be-list__col be-list__col--num">Preis</span>
                        <span class="be-list__col be-list__col--num">Rabatt %</span>
                        <?php if ($form->withVat): ?><span class="be-list__col">MWST</span><?php endif; ?>
                        <span class="be-list__col">Konto</span>
                        <span class="be-list__col be-list__col--num">Betrag</span>
                        <span class="be-list__col"></span>
                    </div>
                    </div>
                    <?php $pos = 0; $sub = 0;
                    // The groups' closing rows as typed (the Text column is the fourth: three empty cells before it).
                    $groupTotals = \Z77\Module\Debtor\Invoicing\LineGroups::ofRows($form->rows(), static fn(array $row): ?float => ($a = $amount($row)) === '' ? null : (float) str_replace("'", '', $a)); ?>
                    <?php foreach ($form->rows() as $i => $row):
                        // The position number as core.js «rows» counts it: an indented row under its parent (1.1).
                        if ($row['child'] !== '' && $pos > 0) { $sub++; $no = $pos . '.' . $sub; } else { $pos++; $sub = 0; $no = (string) $pos; } ?>
                    <?= raw($lineRow($i, $row, $no)) ?>
                    <?php if (isset($groupTotals[$i])): ?>
                    <?= $this->partial('partials/rowTotal', ['title' => $groupTotals[$i]['title'], 'amount' => number_format($groupTotals[$i]['sum'], 2, '.', "'"), 'lead' => 3], 'Z77\\Shared') ?>
                    <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($editable): ?>
                    <template data-row-template="line"><?= raw($lineRow('__i__', $blank, '')) ?></template>
                    <template data-row-template="group"><?= raw($lineRow('__i__', ['type' => 'group'] + $blank, '')) ?></template>
                    <template data-sum-group-template><?= $this->partial('partials/rowTotal', ['title' => '', 'amount' => '', 'lead' => 3], 'Z77\\Shared') ?></template>
                    <?php endif; ?>
                </div>
            </div>
            <div class="be-form__foot">
                <div class="be-form__audit"></div>
                <?php // The STORED totals of the document (debtor's shared foot — the order window's too); while rows
                      // are typed core.js «line sums» shows what they add up to, without the rounding, labelled so. ?>
                <?= $this->partial('partials/documentTotals', [
                    'document' => $document,
                    'currency' => \Z77\Module\Debtor\Services\DebtorCurrency::base(),
                    'vat'      => $form->withVat,
                    'stored'   => $editable ? 'gespeichert' : '',
                    'live'     => 'laufend aus den Zeilen, ohne Rundung. Massgebend ist das Total nach dem Speichern',
                    'fmt'      => $fmt,
                ], 'Z77\\Module\\Debtor') ?>
            </div>
        </div>
        </fieldset>

        <?php if ($isEdit): ?>
        <?php // The facts only the former read view had (owner 2026-10-21) — read-only, outside the fieldset so its links stay live. ?>
        <?= $this->partial('Backend/InvoiceController/_facts', [
            'document'    => $document,
            'bill'        => $bill,
            'creditNotes' => $creditNotes ?? [],
            'openAmount'  => $openAmount ?? null,
            'allocations' => $allocations ?? [],
            'notices'     => $notices ?? [],
            'deliveries'  => $deliveries ?? [],
            'ledgerKnown' => !empty($ledgerKnown),
            'states'      => $states ?? [],
            'revisions'   => $revisions ?? [],
            'predecessor' => $predecessor ?? null,
            'fmt'         => $fmt,
            'actionBase'  => $actionBase,
        ], 'Z77\\Module\\Debtor') ?>
        <?php endif; ?>
    </form>
</div>
