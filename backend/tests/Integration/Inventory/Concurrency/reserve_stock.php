<?php

declare(strict_types=1);

// Worker for ReserveStockConcurrencyTest: reserves two units in its own process and connection.
// Prints "ok" or "insufficient"; any other failure ends with a non-zero exit code.

use App\Inventory\Application\ReserveStock;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\ReservationId;
use App\Kernel;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use Psr\Container\ContainerInterface;

require dirname(__DIR__, 4).'/tests/bootstrap.php';

[, $productId, $warehouseId, $startAt] = $argv;

// Debug mode makes the kernel rebuild a stale container, as PHPUnit's own kernel does.
$kernel = new Kernel('test', true);
$kernel->boot();
// The test container exists only in the test environment and exposes private services;
// PHPStan reads the dev container, so it cannot see either.
$container = $kernel->getContainer()->get('test.service_container'); // @phpstan-ignore symfonyContainer.serviceNotFound
assert($container instanceof ContainerInterface);
$bus = $container->get(CommandBus::class); // @phpstan-ignore symfonyContainer.privateService
assert($bus instanceof CommandBus);

// Both workers boot at different speeds; start the reservation at the same moment.
while (microtime(true) < (float) $startAt) {
    usleep(100);
}

try {
    $bus->dispatch(new ReserveStock(
        ReservationId::generate(),
        ProductId::fromString($productId),
        WarehouseId::fromString($warehouseId),
        Quantity::fromString('2'),
        new ExternalReference('manual', 'ORD-'.getmypid()),
        UserId::generate(),
    ));
    echo 'ok';
} catch (InsufficientStock) {
    echo 'insufficient';
}
