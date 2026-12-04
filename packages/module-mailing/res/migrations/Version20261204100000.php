<?php

declare(strict_types=1);

namespace Z77\Module\Mailing\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-mailing — the one-click unsubscribe link of an outbox mail (ADR-062 decision 12, owner
 * 2026-12-04): a newsletter mail announces `List-Unsubscribe` + `List-Unsubscribe-Post` (RFC 8058),
 * the URL stored with the row and written into the header when the job sends it.
 *
 * `mail_outbox.list_unsubscribe` VARCHAR(500) NOT NULL DEFAULT '' — '' = no such header (every row
 * before this migration, every document mail). The DEFAULT lets a running older release keep queueing.
 *
 * SCHEMA only, no data step. Expand only (ADR-039 decision 14).
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-mailing: mail_outbox.list_unsubscribe — the one-click unsubscribe link (2026-12-04)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE mail_outbox ADD list_unsubscribe VARCHAR(500) DEFAULT '' NOT NULL");
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_outbox DROP list_unsubscribe');
    }
}
