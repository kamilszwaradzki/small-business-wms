<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\StockMovement;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;

interface StockMovementRepository
{
    public function add(StockMovement $movement): void;

    /**
     * Newest first; movements within the same second by id, which grows with time.
     *
     * @param ?positive-int    $limit  null returns every movement
     * @param non-negative-int $offset
     *
     * @return list<StockMovement>
     */
    public function forProduct(ProductId $productId, ?int $limit = null, int $offset = 0): array;

    public function existsForWarehouse(WarehouseId $warehouseId): bool;
}
