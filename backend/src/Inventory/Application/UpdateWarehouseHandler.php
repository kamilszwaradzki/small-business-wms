<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Repository\WarehouseRepository;

final readonly class UpdateWarehouseHandler
{
    public function __construct(
        private WarehouseRepository $warehouses,
    ) {
    }

    public function __invoke(UpdateWarehouse $command): void
    {
        $found = $this->warehouses->byId($command->id());
        if (null === $found) {
            throw new WarehouseNotFound('Warehouse is not found.');
        }

        $found->rename($command->name());
        $found->changeAddress($command->address());

        $this->warehouses->save($found);
    }
}
