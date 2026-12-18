<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the public sign-up (ADR-064; newsletter-sign-up-bauplan.md stage 1) — schema only:
 *
 *   - `signup_request` — one row per valid submit of a sign-up form: hand-over key, address, language,
 *     the payload (JSON, LONGTEXT, '' once handed over), `payload_hash` (the identical-submit check,
 *     decision 2), the token `secret` (decision 4), `state` `pending` | `confirmed` | `handed_over` |
 *     `failed`, the times, who confirmed, the origin of a release, the result and its text, the error,
 *     `attempts`, `mail_note` (why no mail went out). NO unique key on the address (decision 2);
 *   - `signup_mail` — one row per queued confirmation mail, the count behind the cap per target
 *     address (decision 14, plan S5).
 *
 * Table names without the module prefix (plan S3): a later move of `SignUp\` into its own module keeps
 * them. `utf8mb4_unicode_ci` like every table of the module, so the address compares as the marketing
 * records do; `ENGINE = InnoDB` spelled out. No foreign keys, as everywhere in the module.
 *
 * Expand only — two new tables, nothing the running release reads; no data step. `z77-db diff` after
 * `migrate` reports no change (`tests/module-newsletter-signup.php` section A).
 */
final class Version20261218120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: signup_request, signup_mail — the public sign-up (ADR-064 stage 1, 2026-12-18)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE signup_request (id INT AUTO_INCREMENT NOT NULL, handover_key VARCHAR(32) NOT NULL, email VARCHAR(254) NOT NULL, language VARCHAR(5) NOT NULL, payload LONGTEXT NOT NULL, payload_hash CHAR(64) NOT NULL, secret CHAR(64) NOT NULL, state VARCHAR(12) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, confirmed_at DATETIME DEFAULT NULL, confirmed_by VARCHAR(8) NOT NULL, release_origin VARCHAR(190) NOT NULL, actor VARCHAR(64) NOT NULL, result VARCHAR(8) NOT NULL, result_text VARCHAR(500) NOT NULL, error VARCHAR(1000) NOT NULL, attempts INT NOT NULL, mail_note VARCHAR(32) NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_signup_request_email (email, handover_key, created_at), INDEX idx_signup_request_state (state, created_at), INDEX idx_signup_request_payload (payload_hash, state), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE signup_mail (id INT AUTO_INCREMENT NOT NULL, request_id INT NOT NULL, email VARCHAR(254) NOT NULL, handover_key VARCHAR(32) NOT NULL, queued_at DATETIME NOT NULL, INDEX idx_signup_mail_email (email, handover_key, queued_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE signup_mail');
        $this->addSql('DROP TABLE signup_request');
    }
}
