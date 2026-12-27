<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * What a job produced: which engine computed it, and one {@see Rendered} per output, keyed by the
 * output's name in the job's order.
 *
 * `colourConverted` is false only when GD met a source whose embedded colour profile is not sRGB:
 * its numbers were written as they are, so the colours look flatter than intended. A source
 * without a profile, or with an sRGB one, has nothing to convert.
 */
final class Result
{
    /** @param array<string, Rendered> $outputs */
    public function __construct(
        public readonly string $engine,
        public readonly string $engineVersion,
        public readonly bool $colourConverted,
        public readonly array $outputs,
    ) {
    }
}
