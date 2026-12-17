<?php

declare(strict_types=1);

namespace App\Identity\Domain\Model;

enum Role: string
{
    case ADMIN = 'ROLE_ADMIN';
    case WAREHOUSE = 'ROLE_WAREHOUSE';
}
