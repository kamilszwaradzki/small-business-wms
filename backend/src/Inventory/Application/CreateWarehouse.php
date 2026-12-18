<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Domain\Model\WarehouseId;

final readonly class CreateWarehouse
{
    public function __construct(
        private WarehouseId $id,
        private WarehouseCode $code,
        private string $name,
        private ?string $address,
    ) {
    }

    public function id(): WarehouseId
    {
        return $this->id;
    }

    public function code(): WarehouseCode
    {
        return $this->code;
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
