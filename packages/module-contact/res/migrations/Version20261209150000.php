<?php

declare(strict_types=1);

namespace Z77\Module\Contact\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-contact — the «Kürzel» of a CONTACT GROUP (owner 2026-12-09, the contact list's column
 * «Gruppen»): `contact_group.code` VARCHAR(8) NULL — NULL = no «Kürzel», so every existing group
 * reads «none» and a running older release keeps inserting groups without the column — and the
 * unique index `uniq_contact_group_code` (a code names one group; NULL may repeat).
 *
 * SCHEMA only, no data step. Expand only (ADR-039 decision 14). The SQL is what Doctrine's
 * SchemaTool and Comparator produce for the mapping against the previous state (computed offline
 * with the platform of MariaDB 11.4, as `Version20261207150000`); `tests/module-contact.php` A
 * proves `diff` reports no change after `migrate`.
 */
final class Version20261209150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-contact: contact_group.code «Kürzel» + unique index (2026-12-09)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact_group ADD code VARCHAR(8) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_contact_group_code ON contact_group (code)');
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_contact_group_code ON contact_group');
        $this->addSql('ALTER TABLE contact_group DROP code');
    }
}
