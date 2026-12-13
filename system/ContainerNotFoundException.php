<?php

declare(strict_types=1);

namespace herbie;

use Psr\Container\NotFoundExceptionInterface;

final class ContainerNotFoundException extends \InvalidArgumentException implements NotFoundExceptionInterface {}
