<?php

declare(strict_types=1);

namespace App\Identity\UI\Security;

use App\Identity\Domain\Repository\UserRepository;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\InvalidEmail;
use Override;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<SecurityUser> */
final class UserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    #[Override]
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        try {
            $email = new Email($identifier);
        } catch (InvalidEmail) {
            throw new UserNotFoundException();
        }

        $user = $this->userRepository->byEmail($email);

        if (null === $user) {
            throw new UserNotFoundException();
        }

        return SecurityUser::fromUser($user);
    }

    #[Override]
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof SecurityUser) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    #[Override]
    public function supportsClass(string $class): bool
    {
        return SecurityUser::class === $class;
    }
}
