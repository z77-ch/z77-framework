<?php

namespace Z77\Module\Article\Stock;

/**
 * Documents of one source and group that are not in the journal yet ({@see StockGoLive::pending()}):
 * «14 Aufträge in Termin», and whether their quantities are reserved or taken from the stock.
 */
final class StockPendingGroup
{
    public function __construct(
        public readonly string $sourceType,
        public readonly string $group,
        public readonly string $noun,
        public readonly int $count,
        public readonly bool $reserves,
    ) {
    }

    /** «14 Aufträge in Termin». */
    public function text(): string
    {
        return self::number($this->count) . ' ' . $this->noun . ' in ' . $this->group;
    }

    /**
     * The groups as one line — the noun once per source: «14 Aufträge in Termin, 3 in Geliefert».
     *
     * @param list<self> $groups
     */
    public static function line(array $groups): string
    {
        $parts = [];
        $last  = null;
        foreach ($groups as $group) {
            $parts[] = $group->sourceType === $last ? self::number($group->count) . ' in ' . $group->group : $group->text();
            $last    = $group->sourceType;
        }

        return implode(', ', $parts);
    }

    /** A count with «'» groups («1'200»), as every figure on the screens. */
    public static function number(int $count): string
    {
        return number_format($count, 0, '.', "'");
    }
}
