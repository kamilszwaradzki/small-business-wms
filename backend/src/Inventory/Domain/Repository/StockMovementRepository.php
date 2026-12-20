<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\StockMovement;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;

interface StockMovementRepository
{
    public function add(StockMovement $movement): void;

    /** @return list<StockMovement> newest first; movements within the same second by id, which grows with time */
    public function forProduct(ProductId $productId): array;

    public function existsForWarehouse(WarehouseId $warehouseId): bool;
}
