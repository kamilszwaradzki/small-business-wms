<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovementId;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;

/** Sets the stock to what was counted; the difference is recorded as an adjustment. */
final readonly class CountStock
{
    public function __construct(
        private StockMovementId $id,
        private ProductId $productId,
        private WarehouseId $warehouseId,
        private Quantity $counted,
        private ?string $note,
        private UserId $countedBy,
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

    public function counted(): Quantity
    {
        return $this->counted;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function countedBy(): UserId
    {
        return $this->countedBy;
    }
}
