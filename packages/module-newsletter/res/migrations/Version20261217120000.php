<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the marketing record (ADR-063, marketing-record-bauplan.md stage 1):
 * `newsletter_subscriber.refused_source` — where a «no» came from (`newsletter:<id>`, `backend`),
 * beside its time `unsubscribed_at`. The third value of `state`, `never_asked`, needs no change of
 * the column (VARCHAR(12)); no row holds it yet.
 *
 * Expand only — `next` and `current` share the database: a new column with a default (the running
 * release inserts and unsubscribes without it). Existing «no» rows take the origin of their
 * suppression row, but only where that row's reason is `unsubscribed`: an `undeliverable` row
 * carries the origin of «Adresse sperren», not of the «no» — those stay '' (not recorded).
 * `z77-db diff` after `migrate` reports no change.
 */
final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_subscriber.refused_source — where a «no» to advertising came from (marketing record stage 1, 2026-12-17)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_subscriber ADD refused_source VARCHAR(128) DEFAULT '' NOT NULL");
        $this->addSql("UPDATE newsletter_subscriber s JOIN newsletter_suppression p ON p.email = s.email SET s.refused_source = p.origin WHERE s.state = 'unsubscribed' AND s.refused_source = '' AND p.reason = 'unsubscribed'");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_subscriber DROP refused_source');
    }
}
