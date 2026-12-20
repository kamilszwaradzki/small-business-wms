<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Fake;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Override;

final class InMemoryStockMovementRepository implements StockMovementRepository
{
    /** @var list<StockMovement> */
    private array $movements = [];

    #[Override]
    public function add(StockMovement $movement): void
    {
        $this->movements[] = $movement;
    }

    #[Override]
    public function forProduct(ProductId $productId, ?int $limit = null, int $offset = 0): array
    {
        $found = array_values(array_filter(
            $this->movements,
            static fn (StockMovement $movement): bool => $movement->productId()->equals($productId),
        ));
        usort($found, static fn (StockMovement $a, StockMovement $b): int => [$b->occurredAt(), (string) $b->id()] <=> [$a->occurredAt(), (string) $a->id()]);

        return \array_slice($found, $offset, $limit);
    }

    #[Override]
    public function existsForWarehouse(WarehouseId $warehouseId): bool
    {
        foreach ($this->movements as $movement) {
            if ($movement->from()?->equals($warehouseId) || $movement->to()?->equals($warehouseId)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<StockMovement> */
    public function all(): array
    {
        return $this->movements;
    }
}
