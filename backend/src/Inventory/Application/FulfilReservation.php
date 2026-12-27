<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Shared\Domain\Model\UserId;

final readonly class FulfilReservation
{
    public function __construct(
        private ReservationId $id,
        private StockMovementId $movementId,
        private UserId $fulfilledBy,
    ) {
    }

    public function id(): ReservationId
    {
        return $this->id;
    }

    public function movementId(): StockMovementId
    {
        return $this->movementId;
    }

    public function fulfilledBy(): UserId
    {
        return $this->fulfilledBy;
    }
}
