<?php

declare(strict_types=1);

namespace Z77\Module\Mailing\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-mailing — the throttle as a sliding window (MAILING-THROTTLE-001, owner 2026-12-05):
 * before a slice the job counts the mails SENT within the last `pauseSeconds`
 * (`OutboxMailRepository::sentSince()`, `WHERE state = 'sent' AND sent_at >= ?`). The existing
 * `idx_mail_outbox_state_due (state, next_attempt_at)` does not serve it — a sent row's
 * `next_attempt_at` is NULL and `sent` is the bulk of the table (no retention yet) —, so the
 * window gets its own index `idx_mail_outbox_state_sent (state, sent_at)`.
 *
 * SCHEMA only, no data step. Expand only (ADR-039 decision 14): an older release ignores the index.
 */
final class Version20261205100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-mailing: index mail_outbox (state, sent_at) — the throttle\'s sliding window (2026-12-05)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_mail_outbox_state_sent ON mail_outbox (state, sent_at)');
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_mail_outbox_state_sent ON mail_outbox');
    }
}
