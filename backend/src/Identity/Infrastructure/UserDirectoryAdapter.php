<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure;

use App\Identity\Domain\Repository\UserRepository;
use App\Shared\Application\UserDirectory;
use Override;

final readonly class UserDirectoryAdapter implements UserDirectory
{
    public function __construct(
        private UserRepository $users,
    ) {
    }

    /** Users have no display name, so the email stands in for it. */
    #[Override]
    public function namesFor(array $userIds): array
    {
        $names = [];
        foreach ($this->users->byIds($userIds) as $user) {
            $names[(string) $user->id()] = $user->email()->value();
        }

        return $names;
    }
}
