<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use Composer\InstalledVersions;
use herbie\Application;

final class ApplicationTest extends Unit
{
    public function testIsDebugParsesBooleanEnvValues(): void
    {
        $previous = getenv('HERBIE_DEBUG');
        try {
            foreach (['1' => true, 'true' => true, 'yes' => true, '0' => false, 'false' => false, 'no' => false, '' => false] as $value => $expected) {
                putenv('HERBIE_DEBUG=' . $value);
                $this->assertSame($expected, Application::isDebug(), sprintf('HERBIE_DEBUG=%s', $value));
            }
            putenv('HERBIE_DEBUG');
            $this->assertFalse(Application::isDebug());
        } finally {
            putenv($previous === false ? 'HERBIE_DEBUG' : 'HERBIE_DEBUG=' . $previous);
        }
    }

    public function testGetHerbiePathAppendsSuffix(): void
    {
        $this->assertSame(
            dirname(__DIR__, 2) . '/config/defaults.php',
            Application::getHerbiePath('/config/defaults.php'),
        );
    }

    public function testVersionDerivesFromComposerInstalledVersions(): void
    {
        $pretty = InstalledVersions::getPrettyVersion('getherbie/herbie');
        $expected = $pretty === null ? null
            : (str_starts_with($pretty, 'v') ? substr($pretty, 1) : $pretty);
        $this->assertSame($expected, Application::version());
    }
}
