<?php

namespace Z77\Module\Newsletter\Source;

/**
 * Where the recipients of a newsletter come from — seam 1 of ADR-062 (contract v1, sent to the
 * first consuming project 2026-12-04; v1.1 2026-12-06, additive; v1.2 2026-12-17). A module or a project
 * registers a source under the module config key `newsletterSources` (key ⇒ class), or in its
 * extension file
 * `App/Config/newsletterSourcesConfig.inc.php`; {@see RecipientSources} merges them over all
 * modules. The framework ships one, `subscribers` ({@see SubscriberSource}): the marketing records.
 *
 * Rules: a no-arg constructor (services through DI); no session, no request, no current user —
 * `recipients()` is called in a backend request (the live list of a draft) AND in the cron
 * process (the freeze at a due time). The list is frozen at the send click and never asked again
 * from `sending` on. Dedupe key = lower-cased e-mail + reference: one address with two
 * subscriptions gets two mails.
 *
 * Contract v1.2 (ADR-063, marketing-record-bauplan.md §4): no signature changes, the BEHAVIOUR does. The
 * newsletter states its Art on every source — «Werbung mit Einwilligung» (`opt_in`) or «Mitteilung (keine
 * Werbung)» (`service`). Who gets it is decided by the marketing record of the candidate's ADDRESS
 * ({@see \Z77\Module\Newsletter\Mail\Exclusions}), never by the source:
 *
 *   - an address without a record gets nothing («kein Marketing-Datensatz») — a project whose recipients
 *     are not active contacts registers an {@see \Z77\Module\Newsletter\Marketing\AddressProvider};
 *   - advertising goes only where the record says yes, a notice also where it says no or nothing;
 *   - an undeliverable address gets nothing;
 *   - what a candidate claims ({@see RecipientCandidate::$basis}) is accepted and not read;
 *   - several candidates of one address (with different references) pass or fail together.
 *
 * Filters of its own, parameters, placeholders, references and excluded reasons work as before.
 */
interface RecipientSource
{
    public const MARKETING = 'marketing';
    public const SERVICE   = 'service';

    /** The name the operator picks in «Empfänger» (German). */
    public function label(): string;

    /**
     * self::MARKETING | self::SERVICE — fixed in code; in doubt `marketing`. It says one thing: the Art a
     * NEW draft of this source starts with (`marketing` → «Werbung mit Einwilligung», `service` →
     * «Mitteilung (keine Werbung)»); the operator may choose the other one.
     */
    public function kind(): string;

    /** @return list<array> parameter fields, block schema format (ADR-011 + kind:document) */
    public function parameters(): array;

    /** @return array<string,string> placeholder name ([a-z0-9_-]+) => description for the editor */
    public function placeholders(): array;

    /**
     * @return iterable<RecipientCandidate> — called in a backend request AND in the cron process
     */
    public function recipients(array $parameters): iterable;
}
