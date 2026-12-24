<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224105616 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add stock reservations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_reservations (product_id UUID NOT NULL, warehouse_id UUID NOT NULL, reference VARCHAR(85) NOT NULL, status VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_by UUID NOT NULL, closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, id UUID NOT NULL, quantity_milli BIGINT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_inventory_reservations_product_status ON inventory_reservations (product_id, status)');
        $this->addSql('CREATE INDEX idx_inventory_reservations_warehouse ON inventory_reservations (warehouse_id)');
        $this->addSql('CREATE INDEX IDX_BE28F244584665A ON inventory_reservations (product_id)');
        $this->addSql('ALTER TABLE inventory_reservations ADD CONSTRAINT fk_inventory_reservations_product FOREIGN KEY (product_id) REFERENCES catalog_products (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_reservations ADD CONSTRAINT fk_inventory_reservations_warehouse FOREIGN KEY (warehouse_id) REFERENCES inventory_warehouses (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_reservations ADD CONSTRAINT chk_inventory_reservations_quantity CHECK (quantity_milli > 0)');
        $this->addSql("ALTER TABLE inventory_reservations ADD CONSTRAINT chk_inventory_reservations_status CHECK (status IN ('active', 'released', 'fulfilled'))");
        $this->addSql("ALTER TABLE inventory_reservations ADD CONSTRAINT chk_inventory_reservations_closed CHECK ((status = 'active') = (closed_at IS NULL))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_reservations');
    }
}
