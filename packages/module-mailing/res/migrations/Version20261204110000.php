<?php

declare(strict_types=1);

namespace Z77\Module\Mailing\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-mailing — the mail redirect of a non-production door (ADR-062 decision 12, owner
 * 2026-12-04): `next` and `current` share the database, so a mail queued on the staging host goes
 * to the test inbox `redirectAllTo` (`config/client/mail.inc.php`). The row's `recipient_email` is
 * then that inbox; the address the mail was meant for is kept here and shown in the Postausgang.
 *
 * `mail_outbox.intended_recipient` VARCHAR(254) NOT NULL DEFAULT '' — as long as `recipient_email`
 * (RFC 5321); '' = not redirected (every row before this migration). The DEFAULT lets a running
 * older release keep queueing.
 *
 * SCHEMA only, no data step. Expand only (ADR-039 decision 14).
 */
final class Version20261204110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-mailing: mail_outbox.intended_recipient — the address of a redirected mail (2026-12-04)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE mail_outbox ADD intended_recipient VARCHAR(254) DEFAULT '' NOT NULL");
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_outbox DROP intended_recipient');
    }
}
