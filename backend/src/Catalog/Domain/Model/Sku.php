<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

final readonly class Sku
{
    /** @var non-empty-string */
    private string $sku;

    public function __construct(string $sku)
    {
        $sku = $this->normalize($sku);
        if (1 !== preg_match('/^[A-Z0-9][A-Z0-9._-]{0,31}$/', $sku)) {
            throw new InvalidSku('Invalid SKU.');
        }
        $this->sku = $sku;
    }

    /** @return non-empty-string */
    public function value(): string
    {
        return $this->sku;
    }

    private function normalize(string $value): string
    {
        return strtoupper(trim($value));
    }
}
