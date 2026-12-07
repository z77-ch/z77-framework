<?php

namespace Z77\Module\Newsletter\Source;

/**
 * Where the recipients of a newsletter come from — seam 1 of ADR-062 (contract v1, sent to the
 * first consuming project 2026-12-04; v1.1 2026-12-06, additive). A module or a project
 * registers a source under the module config key `newsletterSources` (key ⇒ class), or in its
 * extension file
 * `App/Config/newsletterSourcesConfig.inc.php`; {@see RecipientSources} merges them over all
 * modules. The framework ships `subscribers` ({@see SubscriberSource}) and, while their package is
 * installed and registered, `contacts` ({@see ContactSource}) and `members` ({@see MemberSource}).
 *
 * Rules: a no-arg constructor (services through DI); no session, no request, no current user —
 * `recipients()` is called in a backend request (the live list of a draft) AND in the cron
 * process (the freeze at a due time). The list is frozen at the send click and never asked again
 * from `sending` on. Dedupe key = lower-cased e-mail + reference: one address with two
 * subscriptions gets two mails.
 *
 * Contract v1.1 (ADR-062 addendum 2026-12-06 (2), additive — nothing here changes its signature):
 * the NEWSLETTER states its Art, one of three, on every source — «Werbung mit Einwilligung»
 * (`opt_in`), «Werbung an Kunden» (`customer`), «Mitteilung (keine Werbung)» (`service`). The
 * source never restricts that choice; it reports per candidate what it can PROVE
 * ({@see RecipientCandidate::$basis}: `opt_in` | `customer` | `none`), and the framework leaves out,
 * with the reason, whom the Art does not cover. A source that sets no basis keeps working: its
 * candidates take the mapping of its `kind()`.
 */
interface RecipientSource
{
    public const MARKETING = 'marketing';
    public const SERVICE   = 'service';

    /** The name the operator picks in «Empfänger» (German). */
    public function label(): string;

    /**
     * self::MARKETING | self::SERVICE — fixed in code; in doubt `marketing`. Since v1.1 it no
     * longer fixes the newsletter's kind (the operator chooses the Art per newsletter); it says two
     * things: the Art a NEW draft of this source starts with (`marketing` → «Werbung mit
     * Einwilligung», `service` → «Mitteilung (keine Werbung)»), and the basis of a candidate that
     * states none (`marketing` → `opt_in`, `service` → `none`). Not deprecated.
     */
    public function kind(): string;

    /** @return list<array> parameter fields, block schema format (ADR-011 + kind:document) */
    public function parameters(): array;

    /** @return array<string,string> placeholder name ([a-z0-9_-]+) => description for the editor */
    public function placeholders(): array;

    /**
     * @return iterable<RecipientCandidate> — called in a backend request AND in the cron process;
     *         each candidate may carry its basis (opt_in | customer | none, v1.1)
     */
    public function recipients(array $parameters): iterable;
}
