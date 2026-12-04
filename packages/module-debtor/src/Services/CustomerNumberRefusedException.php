<?php

namespace Z77\Module\Debtor\Services;

/**
 * {@see DebtorProfileService::adopt()} or {@see DebtorProfileService::raiseCustomerNumbers()}
 * refused a customer number brought from outside the range `customer` (the import of a
 * legacy stock, owner 2026-12-04). `reason` is a stable code, `getMessage()` German and says
 * what is wrong — an import report prints it as it is.
 */
final class CustomerNumberRefusedException extends DebtorException
{
    /** Below 1, or more digits than the QR reference carries (`QrReferenceLayout::CUSTOMER_DIGITS`). */
    public const OUT_OF_RANGE = 'out-of-range';
    /** Another contact's debtor profile already carries the number. */
    public const TAKEN        = 'taken';
    /** The contact is a debtor already — with a different number; a number is assigned once and never changed. */
    public const OTHER_NUMBER = 'other-number';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
