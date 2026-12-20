<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Concurrency;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockLevelRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockMovementRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

/**
 * Runs transfers A->B and B->A in real worker processes at the same moment.
 * Each one locks two stock levels, so taking the locks in a different order would deadlock.
 */
#[SkipDatabaseRollback]
final class TransferStockConcurrencyTest extends KernelTestCase
{
    private const WORKERS_EACH_WAY = 4;
    private const STOCK_EACH = '10';

    private EntityManagerInterface $entityManager;
    private ProductId $productId;
    private WarehouseId $first;
    private WarehouseId $second;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->productId = ProductId::generate();
        $this->first = WarehouseId::generate();
        $this->second = WarehouseId::generate();
        $suffix = (string) random_int(100000, 999999);

        $bus = self::getContainer()->get(CommandBus::class);
        $bus->dispatch(new CreateWarehouse($this->first, new WarehouseCode('CA-'.$suffix), 'Concurrency test warehouse A', null));
        $bus->dispatch(new CreateWarehouse($this->second, new WarehouseCode('CB-'.$suffix), 'Concurrency test warehouse B', null));
        $bus->dispatch(new CreateProduct($this->productId, new Sku('CONT-'.$suffix), 'Concurrency test product', Unit::PCS, null));
        foreach ([$this->first, $this->second] as $warehouseId) {
            $bus->dispatch(new ReceiveStock(StockMovementId::generate(), $this->productId, $warehouseId, Quantity::fromString(self::STOCK_EACH), null, UserId::generate()));
        }
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        $product = ['product' => (string) $this->productId];
        $connection->executeStatement('DELETE FROM inventory_stock_movements WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_stock_levels WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM catalog_products WHERE id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_warehouses WHERE id IN (:first, :second)', [
            'first' => (string) $this->first,
            'second' => (string) $this->second,
        ]);

        parent::tearDown();
    }

    public function testOppositeTransfersAllSucceedWithoutDeadlock(): void
    {
        $startAt = (string) (microtime(true) + 3);
        $workers = [];
        for ($i = 0; $i < self::WORKERS_EACH_WAY; ++$i) {
            $workers[] = $this->worker($this->first, $this->second, $startAt);
            $workers[] = $this->worker($this->second, $this->first, $startAt);
        }

        foreach ($workers as $worker) {
            $worker->start();
        }
        // Wait for all of them first: a worker still running would race tearDown's cleanup.
        foreach ($workers as $worker) {
            $worker->wait();
        }
        foreach ($workers as $worker) {
            self::assertTrue($worker->isSuccessful(), $worker->getOutput().$worker->getErrorOutput());
            self::assertSame('ok', trim($worker->getOutput()));
        }

        $this->entityManager->clear();
        $onHand = [];
        foreach ((new DoctrineStockLevelRepository($this->entityManager))->forProduct($this->productId) as $level) {
            $onHand[(string) $level->warehouseId()] = $level->onHand()->toString();
        }
        ksort($onHand);
        $expected = [(string) $this->first => self::STOCK_EACH, (string) $this->second => self::STOCK_EACH];
        ksort($expected);
        // As many units went each way, so both warehouses end where they started.
        self::assertSame($expected, $onHand);

        $movements = (new DoctrineStockMovementRepository($this->entityManager))->forProduct($this->productId);
        $transfers = array_filter($movements, static fn ($movement): bool => MovementType::TRANSFER === $movement->type());
        self::assertCount(2 * self::WORKERS_EACH_WAY, $transfers);
    }

    private function worker(WarehouseId $from, WarehouseId $to, string $startAt): Process
    {
        return new Process(['php', __DIR__.'/transfer_stock.php', (string) $this->productId, (string) $from, (string) $to, $startAt]);
    }
}
