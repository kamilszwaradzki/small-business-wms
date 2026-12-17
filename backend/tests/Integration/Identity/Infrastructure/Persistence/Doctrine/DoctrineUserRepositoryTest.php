<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Infrastructure\Persistence\Doctrine\DoctrineUserRepository;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineUserRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()
            ->get(EntityManagerInterface::class);
    }

    public function testFindsUserByEmailIgnoringCase(): void
    {
        $users = new DoctrineUserRepository($this->entityManager);

        $email = new Email('email@example.com');
        $passwordHash = 'hashed-password';
        $role = Role::WAREHOUSE;

        $user = new User(UserId::generate(), $email, $passwordHash, $role);
        $users->save($user);

        $this->entityManager->clear();

        $byEmail = $users->byEmail(new Email('EMAIL@Example.com'));
        $this->assertNotNull($byEmail);
        $this->assertTrue($byEmail->id()->equals($user->id()));
        $this->assertSame($email->value(), $byEmail->email()->value());
        $this->assertSame($role, $byEmail->role());
        $this->assertSame($passwordHash, $byEmail->passwordHash());
    }
}
