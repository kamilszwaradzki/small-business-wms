<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineStockMovementRepository implements StockMovementRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function add(StockMovement $movement): void
    {
        $this->entityManager->persist($movement);
        $this->entityManager->flush();
    }

    #[Override]
    public function forProduct(ProductId $productId, ?int $limit = null, int $offset = 0): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(StockMovement::class)
                ->findBy(['productId' => $productId], ['occurredAt' => 'DESC', 'id' => 'DESC'], $limit, $offset),
        );
    }

    #[Override]
    public function existsForWarehouse(WarehouseId $warehouseId): bool
    {
        $result = $this->entityManager->createQueryBuilder()
            ->select('m.id')
            ->from(StockMovement::class, 'm')
            ->where('m.from = :warehouse OR m.to = :warehouse')
            ->setParameter('warehouse', $warehouseId, 'warehouse_id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return null !== $result;
    }
}
