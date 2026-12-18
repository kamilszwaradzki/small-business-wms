<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\UpdateWarehouse;
use App\Inventory\Application\UpdateWarehouseHandler;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\InvalidName;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\WarehouseId;
use PHPUnit\Framework\TestCase;

final class UpdateWarehouseHandlerTest extends TestCase
{
    public function testRenamesAndMovesTheSameWarehouse(): void
    {
        $warehouse = $this->warehouse();

        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn($warehouse);
        $warehouses->expects(self::once())->method('save')->with(self::identicalTo($warehouse));

        (new UpdateWarehouseHandler($warehouses))(new UpdateWarehouse($warehouse->id(), 'Renamed', 'Leśna 2, Gniezno'));

        self::assertSame('Renamed', $warehouse->name());
        self::assertSame('Leśna 2, Gniezno', $warehouse->address());
        self::assertSame('WH-01', $warehouse->code()->value());
    }

    public function testEmptyAddressClearsIt(): void
    {
        $warehouse = $this->warehouse();

        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn($warehouse);
        $warehouses->expects(self::once())->method('save');

        (new UpdateWarehouseHandler($warehouses))(new UpdateWarehouse($warehouse->id(), 'Main warehouse', ''));

        self::assertNull($warehouse->address());
    }

    public function testRejectsUnknownWarehouse(): void
    {
        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn(null);
        $warehouses->expects(self::never())->method('save');

        $this->expectException(WarehouseNotFound::class);

        (new UpdateWarehouseHandler($warehouses))(new UpdateWarehouse(WarehouseId::generate(), 'Renamed', null));
    }

    public function testInvalidNameIsNotSaved(): void
    {
        $warehouse = $this->warehouse();

        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byId')->willReturn($warehouse);
        $warehouses->expects(self::never())->method('save');

        $this->expectException(InvalidName::class);

        (new UpdateWarehouseHandler($warehouses))(new UpdateWarehouse($warehouse->id(), ' ', null));
    }

    private function warehouse(): Warehouse
    {
        return new Warehouse(WarehouseId::generate(), new WarehouseCode('WH-01'), 'Main warehouse', 'Polna 1, Poznań');
    }
}
