<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Model\InvalidAddress;
use App\Inventory\Domain\Model\InvalidName;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Domain\Model\WarehouseId;
use PHPUnit\Framework\TestCase;

final class WarehouseTest extends TestCase
{
    public function testTrimsNameAndAddress(): void
    {
        $warehouse = $this->warehouse('  Main warehouse  ', '  Polna 1, Poznań  ');

        self::assertSame('Main warehouse', $warehouse->name());
        self::assertSame('Polna 1, Poznań', $warehouse->address());
    }

    public function testRejectsBlankName(): void
    {
        $this->expectException(InvalidName::class);

        $this->warehouse('   ', null);
    }

    public function testAcceptsNameOfMaximumLength(): void
    {
        self::assertSame(100, mb_strlen($this->warehouse(str_repeat('ą', 100), null)->name()));
    }

    public function testRejectsNameOverMaximumLength(): void
    {
        $this->expectException(InvalidName::class);

        $this->warehouse(str_repeat('a', 101), null);
    }

    public function testRenameChangesName(): void
    {
        $warehouse = $this->warehouse('Main warehouse', null);

        $warehouse->rename('Second warehouse');

        self::assertSame('Second warehouse', $warehouse->name());
    }

    public function testRenameToBlankKeepsOldName(): void
    {
        $warehouse = $this->warehouse('Main warehouse', null);

        try {
            $warehouse->rename(' ');
            self::fail('Blank name was accepted.');
        } catch (InvalidName) {
        }

        self::assertSame('Main warehouse', $warehouse->name());
    }

    public function testAddressIsOptional(): void
    {
        self::assertNull($this->warehouse('Main warehouse', null)->address());
        self::assertNull($this->warehouse('Main warehouse', '   ')->address());
    }

    public function testChangeAddressCanClearIt(): void
    {
        $warehouse = $this->warehouse('Main warehouse', 'Polna 1');

        $warehouse->changeAddress('');

        self::assertNull($warehouse->address());
    }

    public function testRejectsAddressOverMaximumLength(): void
    {
        $this->expectException(InvalidAddress::class);

        $this->warehouse('Main warehouse', str_repeat('a', 256));
    }

    private function warehouse(string $name, ?string $address): Warehouse
    {
        return new Warehouse(WarehouseId::generate(), new WarehouseCode('WH-01'), $name, $address);
    }
}
