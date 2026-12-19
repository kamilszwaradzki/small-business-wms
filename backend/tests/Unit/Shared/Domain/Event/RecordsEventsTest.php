<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Event;

use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\RecordsEvents;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RecordsEventsTest extends TestCase
{
    public function testReleasesEventsInRecordedOrderOnlyOnce(): void
    {
        $first = $this->event();
        $second = $this->event();
        $aggregate = new class {
            use RecordsEvents;

            public function doSomething(DomainEvent $event): void
            {
                $this->recordThat($event);
            }
        };

        $aggregate->doSomething($first);
        $aggregate->doSomething($second);

        self::assertSame([$first, $second], $aggregate->releaseEvents());
        self::assertSame([], $aggregate->releaseEvents());
    }

    public function testStartsWithoutEvents(): void
    {
        $aggregate = new class {
            use RecordsEvents;

            public function doSomething(DomainEvent $event): void
            {
                $this->recordThat($event);
            }
        };

        self::assertSame([], $aggregate->releaseEvents());
    }

    private function event(): DomainEvent
    {
        return new class implements DomainEvent {
            private DateTimeImmutable $occurredAt;

            public function __construct()
            {
                $this->occurredAt = new DateTimeImmutable();
            }

            public function occurredAt(): DateTimeImmutable
            {
                return $this->occurredAt;
            }
        };
    }
}
