<?php

namespace Z77\Module\Newsletter\SignUp\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;

/**
 * One public sign-up REQUEST (ADR-064 decision 1; build plan `newsletter-sign-up-bauplan.md` stage 1):
 * a valid submit of a sign-up form, stored before anything else is read or written. It carries the
 * hand-over key, the address, the language, the validated field values (the payload, JSON) and the
 * request's own token secret; the click on the confirmation link (or the operator's release) and the
 * hand-over's result are recorded on the same row.
 *
 * Each submit is its own row — there is NO unique key on the address (decision 2: two gift
 * subscriptions of one person live side by side). `payload_hash` (hand-over + lower-cased address +
 * canonical payload) finds an IDENTICAL open submit, which creates no second row.
 *
 * States (decision 3, plan S4): `pending` → `confirmed` → `handed_over` | `failed`. «Expired» is not
 * a state: it is `pending` with `expires_at` passed. A refusal of the hand-over is `handed_over` with
 * `result` `refused`, not a fifth state. Who confirmed: `person` (the link) or `operator` (a release
 * with its typed origin in `release_origin`). `mail_note` says why no confirmation mail went out
 * (`undeliverable`, `cap`, `door`, `outbox`) — '' when it was queued.
 *
 * Written through the ORM only when it is inserted. Every later change — the click, the release, the
 * result, a repeat, emptying the payload — is a conditional statement of
 * {@see \Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository} on the DBAL connection,
 * because two requests can meet there (the build plan's rule; stages 3–5). Nothing of the newsletter is
 * read here: the namespace `SignUp\` is cut so that it can move (decision 20, plan S2). The table name
 * has no module prefix for the same reason (plan S3). No foreign keys, as everywhere in the module.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'signup_request')]
#[ORM\Index(name: 'idx_signup_request_email', columns: ['email', 'handover_key', 'created_at'])]
#[ORM\Index(name: 'idx_signup_request_state', columns: ['state', 'created_at'])]
#[ORM\Index(name: 'idx_signup_request_payload', columns: ['payload_hash', 'state'])]
class SignUpRequest
{
    public const STATE_PENDING     = 'pending';
    public const STATE_CONFIRMED   = 'confirmed';
    public const STATE_HANDED_OVER = 'handed_over';
    public const STATE_FAILED      = 'failed';

    public const STATES = [self::STATE_PENDING, self::STATE_CONFIRMED, self::STATE_HANDED_OVER, self::STATE_FAILED];

    public const CONFIRMED_BY_PERSON   = 'person';
    public const CONFIRMED_BY_OPERATOR = 'operator';

    public const RESULT_DONE    = 'done';
    public const RESULT_REFUSED = 'refused';

    public const MAIL_NOTE_UNDELIVERABLE = 'undeliverable';
    public const MAIL_NOTE_CAP           = 'cap';
    public const MAIL_NOTE_DOOR          = 'door';
    public const MAIL_NOTE_OUTBOX        = 'outbox';

    public const KEY_LENGTH         = 32;
    public const EMAIL_LENGTH       = 254;
    public const LANGUAGE_LENGTH    = 5;
    public const HASH_LENGTH        = 64;
    public const ORIGIN_LENGTH      = 190;
    public const ACTOR_LENGTH       = 64;
    public const RESULT_TEXT_LENGTH = 500;
    public const ERROR_LENGTH       = 1000;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    /** The key of the hand-over in the registry `signUpHandOvers` (decision 16). */
    #[ORM\Column(name: 'handover_key', length: self::KEY_LENGTH)]
    private string $handOverKey;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: self::LANGUAGE_LENGTH)]
    private string $language;

    /** The validated field values as JSON; '' once the hand-over has run (decision 19). LONGTEXT. */
    #[ORM\Column(type: Types::TEXT)]
    private string $payload;

    /** SHA-256 hex of hand-over + lower-cased address + canonical payload (decision 2). */
    #[ORM\Column(name: 'payload_hash', length: self::HASH_LENGTH, options: ['fixed' => true])]
    private string $payloadHash;

    /** The request's own token secret, 64 hex (decision 4): the token is derived from it, never stored. */
    #[ORM\Column(length: self::HASH_LENGTH, options: ['fixed' => true])]
    private string $secret;

    #[ORM\Column(length: 12)]
    private string $state = self::STATE_PENDING;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** The end of the link's validity (`linkHours()` of the hand-over after the submit, decision 8). */
    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'confirmed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    /** '' | `person` | `operator`. */
    #[ORM\Column(name: 'confirmed_by', length: 8)]
    private string $confirmedBy = '';

    /** The origin the operator typed at a release («Telefon vom 18.12.»); '' for the person's click. */
    #[ORM\Column(name: 'release_origin', length: self::ORIGIN_LENGTH)]
    private string $releaseOrigin = '';

    /** Who confirmed or released (`signup` for the person's click, the operator's name for a release). */
    #[ORM\Column(length: self::ACTOR_LENGTH)]
    private string $actor = '';

    /** '' | `done` | `refused` — set with `handed_over` (plan S4). */
    #[ORM\Column(length: 8)]
    private string $result = '';

    /** The hand-over's reference (`done`) or its reason (`refused`). */
    #[ORM\Column(name: 'result_text', length: self::RESULT_TEXT_LENGTH)]
    private string $resultText = '';

    /** Why the hand-over failed (`failed`), for the operator. */
    #[ORM\Column(length: self::ERROR_LENGTH)]
    private string $error = '';

    /** How often the hand-over was started — a repeat claims the row by raising it (stage 5). */
    #[ORM\Column]
    private int $attempts = 0;

    /** '' (mail queued) | `undeliverable` | `cap` | `door` | `outbox`. */
    #[ORM\Column(name: 'mail_note', length: 32)]
    private string $mailNote = '';

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /**
     * A new `pending` request. The address is trimmed and lower-cased; the payload is stored as JSON.
     *
     * @param array<string, mixed> $payload the validated field values of the form
     * @throws \InvalidArgumentException an empty or too long key, an empty or too long address, a
     *         language over 5 characters, a hash or secret that is not 64 hex, an expiry not after the submit
     */
    public function __construct(
        string $handOverKey,
        string $email,
        string $language,
        array $payload,
        string $payloadHash,
        string $secret,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $expiresAt
    ) {
        // Whether the key is REGISTERED is the service's check (decision 15); here only what the column holds.
        if ($handOverKey === '' || strlen($handOverKey) > self::KEY_LENGTH) {
            throw new \InvalidArgumentException("Sign-up request: '{$handOverKey}' is no hand-over key (1 to " . self::KEY_LENGTH . ' characters).');
        }
        $email = mb_strtolower(trim($email));
        if ($email === '' || mb_strlen($email) > self::EMAIL_LENGTH) {
            throw new \InvalidArgumentException('Sign-up request: the address is empty or longer than ' . self::EMAIL_LENGTH . ' characters.');
        }
        if (mb_strlen($language) > self::LANGUAGE_LENGTH) {
            throw new \InvalidArgumentException("Sign-up request: '{$language}' is no language code.");
        }
        foreach (['payload hash' => $payloadHash, 'secret' => $secret] as $what => $hex) {
            if (preg_match('/^[0-9a-f]{64}$/', $hex) !== 1) {
                throw new \InvalidArgumentException("Sign-up request: the {$what} must be 64 lower-case hex characters.");
            }
        }
        if ($expiresAt <= $createdAt) {
            throw new \InvalidArgumentException('Sign-up request: the link must expire after the submit.');
        }
        $this->handOverKey = $handOverKey;
        $this->email       = $email;
        $this->language    = $language;
        $this->payload     = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->payloadHash = $payloadHash;
        $this->secret      = $secret;
        $this->createdAt   = $createdAt;
        $this->expiresAt   = $expiresAt;
        $this->updatedAt   = $createdAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getHandOverKey(): string { return $this->handOverKey; }
    public function getEmail(): string { return $this->email; }
    public function getLanguage(): string { return $this->language; }

    /** @return array<string, mixed> the field values; [] once emptied */
    public function getPayload(): array
    {
        if ($this->payload === '') {
            return [];
        }
        $values = json_decode($this->payload, true);

        return is_array($values) ? $values : [];
    }

    public function getPayloadHash(): string { return $this->payloadHash; }
    public function getSecret(): string { return $this->secret; }
    public function getState(): string { return $this->state; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getConfirmedAt(): ?\DateTimeImmutable { return $this->confirmedAt; }
    public function getConfirmedBy(): string { return $this->confirmedBy; }
    public function getReleaseOrigin(): string { return $this->releaseOrigin; }
    public function getActor(): string { return $this->actor; }
    public function getResult(): string { return $this->result; }
    public function getResultText(): string { return $this->resultText; }
    public function getError(): string { return $this->error; }
    public function getAttempts(): int { return $this->attempts; }
    public function getMailNote(): string { return $this->mailNote; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
