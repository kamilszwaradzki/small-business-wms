<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Adds the foreign keys the mapping cannot express: entities refer to each other by id only,
 * so the ORM knows no associations. Keeping them in the generated schema lets migrations
 * create them and schema validation see them.
 *
 * Products live in the Catalog module. Only the table name is shared here, which keeps
 * the modules apart in code while the database still refuses movements of unknown products.
 * created_by gets no key: the history has to outlive a deleted or anonymised user.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class InventoryForeignKeys
{
    public const STOCK_LEVELS_PRODUCT = 'fk_inventory_stock_levels_product';
    public const STOCK_LEVELS_WAREHOUSE = 'fk_inventory_stock_levels_warehouse';

    /** @var array<string, array<string, array{string, string}>> table => constraint name => [column, referenced table] */
    private const KEYS = [
        'inventory_stock_movements' => [
            'fk_inventory_stock_movements_product' => ['product_id', 'catalog_products'],
            'fk_inventory_stock_movements_from' => ['from_warehouse_id', 'inventory_warehouses'],
            'fk_inventory_stock_movements_to' => ['to_warehouse_id', 'inventory_warehouses'],
        ],
        'inventory_stock_levels' => [
            self::STOCK_LEVELS_PRODUCT => ['product_id', 'catalog_products'],
            self::STOCK_LEVELS_WAREHOUSE => ['warehouse_id', 'inventory_warehouses'],
        ],
        'inventory_reservations' => [
            'fk_inventory_reservations_product' => ['product_id', 'catalog_products'],
            'fk_inventory_reservations_warehouse' => ['warehouse_id', 'inventory_warehouses'],
        ],
    ];

    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $editor = $args->getSchema()->edit();
        foreach (self::KEYS as $table => $keys) {
            $editor->modifyTableByUnquotedName($table, static function (TableEditor $table) use ($keys): void {
                foreach ($keys as $name => [$column, $referencedTable]) {
                    $table->addForeignKeyConstraint(
                        ForeignKeyConstraint::editor()
                            ->setUnquotedName($name)
                            ->setUnquotedReferencingColumnNames($column)
                            ->setUnquotedReferencedTableName($referencedTable)
                            ->setUnquotedReferencedColumnNames('id')
                            ->setOnDeleteAction(ReferentialAction::RESTRICT)
                            ->create(),
                    );
                }
            });
        }

        $args->setSchema($editor->create());
    }
}
