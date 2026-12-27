<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\ReleaseReservation;
use App\Inventory\Application\ReleaseReservationHandler;
use App\Inventory\Application\ReservationNotFound;
use App\Inventory\Domain\Event\ReservationReleased;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationAlreadyClosed;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockLevel;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryReservationRepository;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockLevelRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ReleaseReservationHandlerTest extends TestCase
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
        $this->clock = new MockClock('2026-12-27 12:00:00');
    }

    public function testReleasesReservedStock(): void
    {
        $reservation = $this->givenReservation(onHand: '5', reserved: '3');

        $this->handler()(new ReleaseReservation($reservation->id()));

        $level = $this->level();
        self::assertSame('5', $level->onHand()->toString());
        self::assertTrue($level->reserved()->isZero());
        self::assertSame('5', $level->available()->toString());

        $stored = $this->reservations->byId($reservation->id()) ?? self::fail('Reservation not found.');
        self::assertSame(ReservationStatus::RELEASED, $stored->status());
        self::assertEquals($this->clock->now(), $stored->closedAt());

        $events = $stored->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ReservationReleased::class, $events[0]);
    }

    public function testKeepsOtherReservationsOfTheSameStock(): void
    {
        $released = $this->givenReservation(onHand: '5', reserved: '3');
        $kept = $this->reserve('1');

        $this->handler()(new ReleaseReservation($released->id()));

        self::assertSame('1', $this->level()->reserved()->toString());
        self::assertTrue($kept->isActive());
    }

    public function testRejectsReleasingTwice(): void
    {
        $reservation = $this->givenReservation(onHand: '5', reserved: '3');
        $this->reserve('1');
        $this->handler()(new ReleaseReservation($reservation->id()));

        $this->expectException(ReservationAlreadyClosed::class);

        try {
            $this->handler()(new ReleaseReservation($reservation->id()));
        } finally {
            self::assertSame('1', $this->level()->reserved()->toString());
        }
    }

    public function testRejectsUnknownReservation(): void
    {
        $this->expectException(ReservationNotFound::class);

        $this->handler()(new ReleaseReservation(ReservationId::generate()));
    }

    private function handler(): ReleaseReservationHandler
    {
        return new ReleaseReservationHandler($this->reservations, $this->levels, $this->clock);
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
