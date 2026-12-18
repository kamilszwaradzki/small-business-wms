<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

final readonly class WarehouseCode
{
    /** @var non-empty-string */
    private string $code;

    public function __construct(string $warehouseCode)
    {
        $warehouseCode = $this->normalize($warehouseCode);
        if (1 !== preg_match('/^[A-Z0-9-]{2,10}$/', $warehouseCode)) {
            throw new InvalidWarehouseCode('Invalid warehouse code.');
        }
        $this->code = $warehouseCode;
    }

    /** @return non-empty-string */
    public function value(): string
    {
        return $this->code;
    }

    private function normalize(string $value): string
    {
        return strtoupper(trim($value));
    }
}
