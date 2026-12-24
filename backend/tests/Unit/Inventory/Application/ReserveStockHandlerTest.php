<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Application\ReserveStockHandler;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockReserved;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockLevel;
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
use App\Tests\Unit\Inventory\Application\Fake\InMemoryReservationRepository;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockLevelRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ReserveStockHandlerTest extends TestCase
{
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private InMemoryStockLevelRepository $levels;
    private InMemoryReservationRepository $reservations;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->levels = new InMemoryStockLevelRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->clock = new MockClock('2026-12-24 10:00:00');
    }

    public function testReservesStock(): void
    {
        $this->stockOnHand('5');
        $command = $this->command('3');

        $this->handler(wholeUnitsOnly: true)($command);

        $level = $this->level();
        self::assertSame('5', $level->onHand()->toString());
        self::assertSame('3', $level->reserved()->toString());
        self::assertSame('2', $level->available()->toString());

        $reservations = $this->reservations->all();
        self::assertCount(1, $reservations);
        $reservation = $reservations[0];
        self::assertTrue($reservation->id()->equals($command->id()));
        self::assertTrue($reservation->productId()->equals($this->productId));
        self::assertTrue($reservation->warehouseId()->equals($this->warehouseId));
        self::assertSame('3', $reservation->quantity()->toString());
        self::assertSame('tms:ORD-7', $reservation->reference()->toString());
        self::assertSame(ReservationStatus::ACTIVE, $reservation->status());
        self::assertTrue($reservation->createdBy()->equals($command->reservedBy()));
        self::assertEquals($this->clock->now(), $reservation->createdAt());

        $events = $reservation->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(StockReserved::class, $events[0]);
    }

    public function testReservesOnlyWhatIsStillAvailable(): void
    {
        $this->stockOnHand('5');
        $handler = $this->handler(wholeUnitsOnly: false);
        $handler($this->command('3'));
        $handler($this->command('2'));

        try {
            $handler($this->command('0.001'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot reserve 0.001, only 0 available.', $e->getMessage());
        }

        self::assertSame('5', $this->level()->reserved()->toString());
        self::assertCount(2, $this->reservations->all());
    }

    public function testRejectsReservingProductNeverReceived(): void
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
            self::assertTrue($this->level()->reserved()->isZero());
            self::assertSame([], $this->reservations->all());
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

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null, ?ProductCatalog $catalog = null): ReserveStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturn(new Warehouse($this->warehouseId, new WarehouseCode('WH-01'), 'Main', null));
        }
        if (null === $catalog) {
            $catalog = $this->createStub(ProductCatalog::class);
            $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));
        }

        return new ReserveStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->reservations, $this->clock);
    }

    private function command(string $quantity): ReserveStock
    {
        return new ReserveStock(ReservationId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), new ExternalReference('tms', 'ORD-7'), UserId::generate());
    }

    private function stockOnHand(string $quantity): void
    {
        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        $level->increase(Quantity::fromString($quantity));
        $this->levels->save($level);
    }

    private function level(): StockLevel
    {
        return $this->levels->lockOrCreate($this->productId, $this->warehouseId);
    }

    private function assertNothingStored(): void
    {
        self::assertSame([], $this->levels->forProduct($this->productId));
        self::assertSame([], $this->reservations->all());
    }
}
