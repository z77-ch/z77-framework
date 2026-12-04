<?php

namespace Z77\Module\Newsletter\Source;

/**
 * One recipient as a {@see RecipientSource} delivers it (ADR-062, contract v1).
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
 */
final class RecipientCandidate
{
    /** The column `newsletter_recipient.reference` — opaque to the framework. */
    public const REFERENCE_LENGTH = 128;

    /** A placeholder name as the editor writes it between braces. */
    public const PLACEHOLDER_PATTERN = '/^[a-z0-9_-]+$/';

    /**
     * @param array<string,string> $values placeholder values, incl. 'vorname', 'briefanrede' if the source has them
     * @throws \InvalidArgumentException a reference longer than 128 characters, a bad placeholder name or a non-string value
     */
    public function __construct(
        public readonly string  $email,
        public readonly string  $name = '',            // display name
        public readonly string  $language = '',        // '' = installation default
        public readonly string  $reference = '',       // opaque, <= 128 chars
        /** @var array<string,string> */
        public readonly array   $values = [],          // placeholder values, incl. 'vorname', 'briefanrede' if the source has them
        public readonly ?string $excludedReason = null,
    ) {
        if (mb_strlen($reference) > self::REFERENCE_LENGTH) {
            throw new \InvalidArgumentException('A recipient reference holds at most ' . self::REFERENCE_LENGTH . ' characters, got ' . mb_strlen($reference) . '.');
        }
        self::assertValues($values);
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
