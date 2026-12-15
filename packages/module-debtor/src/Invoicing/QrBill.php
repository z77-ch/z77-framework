<?php

namespace Z77\Module\Debtor\Invoicing;

use Z77\Module\Debtor\Entities\AddressSnapshot;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Module\Debtor\Entities\PaymentSnapshot;
use Z77\Shared\Payment\Iban;
use Z77\Shared\Payment\QrReference;
use Z77\Shared\Money\Money;
use Z77\Shared\Site\Installation;

/**
 * The Swiss QR-bill of a document — built from the document's SNAPSHOT only
 * (`debtor.md` rule: VAT, address, terms and totals are read from the
 * document, never resolved again): the payment part (`Invoice::getPayment()`,
 * {@see PaymentSnapshot}), the address block (`AddressSnapshot`) as the
 * debtor, and the gross total. Deterministic: the same document yields the
 * same payload, whatever changed in the master data since.
 *
 * The data structure follows SIX, «Swiss Implementation Guidelines for the
 * QR-bill» v2.x (version `0200`): the elements in their fixed order, one per
 * line (LF), no separator after the last one:
 *
 *   Header      QRType `SPC` · Version `0200` · Coding `1`
 *   CdtrInf     IBAN (21, CH / LI)
 *   Cdtr        AdrTp `S` · Name 70 · StrtNmOrAdrLine1 70 · BldgNbOrAdrLine2 16 · PstCd 16 · TwnNm 35 · Ctry 2
 *   UltmtCdtr   seven empty elements (reserved)
 *   CcyAmt      Amt (0.01–999999999.99, two decimals, no separators) · Ccy `CHF` | `EUR`
 *   UltmtDbtr   AdrTp `S` + the six fields, or seven empty elements
 *   RmtInf      Tp `QRR` | `NON` · Ref (27 digits with QRR, empty with NON) · AddInf/Ustrd 140 · Trailer `EPD`
 *
 * 31 elements; the optional «StrdBkgInf» and «AltPmtInf» after the trailer
 * are not printed. The whole payload is at most 997 characters, UTF-8, from
 * the extended Latin character set the guidelines allow
 * ({@see isAllowedText()}); the QR code itself is error-correction level M
 * with the Swiss cross in its centre (rendering — the PDF, see `debtor.md`).
 *
 * «Degrade quietly» (wdv's `prepare()`, kept by the owner 2026-09-23): a
 * bill that cannot be built is not an exception but a list of
 * {@see problems()} in German — a DRAFT is saved anyway and its detail lists
 * them under «Vor dem Fakturieren beheben»; the booking print REFUSES a
 * document whose payment part has problems (owner 2026-10-13, review H5 —
 * `InvoicingService::finalize()`), so a booked document is never without
 * the payment part it was meant to carry. A debtor block that does not fit
 * the specification is left out (the payer writes it by hand); the creditor,
 * the account, the amount and the reference must fit.
 *
 * A DRAFT (`invoicing`) has no number yet, hence no reference and no
 * message (owner 2026-10-10: the number is drawn at the booking print):
 * its bill is checked for everything else — so the detail names a missing
 * creditor field BEFORE the booking — but it is never printable
 * ({@see isPending()}); its PDF is a preview without a payment part. The
 * draft's bill is built from the payment part the booking print WILL write
 * (`InvoicingService::bookingBill()` → `bookedPaymentPart()`: the target
 * and the mandator as they read now), not from the part stored with the
 * draft.
 *
 * On a DEMO installation ({@see Installation::isDemo()}) the bill prints and encodes a SAMPLE
 * account instead of the document's: a visitor can enter a real IBAN, and no demo document may be
 * payable to it. Every rule is checked against the entered account, so the problems are those of a
 * real installation, and the stored snapshot keeps it.
 */
final class QrBill
{
    /**
     * The accounts a demo prints — shape and check digits valid, so the bill is complete, but no
     * account: the bank number 00000 does not exist, 31999 (a QR-IBAN, for the bill with a
     * reference) is the one SIX uses in its own examples; the account number is all zeros.
     */
    public const SAMPLE_IBAN    = 'CH3600000000000000000';
    public const SAMPLE_QR_IBAN = 'CH4531999000000000000';

    public const TYPE    = 'SPC';
    public const VERSION = '0200';
    public const CODING  = '1';
    public const TRAILER = 'EPD';

