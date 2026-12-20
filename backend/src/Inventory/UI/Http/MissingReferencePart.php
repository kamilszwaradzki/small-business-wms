<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use RuntimeException;

/** Only one of the two reference fields was filled in. */
final class MissingReferencePart extends RuntimeException
{
}
