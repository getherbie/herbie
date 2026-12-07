<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\commands\ClearFilesCommand;
use herbie\Config;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversDefaultClass \herbie\commands\ClearFilesCommand
 */
final class ClearFilesCommandTest extends Unit
{
    private string $root;
    private Config $config;

    /** @var array<string, string> */
    private array $paths = [];

    #[\Override]
    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-clear-files-' . bin2hex(random_bytes(8));
        $site = $this->root . '/site';
        $web = $this->root . '/web';
        $this->config = new Config([
            'paths' => [
                'site' => $site,
                'web' => $web,
            ],
        ]);
        $this->paths = [
            'site-cache-system' => $site . '/runtime/cache/system',
            'site-cache-twig' => $site . '/runtime/cache/twig',
            'site-log' => $site . '/runtime/log',
            'web-assets' => $web . '/assets',
            'web-cache' => $web . '/cache',
        ];
        foreach ($this->paths as $path) {
            mkdir($path, 0755, true);
            file_put_contents($path . '/file.txt', 'content');
        }
        mkdir($this->paths['site-cache-system'] . '/sub', 0755, true);
        file_put_contents($this->paths['site-cache-system'] . '/sub/nested.txt', 'nested');
        file_put_contents($this->paths['site-cache-system'] . '/.gitignore', '');
        file_put_contents($this->paths['web-assets'] . '/.gitkeep', '');
    }

    #[\Override]
    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($path);
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new ClearFilesCommand($this->config));
    }

    /**
     * @covers ::execute
     */
    public function testDefaultClearsAllPathsButKeepsIgnoreFiles(): void
    {
        $tester = $this->tester();
        $status = $tester->execute([]);

        $this->assertSame(0, $status);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('All files cleared.', $display);
        foreach ($this->paths as $key => $path) {
            $this->assertStringContainsString(sprintf('Clearing files (%s): %s', $key, $path), $display);
            $this->assertFileDoesNotExist($path . '/file.txt', $key);
        }
        $this->assertFileDoesNotExist($this->paths['site-cache-system'] . '/sub/nested.txt');
        $this->assertDirectoryDoesNotExist($this->paths['site-cache-system'] . '/sub');
        $this->assertFileExists($this->paths['site-cache-system'] . '/.gitignore');
        $this->assertFileExists($this->paths['web-assets'] . '/.gitkeep');
    }

    /**
     * @covers ::execute
     */
    public function testPrefixTypeClearsOnlyMatchingPaths(): void
    {
        $tester = $this->tester();
        $status = $tester->execute(['type' => 'site-cache']);

        $this->assertSame(0, $status);
        $this->assertFileDoesNotExist($this->paths['site-cache-system'] . '/file.txt');
        $this->assertFileDoesNotExist($this->paths['site-cache-twig'] . '/file.txt');
        $this->assertFileExists($this->paths['site-log'] . '/file.txt');
        $this->assertFileExists($this->paths['web-assets'] . '/file.txt');
        $this->assertFileExists($this->paths['web-cache'] . '/file.txt');
        $this->assertStringNotContainsString('site-log', $tester->getDisplay());
    }

    /**
     * @covers ::execute
     */
    public function testSingleTypeClearsOnlyThatPath(): void
    {
        $status = $this->tester()->execute(['type' => 'web-assets']);

        $this->assertSame(0, $status);
        $this->assertFileDoesNotExist($this->paths['web-assets'] . '/file.txt');
        $this->assertFileExists($this->paths['site-cache-system'] . '/file.txt');
        $this->assertFileExists($this->paths['web-cache'] . '/file.txt');
    }

    /**
     * @covers ::execute
     */
    public function testUnknownTypeClearsNothing(): void
    {
        $tester = $this->tester();
        $status = $tester->execute(['type' => 'bogus']);

        $this->assertSame(0, $status);
        $this->assertSame('All files cleared.', trim($tester->getDisplay()));
        foreach ($this->paths as $path) {
            $this->assertFileExists($path . '/file.txt');
        }
    }
}
