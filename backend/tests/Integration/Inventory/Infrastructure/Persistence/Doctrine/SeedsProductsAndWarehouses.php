<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Stock rows need a real product and warehouse, which the foreign keys check.
 */
trait SeedsProductsAndWarehouses
{
    abstract private function entityManager(): EntityManagerInterface;

    private function givenProduct(): ProductId
    {
        $id = ProductId::generate();
        $this->entityManager()->persist(new Product($id, new Sku('SKU-'.random_int(100000, 999999)), 'Test product', Unit::KG, null));
        $this->entityManager()->flush();

        return $id;
    }

    private function givenWarehouse(): WarehouseId
    {
        $id = WarehouseId::generate();
        $this->entityManager()->persist(new Warehouse($id, new WarehouseCode('W'.random_int(100000, 999999)), 'Test warehouse', null));
        $this->entityManager()->flush();

        return $id;
    }
}
