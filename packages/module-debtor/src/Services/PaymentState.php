<?php

namespace Z77\Module\Debtor\Services;

use Z77\Shared\Money\Money;

/**
 * The payment state of ONE booked document as the receivables side sees it now — what
 * {@see PaymentStates::of()} answers a source (an order's list and window, plan §7). Derived,
 * never stored (plan §6.3): from the gross, the final credit notes against it and the
 * allocations (payment, discount, loss, charges).
 *
 *   - `open`     — nothing settled yet (open = gross);
 *   - `partial`  — something settled, something open (0 < open < gross);
 *   - `paid`     — nothing open (open ≤ 0) and at least part of it settled by allocations;
 *   - `credited` — nothing open, and the credit notes alone cover the gross (no allocation):
 *                  the invoice was cancelled by credit note, not paid;
 *   - `written-off` — nothing open, and a LOSS allocation is among what settled it: written off
 *                  («abgeschrieben», owner 2026-12-09). A loss wins over a payment and a credit
 *                  note beside it — the precedence of the dunning tab «Erledigt» (`DunnedSearch`,
 *                  F6). Only when the caller passes the loss figure ({@see of()}).
 *
 * A negative open amount (more credited than invoiced — DEBTOR-CREDIT-001) is `paid` /
 * `credited` with the negative `open` carried as it is.
 */
final class PaymentState
{
    public const OPEN     = 'open';
    public const PARTIAL  = 'partial';
    public const PAID     = 'paid';
    public const CREDITED = 'credited';
    public const WRITTEN_OFF = 'written-off';

    /** German labels for a screen. */
    public const LABELS = [self::OPEN => 'offen', self::PARTIAL => 'teilbezahlt', self::PAID => 'bezahlt', self::CREDITED => 'gutgeschrieben', self::WRITTEN_OFF => 'abgeschrieben'];

    public function __construct(
        public readonly string $status,
        public readonly Money $gross,
        public readonly Money $open,
    ) {
        if (!isset(self::LABELS[$status])) {
            throw new \InvalidArgumentException("Unknown payment state «{$status}»");
        }
    }

    /**
     * From the figures: gross, Σ final credit notes, Σ allocations (every kind) and the loss
     * part of those allocations (`null`: not asked — never `written-off`).
     */
    public static function of(Money $gross, Money $credited, Money $allocated, ?Money $loss = null): self
    {
        $open = $gross->subtract($credited)->subtract($allocated);
        $status = match (true) {
            $open->isPositive() && $credited->isZero() && $allocated->isZero() => self::OPEN,
            $open->isPositive()                                                => self::PARTIAL,
            $loss !== null && $loss->isPositive()                              => self::WRITTEN_OFF,
            $allocated->isZero() && !$credited->isZero()                       => self::CREDITED,
            default                                                            => self::PAID,
        };

        return new self($status, $gross, $open);
    }

    public function label(): string
    {
        return self::LABELS[$this->status];
    }
}
