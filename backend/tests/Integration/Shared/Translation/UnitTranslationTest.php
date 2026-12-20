<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class UnitTranslationTest extends KernelTestCase
{
    #[DataProvider('units')]
    public function testTranslatesUnitForQuantity(string $unit, int|float $count, string $expected): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame($expected, $translator->trans($unit, ['count' => $count], 'units', 'pl'));
    }

    /** @return iterable<string, array{string, int|float, string}> */
    public static function units(): iterable
    {
        yield '1 box' => ['box', 1, 'karton'];
        yield '3 boxes' => ['box', 3, 'kartony'];
        yield '5 boxes' => ['box', 5, 'kartonów'];
        yield '12 boxes' => ['box', 12, 'kartonów'];
        yield '22 boxes' => ['box', 22, 'kartony'];
        yield '0 boxes' => ['box', 0, 'kartonów'];
        yield 'pieces' => ['pcs', 7, 'szt.'];
        yield 'kilograms with fraction' => ['kg', 2.5, 'kg'];
        yield 'liters' => ['l', 1, 'l'];
    }
}
