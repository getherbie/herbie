<?php

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Assets;
use InvalidArgumentException;

final class AssetsTest extends Unit
{
    private string $fixturePath;

    public function testOutputCssIsEmptyByDefault(): void
    {
        $assets = $this->createAssets();

        $this->assertSame('', $assets->outputCss());
        $this->assertSame('', $assets->outputJs());
    }

    public function testAddCssCreatesLinkTag(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/styles.css');

        $html = $assets->outputCss();

        $this->assertStringContainsString('<link', $html);
        $this->assertStringContainsString('rel="stylesheet"', $html);
        $this->assertStringContainsString('css/styles.css', $html);
    }

    public function testAddJsCreatesScriptTag(): void
    {
        $assets = $this->createAssets();
        $assets->addJs('@src/js/app.js');

        $html = $assets->outputJs();

        $this->assertStringContainsString('<script', $html);
        $this->assertStringContainsString('js/app.js', $html);
    }

    public function testAssetIsPublishedToTheWebDirectory(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/styles.css');
        $assets->outputCss();

        $this->assertFileExists($this->fixturePath . '/web/assets/css/styles.css');
    }

    /**
     * A file is published only once per process, the static cache survives
     * across instances.
     */
    public function testAssetIsPublishedOnlyOnce(): void
    {
        $marker = $this->fixturePath . '/web/assets/css/first.css';

        $first = $this->createAssets();
        $first->addCss('@src/css/first.css');
        $first->outputCss();
        // Backdate the published file so a recopy would be visible regardless
        // of the current second.
        touch($marker, time() - 10000);
        clearstatcache(true, $marker);
        $firstModified = filemtime($marker);

        $second = $this->createAssets();
        $second->addCss('@src/css/first.css');
        $second->outputCss();

        $this->assertSame($firstModified, filemtime($marker));
    }

    public function testParentAssetIsPublishedForEachActiveTheme(): void
    {
        $parent = $this->fixturePath . '/src/parent';
        $web = $this->fixturePath . '/web';

        $child = new Assets(new Alias([
            '@theme' => $this->fixturePath . '/src/child',
            '@web' => $web,
        ]), '/', [$parent]);
        $child->addCss('@theme/css/shared.css');
        $child->outputCss();

        $activeParent = new Assets(new Alias([
            '@theme' => $parent,
            '@web' => $web,
        ]), '/');
        $activeParent->addCss('@theme/css/shared.css');
        $activeParent->outputCss();

        $this->assertFileExists($web . '/assets/themes/child/css/shared.css');
        $this->assertFileExists($web . '/assets/themes/parent/css/shared.css');
    }

    public function testChangedSourceIsRepublished(): void
    {
        $src = $this->fixturePath . '/src/css/styles.css';
        $dst = $this->fixturePath . '/web/assets/css/styles.css';
        $original = file_get_contents($src);
        $originalMtime = filemtime($src);

        try {
            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();

            file_put_contents($src, $original . "\n/* changed */\n");
            touch($src, time() + 5);
            $this->resetStaticState();

            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();

            $this->assertStringContainsString('/* changed */', file_get_contents($dst));
        } finally {
            file_put_contents($src, $original);
            touch($src, $originalMtime);
        }
    }

    public function testOutputCssOnlyReturnsRequestedGroup(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/print.css', [], 'print');
        $assets->addCss('@src/css/first.css', [], 'default');

        $this->assertStringContainsString('first.css', $assets->outputCss('default'));
        $this->assertStringNotContainsString('print.css', $assets->outputCss('default'));
        $this->assertStringContainsString('print.css', $assets->outputCss('print'));
    }

    public function testAttributesAreRendered(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css', ['media' => 'print']);

        $this->assertStringContainsString('media="print"', $assets->outputCss());
    }

    public function testTimestampIsAddedWhenRequested(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');

        $this->assertStringNotContainsString('?t=', $assets->outputCss(null, false));
        $this->assertStringContainsString('?t=', $assets->outputCss(null, true));
    }

