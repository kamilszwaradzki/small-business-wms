<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Inventory\Domain\Event\ReservationFulfilled;
use App\Inventory\Domain\Event\ReservationReleased;
use App\Inventory\Domain\Event\StockReserved;
use App\Shared\Domain\Event\RecordsEvents;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;

/**
 * Stock held for an order. Who closed it is recorded by the issue movement on fulfilment.
 */
final class Reservation
{
    use RecordsEvents;

    private ReservationStatus $status = ReservationStatus::ACTIVE;
    private ?DateTimeImmutable $closedAt = null;

    private function __construct(private ReservationId $id, private ProductId $productId, private WarehouseId $warehouseId, private Quantity $quantity, private ExternalReference $reference, private DateTimeImmutable $createdAt, private UserId $createdBy)
    {
    }

    public static function reserve(ReservationId $id, ProductId $productId, WarehouseId $warehouseId, Quantity $quantity, ExternalReference $reference, UserId $createdBy, DateTimeImmutable $at): self
    {
        if ($quantity->isZero()) {
            throw new InvalidReservation('Reserved quantity must be greater than zero.');
        }
        $reservation = new self($id, $productId, $warehouseId, $quantity, $reference, $at, $createdBy);
        $reservation->recordThat(new StockReserved($id, $productId, $warehouseId, $quantity, $reference, $at));

        return $reservation;
    }

    public function release(DateTimeImmutable $at): void
    {
        $this->close(ReservationStatus::RELEASED, $at);
        $this->recordThat(new ReservationReleased($this->id, $this->productId, $this->warehouseId, $this->quantity, $at));
    }

    public function fulfil(DateTimeImmutable $at): void
    {
        $this->close(ReservationStatus::FULFILLED, $at);
        $this->recordThat(new ReservationFulfilled($this->id, $this->productId, $this->warehouseId, $this->quantity, $this->reference, $at));
    }

    public function id(): ReservationId
    {
        return $this->id;
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function warehouseId(): WarehouseId
    {
        return $this->warehouseId;
    }

    public function quantity(): Quantity
    {
        return $this->quantity;
    }

    public function reference(): ExternalReference
    {
        return $this->reference;
    }

    public function status(): ReservationStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return ReservationStatus::ACTIVE === $this->status;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function createdBy(): UserId
    {
        return $this->createdBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    private function close(ReservationStatus $status, DateTimeImmutable $at): void
    {
        if (!$this->isActive()) {
            throw new ReservationAlreadyClosed(\sprintf('Reservation %s is already %s.', $this->id, $this->status->value));
        }
        $this->status = $status;
        $this->closedAt = $at;
    }
}
