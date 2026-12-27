<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repository;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Shared\Domain\Model\ProductId;

interface ReservationRepository
{
    public function add(Reservation $reservation): void;

    public function save(Reservation $reservation): void;

    public function byId(ReservationId $id): ?Reservation;

    /**
     * Returns the reservation locked for update until the transaction ends,
     * so that only one request can release or fulfil it.
     */
    public function lock(ReservationId $id): ?Reservation;

    /** @return list<Reservation> active reservations, oldest first */
    public function activeForProduct(ProductId $productId): array;
}
