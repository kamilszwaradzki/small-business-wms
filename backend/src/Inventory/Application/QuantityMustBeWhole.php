<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use RuntimeException;

final class QuantityMustBeWhole extends RuntimeException
{
}
