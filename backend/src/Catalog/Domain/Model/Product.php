<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Model\ProductId;

final class Product
{
    private const MAX_NAME_LENGTH = 150;
    private const MAX_DESCRIPTION_LENGTH = 2000;

    /** @var non-empty-string */
    private string $name;

    private Unit $unit;

    /** @var non-empty-string|null */
    private ?string $description;

    public function __construct(private ProductId $id, private Sku $sku, string $name, Unit $unit, ?string $description)
    {
        $this->rename($name);
        $this->changeUnit($unit);
        $this->changeDescription($description);
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function sku(): Sku
    {
        return $this->sku;
    }

    /** @return non-empty-string */
    public function name(): string
    {
        return $this->name;
    }

    public function unit(): Unit
    {
        return $this->unit;
    }

    /** @return non-empty-string|null */
    public function description(): ?string
    {
        return $this->description;
    }

    public function rename(string $newName): void
    {
        $newName = trim($newName);
        if ('' === $newName) {
            throw new InvalidName('Product name cannot be empty.');
        }
        if (mb_strlen($newName) > self::MAX_NAME_LENGTH) {
            throw new InvalidName(\sprintf('Product name must have at most %d characters.', self::MAX_NAME_LENGTH));
        }
        $this->name = $newName;
    }

    public function changeUnit(Unit $newUnit): void
    {
        $this->unit = $newUnit;
    }

    public function changeDescription(?string $newDescription): void
    {
        $newDescription = null === $newDescription ? '' : trim($newDescription);
        if ('' === $newDescription) {
            $this->description = null;

            return;
        }
        if (mb_strlen($newDescription) > self::MAX_DESCRIPTION_LENGTH) {
            throw new InvalidDescription(\sprintf('Description must have at most %d characters.', self::MAX_DESCRIPTION_LENGTH));
        }
        $this->description = $newDescription;
    }
}
