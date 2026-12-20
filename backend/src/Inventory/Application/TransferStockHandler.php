<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use Psr\Clock\ClockInterface;

final readonly class TransferStockHandler
{
    public function __construct(
        private MovementGuard $guard,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(TransferStock $command): void
    {
        $this->guard->assertWarehouseExists($command->fromWarehouseId());
        $this->guard->assertWarehouseExists($command->toWarehouseId());
        $this->guard->assertCanMove($command->productId(), $command->quantity());

        $movement = StockMovement::transfer(
            $command->id(),
            $command->productId(),
            $command->fromWarehouseId(),
            $command->toWarehouseId(),
            $command->quantity(),
            $command->reference(),
            $command->transferredBy(),
            $this->clock->now(),
        );

        $productId = $command->productId();
        $from = $command->fromWarehouseId();
        $to = $command->toWarehouseId();

        // Lock both levels in one fixed order, so A->B and B->A at the same time cannot deadlock.
        if (strcmp((string) $from, (string) $to) < 0) {
            $fromLevel = $this->levels->lockOrCreate($productId, $from);
            $toLevel = $this->levels->lockOrCreate($productId, $to);
        } else {
            $toLevel = $this->levels->lockOrCreate($productId, $to);
            $fromLevel = $this->levels->lockOrCreate($productId, $from);
        }

        $fromLevel->decrease($command->quantity());
        $toLevel->increase($command->quantity());

        $this->movements->add($movement);
        $this->levels->save($fromLevel);
        $this->levels->save($toLevel);
    }
}
