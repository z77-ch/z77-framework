<?php

namespace Z77\Module\Financial\Bank;

use Z77\Module\Financial\Services\FinancialException;

/**
 * «Geschäftlich buchen …» or «Buchung zurücknehmen …» refused (ADR-061 decisions 14–21, stage
 * C2). `reason` is a stable code, `field` the form field the sentence belongs under (null = the
 * whole form), `getMessage()` German and says what to do.
 */
final class BankPostingRefusedException extends FinancialException
{
    /** The contra account is missing, unknown, a group or inactive. */
    public const CONTRA   = 'contra';
    /** The contra is the mandator's private account on a bank account «gemischt geführt» — marked «Privat …», never booked (ADR-061 decision 22, addendum 2026-12-08). */
    public const MIXED_PRIVATE = 'mixed-private';
    /** The tax code is refused (unknown, inactive, not liable, not on the private / transfer account). */
    public const TAX_CODE = 'tax-code';
    /** A file is required (a tax code from the threshold on) or the file is not a PDF / JPEG / PNG or too large. */
    public const VOUCHER  = 'voucher';
    /** The ledger refuses the date: no fiscal year, a closed period, a tax line in a settled VAT period. */
    public const PERIOD   = 'period';
    /** The movement has no direct posting to take back. */
    public const NOTHING  = 'nothing';
    /** Anything else the entry builder or the ledger refuses. */
    public const ENTRY    = 'entry';

    public function __construct(public readonly string $reason, string $message, public readonly ?string $field = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
