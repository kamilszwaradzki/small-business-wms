<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;

final readonly class CreateUserHandler
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwordHasher,
    ) {
    }

    public function __invoke(CreateUser $command): void
    {
        if (mb_strlen($command->plainPassword()) < 12) {
            throw new PasswordTooShort('Password must have at least 12 characters.');
        }

        $found = $this->users->byEmail($command->email());
        if (null !== $found) {
            throw new UserAlreadyExists('A user with this email already exists.');
        }

        $user = new User(
            $command->id(),
            $command->email(),
            $this->passwordHasher->hash($command->plainPassword()),
            $command->role(),
        );

        $this->users->save($user);
    }
}
