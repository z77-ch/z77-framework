<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the Art per newsletter (newsletter-sources-bauplan.md stage 1, owner
 * 2026-12-06; ADR-062 addendum 2026-12-06 (2)): `newsletter.basis` — «Werbung mit Einwilligung»
 * (`opt_in`), «Werbung an Kunden» (`customer`), «Mitteilung (keine Werbung)» (`service`).
 *
 * Expand only — `next` and `current` share the database: a new column with a default (the running
 * release inserts rows without it; the entity reads '' as the mapping of `kind`), `kind` stays and
 * is written with every basis change. EVERY row is filled from its kind — drafts, templates,
 * scheduled, sending and sent alike: `marketing` → `opt_in`, `service` → `service`. Nothing the
 * send reads changes (it reads `kind`), so a newsletter in flight behaves as before. `z77-db diff`
 * after `migrate` reports no change.
 */
final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter.basis — the Art the operator chooses per newsletter, filled from kind (2026-12-06)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE newsletter ADD basis VARCHAR(12) DEFAULT '' NOT NULL");
        $this->addSql("UPDATE newsletter SET basis = 'opt_in' WHERE kind = 'marketing'");
        $this->addSql("UPDATE newsletter SET basis = 'service' WHERE kind = 'service'");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter DROP basis');
    }
}
