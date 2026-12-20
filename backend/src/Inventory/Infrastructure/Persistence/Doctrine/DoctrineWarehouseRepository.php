<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Application\WarehouseCodeTaken;
use App\Inventory\Application\WarehouseHasMovements;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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
        try {
            $this->entityManager->persist($warehouse);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new WarehouseCodeTaken(\sprintf('Warehouse code "%s" is already taken.', $warehouse->code()->value()), previous: $e);
        }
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

    #[Override]
    public function remove(Warehouse $warehouse): void
    {
        // Flushed here so that a movement saved after the handler's check is caught as a domain error.
        try {
            $this->entityManager->remove($warehouse);
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new WarehouseHasMovements(\sprintf('Warehouse %s has stock movements and cannot be deleted.', $warehouse->code()->value()), previous: $e);
        }
    }
}
