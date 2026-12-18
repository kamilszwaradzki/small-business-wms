<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\CreateUser;
use App\Identity\Application\CreateUserHandler;
use App\Identity\Application\PasswordHasher;
use App\Identity\Application\PasswordTooShort;
use App\Identity\Application\UserAlreadyExists;
use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use PHPUnit\Framework\TestCase;

final class CreateUserHandlerTest extends TestCase
{
    public function testSavesUserWithHashedPassword(): void
    {
        $command = $this->command('correct-horse-battery');

        $users = $this->createMock(UserRepository::class);
        $users->method('byEmail')->willReturn(null);
        $users
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (User $user) use ($command): bool {
                self::assertTrue($user->id()->equals($command->id()));
                self::assertSame('user@example.com', $user->email()->value());
                self::assertSame('hashed:correct-horse-battery', $user->passwordHash());
                self::assertSame(Role::ADMIN, $user->role());

                return true;
            }));

        (new CreateUserHandler($users, $this->hasher()))($command);
    }

    public function testRejectsDuplicateEmail(): void
    {
        $command = $this->command('correct-horse-battery');
        $existing = new User(UserId::generate(), new Email('user@example.com'), 'hash', Role::WAREHOUSE);

        $users = $this->createMock(UserRepository::class);
        $users->method('byEmail')->willReturn($existing);
        $users->expects(self::never())->method('save');

        $this->expectException(UserAlreadyExists::class);

        (new CreateUserHandler($users, $this->hasher()))($command);
    }

    public function testRejectsShortPasswordBeforeTouchingRepository(): void
    {
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::never())->method('byEmail');
        $users->expects(self::never())->method('save');

        $this->expectException(PasswordTooShort::class);

        (new CreateUserHandler($users, $this->hasher()))($this->command('elevenchars'));
    }

    public function testAcceptsPasswordOfExactlyTwelveCharacters(): void
    {
        $users = $this->createMock(UserRepository::class);
        $users->method('byEmail')->willReturn(null);
        $users->expects(self::once())->method('save');

        (new CreateUserHandler($users, $this->hasher()))($this->command('twelve-chars'));
    }

    private function command(string $password): CreateUser
    {
        return new CreateUser(UserId::generate(), new Email('User@Example.com'), $password, Role::ADMIN);
    }

    private function hasher(): PasswordHasher
    {
        return new class implements PasswordHasher {
            public function hash(string $plain): string
            {
                return 'hashed:'.$plain;
            }
        };
    }
}
