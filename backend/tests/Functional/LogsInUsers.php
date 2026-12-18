<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Identity\UI\Security\SecurityUser;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

trait LogsInUsers
{
    private function logIn(KernelBrowser $client, Role $role): void
    {
        $user = new User(
            UserId::generate(),
            new Email(strtolower($role->name).'@example.com'),
            'unused-hash',
            $role,
        );
        self::getContainer()->get(UserRepository::class)->save($user);
        $client->loginUser(SecurityUser::fromUser($user));
    }
}