    public function testOutputCssDoesNotAddTimestampByDefault(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');

        $this->assertStringNotContainsString('?t=', $assets->outputCss());
    }

    public function testAddJsDefaultIsNotRaw(): void
    {
        $assets = $this->createAssets();
        $assets->addJs('@src/js/app.js');

        $this->assertStringContainsString('<script src=', $assets->outputJs());
    }

    public function testDuplicateAssetIsAddedOnce(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');
        $assets->addCss('@src/css/first.css');

        $this->assertSame(1, substr_count($assets->outputCss(), 'first.css'));
    }

    public function testDefaultAssetPositionAndRawFlag(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');
        $assets->addJs('@src/js/app.js');

        $class = new \ReflectionClass(Assets::class);
        $property = $class->getProperty('assets');
        $stored = $property->getValue($assets);

        $this->assertCount(2, $stored);
        $this->assertSame(1, $stored[0]['pos']);
        $this->assertFalse($stored[0]['raw']);
        $this->assertSame(1, $stored[1]['pos']);
        $this->assertFalse($stored[1]['raw']);
    }

    public function testOutputJsDoesNotAddTimestampByDefault(): void
    {
        $assets = $this->createAssets();
        $assets->addJs('@src/js/app.js');

        $this->assertSame('<script src="/assets/js/app.js"></script>', $assets->outputJs());
    }

    public function testOutputJsAddsTimestampWhenRequested(): void
    {
        $assets = $this->createAssets();
        $assets->addJs('@src/js/app.js');

        $this->assertMatchesRegularExpression(
            '#<script src="/assets/js/app\.js\?t=\d+"></script>#',
            $assets->outputJs(null, true),
        );
    }

    public function testOutputJsPublishesTheAsset(): void
    {
        $assets = $this->createAssets();
        $assets->addJs('@src/js/app.js');
        $assets->outputJs();

        $this->assertFileExists($this->fixturePath . '/web/assets/js/app.js');
    }

    public function testOutputCssUsesExactAssetUrl(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');

        $this->assertStringContainsString('href="/assets/css/first.css"', $assets->outputCss());
    }

    public function testPublishSkipsRawAssetButPublishesFollowingAsset(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('body { margin: 0; }', [], null, true);
        $assets->addCss('@src/css/first.css');
        $assets->outputCss();

        $this->assertFileExists($this->fixturePath . '/web/assets/css/first.css');
    }

    public function testThemeAssetIsResolvedFromActiveThemeBeforeFallback(): void
    {
        $web = $this->fixturePath . '/web';
        $assets = new Assets(new Alias([
            '@theme' => $this->fixturePath . '/src/child',
            '@web' => $web,
        ]), '/', [$this->fixturePath . '/src/parent']);
        $assets->addCss('@theme/css/shared.css');
        $assets->outputCss();

        // The child theme's shared.css wins over the parent fallback file.
        $this->assertStringContainsString('shared child asset', (string)file_get_contents($web . '/assets/themes/child/css/shared.css'));
    }

    public function testFreshPublishedAssetIsNotRecopied(): void
    {
        $src = $this->fixturePath . '/src/css/styles.css';
        $dst = $this->fixturePath . '/web/assets/css/styles.css';
        $originalMtime = (int)filemtime($src);

        try {
            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();
            $this->assertFileExists($dst);

            file_put_contents($dst, "garbage\n");
            $sameTime = time() - 5000;
            touch($src, $sameTime);
            touch($dst, $sameTime);
            clearstatcache(true, $src);
            clearstatcache(true, $dst);
            $this->resetStaticState();

            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();

            $this->assertSame("garbage\n", (string)file_get_contents($dst));
        } finally {
            touch($src, $originalMtime);
        }
    }

