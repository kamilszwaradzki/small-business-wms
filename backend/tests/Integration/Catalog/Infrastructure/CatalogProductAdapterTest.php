<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog\Infrastructure;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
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
    }

    /** @return iterable<string, array{Unit, bool}> */
    public static function units(): iterable
    {
        yield 'pieces' => [Unit::PCS, true];
        yield 'boxes' => [Unit::BOX, true];
        yield 'kilograms' => [Unit::KG, false];
        yield 'liters' => [Unit::LITER, false];
    }

    public function testReturnsNullForUnknownProduct(): void
    {
        self::assertNull($this->catalog->find(ProductId::generate()));
    }
}
