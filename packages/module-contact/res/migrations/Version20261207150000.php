<?php

declare(strict_types=1);

namespace Z77\Module\Contact\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-contact — the CONTACT-GROUP TREE (owner 2026-12-07, contact-groups-bauplan.md §4,
 * stage 1):
 *
 *   - `contact_group` — one forest of free depth: the parent (self foreign key, NULL = a root;
 *     the database refuses to delete a group that still has sub-groups), `name`, `sort_key`
 *     among the siblings. No `active`, no `version` (plan D3);
 *   - `contact_group_member` — the n:m membership (plan D2): `contact_id` and `contact_group_id`,
 *     both foreign keys, unique on the pair (`uniq_contact_group_member`). No `ON DELETE
 *     CASCADE` — the service removes the memberships before the group, in one transaction.
 *
 * Expand only: two new tables, nothing an older release reads (ADR-039 decision 14). Schema
 * only, no data step — no seed group (plan D5). The SQL is what Doctrine's SchemaTool and
 * Comparator produce for the two entities against the module's previous state (computed
 * offline, without a database, with the platform of MariaDB 11.4 — the index and foreign-key
 * hash names are Doctrine's, CONTACT-FK-001), `ENGINE = InnoDB` added like the module's first
 * migration; `tests/module-contact.php` A proves `diff` reports no change after `migrate`.
 */
final class Version20261207150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-contact: contact_group (the group tree) and contact_group_member (2026-12-07)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE contact_group (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, sort_key INT NOT NULL, parent_id INT DEFAULT NULL, INDEX IDX_40EA54CA727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE contact_group_member (id INT AUTO_INCREMENT NOT NULL, contact_id INT NOT NULL, contact_group_id INT NOT NULL, UNIQUE INDEX uniq_contact_group_member (contact_id, contact_group_id), INDEX IDX_8FD5109CE7A1254A (contact_id), INDEX IDX_8FD5109C647145D0 (contact_group_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE contact_group ADD CONSTRAINT FK_40EA54CA727ACA70 FOREIGN KEY (parent_id) REFERENCES contact_group (id)');
        $this->addSql('ALTER TABLE contact_group_member ADD CONSTRAINT FK_8FD5109CE7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id)');
        $this->addSql('ALTER TABLE contact_group_member ADD CONSTRAINT FK_8FD5109C647145D0 FOREIGN KEY (contact_group_id) REFERENCES contact_group (id)');
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact_group_member DROP FOREIGN KEY FK_8FD5109CE7A1254A');
        $this->addSql('ALTER TABLE contact_group_member DROP FOREIGN KEY FK_8FD5109C647145D0');
        $this->addSql('ALTER TABLE contact_group DROP FOREIGN KEY FK_40EA54CA727ACA70');
        $this->addSql('DROP TABLE contact_group_member');
        $this->addSql('DROP TABLE contact_group');
    }
}
