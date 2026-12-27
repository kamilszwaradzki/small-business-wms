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
        // Always the reservation first, then the level: no other handler locks them the other way round.
        $reservation = $this->reservations->lock($command->id());
        if (null === $reservation) {
            throw new ReservationNotFound(\sprintf('Reservation %s was not found.', $command->id()));
        }
        $reservation->release($this->clock->now());

        $level = $this->levels->lockOrCreate($reservation->productId(), $reservation->warehouseId());
        $level->releaseReservation($reservation->quantity());

        $this->reservations->save($reservation);
        $this->levels->save($level);
    }
}
