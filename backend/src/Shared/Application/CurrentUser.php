<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\Model\UserId;
use LogicException;

interface CurrentUser
{
    /** @throws LogicException when nobody is logged in */
    public function id(): UserId;
}
