<?php

namespace Z77\Module\Debtor\Repositories;

use Z77\Module\Debtor\Entities\InvoiceKind;
use Z77\Module\Debtor\Services\PaymentState;
use Z77\Shared\Money\Money;

/**
 * One row of the open-item list — a FINAL payable document with what was
 * invoiced, what settled it and what is still open, read in ONE query
 * ({@see InvoiceRepository::openItems()}); a read model, never persisted.
 *
 * `settled` = the payment allocations (payments, discount, loss, charges) plus the
 * final credit notes issued against the document; `open` = gross − settled.
 * `credited` is the credit-note part of `settled`, `loss` the part written off (loss
 * allocations) — what tells «gutgeschrieben» and «abgeschrieben» from «bezahlt»
 * ({@see paymentState()}, owner 2026-12-09).
 * `level` is the highest dunning notice the document carries (0: none).
 */
final class OpenItem
{
    public function __construct(
        public readonly int $id,
        public readonly InvoiceKind $kind,
        public readonly int $number,
        public readonly int $customerNumber,
        public readonly string $name,
        public readonly \DateTimeImmutable $invoiceDate,
        public readonly \DateTimeImmutable $dueDate,
        public readonly Money $gross,
        public readonly Money $settled,
        /** The final credit notes against it — part of `settled`; the rest of `settled` are allocations. */
        public readonly Money $credited,
        /** The loss allocations — part of `settled` too («abgeschrieben»). */
        public readonly Money $loss,
        public readonly Money $open,
        public readonly int $level,
        /** When and through which payment target money came for it (owner 2026-11-19) — empty facts when none did. */
        public readonly PaymentFacts $payment = new PaymentFacts(),
    ) {}

    public function isSettled(): bool
    {
        return !$this->open->isPositive();
    }

    /**
     * The payment state by the one rule of {@see PaymentState::of()} — what `PaymentStates`
     * answers for the same figures: a settled document with a loss is `written-off`
     * («abgeschrieben»), one settled by credit notes alone `credited` («gutgeschrieben»), not
     * `paid` (owner 2026-12-09). From the row's own figures, no query.
     */
    public function paymentState(): PaymentState
    {
        return PaymentState::of($this->gross, $this->credited, $this->settled->subtract($this->credited), $this->loss);
    }

    public function isOverdue(\DateTimeImmutable $today): bool
    {
        return $this->open->isPositive() && $this->dueDate < $today;
    }

    /** «Rechnung 2609002», «Gebühr 47» — the document's name as the screens write it. */
    public function documentName(): string
    {
        return $this->kind->label() . ' ' . $this->number;
    }
}
