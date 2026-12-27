<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\FulfilReservation;
use App\Inventory\Application\FulfilReservationHandler;
use App\Inventory\Application\ReservationNotFound;
use App\Inventory\Domain\Event\ReservationFulfilled;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationAlreadyClosed;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockLevel;
use App\Inventory\Domain\Model\StockMovementId;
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

final class FulfilReservationHandlerTest extends TestCase
{
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private InMemoryStockLevelRepository $levels;
    private InMemoryReservationRepository $reservations;
    private InMemoryStockMovementRepository $movements;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->levels = new InMemoryStockLevelRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->movements = new InMemoryStockMovementRepository();
        $this->clock = new MockClock('2026-12-27 12:00:00');
    }

    public function testFulfilsReservationWithAnIssue(): void
    {
        $reservation = $this->givenReservation(onHand: '5', reserved: '3');
        $command = $this->command($reservation);

        $this->handler()($command);

        $level = $this->level();
        self::assertSame('2', $level->onHand()->toString());
        self::assertTrue($level->reserved()->isZero());

        $movements = $this->movements->all();
        self::assertCount(1, $movements);
        $movement = $movements[0];
        self::assertTrue($movement->id()->equals($command->movementId()));
        self::assertSame(MovementType::ISSUE, $movement->type());
        self::assertTrue($this->productId->equals($movement->productId()));
        self::assertTrue($this->warehouseId->equals($movement->from() ?? self::fail('No source warehouse.')));
        self::assertSame('3', $movement->quantity()->toString());
        self::assertSame('tms:ORD-7', $movement->reference()?->toString());
        self::assertTrue($movement->createdBy()->equals($command->fulfilledBy()));
        self::assertEquals($this->clock->now(), $movement->occurredAt());

        $stored = $this->reservations->byId($reservation->id()) ?? self::fail('Reservation not found.');
        self::assertSame(ReservationStatus::FULFILLED, $stored->status());
        self::assertEquals($this->clock->now(), $stored->closedAt());
        $events = $stored->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ReservationFulfilled::class, $events[0]);
    }

    public function testLeavesOtherReservationsOfTheSameStock(): void
    {
        $fulfilled = $this->givenReservation(onHand: '5', reserved: '3');
        $kept = $this->reserve('1');

        $this->handler()($this->command($fulfilled));

        $level = $this->level();
        self::assertSame('2', $level->onHand()->toString());
        self::assertSame('1', $level->reserved()->toString());
        self::assertTrue($kept->isActive());
    }

    public function testRejectsFulfillingReleasedReservation(): void
    {
        $reservation = $this->givenReservation(onHand: '5', reserved: '3');
        $reservation->release(new DateTimeImmutable('2026-12-27 11:00:00'));
        $level = $this->level();
        $level->releaseReservation(Quantity::fromString('3'));
        $this->levels->save($level);

        $this->expectException(ReservationAlreadyClosed::class);

        try {
            $this->handler()($this->command($reservation));
        } finally {
            self::assertSame('5', $this->level()->onHand()->toString());
            self::assertSame([], $this->movements->all());
        }
    }

    public function testRejectsFulfillingTwice(): void
    {
        $reservation = $this->givenReservation(onHand: '5', reserved: '3');
        $this->handler()($this->command($reservation));

        $this->expectException(ReservationAlreadyClosed::class);

        try {
            $this->handler()($this->command($reservation));
        } finally {
            self::assertSame('2', $this->level()->onHand()->toString());
            self::assertCount(1, $this->movements->all());
        }
    }

    public function testRejectsUnknownReservation(): void
    {
        $this->expectException(ReservationNotFound::class);

        try {
            $this->handler()(new FulfilReservation(ReservationId::generate(), StockMovementId::generate(), UserId::generate()));
        } finally {
            self::assertSame([], $this->movements->all());
        }
    }

    private function handler(): FulfilReservationHandler
    {
        return new FulfilReservationHandler($this->reservations, $this->levels, $this->movements, $this->clock);
    }

    private function command(Reservation $reservation): FulfilReservation
    {
        return new FulfilReservation($reservation->id(), StockMovementId::generate(), UserId::generate());
    }

    private function givenReservation(string $onHand, string $reserved): Reservation
    {
        $level = $this->levels->lockOrCreate($this->productId, $this->warehouseId);
        $level->increase(Quantity::fromString($onHand));
        $this->levels->save($level);

        return $this->reserve($reserved);
    }

    private function reserve(string $quantity): Reservation
    {
        $level = $this->level();
        $level->reserve(Quantity::fromString($quantity));
        $this->levels->save($level);

        $reservation = Reservation::reserve(ReservationId::generate(), $this->productId, $this->warehouseId, Quantity::fromString($quantity), new ExternalReference('tms', 'ORD-7'), UserId::generate(), new DateTimeImmutable('2026-12-27 10:00:00'));
        $reservation->releaseEvents();
        $this->reservations->add($reservation);

        return $reservation;
    }

    private function level(): StockLevel
    {
        return $this->levels->lockOrCreate($this->productId, $this->warehouseId);
    }
}
