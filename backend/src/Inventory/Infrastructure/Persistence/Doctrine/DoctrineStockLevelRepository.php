<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\StockLevel;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\TransactionRequiredException;
use LogicException;
use Override;

final readonly class DoctrineStockLevelRepository implements StockLevelRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function lockOrCreate(ProductId $productId, WarehouseId $warehouseId): StockLevel
    {
        // Checked before the insert, which would otherwise commit on its own.
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw TransactionRequiredException::transactionRequired();
        }

        try {
            $this->entityManager->getConnection()->executeStatement(
                'INSERT INTO inventory_stock_levels (product_id, warehouse_id, on_hand_milli, reserved_milli)
                VALUES (:product, :warehouse, 0, 0)
                ON CONFLICT (product_id, warehouse_id) DO NOTHING',
                [
                    'product' => $productId->value()->toRfc4122(),
                    'warehouse' => $warehouseId->value()->toRfc4122(),
                ],
            );
        } catch (ForeignKeyConstraintViolationException $e) {
            // The handler checked both exist; this catches one deleted in between.
            throw match (true) {
                str_contains($e->getMessage(), InventoryForeignKeys::STOCK_LEVELS_WAREHOUSE) => new WarehouseNotFound(\sprintf('Warehouse %s was not found.', $warehouseId), previous: $e),
                str_contains($e->getMessage(), InventoryForeignKeys::STOCK_LEVELS_PRODUCT) => new ProductNotFound(\sprintf('Product %s was not found.', $productId), previous: $e),
                default => $e,
            };
        }

        $level = $this->entityManager->find(
            StockLevel::class,
            ['productId' => $productId, 'warehouseId' => $warehouseId],
            LockMode::PESSIMISTIC_WRITE,
        );
        if (null === $level) {
            throw new LogicException('Stock level row is missing right after it was created.');
        }

        return $level;
    }

    #[Override]
    public function save(StockLevel $level): void
    {
        $this->entityManager->persist($level);
        $this->entityManager->flush();
    }

    #[Override]
    public function forProduct(ProductId $productId): array
    {
        return array_values(
            $this->entityManager
                ->getRepository(StockLevel::class)
                ->findBy(['productId' => $productId]));
    }

    #[Override]
    public function inStock(): array
    {
        /* @var list<StockLevel> */
        return $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(StockLevel::class, 'l')
            ->where('l.onHand.milli > 0')
            ->getQuery()
            ->getResult();
    }
}
