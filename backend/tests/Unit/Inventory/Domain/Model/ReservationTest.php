<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Event\ReservationFulfilled;
use App\Inventory\Domain\Event\ReservationReleased;
use App\Inventory\Domain\Event\StockReserved;
use App\Inventory\Domain\Model\InvalidReservation;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationAlreadyClosed;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReservationTest extends TestCase
{
    private ReservationId $id;
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private ExternalReference $reference;
    private UserId $userId;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->id = ReservationId::generate();
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->reference = new ExternalReference('tms', 'ORD-1');
        $this->userId = UserId::generate();
        $this->now = new DateTimeImmutable('2026-12-24 10:00:00');
    }

    public function testReserve(): void
    {
        $reservation = $this->reservation('2.5');

        self::assertTrue($reservation->id()->equals($this->id));
        self::assertTrue($reservation->productId()->equals($this->productId));
        self::assertTrue($reservation->warehouseId()->equals($this->warehouseId));
        self::assertSame('2.5', $reservation->quantity()->toString());
        self::assertSame($this->reference, $reservation->reference());
        self::assertSame(ReservationStatus::ACTIVE, $reservation->status());
        self::assertTrue($reservation->isActive());
        self::assertEquals($this->now, $reservation->createdAt());
        self::assertTrue($reservation->createdBy()->equals($this->userId));
        self::assertNull($reservation->closedAt());

        $event = $this->singleEvent($reservation, StockReserved::class);
        self::assertTrue($event->reservationId->equals($this->id));
        self::assertTrue($event->productId->equals($this->productId));
        self::assertTrue($event->warehouseId->equals($this->warehouseId));
        self::assertSame('2.5', $event->quantity->toString());
        self::assertSame($this->reference, $event->reference);
        self::assertEquals($this->now, $event->occurredAt());
    }

    public function testRejectsZeroQuantity(): void
    {
        $this->expectException(InvalidReservation::class);

        $this->reservation('0');
    }

    public function testRelease(): void
    {
        $reservation = $this->reservation('3');
        $reservation->releaseEvents();
        $at = $this->now->modify('+1 hour');

        $reservation->release($at);

        self::assertSame(ReservationStatus::RELEASED, $reservation->status());
        self::assertFalse($reservation->isActive());
        self::assertEquals($at, $reservation->closedAt());

        $event = $this->singleEvent($reservation, ReservationReleased::class);
        self::assertTrue($event->reservationId->equals($this->id));
        self::assertTrue($event->productId->equals($this->productId));
        self::assertTrue($event->warehouseId->equals($this->warehouseId));
        self::assertSame('3', $event->quantity->toString());
        self::assertEquals($at, $event->occurredAt());
    }

    public function testFulfil(): void
    {
        $reservation = $this->reservation('3');
        $reservation->releaseEvents();
        $at = $this->now->modify('+1 hour');

        $reservation->fulfil($at);

        self::assertSame(ReservationStatus::FULFILLED, $reservation->status());
        self::assertFalse($reservation->isActive());
        self::assertEquals($at, $reservation->closedAt());

        $event = $this->singleEvent($reservation, ReservationFulfilled::class);
        self::assertTrue($event->reservationId->equals($this->id));
        self::assertSame('3', $event->quantity->toString());
        self::assertSame($this->reference, $event->reference);
        self::assertEquals($at, $event->occurredAt());
    }

    /** @return iterable<string, array{string, string, ReservationStatus}> */
    public static function closedTransitions(): iterable
    {
        yield 'release after release' => ['release', 'release', ReservationStatus::RELEASED];
        yield 'fulfil after release' => ['release', 'fulfil', ReservationStatus::RELEASED];
        yield 'release after fulfil' => ['fulfil', 'release', ReservationStatus::FULFILLED];
        yield 'fulfil after fulfil' => ['fulfil', 'fulfil', ReservationStatus::FULFILLED];
    }

    #[DataProvider('closedTransitions')]
    public function testClosedReservationCannotChange(string $close, string $then, ReservationStatus $status): void
    {
        $reservation = $this->reservation('1');
        $closedAt = $this->now->modify('+1 hour');
        $reservation->{$close}($closedAt);
        $reservation->releaseEvents();

        try {
            $reservation->{$then}($this->now->modify('+2 hours'));
            self::fail('A closed reservation changed.');
        } catch (ReservationAlreadyClosed $e) {
            self::assertStringContainsString('already '.$status->value, $e->getMessage());
        }

        self::assertSame($status, $reservation->status());
        self::assertEquals($closedAt, $reservation->closedAt());
        self::assertSame([], $reservation->releaseEvents());
    }

    private function reservation(string $quantity): Reservation
    {
        return Reservation::reserve($this->id, $this->productId, $this->warehouseId, Quantity::fromString($quantity), $this->reference, $this->userId, $this->now);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function singleEvent(Reservation $reservation, string $class): object
    {
        $events = $reservation->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf($class, $events[0]);

        return $events[0];
    }
}
