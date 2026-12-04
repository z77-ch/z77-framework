<?php

declare(strict_types=1);

namespace Z77\Module\Order\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-order — `stock_exempt` on `sales_order` (ADR-043 addendum 2026-12-04, owner 2026-12-04):
 * an order that never moves stock. `OrderService::adoptClosed()` sets it for a closed legacy order
 * whose goods left in the legacy system; `OrderService::syncStock()` sends nothing for such an order,
 * on any later write either.
 *
 * SCHEMA only, no data step: every existing order reads 0 (moves stock as before). Expand only
 * (ADR-039 decision 14) — safe under the running release.
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-order: stock_exempt on sales_order — an adopted closed legacy order never moves stock (ADR-043, 2026-12-04)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sales_order ADD stock_exempt TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sales_order DROP stock_exempt');
    }
}
