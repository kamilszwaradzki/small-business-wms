<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Application\WarehouseCodeTaken;
use App\Inventory\Application\WarehouseHasMovements;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineStockMovementRepository;
use App\Inventory\Infrastructure\Persistence\Doctrine\DoctrineWarehouseRepository;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineWarehouseRepositoryTest extends KernelTestCase
{
    use SeedsProductsAndWarehouses;

    private WarehouseRepository $warehouses;
    private EntityManagerInterface $entityManager;

    private function entityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->warehouses = new DoctrineWarehouseRepository($this->entityManager);
    }

    public function testFindsSavedWarehouseById(): void
    {
        $warehouse = $this->warehouse('WH-01', 'Main warehouse', 'Polna 1, Poznań');
        $this->warehouses->save($warehouse);
        $this->entityManager->clear();

        $found = $this->warehouses->byId($warehouse->id());

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($warehouse->id()));
        self::assertSame('WH-01', $found->code()->value());
        self::assertSame('Main warehouse', $found->name());
        self::assertSame('Polna 1, Poznań', $found->address());
    }

    public function testByIdReturnsNullForUnknownId(): void
    {
        self::assertNull($this->warehouses->byId(WarehouseId::generate()));
    }

    public function testFindsByCodeIgnoringCase(): void
    {
        $warehouse = $this->warehouse('WH-01', 'Main warehouse', null);
        $this->warehouses->save($warehouse);
        $this->entityManager->clear();

        $found = $this->warehouses->byCode(new WarehouseCode('wh-01'));

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($warehouse->id()));
        self::assertNull($found->address());
    }

    public function testByCodeReturnsNullForUnknownCode(): void
    {
        self::assertNull($this->warehouses->byCode(new WarehouseCode('NOPE')));
    }

    public function testSavesRenamedWarehouse(): void
    {
        $warehouse = $this->warehouse('WH-01', 'Main warehouse', null);
        $this->warehouses->save($warehouse);

        $warehouse->rename('Renamed warehouse');
        $this->warehouses->save($warehouse);
        $this->entityManager->clear();

        self::assertSame('Renamed warehouse', $this->warehouses->byId($warehouse->id())?->name());
    }

    public function testRejectsDuplicateCode(): void
    {
        $this->warehouses->save($this->warehouse('WH-01', 'Main warehouse', null));

        $this->expectException(WarehouseCodeTaken::class);
        $this->expectExceptionMessageIs('Warehouse code "WH-01" is already taken.');

        $this->warehouses->save($this->warehouse('wh-01', 'Second warehouse', null));
    }

    public function testAllIsSortedByCode(): void
    {
        $this->warehouses->save($this->warehouse('WH-03', 'Third', null));
        $this->warehouses->save($this->warehouse('WH-01', 'First', null));
        $this->warehouses->save($this->warehouse('WH-02', 'Second', null));
        $this->entityManager->clear();

        $codes = array_map(static fn (Warehouse $w): string => $w->code()->value(), $this->warehouses->all());

        self::assertSame(['WH-01', 'WH-02', 'WH-03'], $codes);
    }

    public function testRemovesWarehouse(): void
    {
        $warehouse = $this->warehouse('WH-01', 'Main warehouse', null);
        $this->warehouses->save($warehouse);

        $this->warehouses->remove($warehouse);
        $this->entityManager->clear();

        self::assertNull($this->warehouses->byId($warehouse->id()));
    }

    /** The handler checks for movements first; this covers one saved between that check and the delete. */
    public function testRefusesToRemoveWarehouseThatHasMovements(): void
    {
        $warehouse = $this->warehouse('WH-01', 'Main warehouse', null);
        $this->warehouses->save($warehouse);
        (new DoctrineStockMovementRepository($this->entityManager))->add(StockMovement::receipt(
            StockMovementId::generate(),
            $this->givenProduct(),
            $warehouse->id(),
            Quantity::fromString('1'),
            null,
            UserId::generate(),
            new DateTimeImmutable('2026-12-20 10:00:00'),
        ));

        $this->expectException(WarehouseHasMovements::class);
        $this->expectExceptionMessageIs('Warehouse WH-01 has stock movements and cannot be deleted.');

        $this->warehouses->remove($warehouse);
    }

    private function warehouse(string $code, string $name, ?string $address): Warehouse
    {
        return new Warehouse(WarehouseId::generate(), new WarehouseCode($code), $name, $address);
    }
}
