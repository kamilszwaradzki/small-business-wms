<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Inventory\Domain\Repository\WarehouseRepository;

final readonly class DeleteWarehouseHandler
{
    public function __construct(
        private WarehouseRepository $warehouses,
        private StockMovementRepository $movements,
    ) {
    }

    public function __invoke(DeleteWarehouse $command): void
    {
        $warehouse = $this->warehouses->byId($command->id());
        if (null === $warehouse) {
            throw new WarehouseNotFound('Warehouse was not found.');
        }

        // Movements point at the warehouse, so deleting it would leave their history without a place.
        if ($this->movements->existsForWarehouse($warehouse->id())) {
            throw new WarehouseHasMovements(\sprintf('Warehouse %s has stock movements and cannot be deleted.', $warehouse->code()->value()));
        }

        $this->warehouses->remove($warehouse);
    }
}
