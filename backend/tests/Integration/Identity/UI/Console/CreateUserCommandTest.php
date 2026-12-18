<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity\UI\Console;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class CreateUserCommandTest extends KernelTestCase
{
    private const PASSWORD = 'correct-horse-battery';

    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->tester = new CommandTester((new Application($kernel))->find('app:user:create'));
    }

    public function testCreatesAdminWithVerifiablePassword(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $this->tester->execute(['email' => 'Admin@Example.com', '--role' => 'admin']);

        $this->tester->assertCommandIsSuccessful();

        $user = $this->users()->byEmail(new Email('admin@example.com'));
        self::assertNotNull($user);
        self::assertSame(Role::ADMIN, $user->role());
        self::assertNotSame(self::PASSWORD, $user->passwordHash());
        self::assertTrue(
            self::getContainer()->get(PasswordHasherFactoryInterface::class)
                ->getPasswordHasher(PasswordAuthenticatedUserInterface::class)
                ->verify($user->passwordHash(), self::PASSWORD),
        );
    }

    public function testDefaultsToWarehouseRole(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $this->tester->execute(['email' => 'picker@example.com']);

        $this->tester->assertCommandIsSuccessful();
        self::assertSame(Role::WAREHOUSE, $this->users()->byEmail(new Email('picker@example.com'))?->role());
    }

    public function testMismatchedPasswordsCreateNoUser(): void
    {
        $this->tester->setInputs([self::PASSWORD, 'something-else-entirely']);
        $exitCode = $this->tester->execute(['email' => 'user@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertNull($this->users()->byEmail(new Email('user@example.com')));
    }

    public function testUnknownRoleFailsWithoutAskingForPassword(): void
    {
        $exitCode = $this->tester->execute(['email' => 'user@example.com', '--role' => 'boss']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Wrong role', $this->tester->getDisplay());
        self::assertStringNotContainsString('password', $this->tester->getDisplay());
    }

    public function testDuplicateEmailFailsWithMessage(): void
    {
        $this->users()->save(new User(UserId::generate(), new Email('user@example.com'), 'hash', Role::WAREHOUSE));

        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $exitCode = $this->tester->execute(['email' => 'USER@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('already exists', $this->tester->getDisplay());
    }

    public function testInvalidEmailFailsWithMessage(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $exitCode = $this->tester->execute(['email' => 'not-an-email']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid email', $this->tester->getDisplay());
    }

    public function testRefusesToRunNonInteractively(): void
    {
        $exitCode = $this->tester->execute(['email' => 'user@example.com'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertNull($this->users()->byEmail(new Email('user@example.com')));
    }

    private function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }
}
