<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\AdjustStock;
use App\Inventory\Application\AdjustStockHandler;
use App\Inventory\Application\ExcessReservations;
use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockAdjusted;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\InvalidMovement;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovement;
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
use App\Tests\Unit\Inventory\Application\Fake\InMemoryReservationRepository;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockLevelRepository;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockMovementRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class AdjustStockHandlerTest extends TestCase
{
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private InMemoryStockLevelRepository $levels;
    private InMemoryStockMovementRepository $movements;
    private InMemoryReservationRepository $reservations;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->levels = new InMemoryStockLevelRepository();
        $this->movements = new InMemoryStockMovementRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->clock = new MockClock('2026-12-20 10:00:00');
    }

    public function testAdjustsUp(): void
    {
        $this->stockOnHand('2');
        $command = $this->command('1.5', increase: true, reason: 'found in stocktake');

        $this->handler(wholeUnitsOnly: false)($command);

        self::assertSame('3.5', $this->onHand());

        $movement = $this->singleMovement();
        self::assertTrue($movement->id()->equals($command->id()));
        self::assertSame(MovementType::ADJUSTMENT, $movement->type());
        self::assertNull($movement->from());
        self::assertTrue($this->warehouseId->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertSame('1.5', $movement->quantity()->toString());
        self::assertSame('found in stocktake', $movement->reason());
        self::assertNull($movement->reference());
        self::assertTrue($movement->createdBy()->equals($command->adjustedBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());

        $event = $this->singleEvent($movement);
        self::assertTrue($event->increase);
        self::assertSame('found in stocktake', $event->reason);
        self::assertTrue($event->warehouseId->equals($this->warehouseId));
    }

    public function testAdjustsDown(): void
    {
        $this->stockOnHand('2');
        $command = $this->command('0.5', increase: false, reason: 'damaged');

        $this->handler(wholeUnitsOnly: false)($command);

        self::assertSame('1.5', $this->onHand());

        $movement = $this->singleMovement();
        self::assertSame(MovementType::ADJUSTMENT, $movement->type());
        self::assertTrue($this->warehouseId->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertNull($movement->to());
        self::assertSame('damaged', $movement->reason());

        $event = $this->singleEvent($movement);
        self::assertFalse($event->increase);
        self::assertSame('damaged', $event->reason);
    }

    public function testWritesOffReservedStockAndReleasesYoungestReservations(): void
    {
        $this->stockOnHand('10');
        $older = $this->reserve('3', '2026-12-20 08:00:00');
        $middle = $this->reserve('3', '2026-12-20 09:00:00');
        $younger = $this->reserve('3', '2026-12-20 09:30:00');

        $this->handler(wholeUnitsOnly: true)($this->command('5', increase: false, reason: 'crushed boxes'));

        self::assertSame('5', $this->onHand());
        self::assertSame('3', $this->reserved());
        self::assertTrue($older->isActive());
        self::assertFalse($middle->isActive());
        self::assertFalse($younger->isActive());
    }

    public function testAdjustsUpProductNeverReceived(): void
    {
        $this->handler(wholeUnitsOnly: true)($this->command('3', increase: true));

        self::assertSame('3', $this->onHand());
        self::assertCount(1, $this->movements->all());
    }

    public function testAdjustsDownToZero(): void
    {
        $this->stockOnHand('2');

        $this->handler(wholeUnitsOnly: false)($this->command('2', increase: false));

        self::assertSame('0', $this->onHand());
    }

    public function testRejectsAdjustingDownBelowZero(): void
    {
        $this->stockOnHand('1');

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('2', increase: false));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock) {
        }

        self::assertSame('1', $this->onHand());
        self::assertSame([], $this->movements->all());
    }

    #[DataProvider('invalidReasons')]
    public function testRejectsInvalidReason(string $reason, bool $increase): void
    {
        $this->stockOnHand('2');

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('1', $increase, $reason));
            self::fail('Expected InvalidMovement.');
        } catch (InvalidMovement) {
        }

        self::assertSame('2', $this->onHand());
        self::assertSame([], $this->movements->all());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function invalidReasons(): iterable
    {
        yield 'empty, up' => ['', true];
        yield 'blank, down' => ['   ', false];
        yield 'too long, up' => [str_repeat('a', 256), true];
    }

    public function testRejectsFractionForCountedProduct(): void
    {
        $this->stockOnHand('2');

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('0.5', increase: true));
            self::fail('Expected QuantityMustBeWhole.');
        } catch (QuantityMustBeWhole) {
        }

        self::assertSame('2', $this->onHand());
        self::assertSame([], $this->movements->all());
    }

    public function testRejectsUnknownWarehouse(): void
    {
        $warehouses = $this->createStub(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn(null);

        try {
            $this->handler(wholeUnitsOnly: false, warehouses: $warehouses)($this->command('1', increase: true));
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
            $this->handler(wholeUnitsOnly: false, catalog: $catalog)($this->command('1', increase: true));
            self::fail('Expected ProductNotFound.');
        } catch (ProductNotFound) {
        }

        $this->assertNothingStored();
    }

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null, ?ProductCatalog $catalog = null): AdjustStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturn(new Warehouse($this->warehouseId, new WarehouseCode('WH-01'), 'Main', null));
        }
        if (null === $catalog) {
            $catalog = $this->createStub(ProductCatalog::class);
            $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));
        }

        return new AdjustStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->movements, $this->clock, new ExcessReservations($this->reservations));
    }

    private function command(string $quantity, bool $increase, string $reason = 'stocktake'): AdjustStock
    {
        return new AdjustStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), $increase, $reason, UserId::generate());
    }

    private function reserve(string $quantity, string $at): Reservation
    {
        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        $level->reserve(Quantity::fromString($quantity));
        $this->levels->save($level);

        $reservation = Reservation::reserve(ReservationId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), new ExternalReference('tms', 'ORD-'.random_int(1000, 9999)), UserId::generate(), new DateTimeImmutable($at));
        $this->reservations->add($reservation);

        return $reservation;
    }

    private function reserved(): string
    {
        return $this->levels->lockOrCreate($this->productId, $this->warehouseId)->reserved()->toString();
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

    private function singleMovement(): StockMovement
    {
        $movements = $this->movements->all();
        self::assertCount(1, $movements);

        return $movements[0];
    }

    private function singleEvent(StockMovement $movement): StockAdjusted
    {
        $events = $movement->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(StockAdjusted::class, $events[0]);

        return $events[0];
    }

    private function assertNothingStored(): void
    {
        self::assertSame([], $this->levels->forProduct($this->productId));
        self::assertSame([], $this->movements->all());
    }
}
