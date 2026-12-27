<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;

interface ReservationRepository
{
    public function add(Reservation $reservation): void;

    public function save(Reservation $reservation): void;

    public function byId(ReservationId $id): ?Reservation;

    /**
     * Returns the reservation as currently stored, locked for update until the transaction ends.
     * Lock its stock level first: every handler locks the level, then the reservation.
     */
    public function lock(ReservationId $id): ?Reservation;

    /** @return list<Reservation> all active reservations, oldest first */
    public function active(): array;

    /** @return list<Reservation> active reservations, oldest first */
    public function activeForProduct(ProductId $productId): array;

    /** @return list<Reservation> active reservations of the product in the warehouse, oldest first */
    public function activeIn(ProductId $productId, WarehouseId $warehouseId): array;
}
