<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Shared\Domain\Model\ProductId;

final readonly class CreateProduct
{
    public function __construct(
        private ProductId $id, private Sku $sku, private string $name, private Unit $unit, private ?string $description,
    ) {
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function sku(): Sku
    {
        return $this->sku;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function unit(): Unit
    {
        return $this->unit;
    }

    public function description(): ?string
    {
        return $this->description;
    }
}
