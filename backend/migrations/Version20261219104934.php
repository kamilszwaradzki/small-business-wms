<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219104934 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create catalog_products table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE catalog_products (unit VARCHAR(10) NOT NULL, name VARCHAR(150) NOT NULL, description TEXT DEFAULT NULL, id UUID NOT NULL, sku VARCHAR(32) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_catalog_products_sku ON catalog_products (sku)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE catalog_products');
    }
}
