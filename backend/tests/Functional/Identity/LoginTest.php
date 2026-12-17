<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Identity\UI\Security\SecurityUser;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final class LoginTest extends WebTestCase
{
    private const EMAIL = 'warehouse@example.com';
    private const PASSWORD = 'correct-horse-battery';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();

        $container = self::getContainer();
        $hash = $container->get(PasswordHasherFactoryInterface::class)
            ->getPasswordHasher(SecurityUser::class)
            ->hash(self::PASSWORD);

        $container->get(UserRepository::class)
            ->save(new User(UserId::generate(), new Email(self::EMAIL), $hash, Role::WAREHOUSE));
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_csrf_token"]');
    }

    public function testValidCredentialsLogTheUserIn(): void
    {
        $this->logIn(self::EMAIL, self::PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav', self::EMAIL);
    }

    public function testEmailIsMatchedIgnoringCase(): void
    {
        $this->logIn('Warehouse@Example.com', self::PASSWORD);

        self::assertResponseRedirects('/');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->logIn(self::EMAIL, 'wrong-password');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('[role="alert"]');

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testUnknownEmailGetsTheSameErrorAsWrongPassword(): void
    {
        $this->logIn(self::EMAIL, 'wrong-password');
        $wrongPassword = $this->client->followRedirect()->filter('[role="alert"]')->text();

        $this->logIn('nobody@example.com', self::PASSWORD);
        $unknownEmail = $this->client->followRedirect()->filter('[role="alert"]')->text();

        self::assertSame($wrongPassword, $unknownEmail);
    }

    public function testLogoutEndsTheSession(): void
    {
        $this->logIn(self::EMAIL, self::PASSWORD);
        $this->client->followRedirect();

        $this->client->submitForm('Wyloguj');
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    private function logIn(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Zaloguj', [
            '_username' => $email,
            '_password' => $password,
        ]);
    }
}
