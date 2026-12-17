<?php

namespace Z77\Module\Newsletter;

use Z77\Module\Newsletter\Source\RecipientSource;

/**
 * A newsletter as a project sees it (ADR-062, contract v1.2): read-only, no secret, no blocks.
 * Handed to blocks ({@see Block\MailRenderContext}, `problems()`), listeners and capability pages.
 *
 * `state` is for display only — whether a recipient link still works is
 * {@see RecipientAccess::$isOpen}. `isTestSend`: the send ran under a mail redirect (a
 * non-production door, decision 12) — its tokens resolve with `isTest`.
 *
 * `basis` (contract v1.1, 2026-12-06 — the LAST constructor argument, optional) is the Art the
 * operator chose: {@see BASIS_OPT_IN} «Werbung mit Einwilligung» or {@see BASIS_SERVICE} «Mitteilung
 * (keine Werbung)»; a newsletter written before contract v1.2 (ADR-063) may still say
 * {@see BASIS_CUSTOMER} «Werbung an Kunden». `kind` is DERIVED from it and keeps
 * its one meaning «advertising or not»: `opt_in` and `customer` → `marketing`, `service` →
 * `service` (the unsubscribe link, `List-Unsubscribe` and the suppression read `kind`). Built
 * without `basis`, the view derives it from `kind` (`marketing` → `opt_in`).
 */
final class NewsletterView
{
    public const STATE_DRAFT     = 'draft';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_SENDING   = 'sending';
    public const STATE_SENT      = 'sent';
    public const STATE_CLOSED    = 'closed';

    public const STATES = [self::STATE_DRAFT, self::STATE_SCHEDULED, self::STATE_SENDING, self::STATE_SENT, self::STATE_CLOSED];

    /** «Werbung mit Einwilligung» — reaches an address whose marketing record says yes. */
    public const BASIS_OPT_IN = 'opt_in';

    /**
     * «Werbung an Kunden» — history (contract v1.2): a stored newsletter may hold it and is advertising that
     * needs the record's yes like any other. Nothing writes it any more — {@see writableBasis()}.
     */
    public const BASIS_CUSTOMER = 'customer';

    /** «Mitteilung (keine Werbung)» — reaches everyone the source delivers who has a marketing record. */
    public const BASIS_SERVICE = 'service';

    /** What a stored newsletter may hold. */
    public const BASES = [self::BASIS_OPT_IN, self::BASIS_CUSTOMER, self::BASIS_SERVICE];

    /** What can be chosen. */
    public const SELECTABLE_BASES = [self::BASIS_OPT_IN, self::BASIS_SERVICE];

    /** @throws \InvalidArgumentException an unknown state, kind or basis, or a basis that does not fit the kind */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $subject,
        public readonly string $state,                   // draft|scheduled|sending|sent|closed — display only; ask isOpen
        public readonly string $sourceKey,
        public readonly array  $sourceParameters,
        public readonly string $kind,
        public readonly bool   $isTestSend,
        public readonly ?\DateTimeImmutable $linksUntil,
        public readonly ?\DateTimeImmutable $sendStartedAt,
        public readonly ?\DateTimeImmutable $closedAt,
        ?string $basis = null,                           // opt_in|service, customer in history; null = from $kind
    ) {
        if (!in_array($state, self::STATES, true)) {
            throw new \InvalidArgumentException("Unknown newsletter state '{$state}' (" . implode('|', self::STATES) . ').');
        }
        if ($kind !== RecipientSource::MARKETING && $kind !== RecipientSource::SERVICE) {
            throw new \InvalidArgumentException("Unknown newsletter kind '{$kind}' (marketing|service).");
        }
        $basis ??= self::basisOfKind($kind);
        if (!in_array($basis, self::BASES, true) || self::kindOfBasis($basis) !== $kind) {
            throw new \InvalidArgumentException("Newsletter basis '{$basis}' does not fit the kind '{$kind}' (" . implode('|', self::BASES) . ').');
        }
        $this->basis = $basis;
    }

    /**
     * The Art the operator chose (opt_in | service; customer in history). Declared after the constructor so
     * that it follows the v1 properties (contract order: new things come last).
     */
    public readonly string $basis;

    /**
     * The Art a WRITE stores for $basis: `customer` → `opt_in` (ADR-063 decision 11), every other as given.
     *
     * @internal
     */
    public static function writableBasis(string $basis): string
    {
        return $basis === self::BASIS_CUSTOMER ? self::BASIS_OPT_IN : $basis;
    }

    /**
     * The kind a basis means (R1): `opt_in` and `customer` are advertising (`marketing`), `service`
     * is not. An unknown basis → `marketing` (in doubt advertising, decision 13).
     *
     * @internal
     */
    public static function kindOfBasis(string $basis): string
    {
        return $basis === self::BASIS_SERVICE ? RecipientSource::SERVICE : RecipientSource::MARKETING;
    }

    /**
     * The basis a kind stands for where none is stored — a row of an older release, a view built
     * without it, the default of a new draft from its source's `kind()`: `marketing` → `opt_in`,
     * `service` → `service`.
     *
     * @internal
     */
    public static function basisOfKind(string $kind): string
    {
        return $kind === RecipientSource::SERVICE ? self::BASIS_SERVICE : self::BASIS_OPT_IN;
    }
}
