<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use Psr\Clock\ClockInterface;

final readonly class FulfilReservationHandler
{
    public function __construct(
        private ReservationRepository $reservations,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(FulfilReservation $command): void
    {
        $reservation = $this->reservations->byId($command->id())
            ?? throw new ReservationNotFound(\sprintf('Reservation %s was not found.', $command->id()));

        // The level first, then the reservation: the order every handler locks them in.
        $level = $this->levels->lockOrCreate($reservation->productId(), $reservation->warehouseId());
        $this->reservations->lock($command->id());
        $now = $this->clock->now();
        $reservation->fulfil($now);
        $level->fulfilReservation($reservation->quantity());

        $movement = StockMovement::issue(
            $command->movementId(),
            $reservation->productId(),
            $reservation->warehouseId(),
            $reservation->quantity(),
            $reservation->reference(),
            $command->fulfilledBy(),
            $now,
        );

        $this->movements->add($movement);
        $this->reservations->save($reservation);
        $this->levels->save($level);
    }
}
