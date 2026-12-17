<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Model;

use App\Shared\Domain\Model\InvalidId;
use App\Shared\Domain\Model\UserId;
use PHPUnit\Framework\TestCase;

final class UserIdTest extends TestCase
{
    public function testFromStringWorking(): void
    {
        $usr = UserId::generate();
        $restored = UserId::fromString((string) $usr);
        self::assertTrue($usr->equals($restored));
    }

    public function testEqualsWorking(): void
    {
        $usr = UserId::generate();
        $usr2 = UserId::generate();
        self::assertFalse($usr->equals($usr2));
    }

    public function testIncorrectString(): void
    {
        $this->expectException(InvalidId::class);
        UserId::fromString('not-a-usr-uuid');
    }
}
