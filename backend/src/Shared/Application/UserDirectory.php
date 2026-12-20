<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\Model\UserId;

/** Lets other modules show who did something without knowing how users are stored. */
interface UserDirectory
{
    /**
     * @param list<UserId> $userIds
     *
     * @return array<string, string> user id => name to show; unknown ids are left out
     */
    public function namesFor(array $userIds): array;
}
