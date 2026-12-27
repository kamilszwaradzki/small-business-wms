<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\CountStock;
use App\Inventory\Application\CountStockHandler;
use App\Inventory\Application\ExcessReservations;
use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\StockAlreadyMatches;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockAdjusted;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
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
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CountStockHandlerTest extends TestCase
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

    public function testRecordsSurplusAsAdjustmentUp(): void
    {
        $this->stockOnHand('3');
        $command = $this->command('5', 'found behind the rack');

        $this->handler(wholeUnitsOnly: true)($command);

        self::assertSame('5', $this->onHand());

        $movement = $this->singleMovement();
        self::assertTrue($movement->id()->equals($command->id()));
        self::assertSame(MovementType::ADJUSTMENT, $movement->type());
        self::assertSame('2', $movement->quantity()->toString());
        self::assertTrue($this->warehouseId->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertNull($movement->from());
        self::assertSame('Inwentaryzacja: found behind the rack', $movement->reason());
        self::assertTrue($movement->createdBy()->equals($command->countedBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());
        self::assertTrue($this->singleEvent($movement)->increase);
    }

    public function testRecordsShortageAsAdjustmentDown(): void
    {
        $this->stockOnHand('3');

        $this->handler(wholeUnitsOnly: false)($this->command('1.25'));

        self::assertSame('1.25', $this->onHand());

        $movement = $this->singleMovement();
        self::assertSame('1.75', $movement->quantity()->toString());
        self::assertTrue($this->warehouseId->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertNull($movement->to());
        self::assertSame('Inwentaryzacja', $movement->reason());
        self::assertFalse($this->singleEvent($movement)->increase);
    }

    public function testCountsDownToZero(): void
    {
        $this->stockOnHand('4');

        $this->handler(wholeUnitsOnly: true)($this->command('0', '   '));

        self::assertSame('0', $this->onHand());
        self::assertSame('Inwentaryzacja', $this->singleMovement()->reason());
    }

    public function testCountsProductNeverReceived(): void
    {
        $this->handler(wholeUnitsOnly: true)($this->command('2'));

        self::assertSame('2', $this->onHand());
        self::assertCount(1, $this->movements->all());
    }

    public function testReleasesYoungestReservationsWhenCountIsBelowReserved(): void
    {
        $this->stockOnHand('10');
        $older = $this->reserve('4', '2026-12-20 08:00:00');
        $younger = $this->reserve('4', '2026-12-20 09:00:00');

        $this->handler(wholeUnitsOnly: true)($this->command('5'));

        self::assertSame('5', $this->onHand());
        self::assertSame('4', $this->reserved());
        self::assertTrue($older->isActive());
        self::assertSame(ReservationStatus::RELEASED, $younger->status());
        self::assertEquals($this->clock->now(), $younger->closedAt());
        self::assertSame('5', $this->singleMovement()->quantity()->toString());
    }

    public function testReleasesEveryReservationWhenNothingIsLeft(): void
    {
        $this->stockOnHand('10');
        $first = $this->reserve('4', '2026-12-20 08:00:00');
        $second = $this->reserve('4', '2026-12-20 09:00:00');

        $this->handler(wholeUnitsOnly: true)($this->command('0'));

        self::assertSame('0', $this->onHand());
        self::assertSame('0', $this->reserved());
        self::assertFalse($first->isActive());
        self::assertFalse($second->isActive());
    }

    public function testKeepsReservationsThatStillFit(): void
    {
        $this->stockOnHand('10');
        $reservation = $this->reserve('4', '2026-12-20 08:00:00');

        $this->handler(wholeUnitsOnly: true)($this->command('4'));

        self::assertSame('4', $this->reserved());
        self::assertTrue($reservation->isActive());
    }

    public function testRecordsNothingWhenTheCountMatches(): void
    {
        $this->stockOnHand('3');

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('3'));
            self::fail('Expected StockAlreadyMatches.');
        } catch (StockAlreadyMatches) {
        }

        self::assertSame('3', $this->onHand());
        self::assertSame([], $this->movements->all());
    }

    public function testRejectsFractionForCountedProduct(): void
    {
        $this->stockOnHand('3');

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('2.5'));
            self::fail('Expected QuantityMustBeWhole.');
        } catch (QuantityMustBeWhole) {
        }

        self::assertSame('3', $this->onHand());
        self::assertSame([], $this->movements->all());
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

        self::assertSame([], $this->levels->forProduct($this->productId));
        self::assertSame([], $this->movements->all());
    }

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null): CountStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturn(new Warehouse($this->warehouseId, new WarehouseCode('WH-01'), 'Main', null));
        }
        $catalog = $this->createStub(ProductCatalog::class);
        $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));

        return new CountStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->movements, $this->clock, new ExcessReservations($this->reservations));
    }

    private function command(string $counted, ?string $note = null): CountStock
    {
        return new CountStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($counted), $note, UserId::generate());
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
}
