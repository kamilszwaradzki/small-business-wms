<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Model;

use App\Shared\Domain\Model\InvalidQuantity;
use App\Shared\Domain\Model\Quantity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    #[DataProvider('validStrings')]
    public function testParsesString(string $value, int $milli): void
    {
        self::assertSame($milli, Quantity::fromString($value)->milli());
    }

    /** @return iterable<string, array{string, int}> */
    public static function validStrings(): iterable
    {
        yield 'whole number' => ['3', 3000];
        yield 'zero' => ['0', 0];
        yield 'dot separator' => ['2.5', 2500];
        yield 'comma separator' => ['2,5', 2500];
        yield 'smallest step' => ['0.001', 1];
        yield 'three decimals' => ['1.234', 1234];
        yield 'leading zeros in fraction' => ['1.05', 1050];
        yield 'surrounding spaces' => [' 4 ', 4000];
        yield 'twelve digits' => ['999999999999.999', 999_999_999_999_999];
    }

    #[DataProvider('invalidStrings')]
    public function testRejectsInvalidString(string $value): void
    {
        $this->expectException(InvalidQuantity::class);

        Quantity::fromString($value);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidStrings(): iterable
    {
        yield 'empty' => [''];
        yield 'negative' => ['-1'];
        yield 'plus sign' => ['+1'];
        yield 'four decimals' => ['1.2345'];
        yield 'exponent' => ['1e3'];
        yield 'letters' => ['abc'];
        yield 'separator without fraction' => ['1.'];
        yield 'fraction without whole part' => ['.5'];
        yield 'thousands separator' => ['1 000'];
        yield 'thirteen digits' => ['1000000000000'];
    }

    public function testRejectsNegativeMilli(): void
    {
        $this->expectException(InvalidQuantity::class);

        Quantity::fromMilli(-1);
    }

    #[DataProvider('formatted')]
    public function testFormatsAsString(int $milli, string $expected): void
    {
        self::assertSame($expected, Quantity::fromMilli($milli)->toString());
    }

    /** @return iterable<string, array{int, string}> */
    public static function formatted(): iterable
    {
        yield 'zero' => [0, '0'];
        yield 'whole' => [3000, '3'];
        yield 'half' => [2500, '2.5'];
        yield 'smallest step' => [1, '0.001'];
        yield 'leading zero in fraction' => [1050, '1.05'];
    }

    public function testWholeNumbers(): void
    {
        self::assertTrue(Quantity::fromString('3')->isWhole());
        self::assertTrue(Quantity::zero()->isWhole());
        self::assertFalse(Quantity::fromString('2.5')->isWhole());
    }

    public function testAddsAndSubtracts(): void
    {
        $sum = Quantity::fromString('2.5')->add(Quantity::fromString('0.75'));

        self::assertSame(3250, $sum->milli());
        self::assertSame(1250, $sum->subtract(Quantity::fromString('2'))->milli());
        self::assertTrue($sum->subtract($sum)->isZero());
    }

    public function testSubtractingMoreThanAvailableFails(): void
    {
        $this->expectException(InvalidQuantity::class);

        Quantity::fromString('1')->subtract(Quantity::fromString('1.001'));
    }

    public function testComparesQuantities(): void
    {
        $two = Quantity::fromString('2');

        self::assertTrue($two->isGreaterThan(Quantity::fromString('1.999')));
        self::assertFalse($two->isGreaterThan(Quantity::fromString('2')));
        self::assertTrue($two->equals(Quantity::fromString('2,000')));
        self::assertFalse($two->equals(Quantity::fromString('2.001')));
    }

    public function testIsImmutable(): void
    {
        $one = Quantity::fromString('1');

        $one->add(Quantity::fromString('1'));

        self::assertSame(1000, $one->milli());
    }
}
