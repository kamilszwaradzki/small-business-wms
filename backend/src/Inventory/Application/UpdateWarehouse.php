<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Shared\Domain\Model\WarehouseId;

final readonly class UpdateWarehouse
{
    public function __construct(
        private WarehouseId $id,
        private string $name,
        private ?string $address,
    ) {
    }

    public function id(): WarehouseId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function address(): ?string
    {
        return $this->address;
    }
}
