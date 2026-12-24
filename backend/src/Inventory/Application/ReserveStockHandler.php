<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Domain\Repository\StockLevelRepository;
use Psr\Clock\ClockInterface;

final readonly class ReserveStockHandler
{
    public function __construct(
        private MovementGuard $guard,
        private StockLevelRepository $levels,
        private ReservationRepository $reservations,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReserveStock $command): void
    {
        $this->guard->assertWarehouseExists($command->warehouseId());
        $this->guard->assertCanMove($command->productId(), $command->quantity());

        $level = $this->levels->lockOrCreate($command->productId(), $command->warehouseId());
        $level->reserve($command->quantity());

        $reservation = Reservation::reserve(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $command->quantity(),
            $command->reference(),
            $command->reservedBy(),
            $this->clock->now(),
        );

        $this->reservations->add($reservation);
        $this->levels->save($level);
    }
}
