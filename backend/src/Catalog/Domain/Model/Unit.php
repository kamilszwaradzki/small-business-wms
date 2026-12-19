<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

enum Unit: string
{
    case PCS = 'pcs';
    case KG = 'kg';
    case LITER = 'l';
    case BOX = 'box';
}
