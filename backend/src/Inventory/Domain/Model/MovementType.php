<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

enum MovementType: string
{
    case RECEIPT = 'receipt';
    case ISSUE = 'issue';
    case TRANSFER = 'transfer';
    case ADJUSTMENT = 'adjustment';
}
