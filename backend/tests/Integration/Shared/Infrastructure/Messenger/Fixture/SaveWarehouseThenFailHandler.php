<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messenger\Fixture;

use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Domain\Model\WarehouseId;
use RuntimeException;

final readonly class SaveWarehouseThenFailHandler
{
    public function __construct(private WarehouseRepository $warehouses)
    {
    }

    public function __invoke(SaveWarehouseThenFail $command): void
    {
        $this->warehouses->save(new Warehouse(WarehouseId::generate(), new WarehouseCode($command->code), 'Doomed', null));

        throw new RuntimeException('Failure after the write.');
    }
}
