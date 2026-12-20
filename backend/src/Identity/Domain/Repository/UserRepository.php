<?php

declare(strict_types=1);

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Model\User;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;

interface UserRepository
{
    public function save(User $user): void;

    public function byEmail(Email $email): ?User;

    /**
     * @param list<UserId> $userIds
     *
     * @return list<User>
     */
    public function byIds(array $userIds): array;
}
