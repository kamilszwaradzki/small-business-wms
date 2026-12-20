<?php

declare(strict_types=1);

namespace App\Shared\Application\Catalog;

use App\Shared\Domain\Model\ProductId;

final readonly class CatalogProduct
{
    public function __construct(
        private ProductId $id,
        private bool $wholeUnitsOnly,
        private string $sku,
        private string $name,
        private string $unit,
    ) {
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function wholeUnitsOnly(): bool
    {
        return $this->wholeUnitsOnly;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** Unit code, e.g. "kg" or "pcs"; translate it with the "units" domain. */
    public function unit(): string
    {
        return $this->unit;
    }
}
