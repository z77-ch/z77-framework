<?php

namespace Z77\Persistence\Doctrine\OpenWork;

/**
 * One thing a check found open: how it weighs, a sentence for the person
 * who asked, and an opaque reference the reporting module understands
 * (`invoice:2026-0012`, `order:4711`) — the registry never interprets it.
 *
 * `$facts` (optional, P7b stage 5) are the finding's parts for a screen that shows findings as a
 * TABLE instead of sentences; which keys a scope knows is documented by the module that asks it
 * (`stocktake` → module-article's `Stock\StocktakeOpenWork`). The message always stands on its own.
 */
final class Finding
{
    public function __construct(
        public readonly Severity $severity,
        public readonly string $message,
        public readonly string $reference = '',
        /** @var array<string, string> */
        public readonly array $facts = [],
    ) {
        if (trim($message) === '') {
            throw new \InvalidArgumentException('An open-work finding needs a message.');
        }
    }

    public static function blocking(string $message, string $reference = ''): self
    {
        return new self(Severity::Blocking, $message, $reference);
    }

    /** @param array<string, string> $facts */
    public static function warning(string $message, string $reference = '', array $facts = []): self
    {
        return new self(Severity::Warning, $message, $reference, $facts);
    }
}
