<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Shared\Attributes\Entity;

/**
 * One frozen recipient of a newsletter (ADR-062 decision 4): the snapshot of a
 * {@see RecipientCandidate} written at the send click (a scheduled send: at its due time) and
 * never asked from the source again. Its id is what the recipient tokens are derived over.
 *
 *   - the SNAPSHOT: e-mail, name, language, reference, placeholder values (JSON — the column is
 *     `placeholder_values`, VALUES being a reserved word), `excluded_reason` (from the source, a
 *     manual exclusion or the suppression list);
 *   - the STATE `excluded | pending | queued | sent | failed` with `reason` (why a recipient was
 *     refused or failed, «nicht versendbar: …») and the `outbox_source`
 *     (`newsletter:<id>/<recipientId>`) — how the job finds the outbox row and stays idempotent;
 *   - a TEST row (state `test`, stage 2, main session 2026-12-05): written by a test mail
 *     ({@see forTest()}) — the snapshot of the candidate the test rendered for, `test_to` the
 *     address the test mail went to ('' on every other row). It exists so the test mail's `test`
 *     tokens derive from a REAL row id and resolve like any other row (with `isTest`). It is never
 *     queued, never counted and never part of a send: every read of the recipient list skips it
 *     ({@see \Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository::ofNewsletter()}).
 *     One row per candidate and test address — a second test mail to the same address reuses it,
 *     so its link stays the same. `tested_at` / `test_result` / `reason` say when its LAST test mail
 *     was tried and what became of it ({@see startTest()}, {@see endTest()}); '' = not known (a row
 *     from before 2026-12-19, or a request that died while sending) — never read it as sent;
 *   - `anonymized_at` (decision 15): the retention job `newsletter-retention` anonymises a row 12
 *     months after the send ended ({@see \Z77\Module\Newsletter\Jobs\NewsletterRetentionJob}). It
 *     replaces the e-mail with a per-row filler (`anonymized-<id>@invalid`) so the unique key
 *     (newsletter, e-mail, reference, test_to) still holds, and empties name, reference, values,
 *     `reason` (it can quote the address) and `test_to`; state and `excluded_reason` stay.
 *
 * Unique (newsletter_id, email, reference, test_to) — the dedupe key of the real rows (`test_to`
 * is '' on all of them), and room for the test rows beside them, so the freeze of a candidate a
 * test mail was rendered for does not collide (migration `Version20261205100000` widened the key
 * by `test_to`). The column collation is case-insensitive, so the lower-cased e-mail of the
 * contract holds in the database too. The snapshot clips what a column cannot hold (an e-mail over
 * 254 characters is invalid anyway and refused at queueing).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_recipient')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_recipient', columns: ['newsletter_id', 'email', 'reference', 'test_to'])]
#[ORM\Index(name: 'idx_newsletter_recipient_state', columns: ['newsletter_id', 'state'])]
#[ORM\Index(name: 'idx_newsletter_recipient_email', columns: ['email'])]
class NewsletterRecipient
{
    public const EMAIL_LENGTH     = 254;
    public const NAME_LENGTH      = 190;
    public const LANGUAGE_LENGTH  = 5;
    public const EXCLUDED_LENGTH  = 255;
    public const REASON_LENGTH    = 500;
    public const SOURCE_LENGTH    = 128;
    public const VALUES_LENGTH    = 65535;

    /** What became of a test mail (`test_result`): not known · handed to the mail server · only written to disk (transport `file`) · failed. */
    public const TEST_UNKNOWN = '';
    public const TEST_SENT    = 'sent';
    public const TEST_FILE    = 'file';
    public const TEST_FAILED  = 'failed';

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'newsletter_id')]
    private int $newsletterId;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: self::NAME_LENGTH)]
    private string $name;

    #[ORM\Column(length: self::LANGUAGE_LENGTH)]
    private string $language;

    #[ORM\Column(length: RecipientCandidate::REFERENCE_LENGTH)]
    private string $reference;

    /** JSON object placeholder name => value. */
    #[ORM\Column(name: 'placeholder_values', type: Types::TEXT, length: self::VALUES_LENGTH)]
    private string $placeholderValues;

    #[ORM\Column(name: 'excluded_reason', length: self::EXCLUDED_LENGTH, nullable: true)]
    private ?string $excludedReason;

    #[ORM\Column(length: 12)]
    private string $state;

    #[ORM\Column(length: self::REASON_LENGTH)]
    private string $reason = '';

    #[ORM\Column(name: 'outbox_source', length: self::SOURCE_LENGTH)]
    private string $outboxSource = '';

    /** The address a TEST row's mail went to; '' on every other row. */
    #[ORM\Column(name: 'test_to', length: self::EMAIL_LENGTH, options: ['default' => ''])]
    private string $testTo = '';

    /** When a TEST row's last test mail was tried; null on every other row and on a test row from before 2026-12-19. */
    #[ORM\Column(name: 'tested_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $testedAt = null;

    /** One of the TEST_… constants. */
    #[ORM\Column(name: 'test_result', length: 8, options: ['default' => self::TEST_UNKNOWN])]
    private string $testResult = self::TEST_UNKNOWN;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'anonymized_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    /** The snapshot of one candidate: `excluded` when it carries a reason, `pending` otherwise. */
    public function __construct(int $newsletterId, RecipientCandidate $candidate, \DateTimeImmutable $now)
    {
        $this->newsletterId      = $newsletterId;
        $this->email             = mb_substr(trim($candidate->email), 0, self::EMAIL_LENGTH);
        $this->name              = mb_substr(trim($candidate->name), 0, self::NAME_LENGTH);
        $this->language          = mb_substr($candidate->language, 0, self::LANGUAGE_LENGTH);
        $this->reference         = $candidate->reference;
        $this->placeholderValues = (string) json_encode((object) $candidate->values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->excludedReason    = $candidate->excludedReason === null ? null : mb_substr($candidate->excludedReason, 0, self::EXCLUDED_LENGTH);
        $this->state             = $candidate->excludedReason === null ? RecipientView::STATE_PENDING : RecipientView::STATE_EXCLUDED;
        $this->createdAt         = $now;
    }

    /**
     * The TEST row of a test mail: the snapshot of the candidate it rendered for, state `test`,
     * `$testTo` the address the mail goes to. Never queued, never counted (see the class doc).
     *
     * @throws \InvalidArgumentException an empty test address
     */
    public static function forTest(int $newsletterId, RecipientCandidate $candidate, string $testTo, \DateTimeImmutable $now): self
    {
        $testTo = mb_substr(trim($testTo), 0, self::EMAIL_LENGTH);
        if ($testTo === '') {
            throw new \InvalidArgumentException('A test row needs the address its test mail goes to.');
        }
        $row = new self($newsletterId, new RecipientCandidate(
            email: $candidate->email,
            name: $candidate->name,
            language: $candidate->language,
            reference: $candidate->reference,
            values: $candidate->values,
        ), $now);
        $row->state  = RecipientView::STATE_TEST;
        $row->testTo = $testTo;

        return $row;
    }

    /** A test row reused by the next test mail to the same address: the snapshot as the candidate has it now. */
    public function refreshTest(RecipientCandidate $candidate): void
    {
        $this->assertTestRow();
        $this->name              = mb_substr(trim($candidate->name), 0, self::NAME_LENGTH);
        $this->language          = mb_substr($candidate->language, 0, self::LANGUAGE_LENGTH);
        $this->placeholderValues = (string) json_encode((object) $candidate->values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** A test mail of this row is about to go out: its result is NOT known until {@see endTest()} — also when the request dies in between. */
    public function startTest(\DateTimeImmutable $now): void
    {
        $this->assertTestRow();
        $this->testedAt   = $now;
        $this->testResult = self::TEST_UNKNOWN;
        $this->reason     = '';
    }

    /** What became of it: TEST_SENT, TEST_FILE, or TEST_FAILED with the reason (it can quote the address, like every `reason`). */
    public function endTest(string $result, string $reason = ''): void
    {
        $this->assertTestRow();
        $this->testResult = $result;
        $this->reason     = mb_substr($reason, 0, self::REASON_LENGTH);
    }

    private function assertTestRow(): void
    {
        if ($this->state !== RecipientView::STATE_TEST) {
            throw new \LogicException("Recipient {$this->id} is no test row — a test mail never changes a frozen recipient.");
        }
    }

    public function getId(): ?int { return $this->id; }
    public function getNewsletterId(): int { return $this->newsletterId; }
    public function getEmail(): string { return $this->email; }
    public function getName(): string { return $this->name; }
    public function getLanguage(): string { return $this->language; }
    public function getReference(): string { return $this->reference; }
    public function getExcludedReason(): ?string { return $this->excludedReason; }
    public function getState(): string { return $this->state; }
    public function getReason(): string { return $this->reason; }
    public function getOutboxSource(): string { return $this->outboxSource; }
    public function getTestTo(): string { return $this->testTo; }
    public function isTest(): bool { return $this->state === RecipientView::STATE_TEST; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnonymizedAt(): ?\DateTimeImmutable { return $this->anonymizedAt; }

    /** @return array<string, string> */
    public function getValues(): array
    {
        $values = json_decode($this->placeholderValues, true);

        return is_array($values) ? array_map('strval', $values) : [];
    }

    /** The project's read-only view. */
    public function view(): RecipientView
    {
        return new RecipientView(
            id: (int) $this->id,
            newsletterId: $this->newsletterId,
            email: $this->email,
            name: $this->name,
            language: $this->language,
            reference: $this->reference,
            values: $this->getValues(),
            excludedReason: $this->excludedReason,
            state: $this->state,
        );
    }
}
