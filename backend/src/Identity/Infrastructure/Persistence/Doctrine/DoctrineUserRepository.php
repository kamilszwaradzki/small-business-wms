<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Shared\Domain\Model\Email;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineUserRepository implements UserRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(User $user): void
    {
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function byEmail(Email $email): ?User
    {
        return $this->entityManager
            ->getRepository(User::class)
            ->findOneBy([
                'email.email' => $email->value(),
            ]);
    }

    #[Override]
    public function byIds(array $userIds): array
    {
        if ([] === $userIds) {
            return [];
        }

        return array_values(
            $this->entityManager
                ->getRepository(User::class)
                ->findBy(['id' => $userIds]),
        );
    }
}
