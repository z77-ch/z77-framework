<?php

namespace Z77\Module\Newsletter\Source;

/**
 * Where the recipients of a newsletter come from — seam 1 of ADR-062 (contract v1, sent to the
 * first consuming project 2026-12-04). A module or a project registers a source under the module
 * config key `newsletterSources` (key ⇒ class), or in its extension file
 * `App/Config/newsletterSourcesConfig.inc.php`; {@see RecipientSources} merges them over all
 * modules. The framework ships one: `subscribers` ({@see SubscriberSource}).
 *
 * Rules: a no-arg constructor (services through DI); no session, no request, no current user —
 * `recipients()` is called in a backend request (the live list of a draft) AND in the cron
 * process (the freeze at a due time). The list is frozen at the send click and never asked again
 * from `sending` on. Dedupe key = lower-cased e-mail + reference: one address with two
 * subscriptions gets two mails.
 */
interface RecipientSource
{
    public const MARKETING = 'marketing';
    public const SERVICE   = 'service';

    /** The name the operator picks in «Empfänger» (German). */
    public function label(): string;

    /**
     * self::MARKETING | self::SERVICE — fixed in code, never chosen by the operator; in doubt
     * `marketing`. `unsubscribed` suppresses marketing only, `undeliverable` every kind (ADR-062
     * decision 13); a marketing mail carries `List-Unsubscribe`.
     */
    public function kind(): string;

    /** @return list<array> parameter fields, block schema format (ADR-011 + kind:document) */
    public function parameters(): array;

    /** @return array<string,string> placeholder name ([a-z0-9_-]+) => description for the editor */
    public function placeholders(): array;

    /** @return iterable<RecipientCandidate> — called in a backend request AND in the cron process */
    public function recipients(array $parameters): iterable;
}
