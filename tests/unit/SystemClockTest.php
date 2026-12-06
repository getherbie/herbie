<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use herbie\SystemClock;
use Psr\Clock\ClockInterface;

final class SystemClockTest extends Unit
{
    public function testImplementsPsr20ClockInterface(): void
    {
        $clock = new SystemClock(new DateTimeZone('Europe/Zurich'));

        $this->assertInstanceOf(ClockInterface::class, $clock);
        $this->assertInstanceOf(DateTimeImmutable::class, $clock->now());
    }

    public function testNowUsesConfiguredTimezone(): void
    {
        $clock = new SystemClock(new DateTimeZone('Europe/Zurich'));
        $now = $clock->now();

        $this->assertSame('Europe/Zurich', $now->getTimezone()->getName());
        $this->assertEqualsWithDelta(time(), $now->getTimestamp(), 2);
    }
}
