<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Domain\Repository\StockLevelRepository;
use Psr\Clock\ClockInterface;

final readonly class ReleaseReservationHandler
{
    public function __construct(
        private ReservationRepository $reservations,
        private StockLevelRepository $levels,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReleaseReservation $command): void
    {
        $reservation = $this->reservations->byId($command->id())
            ?? throw new ReservationNotFound(\sprintf('Reservation %s was not found.', $command->id()));

        // The level first, then the reservation: the order every handler locks them in.
        $level = $this->levels->lockOrCreate($reservation->productId(), $reservation->warehouseId());
        $this->reservations->lock($command->id());
        $reservation->release($this->clock->now());
        $level->releaseReservation($reservation->quantity());

        $this->reservations->save($reservation);
        $this->levels->save($level);
    }
}
