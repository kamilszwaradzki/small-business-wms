<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineWarehouseRepository implements WarehouseRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function save(Warehouse $warehouse): void
    {
        $this->entityManager->persist($warehouse);
        $this->entityManager->flush();
    }

    #[Override]
    public function byId(WarehouseId $warehouseId): ?Warehouse
    {
        return $this->entityManager
            ->getRepository(Warehouse::class)
            ->findOneBy(['id' => $warehouseId]);
    }

    #[Override]
    public function byCode(WarehouseCode $warehouseCode): ?Warehouse
    {
        return $this->entityManager
            ->getRepository(Warehouse::class)
            ->findOneBy(['code.code' => $warehouseCode->value()]);
    }

    #[Override]
    public function all(): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(Warehouse::class)
                ->findBy([], ['code.code' => 'ASC']),
        );
    }
}
