<?php

declare(strict_types=1);

use App\Inventory\Application\FulfilReservation;
use App\Inventory\Application\ReleaseReservation;
use App\Inventory\Domain\Model\ReservationAlreadyClosed;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Kernel;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\UserId;
use Psr\Container\ContainerInterface;

require dirname(__DIR__, 4).'/tests/bootstrap.php';

[, $action, $reservationId, $startAt] = $argv;

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container'); // @phpstan-ignore symfonyContainer.serviceNotFound
assert($container instanceof ContainerInterface);
$bus = $container->get(CommandBus::class); // @phpstan-ignore symfonyContainer.privateService
assert($bus instanceof CommandBus);

$id = ReservationId::fromString($reservationId);
$command = match ($action) {
    'fulfil' => new FulfilReservation($id, StockMovementId::generate(), UserId::generate()),
    'release' => new ReleaseReservation($id),
    default => throw new InvalidArgumentException(sprintf('Unknown action "%s".', $action)),
};

while (microtime(true) < (float) $startAt) {
    usleep(100);
}

try {
    $bus->dispatch($command);
    echo 'ok';
} catch (ReservationAlreadyClosed) {
    echo 'closed';
}
