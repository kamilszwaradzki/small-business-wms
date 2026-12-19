<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Application\SkuTaken;
use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Catalog\Infrastructure\Persistence\Doctrine\DoctrineProductRepository;
use App\Shared\Domain\Model\ProductId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineProductRepositoryTest extends KernelTestCase
{
    private ProductRepository $products;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->products = new DoctrineProductRepository($this->entityManager);
    }

    public function testFindsSavedProductById(): void
    {
        $product = $this->product('SHR-1', 'Shrimps', 'Frozen, 1 kg bag');
        $this->products->save($product);
        $this->entityManager->clear();

        $found = $this->products->byId($product->id());

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($product->id()));
        self::assertSame('SHR-1', $found->sku()->value());
        self::assertSame('Shrimps', $found->name());
        self::assertSame(Unit::KG, $found->unit());
        self::assertSame('Frozen, 1 kg bag', $found->description());
    }

    public function testByIdReturnsNullForUnknownId(): void
    {
        self::assertNull($this->products->byId(ProductId::generate()));
    }

    public function testFindsBySkuIgnoringCaseAndWhitespace(): void
    {
        $product = $this->product('AB-1', 'Anchovies', null);
        $this->products->save($product);
        $this->entityManager->clear();

        $found = $this->products->bySku(new Sku(' ab-1 '));

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($product->id()));
        self::assertNull($found->description());
    }

    public function testBySkuReturnsNullForUnknownSku(): void
    {
        self::assertNull($this->products->bySku(new Sku('NOPE')));
    }

    public function testSavesChangedProduct(): void
    {
        $product = $this->product('SHR-1', 'Shrimps', null);
        $this->products->save($product);

        $product->rename('King prawns');
        $product->changeUnit(Unit::BOX);
        $product->changeDescription('12 per box');
        $this->products->save($product);
        $this->entityManager->clear();

        $found = $this->products->byId($product->id());
        self::assertNotNull($found);
        self::assertSame('King prawns', $found->name());
        self::assertSame(Unit::BOX, $found->unit());
        self::assertSame('12 per box', $found->description());
    }

    public function testRejectsDuplicateSku(): void
    {
        $this->products->save($this->product('SHR-1', 'Shrimps', null));

        $this->expectException(SkuTaken::class);
        $this->expectExceptionMessageIs('SKU "SHR-1" is already taken.');

        $this->products->save($this->product('shr-1', 'Other shrimps', null));
    }

    public function testEmptyQueryReturnsAllSortedBySku(): void
    {
        $this->givenCatalog();

        self::assertSame(['AB-1', 'CLM-2', 'SHR-1'], $this->skus($this->products->search(null)));
        self::assertSame(['AB-1', 'CLM-2', 'SHR-1'], $this->skus($this->products->search('   ')));
    }

    public function testSearchesByNameFragmentIgnoringCase(): void
    {
        $this->givenCatalog();

        self::assertSame(['SHR-1'], $this->skus($this->products->search('KRE')));
        self::assertSame(['SHR-1'], $this->skus($this->products->search('wetk')));
    }

    public function testSearchesBySkuFragmentIgnoringCase(): void
    {
        $this->givenCatalog();

        self::assertSame(['CLM-2'], $this->skus($this->products->search('clm')));
    }

    public function testMatchesNameOrSkuSortedBySku(): void
    {
        $this->givenCatalog();
        $this->products->save($this->product('KRE-9', 'Tuna', null));
        $this->entityManager->clear();

        self::assertSame(['KRE-9', 'SHR-1'], $this->skus($this->products->search('kre')));
    }

    public function testTreatsLikeWildcardsLiterally(): void
    {
        $this->givenCatalog();
        $this->products->save($this->product('PCT-1', 'Sale 100% fish', null));
        $this->entityManager->clear();

        self::assertSame([], $this->skus($this->products->search('_')));
        self::assertSame(['PCT-1'], $this->skus($this->products->search('%')));
        self::assertSame([], $this->skus($this->products->search('A%1')));
    }

    private function givenCatalog(): void
    {
        $this->products->save($this->product('SHR-1', 'Krewetki', null));
        $this->products->save($this->product('AB-1', 'Anchois', null));
        $this->products->save($this->product('CLM-2', 'Małże', null));
        $this->entityManager->clear();
    }

    /**
     * @param list<Product> $products
     *
     * @return list<string>
     */
    private function skus(array $products): array
    {
        return array_map(static fn (Product $p): string => $p->sku()->value(), $products);
    }

    private function product(string $sku, string $name, ?string $description): Product
    {
        return new Product(ProductId::generate(), new Sku($sku), $name, Unit::KG, $description);
    }
}