    public const MAX_PAYLOAD  = 997;
    public const ELEMENTS     = 31;
    public const CURRENCIES   = ['CHF', 'EUR'];
    public const MIN_AMOUNT   = 1;              // 0.01 in minor units
    public const MAX_AMOUNT   = 99999999999;    // 999'999'999.99 in minor units

    /** Field → maximum length in the specification («S» address). */
    public const ADDRESS_LENGTHS = ['name' => 70, 'street' => 70, 'house_no' => 16, 'zip' => 16, 'city' => 35, 'country' => 2];

    /** @var list<string> */
    private array $problems = [];

    /** True for a draft: the reference and the message come with the number at the booking print. */
    private bool $pending = false;

    /** @var array<string, string>|null the debtor block, null = left out */
    private ?array $debtor;

    /** @var array<string, string> */
    private array $creditor;

    /** The account printed and encoded: {@see $account}, on a demo installation a sample. */
    private string $printedAccount;

    /** The payment part this bill was built from (the document's, or the one the booking print will write). */
    private PaymentSnapshot $paymentPart;

    private function __construct(
        public readonly string $account,
        public readonly string $referenceType,
        public readonly string $reference,
        public readonly string $message,
        public readonly ?Money $amount,
        public readonly string $currency,
        array $creditor,
        ?array $debtor,
    ) {
        $this->creditor = $creditor;
        $this->debtor   = $debtor;
        $this->printedAccount = match (true) {
            !Installation::isDemo()                             => $account,
            $referenceType === PaymentSnapshot::REFERENCE_QRR   => self::SAMPLE_QR_IBAN,
            default                                             => self::SAMPLE_IBAN,
        };
    }

