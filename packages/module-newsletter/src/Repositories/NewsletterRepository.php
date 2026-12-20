<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Shared\Mail\SenderIdentity;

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

    /**
     * The newsletter with its row LOCKED (`SELECT … FOR UPDATE`) until the caller's unit of work ends;
     * null = no such row. The same row every transition below updates FIRST, so a send, a schedule or
     * the job's freeze waits for the caller — or the caller for it, and then reads its result: both
     * reads here are LOCKING reads, they see the latest commit even when this unit of work read the
     * newsletter before (its snapshot and the Identity Map would still say «draft»).
     *
     * @throws \LogicException outside a unit of work, or inside one already marked rollback-only (DOCTRINE-TX-008)
     */
    public function locked(int $id): ?Newsletter
    {
        if (!$this->connection()->isTransactionActive()) {
            throw new \LogicException('locked() needs an open unit of work — the row lock holds until commit');
        }
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                "Newsletter: refused to lock newsletter {$id} — the unit of work is already marked rollback-only, and after a deadlock "
                . 'the statements that follow could be committed outside it (DOCTRINE-TX-008). Nothing was written.'
            );
        }
        // Asked first: for an entity loaded before, find() answers the old copy although the row is gone.
        if ($this->connection()->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE id = ? FOR UPDATE', [$id]) === false) {
            return null;
        }

        return $this->em()->find(Newsletter::class, $id, LockMode::PESSIMISTIC_WRITE);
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

    /**
     * The retention job's work (decision 15): newsletters `sent` or `closed` whose send ENDED at or
     * before $endedBefore — `sent_at`, else `closed_at` (closed before it was ever `sent`) — and that
     * still hold a recipient row not anonymised. A newsletter `sending` (a re-send in flight) never.
     *
     * @return list<int> the oldest id first
     */
    public function retentionDueIds(\DateTimeImmutable $endedBefore): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT n.id FROM ' . self::TABLE . ' n WHERE n.state IN (?, ?) AND COALESCE(n.sent_at, n.closed_at) <= ?'
            . ' AND EXISTS (SELECT 1 FROM newsletter_recipient r WHERE r.newsletter_id = n.id AND r.anonymized_at IS NULL) ORDER BY n.id',
            [NewsletterView::STATE_SENT, NewsletterView::STATE_CLOSED, $endedBefore->format(self::DATETIME)]
        ));
    }

    /**
     * «Wie letzter Newsletter» of a source (F-24, owner 2026-12-05): the newest newsletter (by id —
     * the order of creation) of this source whose SEND HAS STARTED — `send_started_at` set, the
     * freeze claimed; it is never reset, so a sent, aborted, closed or still sending newsletter
     * counts, a draft (also one taken back from «geplant») and a template never. What `draft()`
     * copies without `$copyOf` and `Newsletters::lastOfSource()` returns.
     */
    public function lastIdOfSource(string $sourceKey): ?int
    {
        $id = $this->connection()->fetchOne(
            'SELECT id FROM ' . self::TABLE . ' WHERE source_key = ? AND is_template = 0 AND send_started_at IS NOT NULL ORDER BY id DESC LIMIT 1',
            [$sourceKey]
        );

        return $id === false || $id === null ? null : (int) $id;
    }

    /** The same of ANY source — «+ Wie letzter Newsletter» of the list (stage 5, F-24). */
    public function lastId(): ?int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE is_template = 0 AND send_started_at IS NOT NULL ORDER BY id DESC LIMIT 1');

        return $id === false || $id === null ? null : (int) $id;
    }

    /** @return list<int> every template, the newest first — `Newsletters::templates()` (F-24) */
    public function templateIds(): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE is_template = 1 ORDER BY id DESC'
        ));
    }

    /** @return list<int> the newsletters (not templates) of a source, the newest first — F-17's lookup */
    public function idsOfSource(string $sourceKey): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT id FROM ' . self::TABLE . ' WHERE source_key = ? AND is_template = 0 ORDER BY id DESC',
            [$sourceKey]
        ));
    }

    // ── the list «Newsletter» (stage 5) ──────────────────────────────────

    /** @return list<Newsletter> one page of the list, in its order */
    public function search(NewsletterSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->searchWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'title'   => "n.title {$dir}, n.id {$dir}",
            'subject' => "n.subject {$dir}, n.id {$dir}",
            // closed · draft · sent — the order of their words too (Abgeschlossen · Entwurf · Versendet).
            'state'   => "n.state {$dir}, n.updated_at DESC, n.id DESC",
            'send'    => "COALESCE(n.sent_at, n.send_started_at, n.scheduled_at) {$dir}, n.id {$dir}",
            default   => "n.updated_at {$dir}, n.id {$dir}",
        };
        $ids = array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT n.id FROM ' . self::TABLE . " n WHERE {$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->findBy(['id' => $ids]) as $newsletter) {
            $byId[$newsletter->getId()] = $newsletter;
        }

        return array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
    }

    public function countSearch(NewsletterSearch $search): int
    {
        [$where, $params, $types] = $this->searchWhere($search);

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " n WHERE {$where}", $params, $types);
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<mixed>} */
    private function searchWhere(NewsletterSearch $search): array
    {
        [$template, $states] = $search->scope();
        $parts  = ['n.is_template = ?'];
        $params = [$template ? 1 : 0];
        $types  = [ParameterType::INTEGER];
        if ($states !== []) {
            $parts[]  = 'n.state IN (?)';
            $params[] = $states;
            $types[]  = ArrayParameterType::STRING;
        }
        foreach (['title' => $search->title, 'subject' => $search->subject] as $column => $value) {
            if ($value !== null && $value !== '') {
                $parts[]  = "n.{$column} LIKE ?";
                $params[] = '%' . addcslashes($value, '%_\\') . '%';
                $types[]  = ParameterType::STRING;
            }
        }
        foreach (['source_key' => $search->sourceKeys, 'state' => $search->states] as $column => $keys) {
            if ($keys === []) {
                $parts[] = '1 = 0';
            } elseif ($keys !== null) {
                $parts[]  = "n.{$column} IN (?)";
                $params[] = $keys;
                $types[]  = ArrayParameterType::STRING;
            }
        }

        return [implode(' AND ', $parts), $params, $types];
    }

    // ── reads of the dashboard (stage 5) ─────────────────────────────────

    /** Sends that should be moving: `sending`, or `scheduled` whose time has passed. */
    public function countMoving(\DateTimeImmutable $now): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE is_template = 0 AND (state = ? OR (state = ? AND scheduled_at <= ?))',
            [NewsletterView::STATE_SENDING, NewsletterView::STATE_SCHEDULED, $now->format(self::DATETIME)]
        );
    }

    /**
     * Sends (sent, not closed, sent since $since) with at least one recipient that FAILED for a reason
     * other than the operator's own stop (`$ignoredReasons`: «Versand abgebrochen», «abgeschlossen»).
     *
     * @param list<string> $ignoredReasons
     */
    public function countWithFailures(\DateTimeImmutable $since, array $ignoredReasons): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(DISTINCT n.id) FROM ' . self::TABLE . ' n JOIN newsletter_recipient r ON r.newsletter_id = n.id'
            . ' WHERE n.state = ? AND n.closed_at IS NULL AND n.sent_at >= ? AND r.state = ? AND r.reason NOT IN (?)',
            [NewsletterView::STATE_SENT, $since->format(self::DATETIME), 'failed', $ignoredReasons === [] ? [''] : $ignoredReasons],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING]
        );
    }

    /**
     * «Senden als» of a test mail, remembered on the draft: the next dialog proposes it
     * (NEWSLETTER-SENDER-003). No transition and no edit — `updated_at` stays, so an open window is
     * not outdated by it; a newsletter that is no draft any more keeps what it was sent with.
     */
    public function rememberSender(int $id, SenderIdentity $sender, ?int $senderUserId): void
    {
        [$set, $params] = self::withSender('', [], $sender, $senderUserId);
        $this->connection()->executeStatement(
            'UPDATE ' . self::TABLE . ' SET ' . ltrim($set, ', ') . ' WHERE id = ? AND state = ? AND send_started_at IS NULL',
            [...$params, $id, NewsletterView::STATE_DRAFT]
        );
    }

    // ── transitions ──────────────────────────────────────────────────────

    /**
     * `draft → scheduled` at $at, with the redirect stamp decided at the click — and «Senden als»
     * chosen in the dialog (NEWSLETTER-SENDER-001) in the SAME statement: the identity is stored
     * only when the transition wins. Null = the stored identity stays.
     */
    public function schedule(int $id, \DateTimeImmutable $at, string $redirectTo, string $actor, \DateTimeImmutable $now, ?SenderIdentity $sender = null, ?int $senderUserId = null): bool
    {
        [$set, $params] = self::withSender('state = ?, scheduled_at = ?, redirect_to = ?', [NewsletterView::STATE_SCHEDULED, $at->format(self::DATETIME), $redirectTo], $sender, $senderUserId);

        return $this->transition(
            $set, $params,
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
     * The claim of the freeze: `send_started_at` set (and, for a send now, the redirect stamp and
     * «Senden als» chosen in the dialog) on a draft or a scheduled newsletter that has not begun.
     * Run inside the freeze's unit of work — the claim and the frozen rows commit together or not
     * at all. $sender null = the stored identity stays (a scheduled send: chosen at «planen»).
     */
    public function claimFreeze(int $id, string $fromState, string $redirectTo, string $actor, \DateTimeImmutable $now, ?SenderIdentity $sender = null, ?int $senderUserId = null): bool
    {
        [$set, $params] = self::withSender('send_started_at = ?, redirect_to = ?', [$now->format(self::DATETIME), $redirectTo], $sender, $senderUserId);

        return $this->transition(
            $set, $params,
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
     * The SET part with «Senden als» appended — the snapshot the job signs every mail with
     * (`OutboxDraft::withSender()`); unchanged without an identity.
     *
     * @param list<mixed> $params
     * @return array{0: string, 1: list<mixed>}
     */
    private static function withSender(string $set, array $params, ?SenderIdentity $sender, ?int $senderUserId): array
    {
        if ($sender === null) {
            return [$set, $params];
        }

        return [
            $set . ', sender_user_id = ?, sender_name = ?, sender_email = ?',
            [...$params, $senderUserId, mb_substr(trim($sender->name), 0, Newsletter::NAME_LENGTH), mb_substr(trim($sender->email), 0, Newsletter::EMAIL_LENGTH)],
        ];
    }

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
