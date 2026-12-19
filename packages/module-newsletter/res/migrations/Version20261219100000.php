<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, the public sign-up (ADR-064; newsletter-sign-up-bauplan.md stage 7) — schema only: the
 * index `idx_signup_mail_request` on `signup_mail` (`request_id`).
 *
 * The cleanup deletes a request together with its mail rows, also inside a visitor's submit. Measured on
 * MariaDB 11.4 with 20 000 requests and as many mail rows: 100 requests took 420 ms without the index and
 * kept EVERY mail row locked meanwhile (another visitor's submit waited); with it 1.4 ms and no wait.
 *
 * Expand only — one index, nothing the running release reads differently; no data step. `z77-db diff` after
 * `migrate` reports no change (`tests/module-newsletter-signup.php` section A).
 */
final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: index signup_mail (request_id) — the cleanup of sign-up requests (ADR-064 stage 7, 2026-12-19)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_signup_mail_request ON signup_mail (request_id)');
    }

    /** Development only — a release never drops what the running release reads (ADR-039 decision 14). */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_signup_mail_request ON signup_mail');
    }
}
