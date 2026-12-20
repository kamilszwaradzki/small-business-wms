<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use Psr\Clock\ClockInterface;

final readonly class AdjustStockHandler
{
    public function __construct(
        private MovementGuard $guard,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdjustStock $command): void
    {
        $this->guard->assertWarehouseExists($command->warehouseId());
        $this->guard->assertCanMove($command->productId(), $command->quantity());

        $movement = $command->increase() ? StockMovement::adjustUp(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $command->quantity(),
            $command->reason(),
            $command->adjustedBy(),
            $this->clock->now(),
        ) : StockMovement::adjustDown(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $command->quantity(),
            $command->reason(),
            $command->adjustedBy(),
            $this->clock->now(),
        );

        $level = $this->levels->lockOrCreate($command->productId(), $command->warehouseId());
        if ($command->increase()) {
            $level->increase($command->quantity());
        } else {
            $level->decrease($command->quantity());
        }

        $this->movements->add($movement);
        $this->levels->save($level);
    }
}
