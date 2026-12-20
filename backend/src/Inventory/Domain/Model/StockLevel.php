<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;

final class StockLevel
{
    private function __construct(private ProductId $productId, private WarehouseId $warehouseId, private Quantity $onHand)
    {
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function warehouseId(): WarehouseId
    {
        return $this->warehouseId;
    }

    public function onHand(): Quantity
    {
        return $this->onHand;
    }

    public static function empty(ProductId $productId, WarehouseId $warehouseId): self
    {
        return new self($productId, $warehouseId, Quantity::zero());
    }

    public function increase(Quantity $quantity): void
    {
        $this->onHand = $this->onHand->add($quantity);
    }

    public function decrease(Quantity $quantity): void
    {
        if ($quantity->isGreaterThan($this->onHand)) {
            throw new InsufficientStock(\sprintf('Cannot take %s, only %s on hand.', $quantity->toString(), $this->onHand->toString()));
        }
        $this->onHand = $this->onHand->subtract($quantity);
    }
}
