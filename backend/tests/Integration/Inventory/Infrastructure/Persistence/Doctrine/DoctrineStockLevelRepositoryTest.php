<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockLevelRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\TransactionRequiredException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineStockLevelRepositoryTest extends KernelTestCase
{
    private StockLevelRepository $levels;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->levels = new DoctrineStockLevelRepository($this->entityManager);
        // The command bus opens this transaction in production.
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->rollback();
        }
        parent::tearDown();
    }

    public function testRequiresOpenTransaction(): void
    {
        $this->entityManager->rollback();

        $this->expectException(TransactionRequiredException::class);

        $this->levels->lockOrCreate(ProductId::generate(), WarehouseId::generate());
    }

    public function testCreatesEmptyLevelOnFirstUse(): void
    {
        $productId = ProductId::generate();
        $warehouseId = WarehouseId::generate();

        $level = $this->levels->lockOrCreate($productId, $warehouseId);

        self::assertTrue($level->productId()->equals($productId));
        self::assertTrue($level->warehouseId()->equals($warehouseId));
        self::assertTrue($level->onHand()->isZero());
    }

    public function testKeepsExistingQuantity(): void
    {
        $productId = ProductId::generate();
        $warehouseId = WarehouseId::generate();
        $level = $this->levels->lockOrCreate($productId, $warehouseId);
        $level->increase(Quantity::fromString('2.5'));
        $this->levels->save($level);
        $this->entityManager->clear();

        $again = $this->levels->lockOrCreate($productId, $warehouseId);

        self::assertSame('2.5', $again->onHand()->toString());
        self::assertCount(1, $this->levels->forProduct($productId));
    }

    public function testListsLevelsOfProductInEveryWarehouse(): void
    {
        $productId = ProductId::generate();
        $first = WarehouseId::generate();
        $second = WarehouseId::generate();
        $this->levels->lockOrCreate($productId, $first);
        $this->levels->lockOrCreate($productId, $second);
        $this->levels->lockOrCreate(ProductId::generate(), $first);
        $this->entityManager->clear();

        $found = $this->levels->forProduct($productId);

        self::assertCount(2, $found);
        $warehouses = array_map(static fn ($level): string => (string) $level->warehouseId(), $found);
        sort($warehouses);
        $expected = [(string) $first, (string) $second];
        sort($expected);
        self::assertSame($expected, $warehouses);
    }

    public function testListsOnlyLevelsInStock(): void
    {
        $productId = ProductId::generate();
        $withStock = $this->levels->lockOrCreate($productId, WarehouseId::generate());
        $withStock->increase(Quantity::fromString('0.001'));
        $this->levels->save($withStock);
        $this->levels->lockOrCreate($productId, WarehouseId::generate());
        $this->entityManager->clear();

        $found = array_values(array_filter(
            $this->levels->inStock(),
            static fn ($level): bool => $level->productId()->equals($productId),
        ));

        self::assertCount(1, $found);
        self::assertTrue($found[0]->warehouseId()->equals($withStock->warehouseId()));
    }

    public function testDatabaseRejectsNegativeStock(): void
    {
        $productId = ProductId::generate();
        $warehouseId = WarehouseId::generate();
        $this->levels->lockOrCreate($productId, $warehouseId);

        $this->expectException(DriverException::class);

        $this->entityManager->getConnection()->executeStatement(
            'UPDATE inventory_stock_levels SET on_hand_milli = -1 WHERE product_id = :product AND warehouse_id = :warehouse',
            ['product' => (string) $productId, 'warehouse' => (string) $warehouseId],
        );
    }
}
