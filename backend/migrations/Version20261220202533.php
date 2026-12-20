<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220202533 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add foreign keys from stock movements and levels to products and warehouses';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_stock_levels ADD CONSTRAINT fk_inventory_stock_levels_product FOREIGN KEY (product_id) REFERENCES catalog_products (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_stock_levels ADD CONSTRAINT fk_inventory_stock_levels_warehouse FOREIGN KEY (warehouse_id) REFERENCES inventory_warehouses (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_5EA39B924584665A ON inventory_stock_levels (product_id)');
        $this->addSql('ALTER TABLE inventory_stock_movements ADD CONSTRAINT fk_inventory_stock_movements_product FOREIGN KEY (product_id) REFERENCES catalog_products (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_stock_movements ADD CONSTRAINT fk_inventory_stock_movements_from FOREIGN KEY (from_warehouse_id) REFERENCES inventory_warehouses (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_stock_movements ADD CONSTRAINT fk_inventory_stock_movements_to FOREIGN KEY (to_warehouse_id) REFERENCES inventory_warehouses (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_D20347774584665A ON inventory_stock_movements (product_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_stock_levels DROP CONSTRAINT fk_inventory_stock_levels_product');
        $this->addSql('ALTER TABLE inventory_stock_levels DROP CONSTRAINT fk_inventory_stock_levels_warehouse');
        $this->addSql('DROP INDEX IDX_5EA39B924584665A');
        $this->addSql('ALTER TABLE inventory_stock_movements DROP CONSTRAINT fk_inventory_stock_movements_product');
        $this->addSql('ALTER TABLE inventory_stock_movements DROP CONSTRAINT fk_inventory_stock_movements_from');
        $this->addSql('ALTER TABLE inventory_stock_movements DROP CONSTRAINT fk_inventory_stock_movements_to');
        $this->addSql('DROP INDEX IDX_D20347774584665A');
    }
}
