<?php

namespace Z77\Module\Debtor\Entities;

/**
 * The type of an {@see InvoiceLine} (plan §6.2, §13 requirement 2 — A-Pos):
 *
 *   - `service`: quantity × unit price, with unit, discount, tax code and
 *     revenue account;
 *   - `lump-sum`: one price without a quantity, otherwise like a service;
 *   - `text`: prints only — no amount, no tax code, no account;
 *   - `group`: a GROUP HEAD (owner decision 2026-12-22, ADR-043 addendum
 *     2026-12-22 «the group head»): a top-level line with a title (the text)
 *     and optionally the code eyebrow; no quantity, price, tax code or account,
 *     its stored amount 0.00 like a text line. The lines beneath it (one level —
 *     priced and text lines, never a package) are its group; the group's SUM is
 *     computed at render ({@see \Z77\Module\Debtor\Invoicing\LineGroups}), never
 *     stored. It replaces the plan's `subtotal` (A-Pos), which was never built;
 *   - `rounding`: the ONE system line of a document, the 0.05 rounding of the
 *     gross total (plan §6.2, its own account — the mandator's `rounding`, read through `DebtorAccounts`).
 *     Never part of a draft — `InvoicingService` adds it and refuses it in
 *     input. No tax code: a rounding difference is not a supply.
 */
enum LineType: string
{
    case Service  = 'service';
    case LumpSum  = 'lump-sum';
    case Text     = 'text';
    case Group    = 'group';
    case Rounding = 'rounding';

    /** Whether a line of this type carries an amount, a tax code and a revenue account. */
    public function isPriced(): bool
    {
        return $this === self::Service || $this === self::LumpSum;
    }

    /**
     * Whether a TOP-LEVEL line of this type may carry lines beneath it (one level): a priced line
     * (a package with its contents) or a group head (owner 2026-12-22). A text line never does.
     */
    public function takesChildren(): bool
    {
        return $this->isPriced() || $this === self::Group;
    }
}
