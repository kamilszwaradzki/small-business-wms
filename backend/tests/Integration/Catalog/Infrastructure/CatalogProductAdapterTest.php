<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog\Infrastructure;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Application\Catalog\CatalogProduct;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Domain\Model\ProductId;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CatalogProductAdapterTest extends KernelTestCase
{
    private ProductCatalog $catalog;
    private ProductRepository $products;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->catalog = self::getContainer()->get(ProductCatalog::class);
        $this->products = self::getContainer()->get(ProductRepository::class);
    }

    #[DataProvider('units')]
    public function testTellsWhetherProductNeedsWholeUnits(Unit $unit, bool $wholeUnitsOnly): void
    {
        $product = new Product(ProductId::generate(), new Sku('SKU-'.strtoupper($unit->value)), 'Product', $unit, null);
        $this->products->save($product);

        $found = $this->catalog->find($product->id());

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($product->id()));
        self::assertSame($wholeUnitsOnly, $found->wholeUnitsOnly());
        self::assertSame($unit->value, $found->unit());
        self::assertSame('SKU-'.strtoupper($unit->value), $found->sku());
        self::assertSame('Product', $found->name());
    }

    /** @return iterable<string, array{Unit, bool}> */
    public static function units(): iterable
    {
        yield 'pieces' => [Unit::PCS, true];
        yield 'boxes' => [Unit::BOX, true];
        yield 'kilograms' => [Unit::KG, false];
        yield 'liters' => [Unit::LITER, false];
    }

    public function testFindsManyProductsKeyedById(): void
    {
        $first = new Product(ProductId::generate(), new Sku('MANY-1'), 'First', Unit::KG, null);
        $second = new Product(ProductId::generate(), new Sku('MANY-2'), 'Second', Unit::PCS, null);
        $this->products->save($first);
        $this->products->save($second);

        $found = $this->catalog->findMany([$first->id(), ProductId::generate(), $second->id()]);

        self::assertCount(2, $found);
        self::assertSame('MANY-1', $found[(string) $first->id()]->sku());
        self::assertSame('MANY-2', $found[(string) $second->id()]->sku());
    }

    public function testFindsNothingForNoIds(): void
    {
        self::assertSame([], $this->catalog->findMany([]));
    }

    public function testListsAllProductsSortedBySku(): void
    {
        $this->products->save(new Product(ProductId::generate(), new Sku('ZZZ-1'), 'Last', Unit::KG, null));
        $this->products->save(new Product(ProductId::generate(), new Sku('AAA-1'), 'First', Unit::PCS, null));

        $skus = array_map(static fn (CatalogProduct $p): string => $p->sku(), $this->catalog->all());

        self::assertSame(['AAA-1', 'ZZZ-1'], $skus);
    }

    public function testReturnsNullForUnknownProduct(): void
    {
        self::assertNull($this->catalog->find(ProductId::generate()));
    }
}
