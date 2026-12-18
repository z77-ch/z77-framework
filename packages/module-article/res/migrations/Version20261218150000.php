<?php

declare(strict_types=1);

namespace Z77\Module\Article\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-article — the stock JOURNAL `stock_movement` (P7b stage 1, p7b-stock-plan.md §4.1, ADR-043
 * addendum 2026-12-18 point 1): the only truth of stock — balance and reservation are its SUMS, no
 * balance row, no counter. One row = two signed deltas (`quantity_delta`, `reserved_delta`,
 * DECIMAL(12,3)); the key of a source line is (`source_type`, `source_ref`, `line_ref`, variant,
 * `place_code` — always `main`, places prepared not built); `trigger_text` because `trigger` is a
 * keyword. The variant by foreign key: an article with movements is not deletable, only
 * deactivated. Insert only.
 *
 * Schema only, no data step: the journal starts EMPTY on every installation. Orders already in
 * Termin / Geliefert are brought into it by the go-live step «Lager in Betrieb nehmen» (plan §11,
 * stage 4) — not by this migration. The SQL is what `z77-db diff` generates for the mapping (the
 * extra `IDX_…` on `variant_id` is Doctrine's index for the foreign key), so `diff` stays quiet.
 */
final class Version20261218150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-article: stock_movement — the stock journal behind the stock seam, P7b stage 1 (2026-12-18)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stock_movement (id INT AUTO_INCREMENT NOT NULL, place_code VARCHAR(16) NOT NULL, quantity_delta NUMERIC(12, 3) NOT NULL, reserved_delta NUMERIC(12, 3) NOT NULL, kind VARCHAR(16) NOT NULL, source_type VARCHAR(64) NOT NULL, source_ref VARCHAR(128) NOT NULL, line_ref VARCHAR(128) NOT NULL, trigger_text VARCHAR(128) NOT NULL, reason VARCHAR(255) DEFAULT NULL, actor VARCHAR(80) NOT NULL, booked_at DATETIME NOT NULL, effective_at DATETIME NOT NULL, variant_id INT NOT NULL, INDEX idx_stock_movement_source (source_type, source_ref), INDEX idx_stock_movement_variant (variant_id, place_code, effective_at), INDEX IDX_BB1BC1B53B69A9AF (variant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE stock_movement ADD CONSTRAINT FK_BB1BC1B53B69A9AF FOREIGN KEY (variant_id) REFERENCES article_variant (id)');
    }

    /** Development only — drops the journal; a release never rolls the schema back. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_movement DROP FOREIGN KEY FK_BB1BC1B53B69A9AF');
        $this->addSql('DROP TABLE stock_movement');
    }
}
