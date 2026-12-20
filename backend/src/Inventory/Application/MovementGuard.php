<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;

final readonly class MovementGuard
{
    public function __construct(
        private WarehouseRepository $warehouses,
        private ProductCatalog $catalog,
    ) {
    }

    public function assertWarehouseExists(WarehouseId $warehouseId): void
    {
        if (null === $this->warehouses->byId($warehouseId)) {
            throw new WarehouseNotFound('Warehouse was not found.');
        }
    }

    public function assertCanMove(ProductId $productId, Quantity $quantity): void
    {
        $product = $this->catalog->find($productId);
        if (null === $product) {
            throw new ProductNotFound('Product was not found.');
        }

        if ($product->wholeUnitsOnly() && !$quantity->isWhole()) {
            throw new QuantityMustBeWhole(\sprintf('Product is counted in whole units, got %s.', $quantity->toString()));
        }
    }
}
