<?php

declare(strict_types=1);

namespace App\Shared\Application\Catalog;

use App\Shared\Domain\Model\ProductId;

final readonly class CatalogProduct
{
    public function __construct(private ProductId $id, private bool $wholeUnitsOnly)
    {
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function wholeUnitsOnly(): bool
    {
        return $this->wholeUnitsOnly;
    }
}
