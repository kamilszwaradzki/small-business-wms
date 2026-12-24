<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\ReservationId;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;

final readonly class ReserveStock
{
    public function __construct(
        private ReservationId $id,
        private ProductId $productId,
        private WarehouseId $warehouseId,
        private Quantity $quantity,
        private ExternalReference $reference,
        private UserId $reservedBy,
    ) {
    }

    public function id(): ReservationId
    {
        return $this->id;
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function warehouseId(): WarehouseId
    {
        return $this->warehouseId;
    }

    public function quantity(): Quantity
    {
        return $this->quantity;
    }

    public function reference(): ExternalReference
    {
        return $this->reference;
    }

    public function reservedBy(): UserId
    {
        return $this->reservedBy;
    }
}
