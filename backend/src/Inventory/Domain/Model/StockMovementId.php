<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Shared\Domain\Model\InvalidId;
use Symfony\Component\Uid\Uuid;

final readonly class StockMovementId
{
    private function __construct(private Uuid $id)
    {
    }

    public function value(): Uuid
    {
        return $this->id;
    }

    public static function generate(): self
    {
        return new self(Uuid::v7());
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidId('Invalid stock movement identifier');
        }

        return new self(Uuid::fromString($value));
    }

    public function equals(self $other): bool
    {
        return $this->value()->equals($other->value());
    }

    public function __toString(): string
    {
        return $this->id->toRfc4122();
    }
}
