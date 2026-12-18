<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application;

use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\CreateWarehouseHandler;
use App\Inventory\Application\WarehouseCodeTaken;
use App\Inventory\Domain\Model\InvalidName;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\WarehouseId;
use PHPUnit\Framework\TestCase;

final class CreateWarehouseHandlerTest extends TestCase
{
    public function testSavesWarehouseFromCommand(): void
    {
        $command = $this->command('Main warehouse', 'Polna 1, Poznań');

        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byCode')->willReturn(null);
        $warehouses
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (Warehouse $warehouse) use ($command): bool {
                self::assertTrue($warehouse->id()->equals($command->id()));
                self::assertSame('WH-01', $warehouse->code()->value());
                self::assertSame('Main warehouse', $warehouse->name());
                self::assertSame('Polna 1, Poznań', $warehouse->address());

                return true;
            }));

        (new CreateWarehouseHandler($warehouses))($command);
    }

    public function testRejectsTakenCode(): void
    {
        $existing = new Warehouse(WarehouseId::generate(), new WarehouseCode('WH-01'), 'Existing', null);

        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses
            ->expects(self::once())
            ->method('byCode')
            ->with(self::callback(static fn (WarehouseCode $code): bool => 'WH-01' === $code->value()))
            ->willReturn($existing);
        $warehouses->expects(self::never())->method('save');

        $this->expectException(WarehouseCodeTaken::class);
        $this->expectExceptionMessageIs('Warehouse code "WH-01" is already taken.');

        (new CreateWarehouseHandler($warehouses))($this->command('Main warehouse', null));
    }

    public function testDomainErrorIsNotSwallowed(): void
    {
        $warehouses = $this->createMock(WarehouseRepository::class);
        $warehouses->method('byCode')->willReturn(null);
        $warehouses->expects(self::never())->method('save');

        $this->expectException(InvalidName::class);

        (new CreateWarehouseHandler($warehouses))($this->command('   ', null));
    }

    private function command(string $name, ?string $address): CreateWarehouse
    {
        return new CreateWarehouse(WarehouseId::generate(), new WarehouseCode('wh-01'), $name, $address);
    }
}
