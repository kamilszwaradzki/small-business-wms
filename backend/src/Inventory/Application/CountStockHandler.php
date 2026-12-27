<?php

declare(strict_types=1);

namespace App\Inventory\Application;

use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use Psr\Clock\ClockInterface;

final readonly class CountStockHandler
{
    public const REASON = 'Inwentaryzacja';

    public function __construct(
        private MovementGuard $guard,
        private StockLevelRepository $levels,
        private StockMovementRepository $movements,
        private ClockInterface $clock,
        private ExcessReservations $excessReservations,
    ) {
    }

    public function __invoke(CountStock $command): void
    {
        $now = $this->clock->now();
        $this->guard->assertWarehouseExists($command->warehouseId());
        $this->guard->assertCanMove($command->productId(), $command->counted());

        // The difference depends on the stock on hand, so it is read only once the level is locked.
        $level = $this->levels->lockOrCreate($command->productId(), $command->warehouseId());
        $onHand = $level->onHand();
        $counted = $command->counted();
        if ($counted->equals($onHand)) {
            throw new StockAlreadyMatches(\sprintf('Counted %s, which is what is on hand.', $counted->toString()));
        }

        $increase = $counted->isGreaterThan($onHand);
        $difference = $increase ? $counted->subtract($onHand) : $onHand->subtract($counted);
        $note = trim($command->note() ?? '');
        $reason = '' === $note ? self::REASON : self::REASON.': '.$note;

        $movement = $increase ? StockMovement::adjustUp(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $difference,
            $reason,
            $command->countedBy(),
            $now,
        ) : StockMovement::adjustDown(
            $command->id(),
            $command->productId(),
            $command->warehouseId(),
            $difference,
            $reason,
            $command->countedBy(),
            $now,
        );

        if ($increase) {
            $level->increase($difference);
        } else {
            // Goods found missing are gone, reserved or not: see ADR 0004.
            $level->writeOff($difference);
            $this->excessReservations->release($level, $now);
        }

        $this->movements->add($movement);
        $this->levels->save($level);
    }
}
