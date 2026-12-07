<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Cache;
use herbie\FileCache;
use herbie\Finder;
use herbie\FlatFilePagePersistence;
use herbie\NullCache;

/**
 * @coversDefaultClass \herbie\FlatFilePagePersistence
 */
class FlatFilePagePersistenceTest extends Unit
{
    /**
     * @covers ::parseFileContent
     * @group parseFileContent
     */
    public function testBodyWithSingleSeparator(): void
    {
        $content = <<<'MD'
---
title: Test
---

# Header

Some text

---

More content
MD;

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: Test', $yaml);
        $this->assertStringContainsString('Some text', $segments['default']);
        $this->assertStringContainsString('More content', $segments['default']);
    }

    /**
     * @covers ::parseFileContent
     * @group parseFileContent
     */
    public function testBodyWithMultipleSeparators(): void
    {
        $content = <<<'MD'
---
title: Multi
---

# Header

Section 1

---

Section 2

---

Section 3

---

Final section
MD;

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: Multi', $yaml);
        $this->assertStringContainsString('Section 1', $segments['default']);
        $this->assertStringContainsString('Section 2', $segments['default']);
        $this->assertStringContainsString('Section 3', $segments['default']);
        $this->assertStringContainsString('Final section', $segments['default']);
    }

    /**
     * @covers ::parseFileContent
     * @group parseFileContent
     */
    public function testFencedCodeBlockWithSegmentSeparator(): void
    {
        $content = <<<'MD'
---
title: Test
---

# Header

```
--- sidebar ---
```

Some text
MD;

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: Test', $yaml);
        $this->assertArrayNotHasKey('sidebar', $segments);
        $this->assertStringContainsString('--- sidebar ---', $segments['default']);
    }

    /**
     * @covers ::parseFileContent
     * @group parseFileContent
     */
    public function testTildeFencedCodeBlockWithSegmentSeparator(): void
    {
        $content = <<<'MD'
---
title: Test
---

# Header

~~~
--- sidebar ---
~~~

Some text
MD;

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: Test', $yaml);
        $this->assertArrayNotHasKey('sidebar', $segments);
        $this->assertStringContainsString('--- sidebar ---', $segments['default']);
    }

    /**
     * @covers ::parseFileContent
     * @group parseFileContent
     */
    public function testImprintFile(): void
    {
        $content = <<<'MD'
---
title: Imprint
---

# Imprint

## Contact

Info here

---

## Disclaimer

No liability.
MD;

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: Imprint', $yaml);
        $this->assertStringContainsString('## Contact', $segments['default']);
        $this->assertStringContainsString('## Disclaimer', $segments['default']);
    }

    /**
     * @covers ::findAll
     */
    public function testFindAllReturnsOnlyFrontMatterData(): void
    {
        $dir = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($dir, 0755, true);
        $file = $dir . '/about.md';
        file_put_contents($file, "---\ntitle: About\n---\nBody text\n--- sidebar ---\nSide\n");

        try {
            $persistence = new FlatFilePagePersistence(
                new Alias(['@page' => $dir]),
                new Cache(new NullCache()),
                new Finder(['path' => $dir, 'extensions' => ['md']]),
            );

            $items = $persistence->findAll();

            $this->assertCount(1, $items);
            $this->assertSame('About', $items[0]['data']['title'] ?? null);
            $this->assertArrayNotHasKey('segments', $items[0]);

            $full = $persistence->findById($file);
            $this->assertNotNull($full);
            $this->assertStringContainsString('Side', $full['segments']['sidebar'] ?? '');
        } finally {
            unlink($file);
            rmdir($dir);
        }
    }

    /**
     * @covers ::findById
     * @covers ::buildData
     */
    public function testFindByIdRejectsPathsOutsidePageRoot(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        $root = $base . '/pages';
        mkdir($root . '/section', 0755, true);
        mkdir($base . '/pages-evil', 0755, true);
        $team = $root . '/section/team.md';
        $secret = $base . '/pages-evil/secret.md';
        $outside = $base . '/outside.md';
        file_put_contents($team, "---\ntitle: Team\n---\nBody\n");
        file_put_contents($secret, "---\ntitle: Secret\n---\nBody\n");
        file_put_contents($outside, "---\ntitle: Outside\n---\nBody\n");

        try {
            $persistence = $this->persistence($root);

            $this->assertNull($persistence->findById($secret));
            $this->assertNull($persistence->findById($outside));
            $this->assertNull($persistence->findById($root . '/missing.md'));

            $full = $persistence->findById($team);
            $this->assertNotNull($full);
            $this->assertSame('@page/section/team.md', $full['data']['id'] ?? null);
            $this->assertSame('section/team', $full['data']['route'] ?? null);
            $this->assertSame($team, $full['data']['path'] ?? null);

            // With a missing page root, even an existing file must not be read.
            $missingRoot = $this->persistence($base . '/missing-root');
            $this->assertNull($missingRoot->findById($team));
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::findAll
     * @covers ::__construct
     */
    public function testFindAllCacheDefaultsDoNotEnableCache(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        $root = $base . '/pages';
        mkdir($root, 0755, true);
        $file = $root . '/about.md';
        file_put_contents($file, "---\ntitle: First\n---\nBody\n");
        $modified = (int)filemtime($file);

        $title = function (FlatFilePagePersistence $persistence): ?string {
            $items = $persistence->findAll();
            return $items[0]['data']['title'] ?? null;
        };
        $changeTitle = function (string $title) use ($file, $modified): void {
            file_put_contents($file, "---\ntitle: $title\n---\nBody\n");
            touch($file, $modified);
            clearstatcache(true, $file);
        };
        // Each phase gets its own cache storage so entries cannot leak
        // from one configuration into the next.
        $cacheFor = fn(string $name): Cache => new Cache(new FileCache($base . '/cache-' . $name));

        try {
            // No cache option: always fresh, even with a TTL option present.
            $noCacheOption = $this->persistence($root, ['cacheTTL' => 3600], $cacheFor('a'));
            $this->assertSame('First', $title($noCacheOption));
            $changeTitle('Second');
            $this->assertSame('Second', $title($noCacheOption));

            // Cache option as the string "0" (as configs may provide it)
            // counts as disabled.
            $zeroString = $this->persistence($root, ['cache' => '0', 'cacheTTL' => 3600], $cacheFor('b'));
            $changeTitle('Third');
            $this->assertSame('Third', $title($zeroString));

            // Cache enabled but no TTL option: the default TTL 0 keeps it fresh.
            $noTtl = $this->persistence($root, ['cache' => true], $cacheFor('c'));
            $this->assertSame('Third', $title($noTtl));
            $changeTitle('Fourth');
            $this->assertSame('Fourth', $title($noTtl));

            // Cache and TTL (as string, as configs may provide it): second
            // read within the same pages-modified version comes from cache.
            $cached = $this->persistence($root, ['cache' => true, 'cacheTTL' => '3600'], $cacheFor('d'));
            $this->assertSame('Fourth', $title($cached));
            $changeTitle('Fifth');
            $this->assertSame('Fourth', $title($cached));
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function persistence(string $root, array $options = [], ?Cache $cache = null): FlatFilePagePersistence
    {
        return new FlatFilePagePersistence(
            new Alias(['@page' => $root]),
            $cache ?? new Cache(new NullCache()),
            new Finder(['path' => $root, 'extensions' => ['md']]),
            $options,
        );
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
