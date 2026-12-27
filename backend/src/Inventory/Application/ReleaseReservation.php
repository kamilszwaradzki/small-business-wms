<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\ReservationId;

final readonly class ReleaseReservation
{
    public function __construct(
        private ReservationId $id,
    ) {
    }

    public function id(): ReservationId
    {
        return $this->id;
    }
}
