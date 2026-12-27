<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
use LogicException;

/**
 * Stock of one product in one warehouse. Reserved stock is still on hand, but issues cannot take it.
 */
final class StockLevel
{
    private Quantity $reserved;

    private function __construct(private ProductId $productId, private WarehouseId $warehouseId, private Quantity $onHand)
    {
        $this->reserved = Quantity::zero();
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function warehouseId(): WarehouseId
    {
        return $this->warehouseId;
    }

    public function onHand(): Quantity
    {
        return $this->onHand;
    }

    public function reserved(): Quantity
    {
        return $this->reserved;
    }

    public function available(): Quantity
    {
        return $this->onHand->subtract($this->reserved);
    }

    public static function empty(ProductId $productId, WarehouseId $warehouseId): self
    {
        return new self($productId, $warehouseId, Quantity::zero());
    }

    public function increase(Quantity $quantity): void
    {
        $this->onHand = $this->onHand->add($quantity);
    }

    /** Takes stock that is not reserved: issues, transfers, adjustments and counts all go through here. */
    public function decrease(Quantity $quantity): void
    {
        $this->assertAvailable($quantity, 'take');
        $this->onHand = $this->onHand->subtract($quantity);
    }

    /**
     * Takes stock that is physically gone, as found by a count or a damage report. Reserved stock
     * is no exception, so this may leave more reserved than on hand: the caller then has to release
     * reservations until isOverReserved() is false, which the database enforces.
     */
    public function writeOff(Quantity $quantity): void
    {
        if ($quantity->isGreaterThan($this->onHand)) {
            throw new InsufficientStock(\sprintf('Cannot write off %s, only %s on hand.', $quantity->toString(), $this->onHand->toString()), $this->onHand, Quantity::zero());
        }
        $this->onHand = $this->onHand->subtract($quantity);
    }

    public function isOverReserved(): bool
    {
        return $this->reserved->isGreaterThan($this->onHand);
    }

    public function reserve(Quantity $quantity): void
    {
        $this->assertAvailable($quantity, 'reserve');
        $this->reserved = $this->reserved->add($quantity);
    }

    public function releaseReservation(Quantity $quantity): void
    {
        $this->assertReserved($quantity, 'release');
        $this->reserved = $this->reserved->subtract($quantity);
    }

    /** Ships reserved stock: it leaves the warehouse and stops being reserved in one step. */
    public function fulfilReservation(Quantity $quantity): void
    {
        $this->assertReserved($quantity, 'fulfil');
        $this->reserved = $this->reserved->subtract($quantity);
        $this->onHand = $this->onHand->subtract($quantity);
    }

    /** Reservations track their own quantity, so a shortfall here is a bug, not a user error. */
    private function assertReserved(Quantity $quantity, string $action): void
    {
        if ($quantity->isGreaterThan($this->reserved)) {
            throw new LogicException(\sprintf('Cannot %s %s, only %s reserved.', $action, $quantity->toString(), $this->reserved->toString()));
        }
    }

    private function assertAvailable(Quantity $quantity, string $action): void
    {
        $available = $this->available();
        if ($quantity->isGreaterThan($available)) {
            throw new InsufficientStock(\sprintf('Cannot %s %s, only %s available.', $action, $quantity->toString(), $available->toString()), $available, $this->reserved);
        }
    }
}
