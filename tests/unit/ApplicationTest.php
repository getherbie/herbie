<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Application;

final class ApplicationTest extends Unit
{
    public function testGetHerbiePathAppendsSuffix(): void
    {
        $this->assertSame(
            dirname(__DIR__, 2) . '/config/defaults.php',
            Application::getHerbiePath('/config/defaults.php'),
        );
    }
}
