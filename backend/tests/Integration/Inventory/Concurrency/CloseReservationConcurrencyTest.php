<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Concurrency;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineReservationRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockLevelRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockMovementRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ExternalReference;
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
final class CloseReservationConcurrencyTest extends KernelTestCase
{
    private const WORKERS_PER_ACTION = 4;

    private EntityManagerInterface $entityManager;
    private ProductId $productId;
    private WarehouseId $warehouseId;
    private ReservationId $reservationId;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->productId = ProductId::generate();
        $this->warehouseId = WarehouseId::generate();
        $this->reservationId = ReservationId::generate();
        $suffix = (string) random_int(100000, 999999);

        $bus = self::getContainer()->get(CommandBus::class);
        $bus->dispatch(new CreateWarehouse($this->warehouseId, new WarehouseCode('C-'.$suffix), 'Concurrency test warehouse', null));
        $bus->dispatch(new CreateProduct($this->productId, new Sku('CONC-'.$suffix), 'Concurrency test product', Unit::PCS, null));
        $bus->dispatch(new ReceiveStock(StockMovementId::generate(), $this->productId, $this->warehouseId, Quantity::fromString('10'), null, UserId::generate()));
        $bus->dispatch(new ReserveStock($this->reservationId, $this->productId, $this->warehouseId, Quantity::fromString('4'), new ExternalReference('manual', 'ORD-'.$suffix), UserId::generate()));
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        $product = ['product' => (string) $this->productId];
        $connection->executeStatement('DELETE FROM inventory_reservations WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_stock_movements WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_stock_levels WHERE product_id = :product', $product);
        $connection->executeStatement('DELETE FROM catalog_products WHERE id = :product', $product);
        $connection->executeStatement('DELETE FROM inventory_warehouses WHERE id = :warehouse', ['warehouse' => (string) $this->warehouseId]);

        parent::tearDown();
    }

    public function testReservationIsClosedOnlyOnce(): void
    {
        $startAt = (string) (microtime(true) + 3);
        $workers = [];
        for ($i = 0; $i < self::WORKERS_PER_ACTION; ++$i) {
            $workers[] = $this->worker('fulfil', $startAt);
            $workers[] = $this->worker('release', $startAt);
        }

        foreach ($workers as $worker) {
            $worker->start();
        }

        foreach ($workers as $worker) {
            $worker->wait();
        }
        $outputs = [];
        foreach ($workers as $worker) {
            self::assertTrue($worker->isSuccessful(), $worker->getOutput().$worker->getErrorOutput());
            $outputs[] = trim($worker->getOutput());
        }

        $counts = array_count_values($outputs);
        self::assertSame(['closed' => 2 * self::WORKERS_PER_ACTION - 1, 'ok' => 1], [
            'closed' => $counts['closed'] ?? 0,
            'ok' => $counts['ok'] ?? 0,
        ]);

        $this->entityManager->clear();
        $reservation = (new DoctrineReservationRepository($this->entityManager))->byId($this->reservationId) ?? self::fail('Reservation not found.');
        $levels = (new DoctrineStockLevelRepository($this->entityManager))->forProduct($this->productId);
        self::assertCount(1, $levels);
        self::assertTrue($levels[0]->reserved()->isZero());

        $issues = array_filter(
            (new DoctrineStockMovementRepository($this->entityManager))->forProduct($this->productId),
            static fn (StockMovement $movement): bool => MovementType::ISSUE === $movement->type(),
        );
        if (ReservationStatus::FULFILLED === $reservation->status()) {
            self::assertSame('6', $levels[0]->onHand()->toString());
            self::assertCount(1, $issues);
        } else {
            self::assertSame(ReservationStatus::RELEASED, $reservation->status());
            self::assertSame('10', $levels[0]->onHand()->toString());
            self::assertCount(0, $issues);
        }
    }

    private function worker(string $action, string $startAt): Process
    {
        return new Process(['php', __DIR__.'/close_reservation.php', $action, (string) $this->reservationId, $startAt]);
    }
}
