<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Concurrency;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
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
 * Runs real worker processes, each with its own connection and transaction,
 * so the data has to be committed and cleaned up by hand.
 */
#[SkipDatabaseRollback]
final class IssueStockConcurrencyTest extends KernelTestCase
{
    // Two workers rarely overlap closely enough; more of them make a missing lock fail reliably.
    private const WORKERS = 8;

    private EntityManagerInterface $entityManager;
    private ProductId $productId;
    private WarehouseId $warehouseId;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $suffix = (string) random_int(100000, 999999);

        $bus = self::getContainer()->get(CommandBus::class);
        $bus->dispatch(new CreateWarehouse($this->warehouseId, new WarehouseCode('C-'.$suffix), 'Concurrency test warehouse', null));
        $bus->dispatch(new CreateProduct($this->productId, new Sku('CONC-'.$suffix), 'Concurrency test product', Unit::PCS, null));
        $bus->dispatch(new ReceiveStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString('1'), null, UserId::generate()));
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        $product = ['product' => (string) $this->productId];
        $connection->executeStatement('DELETE FROM inventory_stock_movements WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_stock_levels WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM catalog_products WHERE id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_warehouses WHERE id = :warehouse', ['warehouse' => (string) $this->warehouseId]);

        parent::tearDown();
    }

    public function testOnlyOneOfConcurrentIssuesGetsTheLastUnit(): void
    {
        $startAt = (string) (microtime(true) + 3);
        $workers = [];
        for ($i = 0; $i < self::WORKERS; ++$i) {
            $workers[] = $this->worker($startAt);
        }

        foreach ($workers as $worker) {
            $worker->start();
        }
        // Wait for all of them first: a worker still running would race tearDown's cleanup.
        foreach ($workers as $worker) {
            $worker->wait();
        }
        $outputs = [];
        foreach ($workers as $worker) {
            self::assertTrue($worker->isSuccessful(), $worker->getOutput().$worker->getErrorOutput());
            $outputs[] = trim($worker->getOutput());
        }

        $counts = array_count_values($outputs);
        self::assertSame(['insufficient' => self::WORKERS - 1, 'ok' => 1], [
            'insufficient' => $counts['insufficient'] ?? 0,
            'ok' => $counts['ok'] ?? 0,
        ]);

        $this->entityManager->clear();
        $levels = (new DoctrineStockLevelRepository($this->entityManager))->forProduct($this->productId);
        self::assertCount(1, $levels);
        self::assertTrue($levels[0]->onHand()->isZero());

        $movements = (new DoctrineStockMovementRepository($this->entityManager))->forProduct($this->productId);
        self::assertCount(2, $movements, 'Expected the receipt and exactly one issue.');
    }

    private function worker(string $startAt): Process
    {
        return new Process(['php', __DIR__.'/issue_stock.php', (string) $this->productId, (string) $this->warehouseId, $startAt]);
    }
}
