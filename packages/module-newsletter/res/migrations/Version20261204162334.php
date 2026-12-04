<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, first migration (ADR-062, bauplan stage 1, 2026-12-04): the five tables of
 * the newsletter module.
 *
 *   - `newsletter` — drafts, templates and sends: content (blocks JSON in MEDIUMTEXT), sender
 *     snapshot, source key + parameters, `kind`, state and its times, the token `secret`,
 *     `links_until`, `redirect_to` (a test send), `is_template`;
 *   - `newsletter_recipient` — the list frozen at the send click, one row per recipient (unique
 *     newsletter + e-mail + reference = the dedupe key), its state, reason and outbox source,
 *     `anonymized_at` for the retention job (decision 15);
 *   - `newsletter_exclusion` — manual exclusions of a draft by e-mail + reference;
 *   - `newsletter_subscriber` — the own subscriber list (unique e-mail, consent source + time);
 *   - `newsletter_suppression` — the suppression list (unique e-mail, reason, origin).
 *
 * Generated with `z77-db diff --namespace="Z77\Module\Newsletter\Migrations"` against an empty
 * database and reviewed: `utf8mb4_unicode_ci` on every table (the case-insensitive e-mail
 * uniqueness rests on it), `ENGINE = InnoDB` spelled out. No foreign keys: `newsletter_id` is a
 * plain column, the rows are bulk-written at the freeze and read by id. Expand only — five new
 * tables, nothing an older release reads. `z77-db diff` after `migrate` reports no change
 * (`tests/module-newsletter.php`).
 */
final class Version20261204162334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter, newsletter_recipient, newsletter_exclusion, newsletter_subscriber, newsletter_suppression (ADR-062, 2026-12-04)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE newsletter (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(190) NOT NULL, subject VARCHAR(255) NOT NULL, preheader VARCHAR(255) NOT NULL, blocks MEDIUMTEXT NOT NULL, sender_user_id INT DEFAULT NULL, sender_name VARCHAR(190) NOT NULL, sender_email VARCHAR(254) NOT NULL, source_key VARCHAR(64) NOT NULL, source_parameters TEXT NOT NULL, kind VARCHAR(12) NOT NULL, state VARCHAR(12) NOT NULL, secret VARCHAR(64) NOT NULL, links_until DATETIME DEFAULT NULL, scheduled_at DATETIME DEFAULT NULL, send_started_at DATETIME DEFAULT NULL, sent_at DATETIME DEFAULT NULL, closed_at DATETIME DEFAULT NULL, closed_by VARCHAR(80) NOT NULL, redirect_to VARCHAR(254) NOT NULL, is_template TINYINT NOT NULL, created_at DATETIME NOT NULL, created_by VARCHAR(80) NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(80) NOT NULL, INDEX idx_newsletter_state (state, scheduled_at), INDEX idx_newsletter_template (is_template), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_exclusion (id INT AUTO_INCREMENT NOT NULL, newsletter_id INT NOT NULL, email VARCHAR(254) NOT NULL, reference VARCHAR(128) NOT NULL, created_at DATETIME NOT NULL, created_by VARCHAR(80) NOT NULL, UNIQUE INDEX uniq_newsletter_exclusion (newsletter_id, email, reference), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_recipient (id INT AUTO_INCREMENT NOT NULL, newsletter_id INT NOT NULL, email VARCHAR(254) NOT NULL, name VARCHAR(190) NOT NULL, language VARCHAR(5) NOT NULL, reference VARCHAR(128) NOT NULL, placeholder_values TEXT NOT NULL, excluded_reason VARCHAR(255) DEFAULT NULL, state VARCHAR(12) NOT NULL, reason VARCHAR(500) NOT NULL, outbox_source VARCHAR(128) NOT NULL, created_at DATETIME NOT NULL, anonymized_at DATETIME DEFAULT NULL, INDEX idx_newsletter_recipient_state (newsletter_id, state), INDEX idx_newsletter_recipient_email (email), UNIQUE INDEX uniq_newsletter_recipient (newsletter_id, email, reference), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_subscriber (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(254) NOT NULL, name VARCHAR(190) NOT NULL, language VARCHAR(5) NOT NULL, state VARCHAR(12) NOT NULL, consent_source VARCHAR(190) NOT NULL, consent_at DATETIME DEFAULT NULL, unsubscribed_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, created_by VARCHAR(80) NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_newsletter_subscriber_state (state), UNIQUE INDEX uniq_newsletter_subscriber_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_suppression (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(254) NOT NULL, reason VARCHAR(16) NOT NULL, origin VARCHAR(128) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_newsletter_suppression_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE newsletter_suppression');
        $this->addSql('DROP TABLE newsletter_subscriber');
        $this->addSql('DROP TABLE newsletter_exclusion');
        $this->addSql('DROP TABLE newsletter_recipient');
        $this->addSql('DROP TABLE newsletter');
    }
}
