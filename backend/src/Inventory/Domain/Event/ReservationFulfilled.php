<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Event;

use App\Inventory\Domain\Model\ReservationId;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;

final readonly class ReservationFulfilled implements DomainEvent
{
    public function __construct(public ReservationId $reservationId, public ProductId $productId, public WarehouseId $warehouseId, public Quantity $quantity, public ExternalReference $reference, private DateTimeImmutable $occurredAt)
    {
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
