<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineReservationRepository;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\TransactionRequiredException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineReservationRepositoryTest extends KernelTestCase
{
    use SeedsProductsAndWarehouses;

    private ReservationRepository $reservations;
    private EntityManagerInterface $entityManager;

    private function entityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->reservations = new DoctrineReservationRepository($this->entityManager);
    }

    public function testStoresReservation(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $userId = UserId::generate();
        $reservation = Reservation::reserve(ReservationId::generate(), $productId, $warehouseId, Quantity::fromString('2.5'), new ExternalReference('tms', 'ORD:1'), $userId, new DateTimeImmutable('2026-12-24 10:00:00+01:00'));

        $this->reservations->add($reservation);
        $this->entityManager->clear();

        $found = $this->reservations->byId($reservation->id()) ?? self::fail('Reservation not found.');
        self::assertTrue($found->productId()->equals($productId));
        self::assertTrue($found->warehouseId()->equals($warehouseId));
        self::assertSame('2.5', $found->quantity()->toString());
        self::assertSame('tms', $found->reference()->system());
        self::assertSame('ORD:1', $found->reference()->id());
        self::assertSame(ReservationStatus::ACTIVE, $found->status());
        self::assertTrue($found->createdBy()->equals($userId));
        self::assertSame($reservation->createdAt()->getTimestamp(), $found->createdAt()->getTimestamp());
        self::assertNull($found->closedAt());
    }

    public function testReturnsNullForUnknownId(): void
    {
        self::assertNull($this->reservations->byId(ReservationId::generate()));
    }

    public function testSavesClosedReservation(): void
    {
        $reservation = $this->reserve($this->givenProduct(), $this->givenWarehouse(), '2026-12-24 10:00:00');
        $this->reservations->add($reservation);
        $closedAt = new DateTimeImmutable('2026-12-24 12:00:00+01:00');

        $reservation->release($closedAt);
        $this->reservations->save($reservation);
        $this->entityManager->clear();

        $found = $this->reservations->byId($reservation->id()) ?? self::fail('Reservation not found.');
        self::assertSame(ReservationStatus::RELEASED, $found->status());
        self::assertSame($closedAt->getTimestamp(), $found->closedAt()?->getTimestamp());
    }

    public function testListsAllActiveReservationsOldestFirst(): void
    {
        $warehouseId = $this->givenWarehouse();
        $newer = $this->reserve($this->givenProduct(), $warehouseId, '2026-12-24 11:00:00');
        $older = $this->reserve($this->givenProduct(), $this->givenWarehouse(), '2026-12-24 09:00:00');
        $released = $this->reserve($this->givenProduct(), $warehouseId, '2026-12-24 08:00:00');
        $released->release(new DateTimeImmutable('2026-12-24 08:30:00'));
        foreach ([$newer, $older, $released] as $reservation) {
            $this->reservations->add($reservation);
        }
        $this->entityManager->clear();

        $found = $this->reservations->active();

        self::assertSame([(string) $older->id(), (string) $newer->id()], array_map(static fn (Reservation $r): string => (string) $r->id(), $found));
    }

    public function testListsActiveReservationsOfProductOldestFirst(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $newer = $this->reserve($productId, $warehouseId, '2026-12-24 11:00:00');
        $older = $this->reserve($productId, $warehouseId, '2026-12-24 09:00:00');
        $fulfilled = $this->reserve($productId, $warehouseId, '2026-12-24 08:00:00');
        $fulfilled->fulfil(new DateTimeImmutable('2026-12-24 08:30:00'));
        foreach ([$newer, $older, $fulfilled, $this->reserve($this->givenProduct(), $warehouseId, '2026-12-24 10:00:00')] as $reservation) {
            $this->reservations->add($reservation);
        }
        $this->entityManager->clear();

        $found = $this->reservations->activeForProduct($productId);

        self::assertSame([(string) $older->id(), (string) $newer->id()], array_map(static fn (Reservation $r): string => (string) $r->id(), $found));
    }

    public function testLocksReservationInsideTransaction(): void
    {
        $reservation = $this->reserve($this->givenProduct(), $this->givenWarehouse(), '2026-12-24 10:00:00');
        $this->reservations->add($reservation);
        $this->entityManager->clear();

        $this->entityManager->beginTransaction();
        try {
            $locked = $this->reservations->lock($reservation->id()) ?? self::fail('Reservation not found.');
            self::assertTrue($locked->id()->equals($reservation->id()));
            self::assertNull($this->reservations->lock(ReservationId::generate()));
        } finally {
            $this->entityManager->rollback();
        }
    }

    public function testLockReadsTheStoredRowOverALoadedOne(): void
    {
        $reservation = $this->reserve($this->givenProduct(), $this->givenWarehouse(), '2026-12-24 10:00:00');
        $this->reservations->add($reservation);
        // Another request closed it after this one had loaded it.
        $this->entityManager->getConnection()->executeStatement("UPDATE inventory_reservations SET status = 'released', closed_at = NOW() WHERE id = :id", ['id' => (string) $reservation->id()]);

        $this->entityManager->beginTransaction();
        try {
            $locked = $this->reservations->lock($reservation->id()) ?? self::fail('Reservation not found.');
            self::assertSame(ReservationStatus::RELEASED, $locked->status());
        } finally {
            $this->entityManager->rollback();
        }
    }

    public function testListsActiveReservationsInOneWarehouse(): void
    {
        $productId = $this->givenProduct();
        $warehouseId = $this->givenWarehouse();
        $newer = $this->reserve($productId, $warehouseId, '2026-12-24 11:00:00');
        $older = $this->reserve($productId, $warehouseId, '2026-12-24 09:00:00');
        $released = $this->reserve($productId, $warehouseId, '2026-12-24 08:00:00');
        $released->release(new DateTimeImmutable('2026-12-24 08:30:00'));
        foreach ([$newer, $older, $released, $this->reserve($productId, $this->givenWarehouse(), '2026-12-24 10:00:00')] as $reservation) {
            $this->reservations->add($reservation);
        }
        $this->entityManager->clear();

        $found = $this->reservations->activeIn($productId, $warehouseId);

        self::assertSame([(string) $older->id(), (string) $newer->id()], array_map(static fn (Reservation $r): string => (string) $r->id(), $found));
    }

    public function testLockRequiresOpenTransaction(): void
    {
        $this->expectException(TransactionRequiredException::class);

        $this->reservations->lock(ReservationId::generate());
    }

    public function testDatabaseRejectsReservationOfUnknownProduct(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->reservations->add($this->reserve(ProductId::generate(), $this->givenWarehouse(), '2026-12-24 10:00:00'));
    }

    public function testDatabaseRejectsReservationInUnknownWarehouse(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->reservations->add($this->reserve($this->givenProduct(), WarehouseId::generate(), '2026-12-24 10:00:00'));
    }

    public function testDatabaseRejectsActiveReservationWithCloseTime(): void
    {
        $reservation = $this->reserve($this->givenProduct(), $this->givenWarehouse(), '2026-12-24 10:00:00');
        $this->reservations->add($reservation);

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('chk_inventory_reservations_closed');

        $this->entityManager->getConnection()->executeStatement('UPDATE inventory_reservations SET closed_at = NOW() WHERE id = :id', ['id' => (string) $reservation->id()]);
    }

    private function reserve(ProductId $productId, WarehouseId $warehouseId, string $at): Reservation
    {
        return Reservation::reserve(ReservationId::generate(), $productId, $warehouseId, Quantity::fromString('1'), new ExternalReference('manual', 'ORD-1'), UserId::generate(), new DateTimeImmutable($at));
    }
}
