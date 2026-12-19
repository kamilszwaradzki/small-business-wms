<?php

declare(strict_types=1);

namespace App\Shared\Domain\Model;

/**
 * Points at a document in another system, for example a TMS order: system "tms", id "ORD-2026-001".
 */
final readonly class ExternalReference
{
    /** @var non-empty-string */
    private string $system;

    /** @var non-empty-string */
    private string $id;

    public function __construct(string $system, string $id)
    {
        $system = strtolower(trim($system));
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{1,19}$/', $system)) {
            throw new InvalidExternalReference(\sprintf('"%s" is not a valid system name.', $system));
        }

        $id = trim($id);
        if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/', $id)) {
            throw new InvalidExternalReference(\sprintf('"%s" is not a valid external id.', $id));
        }

        $this->system = $system;
        $this->id = $id;
    }

    /** @return non-empty-string */
    public function system(): string
    {
        return $this->system;
    }

    /** @return non-empty-string */
    public function id(): string
    {
        return $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->system === $other->system && $this->id === $other->id;
    }

    public function toString(): string
    {
        return $this->system.':'.$this->id;
    }
}
