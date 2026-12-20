<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\StockLevel;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;

interface StockLevelRepository
{
    /**
     * Returns the stock level row locked for update until the transaction ends,
     * creating an empty one first if the product was never in this warehouse.
     */
    public function lockOrCreate(ProductId $productId, WarehouseId $warehouseId): StockLevel;

    public function save(StockLevel $level): void;

    /** @return list<StockLevel> */
    public function forProduct(ProductId $productId): array;

    /** @return list<StockLevel> levels with a positive quantity */
    public function inStock(): array;
}
