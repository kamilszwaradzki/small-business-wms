<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224071721 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track reserved stock on stock levels';
    }

    public function up(Schema $schema): void
    {
        // The default fills existing rows; it is dropped so the column matches the mapping.
        $this->addSql('ALTER TABLE inventory_stock_levels ADD reserved_milli BIGINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE inventory_stock_levels ALTER reserved_milli DROP DEFAULT');
        $this->addSql('ALTER TABLE inventory_stock_levels ADD CONSTRAINT chk_stock_levels_reserved CHECK (reserved_milli >= 0 AND reserved_milli <= on_hand_milli)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_stock_levels DROP CONSTRAINT chk_stock_levels_reserved');
        $this->addSql('ALTER TABLE inventory_stock_levels DROP reserved_milli');
    }
}
