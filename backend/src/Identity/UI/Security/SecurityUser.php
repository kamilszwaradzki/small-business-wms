<?php

declare(strict_types=1);

namespace App\Identity\UI\Security;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Shared\Domain\Model\UserId;
use Deprecated;
use Override;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class SecurityUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @param non-empty-string $email */
    public function __construct(
        private UserId $id,
        private string $email,
        private Role $role,
        private string $passwordHash,
    ) {
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function role(): Role
    {
        return $this->role;
    }

    public static function fromUser(User $user): self
    {
        return new self(
            $user->id(),
            $user->email()->value(),
            $user->role(),
            $user->passwordHash(),
        );
    }

    /** @return non-empty-string */
    #[Override]
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    #[Override]
    public function getRoles(): array
    {
        return [$this->role->value];
    }

    #[Override]
    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    #[Override]
    #[Deprecated]
    public function eraseCredentials(): void
    {
    }
}
