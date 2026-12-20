<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\StockLevel;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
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
            self::assertSame('Cannot take 1.001, only 1 on hand.', $e->getMessage());
        }

        self::assertSame('1', $level->onHand()->toString());
    }

    public function testRejectsTakingFromEmptyStock(): void
    {
        $this->expectException(InsufficientStock::class);

        $this->level()->decrease(Quantity::fromString('0.001'));
    }

    private function level(): StockLevel
    {
        return StockLevel::empty(ProductId::generate(), WarehouseId::generate());
    }
}
