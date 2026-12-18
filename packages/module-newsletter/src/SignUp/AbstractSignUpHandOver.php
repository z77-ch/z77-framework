<?php

namespace Z77\Module\Newsletter\SignUp;

/**
 * The defaults of a hand-over (build plan §4): the link valid 7 days (owner Q2), ONE confirmation mail per
 * address and day (owner Q4), no release by the operator, no summary lines. A project writes `title()` and
 * `handOver()` and declares what differs.
 */
abstract class AbstractSignUpHandOver implements SignUpHandOver
{
    public function linkHours(): int
    {
        return SignUpHandOvers::MAX_LINK_HOURS;
    }

    public function mailCap(): array
    {
        return [86400 => 1];
    }

    public function allowsRelease(): bool
    {
        return false;
    }

    public function summary(array $payload): array
    {
        return [];
    }
}
