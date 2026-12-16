<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the «Briefanrede» of a subscriber (owner 2026-12-16):
 * `newsletter_subscriber.letter_salutation` — how the newsletter greets the person, read by the source
 * `subscribers` as `{briefanrede}`.
 *
 * Expand only — `next` and `current` share the database: a new column with a default (the running
 * release inserts rows without it); '' = the greeting of the subscriber's language alone.
 * `z77-db diff` after `migrate` reports no change.
 */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_subscriber.letter_salutation — the Briefanrede of a subscriber (2026-12-16)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter_subscriber ADD letter_salutation VARCHAR(120) DEFAULT '' NOT NULL");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_subscriber DROP letter_salutation');
    }
}
