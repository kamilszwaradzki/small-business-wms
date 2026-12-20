<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Fake;

use App\Inventory\Domain\Model\StockLevel;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Override;

final class InMemoryStockLevelRepository implements StockLevelRepository
{
    /** @var array<string, StockLevel> */
    private array $levels = [];

    /** @var list<WarehouseId> */
    private array $locked = [];

    #[Override]
    public function lockOrCreate(ProductId $productId, WarehouseId $warehouseId): StockLevel
    {
        $this->locked[] = $warehouseId;

        return $this->levels[self::key($productId, $warehouseId)] ?? StockLevel::empty($productId, $warehouseId);
    }

    #[Override]
    public function save(StockLevel $level): void
    {
        $this->levels[self::key($level->productId(), $level->warehouseId())] = $level;
    }

    #[Override]
    public function forProduct(ProductId $productId): array
    {
        return array_values(array_filter(
            $this->levels,
            static fn (StockLevel $level): bool => $level->productId()->equals($productId),
        ));
    }

    #[Override]
    public function inStock(): array
    {
        return array_values(array_filter(
            $this->levels,
            static fn (StockLevel $level): bool => !$level->onHand()->isZero(),
        ));
    }

    /** @return list<WarehouseId> warehouses in the order their levels were locked */
    public function lockedWarehouses(): array
    {
        return $this->locked;
    }

    private static function key(ProductId $productId, WarehouseId $warehouseId): string
    {
        return $productId.'/'.$warehouseId;
    }
}
