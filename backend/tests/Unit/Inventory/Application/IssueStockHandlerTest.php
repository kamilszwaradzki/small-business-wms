<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\IssueStock;
use App\Inventory\Application\IssueStockHandler;
use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockIssued;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\CatalogProduct;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockLevelRepository;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockMovementRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class IssueStockHandlerTest extends TestCase
{
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private InMemoryStockLevelRepository $levels;
    private InMemoryStockMovementRepository $movements;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->levels = new InMemoryStockLevelRepository();
        $this->movements = new InMemoryStockMovementRepository();
        $this->clock = new MockClock('2026-12-20 10:00:00');
    }

    public function testIssuesStock(): void
    {
        $this->stockOnHand('3');
        $command = $this->command('1', new ExternalReference('tms', 'ORD-7'));

        $this->handler(wholeUnitsOnly: true)($command);

        self::assertSame('2', $this->onHand());

        $movements = $this->movements->all();
        self::assertCount(1, $movements);
        $movement = $movements[0];
        self::assertTrue($movement->id()->equals($command->id()));
        self::assertSame(MovementType::ISSUE, $movement->type());
        self::assertTrue($this->warehouseId->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertNull($movement->to());
        self::assertSame('1', $movement->quantity()->toString());
        self::assertSame('tms:ORD-7', $movement->reference()?->toString());
        self::assertTrue($movement->createdBy()->equals($command->issuedBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());

        $events = $movement->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(StockIssued::class, $events[0]);
    }

    public function testIssuesEverythingOnHand(): void
    {
        $this->stockOnHand('2.5');

        $this->handler(wholeUnitsOnly: false)($this->command('2.5'));

        self::assertSame('0', $this->onHand());
    }

    public function testRejectsIssuingMoreThanOnHand(): void
    {
        $this->stockOnHand('1');

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('1.5'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot take 1.5, only 1 available.', $e->getMessage());
        }

        self::assertSame('1', $this->onHand());
        self::assertSame([], $this->movements->all());
    }

    public function testLeavesReservedStockAlone(): void
    {
        $this->stockOnHand('5');
        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        $level->reserve(Quantity::fromString('3'));
        $this->levels->save($level);

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('3'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot take 3, only 2 available.', $e->getMessage());
        }
        self::assertSame([], $this->movements->all());

        $this->handler(wholeUnitsOnly: true)($this->command('2'));

        self::assertSame('3', $this->onHand());
        self::assertCount(1, $this->movements->all());
    }

    public function testRejectsIssuingProductNeverReceived(): void
    {
        $this->expectException(InsufficientStock::class);

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('1'));
        } finally {
            $this->assertNothingStored();
        }
    }

    public function testRejectsFractionForCountedProduct(): void
    {
        $this->stockOnHand('3');

        $this->expectException(QuantityMustBeWhole::class);

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('0.5'));
        } finally {
            self::assertSame('3', $this->onHand());
            self::assertSame([], $this->movements->all());
        }
    }

    public function testRejectsUnknownWarehouse(): void
    {
        $warehouses = $this->createStub(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn(null);

        $this->expectException(WarehouseNotFound::class);

        try {
            $this->handler(wholeUnitsOnly: false, warehouses: $warehouses)($this->command('1'));
        } finally {
            $this->assertNothingStored();
        }
    }

    public function testRejectsUnknownProduct(): void
    {
        $catalog = $this->createStub(ProductCatalog::class);
        $catalog->method('find')->willReturn(null);

        $this->expectException(ProductNotFound::class);

        try {
            $this->handler(wholeUnitsOnly: false, catalog: $catalog)($this->command('1'));
        } finally {
            $this->assertNothingStored();
        }
    }

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null, ?ProductCatalog $catalog = null): IssueStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturn(new Warehouse($this->warehouseId, new WarehouseCode('WH-01'), 'Main', null));
        }
        if (null === $catalog) {
            $catalog = $this->createStub(ProductCatalog::class);
            $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));
        }

        return new IssueStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->movements, $this->clock);
    }

    private function command(string $quantity, ?ExternalReference $reference = null): IssueStock
    {
        return new IssueStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), $reference, UserId::generate());
    }

    private function stockOnHand(string $quantity): void
    {
        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        $level->increase(Quantity::fromString($quantity));
        $this->levels->save($level);
    }

    private function onHand(): string
    {
        return $this->levels->lockOrCreate($this->productId, $this->warehouseId)->onHand()->toString();
    }

    private function assertNothingStored(): void
    {
        self::assertSame([], $this->levels->forProduct($this->productId));
        self::assertSame([], $this->movements->all());
    }
}
