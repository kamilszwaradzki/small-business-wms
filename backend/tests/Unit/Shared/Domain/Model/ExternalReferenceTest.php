<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Model;

use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\InvalidExternalReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExternalReferenceTest extends TestCase
{
    public function testNormalizesSystemAndTrimsId(): void
    {
        $reference = new ExternalReference(' TMS ', ' ORD-2026-001 ');

        self::assertSame('tms', $reference->system());
        self::assertSame('ORD-2026-001', $reference->id());
        self::assertSame('tms:ORD-2026-001', $reference->toString());
    }

    public function testKeepsCaseOfId(): void
    {
        self::assertSame('Ab-1', (new ExternalReference('manual', 'Ab-1'))->id());
    }

    public function testAcceptsIdOfMaximumLength(): void
    {
        self::assertSame(64, \strlen((new ExternalReference('tms', str_repeat('a', 64)))->id()));
    }

    #[DataProvider('invalidSystems')]
    public function testRejectsInvalidSystem(string $system): void
    {
        $this->expectException(InvalidExternalReference::class);

        new ExternalReference($system, 'ORD-1');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSystems(): iterable
    {
        yield 'empty' => [''];
        yield 'single character' => ['t'];
        yield 'starts with digit' => ['1tms'];
        yield 'space inside' => ['my tms'];
        yield 'colon' => ['tms:v2'];
        yield 'over 20 characters' => [str_repeat('a', 21)];
    }

    #[DataProvider('invalidIds')]
    public function testRejectsInvalidId(string $id): void
    {
        $this->expectException(InvalidExternalReference::class);

        new ExternalReference('tms', $id);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'space inside' => ['ORD 1'];
        yield 'over 64 characters' => [str_repeat('a', 65)];
        yield 'control character' => ["ORD\n1"];
        yield 'non-ascii' => ['ZAMÓWIENIE-1'];
    }

    public function testEquality(): void
    {
        $reference = new ExternalReference('tms', 'ORD-1');

        self::assertTrue($reference->equals(new ExternalReference('TMS', 'ORD-1')));
        self::assertFalse($reference->equals(new ExternalReference('tms', 'ord-1')));
        self::assertFalse($reference->equals(new ExternalReference('manual', 'ORD-1')));
    }
}
