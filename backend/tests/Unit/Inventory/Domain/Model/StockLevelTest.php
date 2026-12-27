<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\StockLevel;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
use LogicException;
use PHPUnit\Framework\TestCase;

final class StockLevelTest extends TestCase
{
    public function testStartsEmpty(): void
    {
        $productId = ProductId::generate();
        $warehouseId = WarehouseId::generate();

        $level = StockLevel::empty($productId, $warehouseId);

        self::assertTrue($level->productId()->equals($productId));
        self::assertTrue($level->warehouseId()->equals($warehouseId));
        self::assertTrue($level->onHand()->isZero());
        self::assertTrue($level->reserved()->isZero());
        self::assertTrue($level->available()->isZero());
    }

    public function testIncreasesAndDecreases(): void
    {
        $level = $this->level();

        $level->increase(Quantity::fromString('2.5'));
        $level->decrease(Quantity::fromString('1'));

        self::assertSame('1.5', $level->onHand()->toString());
    }

    public function testCanTakeEverythingOnHand(): void
    {
        $level = $this->level();
        $level->increase(Quantity::fromString('3'));

        $level->decrease(Quantity::fromString('3'));

        self::assertTrue($level->onHand()->isZero());
    }

    public function testRejectsTakingMoreThanOnHand(): void
    {
        $level = $this->level();
        $level->increase(Quantity::fromString('1'));

        try {
            $level->decrease(Quantity::fromString('1.001'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot take 1.001, only 1 available.', $e->getMessage());
        }

        self::assertSame('1', $level->onHand()->toString());
    }

    public function testRejectsTakingFromEmptyStock(): void
    {
        $this->expectException(InsufficientStock::class);

        $this->level()->decrease(Quantity::fromString('0.001'));
    }

    public function testReservingLowersAvailableButNotOnHand(): void
    {
        $level = $this->levelWith('5');

        $level->reserve(Quantity::fromString('3'));

        self::assertSame('5', $level->onHand()->toString());
        self::assertSame('3', $level->reserved()->toString());
        self::assertSame('2', $level->available()->toString());
    }

    public function testCanReserveEverythingAvailable(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('3'));

        $level->reserve(Quantity::fromString('2'));

        self::assertTrue($level->available()->isZero());
    }

    public function testRejectsReservingMoreThanAvailable(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('3'));

        try {
            $level->reserve(Quantity::fromString('2.001'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot reserve 2.001, only 2 available.', $e->getMessage());
        }

        self::assertSame('3', $level->reserved()->toString());
    }

    public function testTakingCannotReachReservedStock(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('3'));

        try {
            $level->decrease(Quantity::fromString('3'));
            self::fail('Expected InsufficientStock.');
        } catch (InsufficientStock $e) {
            self::assertSame('Cannot take 3, only 2 available.', $e->getMessage());
        }

        $level->decrease(Quantity::fromString('2'));

        self::assertSame('3', $level->onHand()->toString());
        self::assertSame('3', $level->reserved()->toString());
        self::assertTrue($level->available()->isZero());
    }

    public function testReleasingAReservationMakesStockAvailableAgain(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('3'));

        $level->releaseReservation(Quantity::fromString('3'));

        self::assertTrue($level->reserved()->isZero());
        self::assertSame('5', $level->available()->toString());
    }

    public function testRejectsReleasingMoreThanReserved(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('1'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('Cannot release 2, only 1 reserved.');

        $level->releaseReservation(Quantity::fromString('2'));
    }

    public function testFulfillingAReservationTakesItFromStock(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('3'));

        $level->fulfilReservation(Quantity::fromString('2'));

        self::assertSame('3', $level->onHand()->toString());
        self::assertSame('1', $level->reserved()->toString());
        self::assertSame('2', $level->available()->toString());
    }

    public function testRejectsFulfillingMoreThanReserved(): void
    {
        $level = $this->levelWith('5');
        $level->reserve(Quantity::fromString('1'));

        try {
            $level->fulfilReservation(Quantity::fromString('2'));
            self::fail('Expected LogicException.');
        } catch (LogicException $e) {
            self::assertSame('Cannot fulfil 2, only 1 reserved.', $e->getMessage());
        }

        self::assertSame('5', $level->onHand()->toString());
        self::assertSame('1', $level->reserved()->toString());
    }

    public function testWriteOffCanTakeReservedStock(): void
    {
        $level = $this->levelWith('10');
        $level->reserve(Quantity::fromString('8'));

        $level->writeOff(Quantity::fromString('5'));

        self::assertSame('5', $level->onHand()->toString());
        self::assertSame('8', $level->reserved()->toString());
        self::assertTrue($level->isOverReserved());
    }

    public function testIsNotOverReservedWhileReservationsFit(): void
    {
        $level = $this->levelWith('10');
        $level->reserve(Quantity::fromString('8'));

        $level->writeOff(Quantity::fromString('2'));

        self::assertFalse($level->isOverReserved());
    }

    public function testRejectsWritingOffMoreThanOnHand(): void
    {
        $level = $this->levelWith('3');

        $this->expectException(InsufficientStock::class);
        $this->expectExceptionMessageIs('Cannot write off 4, only 3 on hand.');

        $level->writeOff(Quantity::fromString('4'));
    }

    private function levelWith(string $onHand): StockLevel
    {
        $level = $this->level();
        $level->increase(Quantity::fromString($onHand));

        return $level;
    }

    private function level(): StockLevel
    {
        return StockLevel::empty(ProductId::generate(), WarehouseId::generate());
    }
}
