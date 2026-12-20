<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\ProductCatalog;
use Psr\Clock\ClockInterface;

final readonly class ReceiveStockHandler
{
    public function __construct(
        private WarehouseRepository $warehouses,
        private ProductCatalog $catalog,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReceiveStock $command): void
    {
        $warehouse = $this->warehouses->byId($command->warehouseId());
        if (null === $warehouse) {
            throw new WarehouseNotFound('Warehouse was not found.');
        }

        $product = $this->catalog->find($command->productId());
        if (null === $product) {
            throw new ProductNotFound('Product was not found.');
        }

        if ($product->wholeUnitsOnly() && !$command->quantity()->isWhole()) {
            throw new QuantityMustBeWhole(\sprintf('Product is counted in whole units, got %s.', $command->quantity()->toString()));
        }

        $movement = StockMovement::receipt(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $command->quantity(),
            $command->reference(),
            $command->receivedBy(),
            $this->clock->now(),
        );

        $level = $this->levels->lockOrCreate($command->productId(), $command->warehouseId());
        $level->increase($command->quantity());

        $this->movements->add($movement);
        $this->levels->save($level);
    }
}
