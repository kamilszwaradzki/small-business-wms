<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\DeleteWarehouse;
use App\Inventory\Application\DeleteWarehouseHandler;
use App\Inventory\Application\WarehouseHasMovements;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Unit\Inventory\Application\Fake\InMemoryStockMovementRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DeleteWarehouseHandlerTest extends TestCase
{
    private InMemoryStockMovementRepository $movements;

    protected function setUp(): void
    {
        $this->movements = new InMemoryStockMovementRepository();
    }

    public function testRemovesWarehouseWithoutMovements(): void
    {
        $warehouse = $this->warehouse();
        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn($warehouse);
        $warehouses->expects(self::once())->method('remove')->with(self::identicalTo($warehouse));

        (new DeleteWarehouseHandler($warehouses, $this->movements))(new DeleteWarehouse($warehouse->id()));
    }

    public function testKeepsWarehouseThatHasMovements(): void
    {
        $warehouse = $this->warehouse();
        $this->movements->add(StockMovement::receipt(
            StockMovementId::generate(),
            ProductId::generate(),
            $warehouse->id(),
            Quantity::fromString('1'),
            null,
            UserId::generate(),
            new DateTimeImmutable('2026-12-20 10:00:00'),
        ));
        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn($warehouse);
        $warehouses->expects(self::never())->method('remove');

        $this->expectException(WarehouseHasMovements::class);

        (new DeleteWarehouseHandler($warehouses, $this->movements))(new DeleteWarehouse($warehouse->id()));
    }

    public function testRejectsUnknownWarehouse(): void
    {
        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn(null);
        $warehouses->expects(self::never())->method('remove');

        $this->expectException(WarehouseNotFound::class);

        (new DeleteWarehouseHandler($warehouses, $this->movements))(new DeleteWarehouse(WarehouseId::generate()));
    }

    private function warehouse(): Warehouse
    {
        return new Warehouse(WarehouseId::generate(), new WarehouseCode('WH-01'), 'Main warehouse', null);
    }
}
