<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientView;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterRecipient}. Two deviations:
 *
 *   - the TEST rows of the test mail (state `test`) are never part of a newsletter's recipient
 *     list — {@see ofNewsletter()}, {@see countOf()} and every read and transition of the send
 *     name the states they touch, so nothing that counts, freezes, queues or lists recipients sees
 *     a test row; only {@see testRow()} and {@see lastTest()} find one;
 *   - the job's reads and the STATE TRANSITIONS of a recipient (stage 3) run on the DBAL
 *     connection: a read hands out {@see RecipientView}s built from the row as the database has it
 *     (a long-running process never works on a stale entity), and each transition is ONE
 *     conditional UPDATE whose answer is whether the row changed — the `OutboxMailRepository`
 *     pattern, including the rollback-only guard (DOCTRINE-TX-008). A job queueing a recipient and
 *     the operator's «Versand abbrechen» cannot both win.
 *
 * The recipient row's `outbox_source` is the source of its CURRENT outbox attempt: '' until it is
 * first queued (the job derives `newsletter:<id>/<recipientId>`), the source of a re-send attempt
 * once one is asked for ({@see requeue()}). Doctrine-only.
 *
 * RETENTION (decision 15, the job `newsletter-retention`): {@see anonymize()} clears the people of a
 * send that ended more than 12 months ago; an anonymised row is never queued again
 * ({@see requeue()}) and opens no token ({@see tokenRow()}).
 */
class NewsletterRecipientRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_recipient';

    /** What an unlinked row's reference starts with — followed by the row's own id ({@see unlinkReference()}). */
    public const UNLINKED_PREFIX = 'deleted:';

    /** @return list<NewsletterRecipient> the recipient rows of a newsletter, test rows left out, in id order */
    public function ofNewsletter(int $newsletterId): array
    {
        return array_values(array_filter(
            $this->findBy(['newsletterId' => $newsletterId]),
            static fn(NewsletterRecipient $row): bool => !$row->isTest(),
        ));
    }

    /** The number of recipient rows of a newsletter, test rows left out. */
    public function countOf(int $newsletterId): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND state <> ?',
            [$newsletterId, RecipientView::STATE_TEST]
        );
    }

    /** The test row a test mail to $testTo for this candidate (e-mail + reference) wrote before, or null. */
    public function testRow(int $newsletterId, string $email, string $reference, string $testTo): ?NewsletterRecipient
    {
        $row = $this->findOneBy(['newsletterId' => $newsletterId, 'email' => trim($email), 'reference' => $reference, 'testTo' => trim($testTo)]);

        return $row instanceof NewsletterRecipient && $row->isTest() ? $row : null;
    }

    /**
     * The last test mail of a newsletter and what became of it, or null when none was made (or its row
     * is anonymised). `testedAt` null = a test row from before 2026-12-19, its time and result are not known.
     *
     * @return array{to: string, result: string, reason: string, testedAt: ?\DateTimeImmutable}|null `result` one of `NewsletterRecipient::TEST_…`
     */
    public function lastTest(int $newsletterId): ?array
    {
        // NULL sorts below every time, so a row with a known time always comes first.
        $row = $this->connection()->fetchAssociative(
            'SELECT test_to, test_result, reason, tested_at FROM ' . self::TABLE
            . ' WHERE newsletter_id = ? AND state = ? AND anonymized_at IS NULL ORDER BY tested_at DESC, created_at DESC, id DESC LIMIT 1',
            [$newsletterId, RecipientView::STATE_TEST]
        );

        return $row === false ? null : [
            'to'       => (string) $row['test_to'],
            'result'   => (string) $row['test_result'],
            'reason'   => (string) $row['reason'],
            'testedAt' => $row['tested_at'] === null ? null : new \DateTimeImmutable((string) $row['tested_at']),
        ];
    }

    // ── reads of the send ────────────────────────────────────────────────

    /** @return array<string, int> state => rows (test rows left out), every send state present */
    public function countByState(int $newsletterId): array
    {
        $counts = array_fill_keys([RecipientView::STATE_EXCLUDED, RecipientView::STATE_PENDING, RecipientView::STATE_QUEUED, RecipientView::STATE_SENT, RecipientView::STATE_FAILED], 0);
        foreach ($this->connection()->fetchAllKeyValue(
            'SELECT state, COUNT(*) FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND state <> ? GROUP BY state',
            [$newsletterId, RecipientView::STATE_TEST]
        ) as $state => $count) {
            $counts[(string) $state] = (int) $count;
        }

        return $counts;
    }

    /**
     * The rows of a newsletter in $states as the database has them now, in id order.
     *
     * @param list<string> $states never `test`
     * @return list<array{view: RecipientView, reason: string, outboxSource: string, anonymized: bool}>
     */
    public function rowsIn(int $newsletterId, array $states, int $limit = 0): array
    {
        $states = array_values(array_diff($states, [RecipientView::STATE_TEST]));
        if ($states === []) {
            return [];
        }
        $sql = 'SELECT id, newsletter_id, email, name, language, reference, placeholder_values, excluded_reason, state, reason, outbox_source, anonymized_at FROM '
            . self::TABLE . ' WHERE newsletter_id = ? AND state IN (?) ORDER BY id';
        $params = [$newsletterId, $states];
        $types  = [ParameterType::INTEGER, ArrayParameterType::STRING];
        if ($limit > 0) {
            $sql     .= ' LIMIT ?';
            $params[] = $limit;
            $types[]  = ParameterType::INTEGER;
        }

        return array_map(self::row(...), $this->connection()->fetchAllAssociative($sql, $params, $types));
    }

    /** @return array{view: RecipientView, reason: string, outboxSource: string, anonymized: bool}|null one recipient row (never a test row) */
    public function rowOf(int $newsletterId, int $recipientId): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT id, newsletter_id, email, name, language, reference, placeholder_values, excluded_reason, state, reason, outbox_source, anonymized_at FROM '
            . self::TABLE . ' WHERE id = ? AND newsletter_id = ? AND state <> ?',
            [$recipientId, $newsletterId, RecipientView::STATE_TEST]
        );

        return $row === false ? null : self::row($row);
    }

    /**
     * The row a recipient TOKEN names (stage 4, `Tokens\RecipientResolver`) — in ANY state, a test
     * row included (a test mail's links resolve like any other, with `isTest`), never an
     * ANONYMISED row (decision 15: its address is a filler, nobody is left to open a link for).
     */
    public function tokenRow(int $recipientId): ?RecipientView
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT id, newsletter_id, email, name, language, reference, placeholder_values, excluded_reason, state, reason, outbox_source FROM '
            . self::TABLE . ' WHERE id = ? AND anonymized_at IS NULL',
            [$recipientId]
        );

        return $row === false ? null : self::row($row)['view'];
    }

    /** Whether another recipient row of the newsletter has this e-mail + reference (the dedupe key). */
    public function keyTaken(int $newsletterId, string $email, string $reference, int $exceptId): bool
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND email = ? AND reference = ? AND test_to = ? AND id <> ?',
            [$newsletterId, trim($email), $reference, '', $exceptId]
        ) > 0;
    }

    /**
     * The QUEUED rows of one address across every newsletter — what an unsubscribe or «Adresse
     * sperren» withdraws from the outbox (NEWSLETTER-UNSUB-CANCEL-001). The address is compared
     * normalised (trimmed, lower case — the suppression list's key); never a test or an
     * anonymised row, never a row without an outbox source.
     *
     * @param string|null $kind `marketing` = only advertising newsletters (an unsubscribe keeps
     *                          service mail, decision 13); null = every kind (undeliverable)
     * @return array<int, string> recipient id => outbox source of its current attempt
     */
    public function queuedSourcesOf(string $email, ?string $kind): array
    {
        $sql = 'SELECT r.id, r.outbox_source FROM ' . self::TABLE . ' r JOIN newsletter n ON n.id = r.newsletter_id'
            . ' WHERE LOWER(r.email) = ? AND r.state = ? AND r.test_to = ? AND r.anonymized_at IS NULL AND r.outbox_source <> ?';
        $params = [mb_strtolower(trim($email)), RecipientView::STATE_QUEUED, '', ''];
        if ($kind !== null) {
            $sql     .= ' AND n.kind = ?';
            $params[] = $kind;
        }

        $out = [];
        foreach ($this->connection()->fetchAllKeyValue($sql . ' ORDER BY r.id', $params) as $id => $source) {
            $out[(int) $id] = (string) $source;
        }

        return $out;
    }

    // ── transitions ──────────────────────────────────────────────────────

    /** `pending → queued` with the source of its outbox row. */
    public function markQueued(int $id, string $outboxSource): bool
    {
        return $this->transition('state = ?, reason = ?, outbox_source = ?', [RecipientView::STATE_QUEUED, '', $outboxSource], 'id = ? AND state = ?', [$id, RecipientView::STATE_PENDING]);
    }

    /** `pending → failed` — refused before queueing («nicht versendbar: …»), or stopped by «Versand abbrechen». */
    public function markRefused(int $id, string $reason): bool
    {
        return $this->transition('state = ?, reason = ?', [RecipientView::STATE_FAILED, self::clip($reason)], 'id = ? AND state = ?', [$id, RecipientView::STATE_PENDING]);
    }

    /** `pending → excluded` — the suppression list, re-checked at render (decision 4). */
    public function markExcluded(int $id, string $excludedReason): bool
    {
        return $this->transition('state = ?, excluded_reason = ?', [RecipientView::STATE_EXCLUDED, mb_substr($excludedReason, 0, NewsletterRecipient::EXCLUDED_LENGTH)], 'id = ? AND state = ?', [$id, RecipientView::STATE_PENDING]);
    }

    /** `queued → sent | failed` — what its outbox row says. */
    public function settle(int $id, string $state, string $reason): bool
    {
        if ($state !== RecipientView::STATE_SENT && $state !== RecipientView::STATE_FAILED) {
            throw new \InvalidArgumentException("A queued recipient settles as sent or failed, not '{$state}'.");
        }

        return $this->transition('state = ?, reason = ?', [$state, self::clip($reason)], 'id = ? AND state = ?', [$id, RecipientView::STATE_QUEUED]);
    }

    /**
     * Every PENDING row of the newsletter → failed with $reason («Versand abgebrochen»).
     *
     * @return int rows changed
     */
    public function refusePending(int $newsletterId, string $reason): int
    {
        return $this->bulk('state = ?, reason = ?', [RecipientView::STATE_FAILED, self::clip($reason)], 'newsletter_id = ? AND state = ?', [$newsletterId, RecipientView::STATE_PENDING]);
    }

    /**
     * A re-send: `failed → pending` with the source of the NEW outbox attempt, optionally to a
     * corrected address (the row's e-mail is replaced — the recipient id, and so every token of
     * it, stays). Never an ANONYMISED row (decision 15): its address is a filler — the condition
     * sits in the UPDATE, so a re-send racing the retention job cannot queue one.
     */
    public function requeue(int $id, string $nextOutboxSource, ?string $email = null): bool
    {
        $set    = 'state = ?, reason = ?, outbox_source = ?';
        $params = [RecipientView::STATE_PENDING, '', $nextOutboxSource];
        if ($email !== null) {
            $set     .= ', email = ?';
            $params[] = mb_substr(trim($email), 0, NewsletterRecipient::EMAIL_LENGTH);
        }

        return $this->transition($set, $params, 'id = ? AND state = ? AND anonymized_at IS NULL', [$id, RecipientView::STATE_FAILED]);
    }

    // ── retention (decision 15) ──────────────────────────────────────────

    /**
     * Anonymises up to $limit rows of ONE newsletter whose send ENDED at or before $endedBefore
     * (the job `newsletter-retention`): the e-mail becomes the per-row filler
     * `anonymized-<id>@invalid` (the unique key newsletter + e-mail + reference + test_to still
     * holds), name, reference, placeholder values, `reason` (it can quote the address — «Ungültige
     * Empfängeradresse «…»», the outbox's SMTP error) and a test row's `test_to` are emptied,
     * `anonymized_at` is set. Kept: id, state, `excluded_reason` (what the send relied on, addendum
     * 2026-12-06 (2) point 3), language, `outbox_source`, `created_at` — the counts per state stay.
     *
     * «Ended» = `sent_at` (every outbox row terminal, the FIRST time — a re-send never moves it),
     * else `closed_at` (closed before it was ever `sent`); only newsletters `sent` or `closed`, never
     * one `sending` (a re-send or «Versand fortsetzen» in flight). A `pending` row is never touched:
     * a re-send puts its row back to `pending` BEFORE the newsletter is reopened, and both conditions
     * sit in the one UPDATE, so the job and a re-send cannot both win. Test rows of the newsletter
     * are anonymised with it. Idempotent: an anonymised row is not selected again.
     *
     * @return int rows anonymised (fewer than $limit = this newsletter is done)
     */
    public function anonymize(int $newsletterId, \DateTimeImmutable $endedBefore, \DateTimeImmutable $now, int $limit): int
    {
        $ended = 'EXISTS (SELECT 1 FROM newsletter n WHERE n.id = ' . self::TABLE . '.newsletter_id AND n.state IN (?, ?)'
            . ' AND COALESCE(n.sent_at, n.closed_at) <= ?)';
        $endedParams = [NewsletterView::STATE_SENT, NewsletterView::STATE_CLOSED, $endedBefore->format('Y-m-d H:i:s')];
        $ids = array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . " WHERE newsletter_id = ? AND anonymized_at IS NULL AND state <> ? AND {$ended} ORDER BY id LIMIT ?",
            array_merge([$newsletterId, RecipientView::STATE_PENDING], $endedParams, [max(1, $limit)]),
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER]
        ));
        if ($ids === []) {
            return 0;
        }
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                'Newsletter recipients: refused to anonymise — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.'
            );
        }
        try {
            return (int) $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . " SET email = CONCAT('anonymized-', id, '@invalid'), name = '', reference = '', placeholder_values = '{}',"
                . " reason = '', test_to = '', anonymized_at = ? WHERE id IN (?) AND anonymized_at IS NULL AND state <> ? AND {$ended}",
                array_merge([$now->format('Y-m-d H:i:s'), $ids, RecipientView::STATE_PENDING], $endedParams),
                [ParameterType::STRING, ArrayParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING]
            );
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /**
     * The rows of a DELETED source record lose their link to it (module-contact's delete of a
     * contact, owner 2026-12-09): every row — sent, pending, excluded, test — carrying $reference
     * gets `deleted:<its own row id>` instead (the prefix {@see UNLINKED_PREFIX}). The snapshot stays:
     * e-mail, name, language, values, state — the send keeps its own copy. The row's own id, not
     * '' — two deleted contacts with the same e-mail in one newsletter would collide on the unique
     * key (newsletter, e-mail, reference, test_to), so would a subscriber row (reference ''). Runs
     * inside the caller's unit of work: refused once it is rollback-only, a failure marks it
     * (DOCTRINE-TX-006 / -008). Returns the rows changed.
     */
    public function unlinkReference(string $reference): int
    {
        if ($reference === '') {
            throw new \InvalidArgumentException('unlinkReference() needs a reference — \'\' would touch every subscriber row.');
        }
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                'Newsletter recipients: refused to unlink a reference — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.'
            );
        }
        try {
            return (int) $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . ' SET reference = CONCAT(?, id) WHERE reference = ?',
                [self::UNLINKED_PREFIX, $reference]
            );
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /**
     * The test rows of a DELETED draft or template go with it (stage 5) — a newsletter that was
     * never sent has no other rows; the caller deletes drafts and templates only.
     */
    public function removeTestRowsOf(int $newsletterId): int
    {
        return (int) $this->connection()->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE newsletter_id = ? AND state = ?',
            [$newsletterId, RecipientView::STATE_TEST]
        );
    }

    // ── internals ────────────────────────────────────────────────────────

    /** @return array{view: RecipientView, reason: string, outboxSource: string, anonymized: bool} */
    private static function row(array $r): array
    {
        $values = json_decode((string) $r['placeholder_values'], true);

        return [
            'view' => new RecipientView(
                id: (int) $r['id'],
                newsletterId: (int) $r['newsletter_id'],
                email: (string) $r['email'],
                name: (string) $r['name'],
                language: (string) $r['language'],
                reference: (string) $r['reference'],
                values: is_array($values) ? array_map('strval', $values) : [],
                excludedReason: $r['excluded_reason'] !== null ? (string) $r['excluded_reason'] : null,
                state: (string) $r['state'],
            ),
            'reason'       => (string) $r['reason'],
            'outboxSource' => (string) $r['outbox_source'],
            'anonymized'   => ($r['anonymized_at'] ?? null) !== null,
        ];
    }

    private static function clip(string $reason): string
    {
        return mb_substr($reason, 0, NewsletterRecipient::REASON_LENGTH);
    }

    /**
     * @param list<mixed> $setParams
     * @param list<mixed> $whereParams
     */
    private function transition(string $set, array $setParams, string $where, array $whereParams): bool
    {
        return $this->bulk($set, $setParams, $where, $whereParams) === 1;
    }

    /**
     * @param list<mixed> $setParams
     * @param list<mixed> $whereParams
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    private function bulk(string $set, array $setParams, string $where, array $whereParams): int
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                'Newsletter recipients: refused to write — the unit of work is already marked rollback-only (a failure '
                . 'inside it was caught and swallowed), and after a deadlock the statement could be committed outside it '
                . '(DOCTRINE-TX-008). Nothing was written.'
            );
        }
        try {
            return (int) $this->connection()->executeStatement('UPDATE ' . self::TABLE . " SET {$set} WHERE {$where}", array_merge($setParams, $whereParams));
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