    public function testStalePublishedAssetIsRefreshedAfterRefreshInterval(): void
    {
        $src = $this->fixturePath . '/src/css/styles.css';
        $dst = $this->fixturePath . '/web/assets/css/styles.css';
        $originalMtime = (int)filemtime($src);

        try {
            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();
            $this->assertFileExists($dst);

            file_put_contents($dst, "stale garbage\n");
            touch($src, time() - 100000);
            touch($dst, time() - 90000);
            clearstatcache(true, $src);
            clearstatcache(true, $dst);
            $this->resetStaticState();

            $assets = $this->createAssets();
            $assets->addCss('@src/css/styles.css');
            $assets->outputCss();

            $this->assertSame((string)file_get_contents($src), (string)file_get_contents($dst));
        } finally {
            touch($src, $originalMtime);
        }
    }

    public function testAssetsAreSortedByPositionThenInsertionOrder(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/second.css', [], null, false, 2);
        $assets->addCss('@src/css/first.css');
        $assets->addCss('@src/css/styles.css', [], null, false, 2);

        $html = $assets->outputCss();

        $first = strpos($html, 'first.css');
        $second = strpos($html, 'second.css');
        $third = strpos($html, 'styles.css');
        $this->assertNotFalse($first);
        $this->assertNotFalse($second);
        $this->assertNotFalse($third);
        $this->assertLessThan($second, $first);
        $this->assertLessThan($third, $second);
    }

    public function testTimestampIsAppendedToUrlWhenRequested(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@src/css/first.css');

        $this->assertMatchesRegularExpression('/href="[^"]*first\.css\?t=\d+"/', $assets->outputCss(null, true));
    }

    public function testRawCssIsPrintedInline(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('body { margin: 0; }', [], null, true);

        $html = $assets->outputCss();

        $this->assertStringContainsString('<style', $html);
        $this->assertStringContainsString('body { margin: 0; }', $html);
    }

    public function testRawAssetIsNotPublished(): void
    {
        $marker = $this->fixturePath . '/web/assets/raw-not-published.css';
        $assets = $this->createAssets();
        $assets->addCss('raw-not-published', [], null, true);
        $assets->outputCss();

        $this->assertFileDoesNotExist($marker);
    }

    public function testAbsoluteUrlIsNotPublished(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('https://example.com/styles.css');

        $html = $assets->outputCss();

        $this->assertStringContainsString('https://example.com/styles.css', $html);
    }

    public function testUnknownAliasThrows(): void
    {
        $assets = $this->createAssets();
        $assets->addCss('@not-existing/styles.css');

        $this->expectException(InvalidArgumentException::class);
        $assets->outputCss();
    }

    private function createAlias(): Alias
    {
        return new Alias([
            '@src' => $this->fixturePath . '/src',
            '@web' => $this->fixturePath . '/web',
        ]);
    }

    private function createAssets(): Assets
    {
        return new Assets($this->createAlias(), '/');
    }

    protected function _before(): void
    {
        $this->fixturePath = dirname(__DIR__) . '/_data/assets';
        // Start from a clean published-assets directory: leftovers from a
        // previous (possibly killed) test or mutant run must not leak in.
        $this->removePublishedAssets();
        $this->resetStaticState();
    }

    protected function _after(): void
    {
        $this->removePublishedAssets();
        $this->resetStaticState();
    }

    /**
     * Assets caches the published files and the sort state in static properties.
     */
    private function resetStaticState(): void
    {
        $class = new \ReflectionClass(Assets::class);
        foreach (['published', 'sorted', 'counter'] as $name) {
            $property = $class->getProperty($name);
            $property->setValue(null, in_array($name, ['published'], true) ? [] : ($name === 'sorted' ? false : 0));
        }
    }

    private function removePublishedAssets(): void
    {
        $published = $this->fixturePath . '/web/assets';
        if (!is_dir($published)) {
            return;
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($published, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($iterator as $file) {
                if ($file->isDir() && !$file->isLink()) {
                    @rmdir($file->getPathname());
                } else {
                    @unlink($file->getPathname());
                }
            }
        } catch (\Throwable) {
            // ignore partially missing directories during cleanup
        }
        @rmdir($published);
    }
}
