<?php

declare(strict_types=1);

namespace App\Identity\Application;

use RuntimeException;

final class UserAlreadyExists extends RuntimeException
{
}
