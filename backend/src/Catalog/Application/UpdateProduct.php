<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Domain\Model\Unit;
use App\Shared\Domain\Model\ProductId;

final readonly class UpdateProduct
{
    public function __construct(
        private ProductId $id, private string $name, private Unit $unit, private ?string $description,
    ) {
    }

    public function id(): ProductId
    {
        return $this->id;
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
