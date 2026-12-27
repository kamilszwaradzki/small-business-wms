<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\TransactionRequiredException;
use Override;

final readonly class DoctrineReservationRepository implements ReservationRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function add(Reservation $reservation): void
    {
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();
    }

    #[Override]
    public function save(Reservation $reservation): void
    {
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();
    }

    #[Override]
    public function byId(ReservationId $id): ?Reservation
    {
        return $this->entityManager->find(Reservation::class, $id);
    }

    #[Override]
    public function lock(ReservationId $id): ?Reservation
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw TransactionRequiredException::transactionRequired();
        }

        $reservation = $this->entityManager->find(Reservation::class, $id);
        if (null !== $reservation) {
            // find() would return an already loaded entity as it was; refresh reads the stored row under the lock.
            $this->entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
        }

        return $reservation;
    }

    #[Override]
    public function active(): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(Reservation::class)
                ->findBy(['status' => ReservationStatus::ACTIVE], ['createdAt' => 'ASC', 'id' => 'ASC']),
        );
    }

    #[Override]
    public function activeForProduct(ProductId $productId): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(Reservation::class)
                ->findBy(['productId' => $productId, 'status' => ReservationStatus::ACTIVE], ['createdAt' => 'ASC', 'id' => 'ASC']),
        );
    }

    #[Override]
    public function activeIn(ProductId $productId, WarehouseId $warehouseId): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(Reservation::class)
                ->findBy(['productId' => $productId, 'warehouseId' => $warehouseId, 'status' => ReservationStatus::ACTIVE], ['createdAt' => 'ASC', 'id' => 'ASC']),
        );
    }
}
