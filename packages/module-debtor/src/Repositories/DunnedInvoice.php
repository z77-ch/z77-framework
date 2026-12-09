<?php

namespace Z77\Module\Debtor\Repositories;

use Z77\Shared\Money\Money;

/**
 * One DUNNED invoice with its LATEST notice (owner 2026-12-09, the dunning screen's tabs «Gemahnt»
 * and «Erledigt»): what {@see DunningNoticeRepository::dunnedInvoices()} reads in ONE query — the
 * invoice's addressee and due date, what is open on it TODAY (gross − allocations − final credit
 * notes, F9) and on the fee documents of all its notices (F5), the latest notice (level, its run's
 * date, who ran it), how the invoice was settled (F6) and when, the debtor profile's dunning flags.
 * Plain data, no entity.
 *
 * `settlement` is read from the invoice's own settlement, lock-free (F6, owner 2026-12-09):
 * a loss allocation → `written-off` («abgeschrieben»); no allocation but a final credit note →
 * `credited` («gutgeschrieben», the rule of `Services\PaymentState`); else `paid` («bezahlt»).
 * It matters only for a row with nothing open.
 */
final class DunnedInvoice
{
    public const PAID        = 'paid';
    public const CREDITED    = 'credited';
    public const WRITTEN_OFF = 'written-off';

    /** German, for the screen («wie» in «Erledigt»). */
    public const SETTLEMENTS = [self::PAID => 'bezahlt', self::CREDITED => 'gutgeschrieben', self::WRITTEN_OFF => 'abgeschrieben'];

    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $name,
        public readonly string $email,
        public readonly \DateTimeImmutable $dueDate,
        /** The invoice's open amount today — 0 or less once it is settled. */
        public readonly Money $open,
        /** What is open on the fee documents of all its notices today (F5). */
        public readonly Money $feeOpen,
        /** The gross of the fee documents of all its notices. */
        public readonly Money $feeGross,
        public readonly int $noticeId,
        public readonly int $levelNumber,
        public readonly string $levelCode,
        /** The fee document of the LATEST notice, null when its level carries no fee. */
        public readonly ?int $feeInvoiceId,
        public readonly ?int $feeInvoiceNumber,
        public readonly int $runId,
        /** The notice date — the date of the latest notice's run. */
        public readonly \DateTimeImmutable $runDate,
        public readonly string $runBy,
        public readonly \DateTimeImmutable $runAt,
        /** The last payment, discount, loss or credit note on the invoice or its fees; null while nothing was settled. */
        public readonly ?\DateTimeImmutable $settledOn,
        public readonly string $settlement,
        public readonly bool $profileActive,
        public readonly bool $dunningBlock,
    ) {
    }

    public function documentName(): string
    {
        return 'Rechnung ' . $this->number;
    }

    /** Something is open — on the invoice or on one of its fees (F5: «Erledigt» means nothing open). */
    public function isOpen(): bool
    {
        return $this->open->isPositive() || $this->feeOpen->isPositive();
    }

    public function settlementLabel(): string
    {
        return self::SETTLEMENTS[$this->settlement] ?? self::SETTLEMENTS[self::PAID];
    }
}
