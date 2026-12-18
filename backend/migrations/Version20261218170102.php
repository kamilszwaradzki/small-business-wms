<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218170102 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create inventory_warehouses table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_warehouses (name VARCHAR(100) NOT NULL, address VARCHAR(255) DEFAULT NULL, id UUID NOT NULL, code VARCHAR(10) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_inventory_warehouses_code ON inventory_warehouses (code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_warehouses');
    }
}
