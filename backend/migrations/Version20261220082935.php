<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220082935 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create inventory stock levels and stock movements tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_stock_levels (product_id UUID NOT NULL, warehouse_id UUID NOT NULL, on_hand_milli BIGINT NOT NULL, PRIMARY KEY (product_id, warehouse_id))');
        $this->addSql('CREATE INDEX idx_inventory_stock_levels_warehouse ON inventory_stock_levels (warehouse_id)');
        $this->addSql('CREATE TABLE inventory_stock_movements (type VARCHAR(10) NOT NULL, product_id UUID NOT NULL, from_warehouse_id UUID DEFAULT NULL, to_warehouse_id UUID DEFAULT NULL, reference VARCHAR(85) DEFAULT NULL, reason VARCHAR(255) DEFAULT NULL, occurred_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_by UUID NOT NULL, id UUID NOT NULL, quantity_milli BIGINT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_inventory_stock_movements_product ON inventory_stock_movements (product_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_inventory_stock_movements_from ON inventory_stock_movements (from_warehouse_id)');
        $this->addSql('CREATE INDEX idx_inventory_stock_movements_to ON inventory_stock_movements (to_warehouse_id)');
        $this->addSql('ALTER TABLE inventory_stock_levels ADD CONSTRAINT chk_stock_levels_non_negative CHECK (on_hand_milli >= 0)');
        $this->addSql('ALTER TABLE inventory_stock_movements ADD CONSTRAINT chk_stock_movements_positive CHECK (quantity_milli > 0)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_stock_levels DROP CONSTRAINT chk_stock_levels_non_negative');
        $this->addSql('ALTER TABLE inventory_stock_movements DROP CONSTRAINT chk_stock_movements_positive');
        $this->addSql('DROP TABLE inventory_stock_levels');
        $this->addSql('DROP TABLE inventory_stock_movements');
    }
}
