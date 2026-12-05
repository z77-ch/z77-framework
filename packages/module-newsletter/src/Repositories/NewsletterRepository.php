<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see Newsletter}. Its deviation — the module-mailing
 * `OutboxMailRepository` pattern — are the STATE TRANSITIONS of a send (stage 3): each is ONE
 * conditional UPDATE (`… WHERE id = ? AND state = ?`) on the DBAL connection of the same
 * EntityManager, and its answer is whether a row changed. The row's state is the lock: the job
 * starting a due send and the operator's «Planung aufheben», the job marking a send `sent` and
 * «Versand fortsetzen», two closes — only one of each pair wins, without a lock table.
 *
 * A failed statement marks an open unit of work rollback-only before it rethrows, and once the
 * unit of work is rollback-only every transition refuses before any statement (DOCTRINE-TX-008,
 * the guard of `OutboxMailRepository`). After a transition read the newsletter again with
 * {@see fresh()} — a copy loaded before still shows the old state.
 *
 * The content (title, subject, blocks, source parameters) is still written through the entity
 * while it is a draft; only the send's columns move here. Doctrine-only.
 */
class NewsletterRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter';

    private const DATETIME = 'Y-m-d H:i:s';

    /** The row as the database has it NOW. */
    public function fresh(int $id): ?Newsletter
    {
        $newsletter = $this->find($id);
        if ($newsletter instanceof Newsletter) {
            $this->em()->refresh($newsletter);
        }

        return $newsletter instanceof Newsletter ? $newsletter : null;
    }

    // ── reads of the job ─────────────────────────────────────────────────

    /** @return list<int> scheduled sends whose time has come, the earliest first */
    public function dueScheduledIds(\DateTimeImmutable $now): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE state = ? AND scheduled_at <= ? ORDER BY scheduled_at, id',
            [NewsletterView::STATE_SCHEDULED, $now->format(self::DATETIME)]
        ));
    }

    /**
     * Newsletters whose freeze was claimed but that never reached `sending` (the process died
     * between the frozen rows and the state change) — the job finishes them. Only a claim older than
     * $claimedBefore: a younger one may still be in the hands of the request that made it.
     *
     * @return list<int>
     */
    public function interruptedFreezeIds(\DateTimeImmutable $claimedBefore): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE state IN (?, ?) AND send_started_at IS NOT NULL AND send_started_at <= ? ORDER BY id',
            [NewsletterView::STATE_DRAFT, NewsletterView::STATE_SCHEDULED, $claimedBefore->format(self::DATETIME)]
        ));
    }

    /** @return list<int> */
    public function idsInState(string $state): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE state = ? ORDER BY id',
            [$state]
        ));
    }

    /** @return list<int> sends whose recipient links end now (`links_until` passed), not closed yet */
    public function dueToCloseIds(\DateTimeImmutable $now): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE state IN (?, ?) AND closed_at IS NULL AND links_until IS NOT NULL AND links_until <= ? ORDER BY id',
            [NewsletterView::STATE_SENDING, NewsletterView::STATE_SENT, $now->format(self::DATETIME)]
        ));
    }

    /** The newest newsletter (not a template) of this source — what «Wie letzter Newsletter» copies. */
    public function lastIdOfSource(string $sourceKey): ?int
    {
        $id = $this->connection()->fetchOne(
            'SELECT id FROM ' . self::TABLE . ' WHERE source_key = ? AND is_template = 0 ORDER BY id DESC LIMIT 1',
            [$sourceKey]
        );

        return $id === false || $id === null ? null : (int) $id;
    }

    // ── transitions ──────────────────────────────────────────────────────

    /** `draft → scheduled` at $at, with the redirect stamp decided at the click. */
    public function schedule(int $id, \DateTimeImmutable $at, string $redirectTo, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'state = ?, scheduled_at = ?, redirect_to = ?', [NewsletterView::STATE_SCHEDULED, $at->format(self::DATETIME), $redirectTo],
            'id = ? AND state = ? AND send_started_at IS NULL', [$id, NewsletterView::STATE_DRAFT],
            $actor, $now
        );
    }

    /** «Planung aufheben»: `scheduled → draft` — only while the freeze has not begun. */
    public function unschedule(int $id, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'state = ?, scheduled_at = NULL, redirect_to = ?', [NewsletterView::STATE_DRAFT, ''],
            'id = ? AND state = ? AND send_started_at IS NULL', [$id, NewsletterView::STATE_SCHEDULED],
            $actor, $now
        );
    }

    /**
     * The claim of the freeze: `send_started_at` set (and, for a send now, the redirect stamp) on a
     * draft or a scheduled newsletter that has not begun. Run inside the freeze's unit of work —
     * the claim and the frozen rows commit together or not at all.
     */
    public function claimFreeze(int $id, string $fromState, string $redirectTo, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'send_started_at = ?, redirect_to = ?', [$now->format(self::DATETIME), $redirectTo],
            'id = ? AND state = ? AND send_started_at IS NULL', [$id, $fromState],
            $actor, $now
        );
    }

    /** After the `recipients-frozen` listeners: `draft | scheduled → sending` (the freeze claimed). */
    public function startSending(int $id, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'state = ?', [NewsletterView::STATE_SENDING],
            'id = ? AND state IN (?, ?) AND send_started_at IS NOT NULL', [$id, NewsletterView::STATE_DRAFT, NewsletterView::STATE_SCHEDULED],
            null, $now
        );
    }

    /**
     * `sending → sent`: every recipient settled. Returns 'first' the FIRST time (sent_at was
     * empty — the `sent` event fires once), 'again' after a re-send, '' when the row was not
     * sending (another process won).
     */
    public function markSent(int $id, \DateTimeImmutable $now): string
    {
        if ($this->transition(
            'state = ?, sent_at = ?', [NewsletterView::STATE_SENT, $now->format(self::DATETIME)],
            'id = ? AND state = ? AND sent_at IS NULL', [$id, NewsletterView::STATE_SENDING],
            null, $now
        )) {
            return 'first';
        }

        return $this->transition(
            'state = ?', [NewsletterView::STATE_SENT],
            'id = ? AND state = ?', [$id, NewsletterView::STATE_SENDING],
            null, $now
        ) ? 'again' : '';
    }

    /** «Versand fortsetzen» / a re-send: `sent → sending` (a send already `sending` stays). */
    public function reopen(int $id, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'state = ?', [NewsletterView::STATE_SENDING],
            'id = ? AND state IN (?, ?)', [$id, NewsletterView::STATE_SENT, NewsletterView::STATE_SENDING],
            $actor, $now
        );
    }

    /** `scheduled | sending | sent → closed`, once (closed_at empty). */
    public function close(int $id, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'state = ?, closed_at = ?, closed_by = ?', [NewsletterView::STATE_CLOSED, $now->format(self::DATETIME), mb_substr($actor, 0, Newsletter::ACTOR_LENGTH)],
            'id = ? AND closed_at IS NULL AND state IN (?, ?, ?)', [$id, NewsletterView::STATE_SCHEDULED, NewsletterView::STATE_SENDING, NewsletterView::STATE_SENT],
            $actor, $now
        );
    }

    /** The end of the recipient links; null = until `close()`. Not on a closed newsletter. */
    public function setLinksUntil(int $id, ?\DateTimeImmutable $until, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->transition(
            'links_until = ?', [$until?->format(self::DATETIME)],
            'id = ? AND closed_at IS NULL', [$id],
            $actor, $now
        );
    }

    // ── internals ────────────────────────────────────────────────────────

    /**
     * @param list<mixed> $setParams
     * @param list<mixed> $whereParams
     * @param string|null $actor null = the job (updated_by stays)
     * @throws \LogicException inside a unit of work already marked rollback-only
     */
    private function transition(string $set, array $setParams, string $where, array $whereParams, ?string $actor, \DateTimeImmutable $now): bool
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                'Newsletter: refused to change the state of newsletter ' . ($whereParams[0] ?? '?') . ' — the unit of work is '
                . 'already marked rollback-only (a failure inside it was caught and swallowed), and after a deadlock the '
                . 'statement could be committed outside it (DOCTRINE-TX-008). Nothing was written.'
            );
        }
        $set      .= ', updated_at = ?';
        $setParams[] = $now->format(self::DATETIME);
        if ($actor !== null) {
            $set        .= ', updated_by = ?';
            $setParams[] = mb_substr($actor, 0, Newsletter::ACTOR_LENGTH);
        }
        try {
            return $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . " SET {$set} WHERE {$where}",
                array_merge($setParams, $whereParams)
            ) === 1;
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
