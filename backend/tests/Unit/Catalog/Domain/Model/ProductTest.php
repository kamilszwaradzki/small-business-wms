<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain\Model;

use App\Catalog\Domain\Model\InvalidDescription;
use App\Catalog\Domain\Model\InvalidName;
use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Shared\Domain\Model\ProductId;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    public function testTrimsNameAndDescription(): void
    {
        $product = $this->product('  Shrimps  ', '  Frozen, 1 kg bag  ');

        self::assertSame('Shrimps', $product->name());
        self::assertSame('Frozen, 1 kg bag', $product->description());
        self::assertSame(Unit::KG, $product->unit());
    }

    public function testRejectsBlankName(): void
    {
        $this->expectException(InvalidName::class);

        $this->product('   ', null);
    }

    public function testAcceptsNameOfMaximumLength(): void
    {
        self::assertSame(150, mb_strlen($this->product(str_repeat('ś', 150), null)->name()));
    }

    public function testRejectsNameOverMaximumLength(): void
    {
        $this->expectException(InvalidName::class);

        $this->product(str_repeat('a', 151), null);
    }

    public function testRenameRejectsBlankNameAndKeepsOldOne(): void
    {
        $product = $this->product('Shrimps', null);

        try {
            $product->rename('  ');
            self::fail('Expected InvalidName.');
        } catch (InvalidName) {
        }

        self::assertSame('Shrimps', $product->name());
    }

    public function testNullOrBlankDescriptionIsStoredAsNull(): void
    {
        self::assertNull($this->product('Shrimps', null)->description());
        self::assertNull($this->product('Shrimps', '   ')->description());
    }

    public function testChangeDescriptionToBlankClearsIt(): void
    {
        $product = $this->product('Shrimps', 'Frozen');

        $product->changeDescription('');

        self::assertNull($product->description());
    }

    public function testAcceptsDescriptionOfMaximumLength(): void
    {
        self::assertSame(2000, mb_strlen((string) $this->product('Shrimps', str_repeat('ż', 2000))->description()));
    }

    public function testRejectsDescriptionOverMaximumLength(): void
    {
        $this->expectException(InvalidDescription::class);

        $this->product('Shrimps', str_repeat('a', 2001));
    }

    public function testChangesUnit(): void
    {
        $product = $this->product('Shrimps', null);

        $product->changeUnit(Unit::BOX);

        self::assertSame(Unit::BOX, $product->unit());
    }

    private function product(string $name, ?string $description): Product
    {
        return new Product(ProductId::generate(), new Sku('SHR-1'), $name, Unit::KG, $description);
    }
}
