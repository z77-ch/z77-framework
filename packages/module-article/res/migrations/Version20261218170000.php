<?php

declare(strict_types=1);

namespace Z77\Module\Article\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-article — the COST PRICE of a variant («Einstandswert», P7b stage 2; owner Q12 2026-12-18,
 * p7b-stock-plan.md §4.4, ADR-043 addendum 2026-12-18 point 12): `article_variant.cost_price`, money
 * (`MoneyType`, DECIMAL(15,2) in the base currency), NULL = none entered. One current value, no
 * history; Lager › Bestand shows it (columns «Einstandswert», «Wert») and the valued stocktake list
 * reads it (stage 5).
 *
 * Schema only, no data step: existing variants have no cost price. The SQL is what `z77-db diff`
 * generates for the mapping, so `diff` stays quiet.
 */
final class Version20261218170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-article: article_variant.cost_price — the cost price (Einstandswert) of a variant, P7b stage 2 (2026-12-18)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_variant ADD cost_price NUMERIC(15, 2) DEFAULT NULL');
    }

    /** Development only — drops every cost price entered since. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_variant DROP cost_price');
    }
}
