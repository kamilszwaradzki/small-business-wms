<?php

declare(strict_types=1);

namespace App\Catalog\UI\Http;

use App\Catalog\Domain\Model\Unit;

final class UnitLabel
{
    public static function for(Unit $unit): string
    {
        return match ($unit) {
            Unit::PCS => 'szt.',
            Unit::KG => 'kg',
            Unit::LITER => 'l',
            Unit::BOX => 'karton',
        };
    }

    /** @return array<string, string> unit value => label */
    public static function all(): array
    {
        $labels = [];
        foreach (Unit::cases() as $unit) {
            $labels[$unit->value] = self::for($unit);
        }

        return $labels;
    }
}
