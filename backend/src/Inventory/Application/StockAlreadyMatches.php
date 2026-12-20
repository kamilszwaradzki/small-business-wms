<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use RuntimeException;

/** The counted quantity equals the stock on hand, so there is nothing to record. */
final class StockAlreadyMatches extends RuntimeException
{
}
