<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovementId;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;

final readonly class AdjustStock
{
    public function __construct(
        private StockMovementId $id,
        private ProductId $productId,
        private WarehouseId $warehouseId,
        private Quantity $quantity,
        private bool $increase,
        private string $reason,
        private UserId $adjustedBy,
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

    public function increase(): bool
    {
        return $this->increase;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function adjustedBy(): UserId
    {
        return $this->adjustedBy;
    }
}
