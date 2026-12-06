<?php

namespace Z77\Module\Newsletter\Source;

/**
 * One recipient as a {@see RecipientSource} delivers it (ADR-062, contract v1.1).
 *
 * The constructor checks what the contract states and what the frozen row could not hold:
 * `reference` at most {@see REFERENCE_LENGTH} characters, placeholder names `[a-z0-9_-]+` with
 * string values. It does NOT judge the e-mail address: one invalid address of n must not stop
 * the source — the queueing refuses that recipient with its reason and the other n−1 are sent
 * (acceptance criterion 4).
 *
 * `{name}` is the framework's placeholder (from `$name`); `{vorname}` / `{briefanrede}` are values
 * the source supplies in `$values` (it may call `LetterSalutation::resolve()`). An
 * `$excludedReason` keeps the candidate in the list, shown as excluded with that reason.
 *
 * `$basis` (contract v1.1, 2026-12-06 — additive, the LAST argument) is what the source can PROVE
 * for this person: {@see BASIS_OPT_IN} (an explicit consent), {@see BASIS_CUSTOMER} (an existing
 * customer relationship) or {@see BASIS_NONE}. The newsletter states its own Art (`opt_in`,
 * `customer`, `service`) and takes a candidate whose basis covers it; one that does not stays in
 * the list as excluded with the reason «keine Einwilligung» / «keine Kundenbeziehung»
 * (`Mail\Exclusions`). `null` = the source says nothing per person: the mapping of its `kind()` —
 * `marketing` → `opt_in`, `service` → `none` ({@see basisOfKind()}) — so a v1 source works unchanged.
 */
final class RecipientCandidate
{
    /** The column `newsletter_recipient.reference` — opaque to the framework. */
    public const REFERENCE_LENGTH = 128;

    /** A placeholder name as the editor writes it between braces. */
    public const PLACEHOLDER_PATTERN = '/^[a-z0-9_-]+$/';

    /** The person agreed explicitly — enough for every Art of newsletter. */
    public const BASIS_OPT_IN = 'opt_in';

    /** An existing customer relationship — enough for «Werbung an Kunden» and «Mitteilung». */
    public const BASIS_CUSTOMER = 'customer';

    /** Nothing the source can prove — enough for «Mitteilung (keine Werbung)» only. */
    public const BASIS_NONE = 'none';

    public const BASES = [self::BASIS_OPT_IN, self::BASIS_CUSTOMER, self::BASIS_NONE];

    /**
     * @param array<string,string> $values placeholder values, incl. 'vorname', 'briefanrede' if the source has them
     * @param string|null          $basis  opt_in | customer | none; null = the mapping of the source's kind() (contract v1.1)
     * @throws \InvalidArgumentException a reference longer than 128 characters, a bad placeholder name, a non-string value or an unknown basis
     */
    public function __construct(
        public readonly string  $email,
        public readonly string  $name = '',            // display name
        public readonly string  $language = '',        // '' = installation default
        public readonly string  $reference = '',       // opaque, <= 128 chars
        /** @var array<string,string> */
        public readonly array   $values = [],          // placeholder values, incl. 'vorname', 'briefanrede' if the source has them
        public readonly ?string $excludedReason = null,
        public readonly ?string $basis = null,          // opt_in | customer | none; null = from the source's kind() (v1.1)
    ) {
        if ($basis !== null && !in_array($basis, self::BASES, true)) {
            throw new \InvalidArgumentException("Unknown recipient basis '{$basis}' (" . implode('|', self::BASES) . ').');
        }
        if (mb_strlen($reference) > self::REFERENCE_LENGTH) {
            throw new \InvalidArgumentException('A recipient reference holds at most ' . self::REFERENCE_LENGTH . ' characters, got ' . mb_strlen($reference) . '.');
        }
        self::assertValues($values);
    }

    /**
     * The basis of a candidate whose source states none (`$basis` null): `marketing` → `opt_in` (a
     * marketing source of contract v1 had consent for everyone it delivered), `service` → `none`.
     */
    public static function basisOfKind(string $kind): string
    {
        return $kind === RecipientSource::MARKETING ? self::BASIS_OPT_IN : self::BASIS_NONE;
    }

    /** The dedupe key of the frozen list: lower-cased e-mail + reference. */
    public function dedupeKey(): string
    {
        return mb_strtolower(trim($this->email)) . "\n" . $this->reference;
    }

    /**
     * Placeholder names `[a-z0-9_-]+`, values strings — shared with {@see \Z77\Module\Newsletter\RecipientView}.
     *
     * @internal
     * @throws \InvalidArgumentException
     */
    public static function assertValues(array $values): void
    {
        foreach ($values as $name => $value) {
            if (!is_string($name) || preg_match(self::PLACEHOLDER_PATTERN, $name) !== 1) {
                throw new \InvalidArgumentException('A placeholder name is [a-z0-9_-]+, got ' . var_export($name, true) . '.');
            }
            if (!is_string($value)) {
                throw new \InvalidArgumentException("The value of placeholder '{$name}' must be a string, got " . get_debug_type($value) . '.');
            }
        }
    }
}
