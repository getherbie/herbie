<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\support\RedirectsService;
use herbie\plugins\admin\trash\TrashService;
use herbie\SiteConfigDataLoader;

/**
 * @coversDefaultClass \herbie\plugins\admin\support\RedirectsService
 */
final class AdminRedirectsServiceTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-redirects-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/config', 0755, true);
        file_put_contents(
            $this->root . '/config/main.php',
            "<?php\n\nreturn [\n    'urls' => ['web' => '/'],\n];\n",
        );
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    /**
     * @covers ::record
     */
    public function testRecordCreatesSectionAndCollapsesChains(): void
    {
        $service = $this->redirectsService();

        $service->record(['old-page' => 'new-page']);
        $config = $this->siteConfig();
        $this->assertSame(['old-page' => ['new-page', 301]], $config['redirects'] ?? null);
        $this->assertSame(['web' => '/'], $config['urls'] ?? null);

        $service->record(['new-page' => 'final-page']);
        $config = $this->siteConfig();
        $this->assertSame([
            'old-page' => ['final-page', 301],
            'new-page' => ['final-page', 301],
        ], $config['redirects'] ?? null);

        // Recording onto a route that has its own entry drops that entry:
        // the moved page itself now serves the target route.
        $service->record(['other' => 'old-page']);
        $config = $this->siteConfig();
        $this->assertSame([
            'new-page' => ['final-page', 301],
            'other' => ['old-page', 301],
        ], $config['redirects'] ?? null);
    }

    /**
     * @covers ::record
     */
    public function testRecordWithoutPairsLeavesConfigUntouched(): void
    {
        $before = (string)file_get_contents($this->root . '/config/main.php');

        $this->redirectsService()->record(['same' => 'same', '' => 'x']);

        $this->assertSame($before, (string)file_get_contents($this->root . '/config/main.php'));
    }

    private function redirectsService(): RedirectsService
    {
        $alias = new Alias(['@site' => $this->root]);
        return new RedirectsService($alias, new TrashService($alias));
    }

    private function siteConfig(): array
    {
        $config = require $this->root . '/config/main.php';
        return (new SiteConfigDataLoader($this->root, null, true))->apply($config);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
