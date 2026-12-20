<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Event\StockAdjusted;
use App\Inventory\Domain\Event\StockIssued;
use App\Inventory\Domain\Event\StockReceived;
use App\Inventory\Domain\Event\StockTransferred;
use App\Inventory\Domain\Model\InvalidMovement;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StockMovementTest extends TestCase
{
    private StockMovementId $id;
    private ProductId $productId;
    private WarehouseId $warehouseA;
    private WarehouseId $warehouseB;
    private UserId $userId;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->id = StockMovementId::generate();
        $this->productId = ProductId::generate();
        $this->warehouseA = WarehouseId::generate();
        $this->warehouseB = WarehouseId::generate();
        $this->userId = UserId::generate();
        $this->now = new DateTimeImmutable('2026-12-20 10:00:00');
    }

    public function testReceipt(): void
    {
        $reference = new ExternalReference('tms', 'SHP-1');

        $movement = StockMovement::receipt($this->id, $this->productId, $this->warehouseA, Quantity::fromString('2.5'), $reference, $this->userId, $this->now);

        self::assertSame(MovementType::RECEIPT, $movement->type());
        self::assertNull($movement->from());
        self::assertTrue($this->warehouseA->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertSame('2.5', $movement->quantity()->toString());
        self::assertSame($reference, $movement->reference());
        self::assertNull($movement->reason());
        $this->assertCommonFields($movement);

        $event = $this->singleEvent($movement, StockReceived::class);
        self::assertTrue($event->movementId->equals($this->id));
        self::assertTrue($event->productId->equals($this->productId));
        self::assertTrue($event->warehouseId->equals($this->warehouseA));
        self::assertSame('2.5', $event->quantity->toString());
        self::assertSame($reference, $event->reference);
        self::assertEquals($this->now, $event->occurredAt());
    }

    public function testIssue(): void
    {
        $movement = StockMovement::issue($this->id, $this->productId, $this->warehouseA, Quantity::fromString('1'), null, $this->userId, $this->now);

        self::assertSame(MovementType::ISSUE, $movement->type());
        self::assertTrue($this->warehouseA->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertNull($movement->to());
        self::assertNull($movement->reference());
        self::assertNull($movement->reason());
        $this->assertCommonFields($movement);

        $event = $this->singleEvent($movement, StockIssued::class);
        self::assertTrue($event->movementId->equals($this->id));
        self::assertTrue($event->warehouseId->equals($this->warehouseA));
        self::assertSame('1', $event->quantity->toString());
        self::assertNull($event->reference);
    }

    public function testTransfer(): void
    {
        $movement = StockMovement::transfer($this->id, $this->productId, $this->warehouseA, $this->warehouseB, Quantity::fromString('4'), null, $this->userId, $this->now);

        self::assertSame(MovementType::TRANSFER, $movement->type());
        self::assertTrue($this->warehouseA->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertTrue($this->warehouseB->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertNull($movement->reason());
        $this->assertCommonFields($movement);

        $event = $this->singleEvent($movement, StockTransferred::class);
        self::assertTrue($event->fromWarehouseId->equals($this->warehouseA));
        self::assertTrue($event->toWarehouseId->equals($this->warehouseB));
        self::assertSame('4', $event->quantity->toString());
    }

    public function testRejectsTransferToSameWarehouse(): void
    {
        $this->expectException(InvalidMovement::class);
        $this->expectExceptionMessageIs('Transfer needs two different warehouses.');

        StockMovement::transfer($this->id, $this->productId, $this->warehouseA, $this->warehouseA, Quantity::fromString('1'), null, $this->userId, $this->now);
    }

    public function testAdjustUp(): void
    {
        $movement = StockMovement::adjustUp($this->id, $this->productId, $this->warehouseA, Quantity::fromString('2'), '  found in stocktake ', $this->userId, $this->now);

        self::assertSame(MovementType::ADJUSTMENT, $movement->type());
        self::assertNull($movement->from());
        self::assertTrue($this->warehouseA->equals($movement->to() ?? self::fail('No target warehouse.')));
        self::assertNull($movement->reference());
        self::assertSame('found in stocktake', $movement->reason());
        $this->assertCommonFields($movement);

        $event = $this->singleEvent($movement, StockAdjusted::class);
        self::assertTrue($event->warehouseId->equals($this->warehouseA));
        self::assertTrue($event->increase);
        self::assertSame('found in stocktake', $event->reason);
        self::assertSame('2', $event->quantity->toString());
    }

    public function testAdjustDown(): void
    {
        $movement = StockMovement::adjustDown($this->id, $this->productId, $this->warehouseA, Quantity::fromString('0.5'), 'broken box', $this->userId, $this->now);

        self::assertSame(MovementType::ADJUSTMENT, $movement->type());
        self::assertTrue($this->warehouseA->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertNull($movement->to());
        self::assertSame('broken box', $movement->reason());
        $this->assertCommonFields($movement);

        $event = $this->singleEvent($movement, StockAdjusted::class);
        self::assertTrue($event->warehouseId->equals($this->warehouseA));
        self::assertFalse($event->increase);
        self::assertSame('broken box', $event->reason);
        self::assertSame('0.5', $event->quantity->toString());
    }

    public function testAcceptsReasonOf255Characters(): void
    {
        $reason = str_repeat('ą', 255);

        $movement = StockMovement::adjustDown($this->id, $this->productId, $this->warehouseA, Quantity::fromString('1'), $reason, $this->userId, $this->now);

        self::assertSame($reason, $movement->reason());
    }

    #[DataProvider('invalidReasons')]
    public function testRejectsInvalidReason(string $reason, string $message): void
    {
        $this->expectException(InvalidMovement::class);
        $this->expectExceptionMessageIs($message);

        StockMovement::adjustUp($this->id, $this->productId, $this->warehouseA, Quantity::fromString('1'), $reason, $this->userId, $this->now);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidReasons(): iterable
    {
        yield 'empty' => ['', 'Adjustment needs a reason.'];
        yield 'blank' => ["   \t", 'Adjustment needs a reason.'];
        yield 'too long' => [str_repeat('a', 256), 'Reason must have at most 255 characters.'];
    }

    /** @param 'receipt'|'issue'|'transfer'|'adjustUp'|'adjustDown' $factory */
    #[DataProvider('factories')]
    public function testRejectsZeroQuantity(string $factory): void
    {
        $this->expectException(InvalidMovement::class);
        $this->expectExceptionMessageIs('Movement quantity must be greater than zero.');

        $zero = Quantity::zero();
        match ($factory) {
            'receipt' => StockMovement::receipt($this->id, $this->productId, $this->warehouseA, $zero, null, $this->userId, $this->now),
            'issue' => StockMovement::issue($this->id, $this->productId, $this->warehouseA, $zero, null, $this->userId, $this->now),
            'transfer' => StockMovement::transfer($this->id, $this->productId, $this->warehouseA, $this->warehouseB, $zero, null, $this->userId, $this->now),
            'adjustUp' => StockMovement::adjustUp($this->id, $this->productId, $this->warehouseA, $zero, 'reason', $this->userId, $this->now),
            'adjustDown' => StockMovement::adjustDown($this->id, $this->productId, $this->warehouseA, $zero, 'reason', $this->userId, $this->now),
        };
    }

    /** @return iterable<string, array{'receipt'|'issue'|'transfer'|'adjustUp'|'adjustDown'}> */
    public static function factories(): iterable
    {
        yield 'receipt' => ['receipt'];
        yield 'issue' => ['issue'];
        yield 'transfer' => ['transfer'];
        yield 'adjust up' => ['adjustUp'];
        yield 'adjust down' => ['adjustDown'];
    }

    public function testReleasesEventsOnlyOnce(): void
    {
        $movement = StockMovement::receipt($this->id, $this->productId, $this->warehouseA, Quantity::fromString('1'), null, $this->userId, $this->now);

        self::assertCount(1, $movement->releaseEvents());
        self::assertSame([], $movement->releaseEvents());
    }

    private function assertCommonFields(StockMovement $movement): void
    {
        self::assertTrue($movement->id()->equals($this->id));
        self::assertTrue($movement->productId()->equals($this->productId));
        self::assertTrue($movement->createdBy()->equals($this->userId));
        self::assertEquals($this->now, $movement->occurredAt());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function singleEvent(StockMovement $movement, string $class): object
    {
        $events = $movement->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf($class, $events[0]);

        return $events[0];
    }
}
