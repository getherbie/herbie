<?php

declare(strict_types=1);

namespace herbie;

use DateTimeImmutable;

interface ClockInterface
{
    public function now(): DateTimeImmutable;
}
