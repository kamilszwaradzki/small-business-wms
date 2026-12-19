<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface CommandBus
{
    /**
     * Runs the command's handler in one transaction. Exceptions from the handler are rethrown as they are.
     */
    public function dispatch(object $command): void;
}
