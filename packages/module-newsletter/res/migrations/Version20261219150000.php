<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the result of a test mail (NEWSLETTER-TEST-RESULT-001, 2026-12-19): the TEST row
 * of a test mail looked the same whether the mail went out or not. `newsletter_recipient.tested_at` =
 * when the last test mail of the row was tried, `test_result` = what became of it (`sent`, `file`,
 * `failed` with its reason in `reason`; '' = not known).
 *
 * Expand only — `next` and `current` share the database: two new columns, nullable / with a default
 * (the running release inserts without them). No data step: what became of the test mails before this
 * is not known, and their rows say exactly that. `z77-db diff` after `migrate` reports no change.
 */
final class Version20261219150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_recipient.tested_at, test_result — what became of a test mail (NEWSLETTER-TEST-RESULT-001, 2026-12-19)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_recipient ADD tested_at DATETIME DEFAULT NULL, ADD test_result VARCHAR(8) DEFAULT '' NOT NULL");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_recipient DROP tested_at, DROP test_result');
    }
}
