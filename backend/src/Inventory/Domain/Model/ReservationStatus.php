<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

enum ReservationStatus: string
{
    case ACTIVE = 'active';
    case RELEASED = 'released';
    case FULFILLED = 'fulfilled';
}
