<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain\Model;

use App\Catalog\Domain\Model\InvalidSku;
use App\Catalog\Domain\Model\Sku;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SkuTest extends TestCase
{
    public function testTrimsAndUppercases(): void
    {
        self::assertSame('AB-1', (new Sku(' ab-1 '))->value());
    }

    #[DataProvider('validSkus')]
    public function testAcceptsValidSku(string $sku): void
    {
        self::assertSame($sku, (new Sku($sku))->value());
    }

    /** @return iterable<string, array{string}> */
    public static function validSkus(): iterable
    {
        yield 'single character' => ['A'];
        yield 'maximum length' => [str_repeat('A', 32)];
        yield 'dot, dash and underscore' => ['SHR_1.5-KG'];
        yield 'digits only' => ['0'];
    }

    #[DataProvider('invalidSkus')]
    public function testRejectsInvalidSku(string $sku): void
    {
        $this->expectException(InvalidSku::class);

        new Sku($sku);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSkus(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'over maximum length' => [str_repeat('A', 33)];
        yield 'starts with dash' => ['-AB'];
        yield 'starts with dot' => ['.AB'];
        yield 'space inside' => ['AB 1'];
        yield 'slash' => ['AB/1'];
        yield 'non-ascii letter' => ['ŁOSOŚ'];
    }
}
