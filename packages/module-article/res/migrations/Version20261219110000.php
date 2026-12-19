<?php

declare(strict_types=1);

namespace Z77\Module\Article\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-article — the manual stock documents `stock_document` (P7b stage 3, p7b-stock-plan.md §4.1,
 * ADR-043 addendum 2026-12-18): the head of a goods receipt, correction, shrinkage, breakage or
 * opening balance; its lines are its movements in `stock_movement` (`source_type` `stock-document`).
 * Insert only. `reverses_id` names the document a counter document takes back; its unique key lets a
 * document be reversed once.
 *
 * Schema only, expand only: a new table, no existing one is touched. The SQL is what `z77-db diff`
 * generates for the mapping, so `diff` stays quiet.
 */
final class Version20261219110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-article: stock_document — manual stock movements, P7b stage 3 (2026-12-19)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stock_document (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, note VARCHAR(255) NOT NULL, actor VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL, reverses_id INT DEFAULT NULL, UNIQUE INDEX uniq_stock_document_reverses (reverses_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE stock_document ADD CONSTRAINT FK_97AFDE34A6ACD46A FOREIGN KEY (reverses_id) REFERENCES stock_document (id)');
    }

    /** Development only — drops the documents; a release never rolls the schema back. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_document DROP FOREIGN KEY FK_97AFDE34A6ACD46A');
        $this->addSql('DROP TABLE stock_document');
    }
}
