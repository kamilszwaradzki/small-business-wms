<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\StockLevel;
use App\Inventory\Domain\Repository\ReservationRepository;
use DateTimeImmutable;

/**
 * After stock was written off, releases whole reservations, youngest first, until what is
 * reserved fits on hand again. The oldest orders keep their goods. See ADR 0004.
 */
final readonly class ExcessReservations
{
    public function __construct(
        private ReservationRepository $reservations,
    ) {
    }

    /**
     * Expects the level to be locked, so no other request can change its reservations meanwhile.
     *
     * @return list<Reservation> the released reservations
     */
    public function release(StockLevel $level, DateTimeImmutable $at): array
    {
        $released = [];
        $youngestFirst = array_reverse($this->reservations->activeIn($level->productId(), $level->warehouseId()));
        foreach ($youngestFirst as $reservation) {
            if (!$level->isOverReserved()) {
                break;
            }
            $this->reservations->lock($reservation->id());
            if (!$reservation->isActive()) {
                continue;
            }
            $reservation->release($at);
            $level->releaseReservation($reservation->quantity());
            $this->reservations->save($reservation);
            $released[] = $reservation;
        }

        return $released;
    }
}
