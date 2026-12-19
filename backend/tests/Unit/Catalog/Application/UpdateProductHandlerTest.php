<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\ProductNotFound;
use App\Catalog\Application\UpdateProduct;
use App\Catalog\Application\UpdateProductHandler;
use App\Catalog\Domain\Model\InvalidName;
use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Domain\Model\ProductId;
use PHPUnit\Framework\TestCase;

final class UpdateProductHandlerTest extends TestCase
{
    public function testChangesNameUnitAndDescriptionOfTheSameProduct(): void
    {
        $product = $this->product();

        $products = $this->createMock(ProductRepository::class);
        $products->method('byId')->willReturn($product);
        $products->expects(self::once())->method('save')->with(self::identicalTo($product));

        (new UpdateProductHandler($products))(new UpdateProduct($product->id(), 'King prawns', Unit::KG, '12 per box'));

        self::assertSame('King prawns', $product->name());
        self::assertSame(Unit::KG, $product->unit());
        self::assertSame('12 per box', $product->description());
        self::assertSame('SHR-1', $product->sku()->value());
    }

    public function testEmptyDescriptionClearsIt(): void
    {
        $product = $this->product();

        $products = $this->createMock(ProductRepository::class);
        $products->method('byId')->willReturn($product);
        $products->expects(self::once())->method('save');

        (new UpdateProductHandler($products))(new UpdateProduct($product->id(), 'Shrimps', Unit::BOX, ''));

        self::assertNull($product->description());
    }

    public function testRejectsUnknownProduct(): void
    {
        $products = $this->createMock(ProductRepository::class);
        $products->method('byId')->willReturn(null);
        $products->expects(self::never())->method('save');

        $this->expectException(ProductNotFound::class);

        (new UpdateProductHandler($products))(new UpdateProduct(ProductId::generate(), 'Renamed', Unit::BOX, null));
    }

    public function testInvalidNameIsNotSaved(): void
    {
        $product = $this->product();

        $products = $this->createMock(ProductRepository::class);
        $products->method('byId')->willReturn($product);
        $products->expects(self::never())->method('save');

        $this->expectException(InvalidName::class);

        (new UpdateProductHandler($products))(new UpdateProduct($product->id(), ' ', Unit::BOX, null));
    }

    private function product(): Product
    {
        return new Product(ProductId::generate(), new Sku('SHR-1'), 'Shrimps', Unit::BOX, 'Frozen');
    }
}
