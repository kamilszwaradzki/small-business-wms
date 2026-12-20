<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity\Infrastructure;

use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Identity\Infrastructure\UserDirectoryAdapter;
use App\Shared\Application\UserDirectory;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class UserDirectoryAdapterTest extends KernelTestCase
{
    private UserDirectory $directory;
    private UserRepository $users;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->users = self::getContainer()->get(UserRepository::class);
        $this->directory = new UserDirectoryAdapter($this->users);
    }

    public function testNamesKnownUsersByEmailAndLeavesOutUnknownOnes(): void
    {
        $anna = $this->givenUser('anna@example.com');
        $piotr = $this->givenUser('piotr@example.com');
        $this->givenUser('someone.else@example.com');
        $unknown = UserId::generate();

        $names = $this->directory->namesFor([$anna, $piotr, $unknown]);

        ksort($names);
        $expected = [(string) $anna => 'anna@example.com', (string) $piotr => 'piotr@example.com'];
        ksort($expected);
        self::assertSame($expected, $names);
    }

    public function testNamesNobodyForNoIds(): void
    {
        self::assertSame([], $this->directory->namesFor([]));
    }

    private function givenUser(string $email): UserId
    {
        $id = UserId::generate();
        $this->users->save(new User($id, new Email($email), 'not-a-real-hash', Role::WAREHOUSE));

        return $id;
    }
}
