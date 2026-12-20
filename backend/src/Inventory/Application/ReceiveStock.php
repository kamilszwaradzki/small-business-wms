<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovementId;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;

final readonly class ReceiveStock
{
    public function __construct(
        private StockMovementId $id,
        private ProductId $productId,
        private WarehouseId $warehouseId,
        private Quantity $quantity,
        private ?ExternalReference $reference,
        private UserId $receivedBy,
    ) {
    }

    public function id(): StockMovementId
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

    public function reference(): ?ExternalReference
    {
        return $this->reference;
    }

    public function receivedBy(): UserId
    {
        return $this->receivedBy;
    }
}
