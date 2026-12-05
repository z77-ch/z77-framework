<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, stage 5 (owner 2026-12-05): the suppression row remembers an unsubscribe.
 *
 * One row per address carries one reason, and `undeliverable` (every kind) wins over
 * `unsubscribed` (marketing only). Widening an unsubscribed address to `undeliverable` — or an
 * unsubscribe on an address already undeliverable — lost the recipient's «no»: «Von der Sperrliste
 * nehmen …» then freed the address completely once its subscriber row was deleted. The flag
 * `unsubscribed` keeps that fact beside the reason; a release narrows such a row back to
 * `unsubscribed`.
 *
 * Expand only: a new column with a default (the running release writes rows without it), and the
 * flag set on every row whose reason is `unsubscribed` today. A row widened before this migration
 * is covered by the subscriber's state at release (`SubscriberList::release()`). `z77-db diff`
 * after `migrate` reports no change.
 */
final class Version20261205160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: newsletter_suppression.unsubscribed — the recipient\'s unsubscribe outlives a wider reason (stage 5, 2026-12-05)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_suppression ADD unsubscribed TINYINT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE newsletter_suppression SET unsubscribed = 1 WHERE reason = 'unsubscribed'");
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_suppression DROP unsubscribed');
    }
}
