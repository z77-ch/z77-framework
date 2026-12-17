<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the first name of a marketing record (ADR-063 decision 13, owner Q2;
 * marketing-record-bauplan.md stage 3): `newsletter_subscriber.first_name`, copied from the contact
 * when its record is created, so that `{vorname}` keeps working once the newsletter reads records
 * only (stage 6). Nothing reads it yet.
 *
 * Expand only — `next` and `current` share the database: a new column with a default (the running
 * release inserts without it); '' = no first name. `z77-db diff` after `migrate` reports no change.
 */
final class Version20261217180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_subscriber.first_name — the first name of a marketing record (marketing record stage 3, 2026-12-17)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_subscriber ADD first_name VARCHAR(190) DEFAULT '' NOT NULL");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_subscriber DROP first_name');
    }
}
