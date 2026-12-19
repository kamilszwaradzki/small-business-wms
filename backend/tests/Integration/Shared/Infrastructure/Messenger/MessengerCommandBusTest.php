<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messenger;

use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\WarehouseCodeTaken;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Integration\Shared\Infrastructure\Messenger\Fixture\SaveWarehouseThenFail;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MessengerCommandBusTest extends KernelTestCase
{
    private CommandBus $commandBus;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->commandBus = self::getContainer()->get(CommandBus::class);
    }

    public function testRunsTheHandler(): void
    {
        $this->commandBus->dispatch($this->createWarehouse('WH-01'));

        self::assertNotNull(self::getContainer()->get(WarehouseRepository::class)->byCode(new WarehouseCode('WH-01')));
    }

    public function testRethrowsTheHandlerExceptionUnwrapped(): void
    {
        $this->commandBus->dispatch($this->createWarehouse('WH-01'));

        $this->expectException(WarehouseCodeTaken::class);
        $this->expectExceptionMessageIs('Warehouse code "WH-01" is already taken.');

        $this->commandBus->dispatch($this->createWarehouse('WH-01'));
    }

    public function testRollsBackWritesWhenTheHandlerFails(): void
    {
        try {
            $this->commandBus->dispatch(new SaveWarehouseThenFail('RB-01'));
            self::fail('Expected the handler to fail.');
        } catch (RuntimeException $e) {
            self::assertSame('Failure after the write.', $e->getMessage());
        }

        $count = self::getContainer()->get(Connection::class)
            ->fetchOne("SELECT COUNT(*) FROM inventory_warehouses WHERE code = 'RB-01'");

        self::assertSame(0, (int) $count);
    }

    private function createWarehouse(string $code): CreateWarehouse
    {
        return new CreateWarehouse(WarehouseId::generate(), new WarehouseCode($code), 'Main warehouse', null);
    }
}
