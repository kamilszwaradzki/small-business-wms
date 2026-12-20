<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Shared\Domain\Model\WarehouseId;

final readonly class DeleteWarehouse
{
    public function __construct(
        private WarehouseId $id,
    ) {
    }

    public function id(): WarehouseId
    {
        return $this->id;
    }
}
