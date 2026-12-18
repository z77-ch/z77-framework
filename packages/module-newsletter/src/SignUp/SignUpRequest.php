<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;

/**
 * A confirmed sign-up request as the hand-over sees it (build plan §4) — read-only, built by the framework
 * from its stored row ({@see SignUpRequestRow}) at the click or the operator's release.
 */
final readonly class SignUpRequest
{
    /** The person clicked the link in the confirmation mail. */
    public const PERSON = SignUpRequestRow::CONFIRMED_BY_PERSON;

    /** The operator released the request («Freigeben …», decision 12). */
    public const OPERATOR = SignUpRequestRow::CONFIRMED_BY_OPERATOR;

    /**
     * @param int $id                     the request id — the reference a hand-over stores, so that a repeat finds what it created
     * @param string $email               trimmed and lower-cased
     * @param string $language            the language of the submit; '' = none known
     * @param array<string, mixed> $payload the validated field values of the form, possibly days old (re-validate)
     * @param string $confirmedBy         {@see PERSON} | {@see OPERATOR}
     * @param string $origin              `signup:<id>` for the person's click, the typed origin of a release
     * @param \DateTimeImmutable $confirmedAt the click, or the release
     * @param string $actor               `signup` for the person's click, the operator for a release
     * @throws \InvalidArgumentException an id below 1, an unknown confirmer, an empty address or origin
     */
    public function __construct(
        public int $id,
        public string $email,
        public string $language,
        public array $payload,
        public string $confirmedBy,
        public string $origin,
        public \DateTimeImmutable $confirmedAt,
        public string $actor,
    ) {
        if ($id < 1) {
            throw new \InvalidArgumentException("Sign-up request: {$id} is no request id.");
        }
        if ($confirmedBy !== self::PERSON && $confirmedBy !== self::OPERATOR) {
            throw new \InvalidArgumentException("Sign-up request {$id}: '{$confirmedBy}' is neither " . self::PERSON . ' nor ' . self::OPERATOR . '.');
        }
        if (trim($email) === '' || trim($origin) === '') {
            throw new \InvalidArgumentException("Sign-up request {$id}: the address and the origin must not be empty.");
        }
    }

    /** Whether the person confirmed (the click) — else the operator released it. */
    public function byPerson(): bool
    {
        return $this->confirmedBy === self::PERSON;
    }
}
