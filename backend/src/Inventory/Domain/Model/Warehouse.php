<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Shared\Domain\Model\WarehouseId;

final class Warehouse
{
    private const MAX_NAME_LENGTH = 100;
    private const MAX_ADDRESS_LENGTH = 255;

    /** @var non-empty-string */
    private string $name;

    /** @var non-empty-string|null */
    private ?string $address;

    public function __construct(private WarehouseId $id, private WarehouseCode $code, string $name, ?string $address)
    {
        $this->rename($name);
        $this->changeAddress($address);
    }

    public function id(): WarehouseId
    {
        return $this->id;
    }

    public function code(): WarehouseCode
    {
        return $this->code;
    }

    /** @return non-empty-string */
    public function name(): string
    {
        return $this->name;
    }

    /** @return non-empty-string|null */
    public function address(): ?string
    {
        return $this->address;
    }

    public function rename(string $newName): void
    {
        $newName = trim($newName);
        if ('' === $newName) {
            throw new InvalidName('Warehouse name cannot be empty.');
        }
        if (mb_strlen($newName) > self::MAX_NAME_LENGTH) {
            throw new InvalidName(\sprintf('Warehouse name must have at most %d characters.', self::MAX_NAME_LENGTH));
        }
        $this->name = $newName;
    }

    public function changeAddress(?string $newAddress): void
    {
        $newAddress = null === $newAddress ? '' : trim($newAddress);
        if ('' === $newAddress) {
            $this->address = null;

            return;
        }
        if (mb_strlen($newAddress) > self::MAX_ADDRESS_LENGTH) {
            throw new InvalidAddress(\sprintf('Address must have at most %d characters.', self::MAX_ADDRESS_LENGTH));
        }
        $this->address = $newAddress;
    }
}
