<?php

declare(strict_types=1);

namespace Z77\Module\Article\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-article — the stocktake («Inventur», P7b stage 5, p7b-stock-plan.md §4.1 / §6.3, ADR-043
 * addendum 2026-12-18 point 7): `stocktake` (count time, scope, state; its id is its number) and
 * `stocktake_line` (the counted quantity; from the closing on also the frozen record — expected
 * quantity, cost price, article number, name and unit). `open_mark` under a unique index keeps at
 * most one stocktake open. The scope's product group may be deleted later (SET NULL — the label
 * keeps its path); an article on a stocktake's list is not deletable, only deactivated.
 *
 * Schema only, two NEW tables, no data step (expand only). The SQL is what `z77-db diff` generates
 * for the mapping, so `diff` stays quiet.
 */
final class Version20261219130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-article: stocktake, stocktake_line — the stocktake, P7b stage 5 (2026-12-19)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stocktake (id INT AUTO_INCREMENT NOT NULL, count_time DATETIME NOT NULL, scope_label VARCHAR(255) NOT NULL, state VARCHAR(16) NOT NULL, open_mark SMALLINT DEFAULT NULL, replaced_by_id INT DEFAULT NULL, created_by VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL, changed_by VARCHAR(80) DEFAULT NULL, changed_at DATETIME DEFAULT NULL, settled_by VARCHAR(80) DEFAULT NULL, settled_at DATETIME DEFAULT NULL, version INT DEFAULT 1 NOT NULL, write_count INT DEFAULT 0 NOT NULL, scope_group_id INT DEFAULT NULL, INDEX idx_stocktake_count_time (count_time), UNIQUE INDEX uniq_stocktake_open (open_mark), INDEX IDX_CD8C217513BBFFE (scope_group_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE stocktake_line (id INT AUTO_INCREMENT NOT NULL, place_code VARCHAR(16) NOT NULL, counted NUMERIC(12, 3) DEFAULT NULL, expected NUMERIC(12, 3) DEFAULT NULL, cost_price NUMERIC(15, 2) DEFAULT NULL, article_number VARCHAR(32) DEFAULT NULL, article_name VARCHAR(255) DEFAULT NULL, article_unit VARCHAR(16) DEFAULT NULL, stocktake_id INT NOT NULL, variant_id INT NOT NULL, UNIQUE INDEX uniq_stocktake_line_variant (stocktake_id, variant_id, place_code), INDEX IDX_AD9A8276EEC9FE3 (stocktake_id), INDEX IDX_AD9A82763B69A9AF (variant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE stocktake ADD CONSTRAINT FK_CD8C217513BBFFE FOREIGN KEY (scope_group_id) REFERENCES article_product_group (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stocktake_line ADD CONSTRAINT FK_AD9A8276EEC9FE3 FOREIGN KEY (stocktake_id) REFERENCES stocktake (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stocktake_line ADD CONSTRAINT FK_AD9A82763B69A9AF FOREIGN KEY (variant_id) REFERENCES article_variant (id)');
    }

    /** Development only — drops the stocktakes; a release never rolls the schema back. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stocktake_line DROP FOREIGN KEY FK_AD9A82763B69A9AF');
        $this->addSql('ALTER TABLE stocktake_line DROP FOREIGN KEY FK_AD9A8276EEC9FE3');
        $this->addSql('ALTER TABLE stocktake DROP FOREIGN KEY FK_CD8C217513BBFFE');
        $this->addSql('DROP TABLE stocktake_line');
        $this->addSql('DROP TABLE stocktake');
    }
}