    /**
     * Whether $text uses only characters a QR-bill may carry: the extended
     * Latin set of the guidelines (v2.3) — Basic Latin 0x20–0x7E, Latin-1
     * Supplement 0xA0–0xFF, Latin Extended-A 0x100–0x17F, Ș ș Ț ț and €.
     * No control characters (a line break would split an element).
     */
    public static function isAllowedText(string $text): bool
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return false;
        }
        foreach (mb_str_split($text) as $char) {
            $cp = mb_ord($char, 'UTF-8');
            $ok = ($cp >= 0x20 && $cp <= 0x7E) || ($cp >= 0xA0 && $cp <= 0x17F)
                || in_array($cp, [0x218, 0x219, 0x21A, 0x21B, 0x20AC], true);
            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * The bill of $document, from its snapshot — over its gross total, or
     * over $amount when given (the dunning notice bills the OPEN balance
     * plus the fee, under the invoice's own reference, P4 part 3).
     *
     * $payment replaces the document's stored payment part — for a DRAFT the
     * part the booking print will write (`InvoicingService::bookingBill()`,
     * owner 2026-10-13); a booked document is always read from its snapshot.
     */
    public static function of(Invoice $document, ?Money $amount = null, ?PaymentSnapshot $payment = null): self
    {
        if ($payment !== null && !$document->isDraft()) {
            throw new \LogicException('A booked document prints the payment part it was booked with — no other');
        }
        $payment ??= $document->getPayment();
        $bill    = new self(
            $payment->getAccount(),
            $payment->getReferenceType(),
            $payment->getReference(),
            $payment->getMessage(),
            $amount ?? $document->getGrossTotal(),
            $document->getCurrency(),
            [
                'name'     => $payment->getCreditorName(),
                'street'   => $payment->getCreditorStreet(),
                'house_no' => $payment->getCreditorHouseNo(),
                'zip'      => $payment->getCreditorZip(),
                'city'     => $payment->getCreditorCity(),
                'country'  => $payment->getCreditorCountry(),
            ],
            self::debtorOf($document->getAddress()),
        );
        $bill->paymentPart = $payment;
        if ($document->isCreditNote()) {
            $bill->problems[] = 'Eine Gutschrift hat keinen Zahlteil.';
        } elseif (!$payment->hasPaymentPart()) {
            // A final document is never re-issued (review 2026-09-30): the way out is a credit note and a new invoice.
            $bill->problems[] = !$document->isDraft()
                ? 'Ohne Zahlteil ausgestellt und verbucht — er lässt sich nicht nachtragen; nötigenfalls Gutschrift und neue Rechnung mit Zahlungsziel.'
                : 'Ohne Zahlungsziel erstellt — kein Zahlteil. Im Entwurf ein Zahlungsziel wählen und speichern.';
        } else {
            $bill->pending = $document->isDraft();
            $bill->check();
        }

        return $bill;
    }

    /**
     * The bill of a DRAFT whose payment part cannot be taken at the booking print — its
     * payment target is gone or inactive (`InvoicingService::bookedPaymentPart()`): the
     * stored part as the detail shows it, $problem as its one problem, never printable.
     */
    public static function unavailable(Invoice $draft, string $problem): self
    {
        if (!$draft->isDraft()) {
            throw new \LogicException('A booked document prints the payment part it was booked with');
        }
        $bill           = self::of($draft);
        $bill->problems = [$problem];
        $bill->pending  = true;

        return $bill;
    }

    /** The payment part this bill was built from — what the detail of a draft shows as «will be printed». */
    public function payment(): PaymentSnapshot
    {
        return $this->paymentPart;
    }

    /** Printable: booked, and every rule of the specification met. A draft's bill never is ({@see isPending()}). */
    public function isPrintable(): bool
    {
        return $this->problems === [] && !$this->pending;
    }

    /**
     * Whether this is the bill of a DRAFT whose payment part waits for the
     * number — the reference (QRR) and the message are written at the
     * booking print. {@see problems()} then lists only what would stop the
     * bill anyway.
     */
    public function isPending(): bool
    {
        return $this->pending;
    }

    /** @return list<string> German, one sentence each; empty when the bill is printable */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return array<string, string> name, street, house_no, zip, city, country */
    public function creditor(): array
    {
        return $this->creditor;
    }

    /** @return array<string, string>|null the debtor block, null when left out */
    public function debtor(): ?array
    {
        return $this->debtor;
    }

    /** «CH44 3199 9123 0008 8901 2» — as the payment part prints the account (a demo: the sample). */
    public function formattedAccount(): string
    {
        return Iban::format($this->printedAccount);
    }

    /** Whether a sample account is printed instead of the document's (a demo installation). */
    public function printsSample(): bool
    {
        return $this->printedAccount !== $this->account;
    }

    /** The QR reference in blocks of five, '' with NON. */
    public function formattedReference(): string
    {
        return $this->reference === '' ? '' : QrReference::format($this->reference);
    }

    /**
     * The payload the QR code encodes — the elements in the order of the
     * guidelines, separated by LF.
     *
     * @throws \LogicException the bill is not printable ({@see problems()})
     */
    public function payload(): string
    {
        if (!$this->isPrintable()) {
            throw new \LogicException('QR-bill not printable: ' . implode(' ', $this->problems));
        }

        return self::assemble($this);
    }

    /** @return list<string> */
    private static function elements(self $bill): array
    {
        $address = static fn(?array $a): array => $a === null
            ? ['', '', '', '', '', '', '']
            : ['S', $a['name'], $a['street'], $a['house_no'], $a['zip'], $a['city'], $a['country']];

        return [
            self::TYPE, self::VERSION, self::CODING,
            $bill->printedAccount,
            ...$address($bill->creditor),
            '', '', '', '', '', '', '',                                 // UltmtCdtr — reserved, empty
            $bill->amount === null ? '' : $bill->amount->toDecimal(),
            $bill->currency,
            ...$address($bill->debtor),
            $bill->referenceType,
            $bill->reference,
            $bill->message,
            self::TRAILER,
        ];
    }

    private static function assemble(self $bill): string
    {
        return implode("\n", self::elements($bill));
    }

    /** Every rule of the specification the snapshot must meet; the findings as German sentences. */
    private function check(): void
    {
        $iban = $this->account;
        if (!Iban::isWellFormed($iban) || !Iban::hasValidCheckDigits($iban) || !Iban::isSwissArea($iban)) {
            $this->problems[] = 'Das Konto ' . Iban::format($iban) . ' ist keine gültige schweizerische oder liechtensteinische IBAN.';
        } elseif ($this->referenceType === PaymentSnapshot::REFERENCE_QRR && !Iban::isQrIban($iban)) {
            $this->problems[] = 'Eine QR-Referenz verlangt eine QR-IBAN — ' . Iban::format($iban) . ' ist keine.';
        } elseif ($this->referenceType === PaymentSnapshot::REFERENCE_NON && Iban::isQrIban($iban)) {
            $this->problems[] = 'Eine QR-IBAN wird nie ohne Referenz gedruckt (die Bank weist die Zahlung ab).';
        }
        // A draft has no reference yet — it is derived from the number at the booking print.
        if (!$this->pending && $this->referenceType === PaymentSnapshot::REFERENCE_QRR && !QrReference::isValid($this->reference)) {
            $this->problems[] = 'Die QR-Referenz ist ungültig (27 Ziffern, Prüfziffer Modulo 10 rekursiv).';
        }
        if ($this->referenceType === PaymentSnapshot::REFERENCE_NON && $this->reference !== '') {
            $this->problems[] = 'Ohne QR-IBAN (Referenztyp NON) trägt der Beleg keine Referenz.';
        }
        if (!in_array($this->referenceType, [PaymentSnapshot::REFERENCE_QRR, PaymentSnapshot::REFERENCE_NON], true)) {
            $this->problems[] = 'Referenztyp «' . $this->referenceType . '» wird nicht gedruckt (nur QRR oder NON).';
        }
        if (!in_array($this->currency, self::CURRENCIES, true)) {
            $this->problems[] = 'Ein QR-Einzahlungsschein lautet auf CHF oder EUR, nicht auf ' . $this->currency . '.';
        }
        if ($this->amount === null || $this->amount->minor < self::MIN_AMOUNT || $this->amount->minor > self::MAX_AMOUNT) {
            $this->problems[] = 'Der Betrag muss zwischen 0.01 und 999\'999\'999.99 liegen.';
        }
        $labels = ['name' => 'Name', 'street' => 'Strasse', 'house_no' => 'Hausnummer', 'zip' => 'PLZ', 'city' => 'Ort', 'country' => 'Land'];
        foreach (['name', 'zip', 'city', 'country'] as $required) {
            if ($this->creditor[$required] === '') {
                $this->problems[] = 'Zahlungsempfänger: ' . $labels[$required] . ' fehlt (Zahlungsziel oder Mandant ergänzen).';
            }
        }
        foreach (self::ADDRESS_LENGTHS as $field => $max) {
            if (mb_strlen($this->creditor[$field]) > $max) {
                $this->problems[] = 'Zahlungsempfänger: ' . $labels[$field] . ' hat mehr als ' . $max . ' Zeichen (beim Zahlungsziel kürzer erfassen).';
            } elseif (!self::isAllowedText($this->creditor[$field])) {
                $this->problems[] = 'Zahlungsempfänger: ' . $labels[$field] . ' enthält Zeichen, die ein QR-Einzahlungsschein nicht drucken darf.';
            }
        }
        if ($this->creditor['country'] !== '' && !preg_match('/^[A-Z]{2}$/', $this->creditor['country'])) {
            $this->problems[] = 'Zahlungsempfänger: das Land ist kein ISO-Code aus zwei Buchstaben.';
        }
        if (mb_strlen($this->message) > PaymentSnapshot::MESSAGE_LENGTH || !self::isAllowedText($this->message)) {
            $this->problems[] = 'Die Mitteilung passt nicht auf den Zahlteil (140 Zeichen, erlaubte Zeichen).';
        }
        // A guard: with every element within its own limit the payload stays near 670 characters (harness P3C55).
        if ($this->problems === [] && !$this->pending && mb_strlen(self::assemble($this)) > self::MAX_PAYLOAD) {
            $this->problems[] = 'Die Daten des Zahlteils sind länger als 997 Zeichen.';
        }
    }

    /**
     * The debtor block from the address snapshot — the name as printed
     * (first name and name), street, house number, zip, city, country; null
     * when a field does not fit the specification or is missing (the block
     * is optional: the payer then writes it on the receipt by hand).
     *
     * @return array<string, string>|null
     */
    private static function debtorOf(AddressSnapshot $address): ?array
    {
        $block = [
            'name'     => trim($address->getFirstName() . ' ' . $address->getName()),
            'street'   => $address->getStreet(),
            'house_no' => $address->getHouseNo(),
            'zip'      => $address->getZip(),
            'city'     => $address->getCity(),
            'country'  => $address->getCountry(),
        ];
        if ($block['name'] === '' || $block['zip'] === '' || $block['city'] === '' || !preg_match('/^[A-Z]{2}$/', $block['country'])) {
            return null;
        }
        foreach (self::ADDRESS_LENGTHS as $field => $max) {
            if (mb_strlen($block[$field]) > $max || !self::isAllowedText($block[$field])) {
                return null;
            }
        }

        return $block;
    }
}
