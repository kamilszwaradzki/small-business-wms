<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Application\CreateProductHandler;
use App\Catalog\Application\SkuTaken;
use App\Catalog\Domain\Model\InvalidName;
use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Domain\Model\ProductId;
use PHPUnit\Framework\TestCase;

final class CreateProductHandlerTest extends TestCase
{
    public function testSavesProductFromCommand(): void
    {
        $command = $this->command('Shrimps', 'Frozen, 1 kg bag');

        $products = $this->createMock(ProductRepository::class);
        $products->method('bySku')->willReturn(null);
        $products
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (Product $product) use ($command): bool {
                self::assertTrue($product->id()->equals($command->id()));
                self::assertSame('SHR-1', $product->sku()->value());
                self::assertSame('Shrimps', $product->name());
                self::assertSame(Unit::KG, $product->unit());
                self::assertSame('Frozen, 1 kg bag', $product->description());

                return true;
            }));

        (new CreateProductHandler($products))($command);
    }

    public function testRejectsTakenSku(): void
    {
        $existing = new Product(ProductId::generate(), new Sku('SHR-1'), 'Existing', Unit::PCS, null);

        $products = $this->createMock(ProductRepository::class);
        $products
            ->expects(self::once())
            ->method('bySku')
            ->with(self::callback(static fn (Sku $sku): bool => 'SHR-1' === $sku->value()))
            ->willReturn($existing);
        $products->expects(self::never())->method('save');

        $this->expectException(SkuTaken::class);
        $this->expectExceptionMessageIs('SKU "SHR-1" is already taken.');

        (new CreateProductHandler($products))($this->command('Shrimps', null));
    }

    public function testDomainErrorIsNotSwallowed(): void
    {
        $products = $this->createMock(ProductRepository::class);
        $products->method('bySku')->willReturn(null);
        $products->expects(self::never())->method('save');

        $this->expectException(InvalidName::class);

        (new CreateProductHandler($products))($this->command('   ', null));
    }

    private function command(string $name, ?string $description): CreateProduct
    {
        return new CreateProduct(ProductId::generate(), new Sku('shr-1'), $name, Unit::KG, $description);
    }
}
