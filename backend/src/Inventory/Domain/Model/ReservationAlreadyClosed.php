<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use DomainException;

final class ReservationAlreadyClosed extends DomainException
{
}
