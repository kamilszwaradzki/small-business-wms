<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use Psr\Clock\ClockInterface;

final readonly class ReceiveStockHandler
{
    public function __construct(
        private MovementGuard $guard,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReceiveStock $command): void
    {
        $this->guard->assertWarehouseExists($command->warehouseId());
        $this->guard->assertCanMove($command->productId(), $command->quantity());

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
