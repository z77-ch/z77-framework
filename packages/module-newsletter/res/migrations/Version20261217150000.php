<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the project's fields of a marketing record (ADR-063 decision 3,
 * marketing-record-bauplan.md stage 2): `newsletter_subscriber.periodicity` (one key),
 * `newsletter_subscriber_date` (one date per label) and `newsletter_subscriber_interest` (several).
 * Tables, not JSON: a project evaluates them with a query, hence the indexes that start with the key.
 *
 * Expand only — `next` and `current` share the database: a new column with a default and two new
 * tables, nothing the running release reads. No foreign keys, as everywhere in the module:
 * deleting a record deletes its rows in code. A record the older release deletes leaves its rows
 * behind; no record gets that id again. `z77-db diff` after `migrate` reports no change.
 */
final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_subscriber.periodicity, newsletter_subscriber_date, newsletter_subscriber_interest — the project\'s fields (marketing record stage 2, 2026-12-17)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_subscriber ADD periodicity VARCHAR(32) DEFAULT '' NOT NULL");
        $this->addSql('CREATE TABLE newsletter_subscriber_date (id INT AUTO_INCREMENT NOT NULL, subscriber_id INT NOT NULL, label_key VARCHAR(32) NOT NULL, date_value DATE NOT NULL, INDEX idx_newsletter_subscriber_date_key (label_key, date_value), UNIQUE INDEX uniq_newsletter_subscriber_date (subscriber_id, label_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_subscriber_interest (id INT AUTO_INCREMENT NOT NULL, subscriber_id INT NOT NULL, interest_key VARCHAR(32) NOT NULL, INDEX idx_newsletter_subscriber_interest_key (interest_key), UNIQUE INDEX uniq_newsletter_subscriber_interest (subscriber_id, interest_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE newsletter_subscriber_interest');
        $this->addSql('DROP TABLE newsletter_subscriber_date');
        $this->addSql('ALTER TABLE newsletter_subscriber DROP periodicity');
    }
}
