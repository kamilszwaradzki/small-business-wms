<?php

declare(strict_types=1);

namespace App\Shared\Domain\Model;

use Symfony\Component\Uid\Uuid;

final readonly class UserId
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
            throw new InvalidId('Invalid user identifier');
        }

        return new self(Uuid::fromString($value));
    }

    public function equals(self $otherUsrId): bool
    {
        return $this->value()->equals($otherUsrId->value());
    }

    public function __toString(): string
    {
        return $this->id->toRfc4122();
    }
}
