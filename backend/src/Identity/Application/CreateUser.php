<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Model\Role;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\UserId;

final readonly class CreateUser
{
    public function __construct(
        private UserId $id,
        private Email $email,
        private string $plainPassword,
        private Role $role,
    ) {
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function plainPassword(): string
    {
        return $this->plainPassword;
    }

    public function role(): Role
    {
        return $this->role;
    }
}
