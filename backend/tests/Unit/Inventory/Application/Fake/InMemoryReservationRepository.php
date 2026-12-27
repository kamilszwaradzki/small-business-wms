<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Fake;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Override;

final class InMemoryReservationRepository implements ReservationRepository
{
    /** @var array<string, Reservation> */
    private array $reservations = [];

    #[Override]
    public function add(Reservation $reservation): void
    {
        $this->reservations[(string) $reservation->id()] = $reservation;
    }

    #[Override]
    public function save(Reservation $reservation): void
    {
        $this->reservations[(string) $reservation->id()] = $reservation;
    }

    #[Override]
    public function byId(ReservationId $id): ?Reservation
    {
        return $this->reservations[(string) $id] ?? null;
    }

    #[Override]
    public function lock(ReservationId $id): ?Reservation
    {
        return $this->byId($id);
    }

    #[Override]
    public function active(): array
    {
        $found = array_values(array_filter(
            $this->reservations,
            static fn (Reservation $reservation): bool => $reservation->isActive(),
        ));
        usort($found, static fn (Reservation $a, Reservation $b): int => [$a->createdAt(), (string) $a->id()] <=> [$b->createdAt(), (string) $b->id()]);

        return $found;
    }

    #[Override]
    public function activeForProduct(ProductId $productId): array
    {
        return array_values(array_filter(
            $this->active(),
            static fn (Reservation $reservation): bool => $reservation->productId()->equals($productId),
        ));
    }

    #[Override]
    public function activeIn(ProductId $productId, WarehouseId $warehouseId): array
    {
        return array_values(array_filter(
            $this->activeForProduct($productId),
            static fn (Reservation $reservation): bool => $reservation->warehouseId()->equals($warehouseId),
        ));
    }

    /** @return list<Reservation> */
    public function all(): array
    {
        return array_values($this->reservations);
    }
}
