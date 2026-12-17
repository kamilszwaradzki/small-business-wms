<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Model;

use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\InvalidEmail;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testEmailIsInvalid(): void
    {
        $this->expectException(InvalidEmail::class);

        new Email('kam_wp.pl');
    }

    public function testEmailIsEmpty(): void
    {
        $this->expectException(InvalidEmail::class);

        new Email('  ');
    }

    public function testEmailNormalize(): void
    {
        $email = new Email(' Kam@wp.pl ');
        self::assertSame('kam@wp.pl', $email->value());
    }
}
