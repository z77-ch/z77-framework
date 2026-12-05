<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, stage 2 (bauplan, main session 2026-12-05): the TEST rows of the test mail.
 *
 * A test mail writes a recipient row in state `test` (the snapshot of the candidate it rendered
 * for) so its `test` tokens derive from a real row id. Such a row carries the candidate's e-mail
 * and reference — the dedupe key of the real rows — so the unique key gains `test_to`, the address
 * the test mail went to ('' on every real row): the real rows stay unique among themselves, and the
 * freeze of a candidate a test mail was rendered for does not collide with its test row.
 *
 * Expand only: a new column with a default (the running release writes no recipient row without
 * it), and the unique key replaced by a WIDER one — every row the old key allowed, the new key
 * allows; no data is touched. `z77-db diff` after `migrate` reports no change
 * (`tests/module-newsletter.php`).
 */
final class Version20261205100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_recipient.test_to, unique key (newsletter_id, email, reference, test_to) — the test rows of the test mail (stage 2, 2026-12-05)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_recipient ADD test_to VARCHAR(254) DEFAULT '' NOT NULL");
        $this->addSql('DROP INDEX uniq_newsletter_recipient ON newsletter_recipient');
        $this->addSql('CREATE UNIQUE INDEX uniq_newsletter_recipient ON newsletter_recipient (newsletter_id, email, reference, test_to)');
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_newsletter_recipient ON newsletter_recipient');
        $this->addSql('CREATE UNIQUE INDEX uniq_newsletter_recipient ON newsletter_recipient (newsletter_id, email, reference)');
        $this->addSql('ALTER TABLE newsletter_recipient DROP test_to');
    }
}
