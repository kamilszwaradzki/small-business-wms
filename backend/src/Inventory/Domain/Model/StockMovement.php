<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Model;

use App\Inventory\Domain\Event\StockAdjusted;
use App\Inventory\Domain\Event\StockIssued;
use App\Inventory\Domain\Event\StockReceived;
use App\Inventory\Domain\Event\StockTransferred;
use App\Shared\Domain\Event\RecordsEvents;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use DateTimeImmutable;

final class StockMovement
{
    use RecordsEvents;

    private function __construct(private StockMovementId $id, private MovementType $type, private ProductId $productId, private Quantity $quantity, private ?WarehouseId $from, private ?WarehouseId $to, private ?ExternalReference $reference, private ?string $reason, private DateTimeImmutable $occurredAt, private UserId $createdBy)
    {
    }

    public function id(): StockMovementId
    {
        return $this->id;
    }

    public function type(): MovementType
    {
        return $this->type;
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function quantity(): Quantity
    {
        return $this->quantity;
    }

    public function from(): ?WarehouseId
    {
        return $this->from;
    }

    public function to(): ?WarehouseId
    {
        return $this->to;
    }

    public function reference(): ?ExternalReference
    {
        return $this->reference;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function createdBy(): UserId
    {
        return $this->createdBy;
    }

    public static function receipt(StockMovementId $id, ProductId $productId, WarehouseId $to, Quantity $quantity, ?ExternalReference $reference, UserId $createdBy, DateTimeImmutable $occurredAt): self
    {
        $movement = new self($id, MovementType::RECEIPT, $productId, self::positive($quantity), null, $to, $reference, null, $occurredAt, $createdBy);
        $movement->recordThat(new StockReceived($id, $productId, $to, $quantity, $reference, $occurredAt));

        return $movement;
    }

    public static function issue(StockMovementId $id, ProductId $productId, WarehouseId $from, Quantity $quantity, ?ExternalReference $reference, UserId $createdBy, DateTimeImmutable $occurredAt): self
    {
        $movement = new self($id, MovementType::ISSUE, $productId, self::positive($quantity), $from, null, $reference, null, $occurredAt, $createdBy);
        $movement->recordThat(new StockIssued($id, $productId, $from, $quantity, $reference, $occurredAt));

        return $movement;
    }

    public static function transfer(StockMovementId $id, ProductId $productId, WarehouseId $from, WarehouseId $to, Quantity $quantity, ?ExternalReference $reference, UserId $createdBy, DateTimeImmutable $occurredAt): self
    {
        if ($from->equals($to)) {
            throw new InvalidMovement('Transfer needs two different warehouses.');
        }
        $movement = new self($id, MovementType::TRANSFER, $productId, self::positive($quantity), $from, $to, $reference, null, $occurredAt, $createdBy);
        $movement->recordThat(new StockTransferred($id, $productId, $from, $to, $quantity, $reference, $occurredAt));

        return $movement;
    }

    public static function adjustUp(StockMovementId $id, ProductId $productId, WarehouseId $to, Quantity $quantity, string $reason, UserId $createdBy, DateTimeImmutable $occurredAt): self
    {
        $reason = self::validReason($reason);
        $movement = new self($id, MovementType::ADJUSTMENT, $productId, self::positive($quantity), null, $to, null, $reason, $occurredAt, $createdBy);
        $movement->recordThat(new StockAdjusted($id, $productId, $to, $quantity, true, $reason, $occurredAt));

        return $movement;
    }

    public static function adjustDown(StockMovementId $id, ProductId $productId, WarehouseId $from, Quantity $quantity, string $reason, UserId $createdBy, DateTimeImmutable $occurredAt): self
    {
        $reason = self::validReason($reason);
        $movement = new self($id, MovementType::ADJUSTMENT, $productId, self::positive($quantity), $from, null, null, $reason, $occurredAt, $createdBy);
        $movement->recordThat(new StockAdjusted($id, $productId, $from, $quantity, false, $reason, $occurredAt));

        return $movement;
    }

    private static function positive(Quantity $quantity): Quantity
    {
        if ($quantity->isZero()) {
            throw new InvalidMovement('Movement quantity must be greater than zero.');
        }

        return $quantity;
    }

    private static function validReason(string $reason): string
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new InvalidMovement('Adjustment needs a reason.');
        }
        if (mb_strlen($reason) > 255) {
            throw new InvalidMovement('Reason must have at most 255 characters.');
        }

        return $reason;
    }
}
