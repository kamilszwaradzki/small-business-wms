<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockMovementRepository;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineStockMovementRepositoryTest extends KernelTestCase
{
    use SeedsProductsAndWarehouses;

    private StockMovementRepository $movements;
    private EntityManagerInterface $entityManager;

    private function entityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->movements = new DoctrineStockMovementRepository($this->entityManager);
    }

    public function testStoresReceiptWithReference(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $userId = UserId::generate();
        $receipt = StockMovement::receipt(StockMovementId::generate(), $productId, $warehouseId, Quantity::fromString('2.5'), new ExternalReference('tms', 'SHP:1'), $userId, new DateTimeImmutable('2026-12-20 10:00:00+01:00'));

        $this->movements->add($receipt);
        $this->entityManager->clear();

        $found = $this->single($productId);
        self::assertTrue($found->id()->equals($receipt->id()));
        self::assertSame(MovementType::RECEIPT, $found->type());
        self::assertSame('2.5', $found->quantity()->toString());
        self::assertNull($found->from());
        self::assertTrue($warehouseId->equals($found->to() ?? self::fail('No target warehouse.')));
        self::assertSame('tms', $found->reference()?->system());
        self::assertSame('SHP:1', $found->reference()->id());
        self::assertNull($found->reason());
        self::assertTrue($found->createdBy()->equals($userId));
        self::assertSame($receipt->occurredAt()->getTimestamp(), $found->occurredAt()->getTimestamp());
    }

    public function testStoresIssueWithoutReference(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $this->movements->add($this->issue($productId, $warehouseId, '2026-12-20 10:00:00'));
        $this->entityManager->clear();

        $found = $this->single($productId);
        self::assertSame(MovementType::ISSUE, $found->type());
        self::assertTrue($warehouseId->equals($found->from() ?? self::fail('No source warehouse.')));
        self::assertNull($found->to());
        self::assertNull($found->reference());
    }

    public function testStoresAdjustmentReason(): void
    {
        $productId = $this->givenProduct();
        $this->movements->add(StockMovement::adjustDown(StockMovementId::generate(), $productId, $this->givenWarehouse(), Quantity::fromString('1'), 'broken box', UserId::generate(), new DateTimeImmutable()));
        $this->entityManager->clear();

        $found = $this->single($productId);
        self::assertSame(MovementType::ADJUSTMENT, $found->type());
        self::assertSame('broken box', $found->reason());
    }

    public function testListsProductMovementsNewestFirst(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $older = $this->issue($productId, $warehouseId, '2026-12-20 09:00:00');
        $newer = $this->issue($productId, $warehouseId, '2026-12-20 11:00:00');
        $this->movements->add($older);
        $this->movements->add($newer);
        $this->movements->add($this->issue($this->givenProduct(), $warehouseId, '2026-12-20 10:00:00'));
        $this->entityManager->clear();

        $found = $this->movements->forProduct($productId);

        self::assertCount(2, $found);
        self::assertTrue($found[0]->id()->equals($newer->id()));
        self::assertTrue($found[1]->id()->equals($older->id()));
    }

    public function testBreaksTiesWithinTheSameSecondByMovementId(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $first = $this->issue($productId, $warehouseId, '2026-12-20 10:00:00');
        $second = $this->issue($productId, $warehouseId, '2026-12-20 10:00:00');
        // Stored oldest first, so the database's natural order alone would put $first on top.
        $this->movements->add($first);
        $this->movements->add($second);
        $this->entityManager->clear();

        $found = $this->movements->forProduct($productId);

        self::assertTrue($found[0]->id()->equals($second->id()));
        self::assertTrue($found[1]->id()->equals($first->id()));
    }

    public function testPagesThroughMovementsWithoutOverlap(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        for ($hour = 10; $hour < 15; ++$hour) {
            $this->movements->add($this->issue($productId, $warehouseId, \sprintf('2026-12-20 %d:00:00', $hour)));
        }
        $this->movements->add($this->issue($this->givenProduct(), $warehouseId, '2026-12-20 12:30:00'));
        $this->entityManager->clear();

        $pages = [
            $this->ids($this->movements->forProduct($productId, 2)),
            $this->ids($this->movements->forProduct($productId, 2, 2)),
            $this->ids($this->movements->forProduct($productId, 2, 4)),
        ];

        self::assertSame([2, 2, 1], array_map('count', $pages));
        self::assertSame($this->ids($this->movements->forProduct($productId)), array_merge(...$pages));
        self::assertSame([], $this->movements->forProduct($productId, 2, 6));
    }

    public function testPagesKeepMovementsFromTheSameSecond(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        for ($i = 0; $i < 3; ++$i) {
            $this->movements->add($this->issue($productId, $warehouseId, '2026-12-20 10:00:00'));
        }
        $this->entityManager->clear();

        $paged = array_merge(
            $this->ids($this->movements->forProduct($productId, 2)),
            $this->ids($this->movements->forProduct($productId, 2, 2)),
        );

        self::assertSame($this->ids($this->movements->forProduct($productId)), $paged);
        self::assertCount(3, array_unique($paged));
    }

    public function testKnowsWhetherWarehouseHasMovements(): void
    {
        $source = $this->givenWarehouse();
        $target = $this->givenWarehouse();
        $this->movements->add(StockMovement::transfer(StockMovementId::generate(), $this->givenProduct(), $source, $target, Quantity::fromString('1'), null, UserId::generate(), new DateTimeImmutable()));
        $this->entityManager->clear();

        self::assertTrue($this->movements->existsForWarehouse($source));
        self::assertTrue($this->movements->existsForWarehouse($target));
        self::assertFalse($this->movements->existsForWarehouse(WarehouseId::generate()));
    }

    public function testDatabaseRejectsMovementOfUnknownProduct(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->movements->add($this->issue(ProductId::generate(), $this->givenWarehouse(), '2026-12-20 10:00:00'));
    }

    public function testDatabaseRejectsMovementInUnknownWarehouse(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->movements->add($this->issue($this->givenProduct(), WarehouseId::generate(), '2026-12-20 10:00:00'));
    }

    public function testDatabaseKeepsWarehouseThatHasMovements(): void
    {
        $warehouseId = $this->givenWarehouse();
        $this->movements->add($this->issue($this->givenProduct(), $warehouseId, '2026-12-20 10:00:00'));

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->entityManager->getConnection()->executeStatement('DELETE FROM inventory_warehouses WHERE id = :id', ['id' => (string) $warehouseId]);
    }

    private function issue(ProductId $productId, WarehouseId $warehouseId, string $at): StockMovement
    {
        return StockMovement::issue(StockMovementId::generate(), $productId, $warehouseId, Quantity::fromString('1'), null, UserId::generate(), new DateTimeImmutable($at));
    }

    /**
     * @param list<StockMovement> $movements
     *
     * @return list<string>
     */
    private function ids(array $movements): array
    {
        return array_map(static fn (StockMovement $movement): string => (string) $movement->id(), $movements);
    }

    private function single(ProductId $productId): StockMovement
    {
        $found = $this->movements->forProduct($productId);
        self::assertCount(1, $found);

        return $found[0];
    }
}
