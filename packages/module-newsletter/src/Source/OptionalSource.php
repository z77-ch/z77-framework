<?php

namespace Z77\Module\Newsletter\Source;

/**
 * An address provider of the marketing records ({@see \Z77\Module\Newsletter\Marketing\MarketingProviders};
 * today {@see \Z77\Module\Newsletter\Marketing\ContactAddresses}) — or a {@see RecipientSource} — that reads
 * ANOTHER package, which may be missing (newsletter-sources-bauplan.md §4.3, owner decision Q4): the class
 * lives here, the other package is a composer `suggest`, never a `require`. The registry asks
 * {@see available()} BEFORE it checks the entry and skips the key when it answers false — the
 * config stays a literal (no `class_exists()` there: it is true for a package that is installed
 * but not registered, and the deploy check reads config keys without running code).
 *
 * The implementing class file must load without the other package: `use` statements and
 * parameter types do not autoload; the other package's classes are touched only inside methods.
 * A stored `source_key` whose source is not available is today's «unknown source» (blocking in the
 * send dialog, the draft stays editable).
 *
 * @internal for the framework's own optional classes — not part of the source contract (§8)
 */
interface OptionalSource
{
    /** Whether the other package is installed AND registered (the `LogoDrive::available()` pattern). */
    public static function available(): bool;
}
