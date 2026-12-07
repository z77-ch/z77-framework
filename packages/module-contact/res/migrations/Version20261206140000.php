<?php

declare(strict_types=1);

namespace Z77\Module\Contact\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-contact — the newsletter consent of a CONTACT (owner decision 2026-12-06, Q1 of
 * `newsletter-sources-bauplan.md`, stage 2): where the contact agreed and when.
 *
 * `contact.newsletter_consent_source` VARCHAR(190) NOT NULL DEFAULT '' — the DEFAULT lets a
 * running older release keep inserting contacts without the column ('' = no consent);
 * `contact.newsletter_consent_at` DATETIME NULL.
 *
 * SCHEMA only, no data step: every existing contact reads «no consent». Expand only (ADR-039
 * decision 14).
 */
final class Version20261206140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-contact: contact.newsletter_consent_source / newsletter_consent_at (2026-12-06)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE contact ADD newsletter_consent_source VARCHAR(190) DEFAULT '' NOT NULL, ADD newsletter_consent_at DATETIME DEFAULT NULL");
    }

    /** Development only — a release never drops what the running release reads (decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact DROP newsletter_consent_source, DROP newsletter_consent_at');
    }
}
