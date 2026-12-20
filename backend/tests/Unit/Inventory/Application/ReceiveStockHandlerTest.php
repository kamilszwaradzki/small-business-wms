<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReceiveStockHandler;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockReceived;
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

final class ReceiveStockHandlerTest extends TestCase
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

    public function testReceivesStock(): void
    {
        $command = $this->command('2.5', new ExternalReference('tms', 'SHP-1'));

        $this->handler(wholeUnitsOnly: false)($command);

        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        self::assertSame('2.5', $level->onHand()->toString());

        $movements = $this->movements->all();
        self::assertCount(1, $movements);
        $movement = $movements[0];
        self::assertTrue($movement->id()->equals($command->id()));
        self::assertSame(MovementType::RECEIPT, $movement->type());
        self::assertTrue($this->warehouseId->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertSame('2.5', $movement->quantity()->toString());
        self::assertSame('tms:SHP-1', $movement->reference()?->toString());
        self::assertTrue($movement->createdBy()->equals($command->receivedBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());

        $events = $movement->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(StockReceived::class, $events[0]);
    }

    public function testAddsToExistingStock(): void
    {
        $handler = $this->handler(wholeUnitsOnly: false);

        $handler($this->command('2.5'));
        $handler($this->command('0.75'));

        self::assertSame('3.25', $this->levels->lockOrCreate($this->productId, $this->warehouseId)->onHand()->toString());
        self::assertCount(2, $this->movements->all());
    }

    public function testAcceptsWholeQuantityForCountedProduct(): void
    {
        $this->handler(wholeUnitsOnly: true)($this->command('3'));

        self::assertSame('3', $this->levels->lockOrCreate($this->productId, $this->warehouseId)->onHand()->toString());
    }

    public function testRejectsFractionForCountedProduct(): void
    {
        try {
            $this->handler(wholeUnitsOnly: true)($this->command('2.5'));
            self::fail('Expected QuantityMustBeWhole.');
        } catch (QuantityMustBeWhole $e) {
            self::assertSame('Product is counted in whole units, got 2.5.', $e->getMessage());
        }

        $this->assertNothingStored();
    }

    public function testRejectsUnknownWarehouse(): void
    {
        $warehouses = $this->createStub(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn(null);

        try {
            $this->handler(wholeUnitsOnly: false, warehouses: $warehouses)($this->command('1'));
            self::fail('Expected WarehouseNotFound.');
        } catch (WarehouseNotFound) {
        }

        $this->assertNothingStored();
    }

    public function testRejectsUnknownProduct(): void
    {
        $catalog = $this->createStub(ProductCatalog::class);
        $catalog->method('find')->willReturn(null);

        try {
            $this->handler(wholeUnitsOnly: false, catalog: $catalog)($this->command('1'));
            self::fail('Expected ProductNotFound.');
        } catch (ProductNotFound) {
        }

        $this->assertNothingStored();
    }

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null, ?ProductCatalog $catalog = null): ReceiveStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturn(new Warehouse($this->warehouseId, new WarehouseCode('WH-01'), 'Main', null));
        }
        if (null === $catalog) {
            $catalog = $this->createStub(ProductCatalog::class);
            $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));
        }

        return new ReceiveStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->movements, $this->clock);
    }

    private function command(string $quantity, ?ExternalReference $reference = null): ReceiveStock
    {
        return new ReceiveStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), $reference, UserId::generate());
    }

    private function assertNothingStored(): void
    {
        self::assertSame([], $this->levels->forProduct($this->productId));
        self::assertSame([], $this->movements->all());
    }
}
