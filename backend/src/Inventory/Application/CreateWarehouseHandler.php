<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Repository\WarehouseRepository;

final readonly class CreateWarehouseHandler
{
    public function __construct(
        private WarehouseRepository $warehouses,
    ) {
    }

    public function __invoke(CreateWarehouse $command): void
    {
        $found = $this->warehouses->byCode($command->code());
        if (null !== $found) {
            throw new WarehouseCodeTaken('Warehouse code "'.$command->code()->value().'" is already taken.');
        }

        $warehouse = new Warehouse(
            $command->id(),
            $command->code(),
            $command->name(),
            $command->address()
        );

        $this->warehouses->save($warehouse);
    }
}
