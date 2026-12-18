<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Model;

use App\Inventory\Domain\Model\InvalidWarehouseCode;
use App\Inventory\Domain\Model\WarehouseCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WarehouseCodeTest extends TestCase
{
    public function testNormalizesCaseAndWhitespace(): void
    {
        self::assertSame('WH-01', (new WarehouseCode(' wh-01 '))->value());
    }

    public function testAcceptsBoundaryLengths(): void
    {
        self::assertSame('AB', (new WarehouseCode('AB'))->value());
        self::assertSame('ABCDEFGHIJ', (new WarehouseCode('ABCDEFGHIJ'))->value());
    }

    #[DataProvider('invalidCodes')]
    public function testRejectsInvalidCode(string $code): void
    {
        $this->expectException(InvalidWarehouseCode::class);

        new WarehouseCode($code);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'one character' => ['A'];
        yield 'eleven characters' => ['ABCDEFGHIJK'];
        yield 'underscore' => ['WH_01'];
        yield 'inner space' => ['WH 01'];
        yield 'non-ascii letter' => ['MAGAZYNĄ'];
    }
}
