<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\MovementGuard;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\TransferStock;
use App\Inventory\Application\TransferStockHandler;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Event\StockTransferred;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\InvalidMovement;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class TransferStockHandlerTest extends TestCase
{
    private const LOWER_ID = '00000000-0000-7000-8000-000000000001';
    private const HIGHER_ID = '00000000-0000-7000-8000-000000000002';

    private ProductId $productId;
    private WarehouseId $from;
    private WarehouseId $to;
    private InMemoryStockLevelRepository $levels;
    private InMemoryStockMovementRepository $movements;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->productId = ProductId::generate();
        $this->from = WarehouseId::fromString(self::LOWER_ID);
        $this->to = WarehouseId::fromString(self::HIGHER_ID);
        $this->levels = new InMemoryStockLevelRepository();
        $this->movements = new InMemoryStockMovementRepository();
        $this->clock = new MockClock('2026-12-20 10:00:00');
    }

    #[DataProvider('directions')]
    public function testTransfersStock(string $fromId, string $toId): void
    {
        $this->from = WarehouseId::fromString($fromId);
        $this->to = WarehouseId::fromString($toId);
        $this->stockOnHand($this->from, '5');
        $command = $this->command('2', new ExternalReference('tms', 'TRF-3'));

        $this->handler(wholeUnitsOnly: true)($command);

        self::assertSame('3', $this->onHand($this->from));
        self::assertSame('2', $this->onHand($this->to));

        $movements = $this->movements->all();
        self::assertCount(1, $movements);
        $movement = $movements[0];
        self::assertTrue($movement->id()->equals($command->id()));
        self::assertSame(MovementType::TRANSFER, $movement->type());
        self::assertTrue($this->from->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertTrue($this->to->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertSame('2', $movement->quantity()->toString());
        self::assertSame('tms:TRF-3', $movement->reference()?->toString());
        self::assertTrue($movement->createdBy()->equals($command->transferredBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());

        $events = $movement->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(StockTransferred::class, $events[0]);
        self::assertTrue($events[0]->fromWarehouseId->equals($this->from));
        self::assertTrue($events[0]->toWarehouseId->equals($this->to));
    }

    #[DataProvider('directions')]
    public function testLocksLowerWarehouseIdFirst(string $fromId, string $toId): void
    {
        $this->from = WarehouseId::fromString($fromId);
        $this->to = WarehouseId::fromString($toId);
        $this->stockOnHand($this->from, '1');
        $lockedBefore = \count($this->levels->lockedWarehouses());

        $this->handler(wholeUnitsOnly: false)($this->command('1'));

        $locked = array_map(
            static fn (WarehouseId $id): string => (string) $id,
            \array_slice($this->levels->lockedWarehouses(), $lockedBefore),
        );
        self::assertSame([self::LOWER_ID, self::HIGHER_ID], $locked);
    }

    /** @return iterable<string, array{string, string}> */
    public static function directions(): iterable
    {
        yield 'to a warehouse with higher id' => [self::LOWER_ID, self::HIGHER_ID];
        yield 'to a warehouse with lower id' => [self::HIGHER_ID, self::LOWER_ID];
    }

    public function testAddsToStockAlreadyInTarget(): void
    {
        $this->stockOnHand($this->from, '5');
        $this->stockOnHand($this->to, '1');

        $this->handler(wholeUnitsOnly: false)($this->command('2'));

        self::assertSame('3', $this->onHand($this->from));
        self::assertSame('3', $this->onHand($this->to));
    }

    public function testRejectsTransferringMoreThanOnHand(): void
    {
        $this->stockOnHand($this->from, '1');
        $this->stockOnHand($this->to, '4');

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('2'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock) {
        }

        self::assertSame('1', $this->onHand($this->from));
        self::assertSame('4', $this->onHand($this->to));
        self::assertSame([], $this->movements->all());
    }

    public function testRejectsTransferToSameWarehouse(): void
    {
        $this->stockOnHand($this->from, '5');
        $this->to = $this->from;

        try {
            $this->handler(wholeUnitsOnly: false)($this->command('1'));
            self::fail('Expected InvalidMovement.');
        } catch (InvalidMovement) {
        }

        self::assertSame('5', $this->onHand($this->from));
        self::assertSame([], $this->movements->all());
    }

    public function testRejectsFractionForCountedProduct(): void
    {
        $this->stockOnHand($this->from, '5');

        try {
            $this->handler(wholeUnitsOnly: true)($this->command('0.5'));
            self::fail('Expected QuantityMustBeWhole.');
        } catch (QuantityMustBeWhole) {
        }

        $this->assertNothingMoved();
    }

    #[DataProvider('missingWarehouses')]
    public function testRejectsUnknownWarehouse(string $missing): void
    {
        $this->stockOnHand($this->from, '5');
        $missingId = 'from' === $missing ? $this->from : $this->to;
        $warehouses = $this->createStub(WarehouseRepository::class);
        $warehouses->method('byId')->willReturnCallback(
            static fn (WarehouseId $id): ?Warehouse => $id->equals($missingId) ? null : new Warehouse($id, new WarehouseCode('WH-01'), 'Main', null),
        );

        try {
            $this->handler(wholeUnitsOnly: false, warehouses: $warehouses)($this->command('1'));
            self::fail('Expected WarehouseNotFound.');
        } catch (WarehouseNotFound) {
        }

        $this->assertNothingMoved();
    }

    /** @return iterable<string, array{string}> */
    public static function missingWarehouses(): iterable
    {
        yield 'source' => ['from'];
        yield 'target' => ['to'];
    }

    public function testRejectsUnknownProduct(): void
    {
        $this->stockOnHand($this->from, '5');
        $catalog = $this->createStub(ProductCatalog::class);
        $catalog->method('find')->willReturn(null);

        try {
            $this->handler(wholeUnitsOnly: false, catalog: $catalog)($this->command('1'));
            self::fail('Expected ProductNotFound.');
        } catch (ProductNotFound) {
        }

        $this->assertNothingMoved();
    }

    private function handler(bool $wholeUnitsOnly, ?WarehouseRepository $warehouses = null, ?ProductCatalog $catalog = null): TransferStockHandler
    {
        if (null === $warehouses) {
            $warehouses = $this->createStub(WarehouseRepository::class);
            $warehouses->method('byId')->willReturnCallback(
                static fn (WarehouseId $id): Warehouse => new Warehouse($id, new WarehouseCode('WH-01'), 'Main', null),
            );
        }
        if (null === $catalog) {
            $catalog = $this->createStub(ProductCatalog::class);
            $catalog->method('find')->willReturn(new CatalogProduct($this->productId, $wholeUnitsOnly, 'SKU-1', 'Product', $wholeUnitsOnly ? 'pcs' : 'kg'));
        }

        return new TransferStockHandler(new MovementGuard($warehouses, $catalog), $this->levels, $this->movements, $this->clock);
    }

    private function command(string $quantity, ?ExternalReference $reference = null): TransferStock
    {
        return new TransferStock(StockMovementId::generate(), $this->productId, $this->from, $this->to, Quantity::fromString($quantity), $reference, UserId::generate());
    }

    private function stockOnHand(WarehouseId $warehouseId, string $quantity): void
    {
        $level = $this->levels->lockOrCreate($this->productId, $warehouseId);
        $level->increase(Quantity::fromString($quantity));
        $this->levels->save($level);
    }

    private function onHand(WarehouseId $warehouseId): string
    {
        return $this->levels->lockOrCreate($this->productId, $warehouseId)->onHand()->toString();
    }

    private function assertNothingMoved(): void
    {
        self::assertSame('5', $this->onHand($this->from));
        self::assertSame('0', $this->onHand($this->to));
        self::assertSame([], $this->movements->all());
    }
}
