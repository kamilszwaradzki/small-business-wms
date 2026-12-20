<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Domain\Model\WarehouseId;

interface WarehouseRepository
{
    public function save(Warehouse $warehouse): void;

    public function byId(WarehouseId $warehouseId): ?Warehouse;

    public function byCode(WarehouseCode $warehouseCode): ?Warehouse;

    /** @return list<Warehouse> */
    public function all(): array;

    public function remove(Warehouse $warehouse): void;
}
