<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messenger\Fixture;

final readonly class SaveWarehouseThenFail
{
    public function __construct(public string $code)
    {
    }
}
