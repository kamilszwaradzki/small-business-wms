<?php

declare(strict_types=1);

namespace App\Identity\UI\Security;

use App\Shared\Application\CurrentUser;
use App\Shared\Domain\Model\UserId;
use LogicException;
use Override;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class SecurityCurrentUser implements CurrentUser
{
    public function __construct(
        private Security $security,
    ) {
    }

    #[Override]
    public function id(): UserId
    {
        $user = $this->security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new LogicException('Nobody is logged in.');
        }

        return $user->id();
    }
}
