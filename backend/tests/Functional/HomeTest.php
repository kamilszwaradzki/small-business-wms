<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Identity\UI\Security\SecurityUser;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeTest extends WebTestCase
{
    public function testHomePageRendersLayout(): void
    {
        $client = static::createClient();
        $user = new User(UserId::generate(), new Email('warehouse@example.com'), 'unused-hash', Role::WAREHOUSE);
        self::getContainer()->get(UserRepository::class)->save($user);
        $client->loginUser(SecurityUser::fromUser($user));

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav');
        self::assertSelectorExists('main');
        self::assertSelectorExists('nav a[aria-current="page"]');
        self::assertSelectorExists('link[href="/css/pico.min.css"]');
        self::assertSelectorExists('link[href="/css/app.css"]');
    }
}
