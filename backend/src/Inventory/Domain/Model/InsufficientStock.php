<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Shared\Domain\Model\Quantity;
use DomainException;

final class InsufficientStock extends DomainException
{
    public function __construct(
        string $message,
        public readonly Quantity $available,
        public readonly Quantity $reserved,
    ) {
        parent::__construct($message);
    }
}
