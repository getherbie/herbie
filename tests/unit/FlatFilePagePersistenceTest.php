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
     * @covers ::findById
     * @covers ::buildData
     */
    public function testBuildDataKeepsFrontMatterOverridesAndDerivesDefaults(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($base, 0755, true);
        $dated = $base . '/2026-01-15-article.md';
        $xdated = $base . '/x2026-01-15.md';
        $article2 = $base . '/article-2.md';
        $numbered = $base . '/2-article.md';
        $plain = $base . '/about.md';
        file_put_contents($dated, "---\n"
            . "title: Dated\n"
            . "format: text\n"
            . "path: /custom/path.md\n"
            . "modified: '2001-02-03T04:05:06+00:00'\n"
            . "hidden: true\n"
            . "route: custom-route\n"
            . "parent_route: custom-parent\n"
            . "id: custom-id\n"
            . "parent_id: custom-parent-id\n"
            . "---\nBody\n");
        file_put_contents($xdated, "---\ntitle: Xdated\n---\nBody\n");
        file_put_contents($article2, "---\ntitle: Article2\n---\nBody\n");
        file_put_contents($numbered, "---\ntitle: Numbered\n---\nBody\n");
        file_put_contents($plain, "---\ntitle: About\n---\nBody\n");
        touch($dated, (int)strtotime('2020-01-01T12:00:00Z'));
        touch($xdated, (int)strtotime('2020-06-01T12:00:00Z'));

        try {
            $persistence = $this->persistence($base);

            $data = $persistence->findById($dated)['data'] ?? [];
            $this->assertSame('text', $data['format'] ?? null);
            $this->assertSame('/custom/path.md', $data['path'] ?? null);
            $this->assertSame('2001-02-03T04:05:06+00:00', $data['modified'] ?? null);
            $this->assertStringStartsWith('2026-01-15', (string)($data['date'] ?? ''));
            $this->assertTrue($data['hidden'] ?? null);
            $this->assertSame('custom-route', $data['route'] ?? null);
            $this->assertSame('custom-parent', $data['parent_route'] ?? null);
            $this->assertSame('custom-id', $data['id'] ?? null);
            $this->assertSame('custom-parent-id', $data['parent_id'] ?? null);

            $xData = $persistence->findById($xdated)['data'] ?? [];
            $this->assertStringStartsWith('2020-06-01', (string)($xData['date'] ?? ''));

            $article2Data = $persistence->findById($article2)['data'] ?? [];
            $this->assertTrue($article2Data['hidden'] ?? null);

            $numberedData = $persistence->findById($numbered)['data'] ?? [];
            $this->assertFalse($numberedData['hidden'] ?? null);
            $this->assertSame('article', $numberedData['route'] ?? null);

            $plainData = $persistence->findById($plain)['data'] ?? [];
            $this->assertSame('md', $plainData['format'] ?? null);
            $this->assertSame('', $plainData['parent_route'] ?? null);
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::findById
     * @covers ::buildData
     * @covers ::createRoute
     */
    public function testKeepExtensionKeepsFileExtensionInRoute(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($base, 0755, true);
        $file = $base . '/2-page.htm';
        file_put_contents($file, "---\ntitle: Page\nkeep_extension: true\n---\nBody\n");

        try {
            $persistence = $this->persistence($base);
            $data = $persistence->findById($file)['data'] ?? [];

            $this->assertSame('page.htm', $data['route'] ?? null);
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::parseFileContent
     */
    public function testParseFileContentWithMultipleNamedSegmentsAndFencedCode(): void
    {
        $content = "---\ntitle: T\n---\nBody\n\n--- one ---\nOne\n```\n--- not-a-segment ---\n```\nMiddle\n~~~\n--- also-not-a-segment ---\n~~~\n--- two ---\nTwo\n";

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);

        $this->assertStringContainsString('title: T', $yaml);
        $this->assertSame([
            'default' => "Body\n",
            'one' => "\nOne\n```\n--- not-a-segment ---\n```\nMiddle\n~~~\n--- also-not-a-segment ---\n~~~",
            'two' => "\nTwo\n",
        ], $segments);
    }

    /**
     * @covers ::findById
     * @covers ::buildData
     * @covers ::determineParentId
     * @covers ::findParents
     * @covers ::findAll
     */
    public function testFindByIdDeterminesParentIds(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($base . '/section/sub', 0755, true);
        file_put_contents($base . '/index.md', "---\ntitle: Root\n---\nBody\n");
        file_put_contents($base . '/about.md', "---\ntitle: About\n---\nBody\n");
        file_put_contents($base . '/section/index.md', "---\ntitle: Section\n---\nBody\n");
        file_put_contents($base . '/section/team.md', "---\ntitle: Team\n---\nBody\n");
        file_put_contents($base . '/section/sub/index.md', "---\ntitle: Sub\n---\nBody\n");
        file_put_contents($base . '/section/sub/page.md', "---\ntitle: Subpage\n---\nBody\n");

        try {
            $persistence = $this->persistence($base);
            $parentId = fn(string $file): ?string => $persistence->findById($file)['data']['parent_id'] ?? null;

            $this->assertSame('@page/section/index.md', $parentId($base . '/section/team.md'));
            $this->assertSame('@page/index.md', $parentId($base . '/section/index.md'));
            $this->assertSame('@page/section/sub/index.md', $parentId($base . '/section/sub/page.md'));
            $this->assertSame('@page/index.md', $parentId($base . '/about.md'));
            $this->assertCount(6, $persistence->findAll());
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::findById
     * @covers ::findParents
     * @covers ::findParents
     */
    public function testDetermineParentIdSnapshotsParentsPerPersistenceInstance(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($base . '/section', 0755, true);
        $team = $base . '/section/team.md';
        file_put_contents($team, "---\ntitle: Team\n---\nBody\n");

        try {
            $persistence = $this->persistence($base);
            $parentId = fn(FlatFilePagePersistence $p): ?string => $p->findById($team)['data']['parent_id'] ?? null;

            $this->assertSame('', $parentId($persistence));

            // The same instance keeps its per-request snapshot of the page
            // file list and parents; a fresh instance sees the new file.
            file_put_contents($base . '/section/index.md', "---\ntitle: Section\n---\nBody\n");
            $this->assertSame('', $parentId($persistence));
            $this->assertSame('@page/section/index.md', $parentId($this->persistence($base)));
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::findById
     * @covers ::determineParentId
     */
    public function testFindByIdIgnoresTooDeepParentIndex(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        mkdir($base . '/section/sub', 0755, true);
        $team = $base . '/section/team.md';
        file_put_contents($team, "---\ntitle: Team\n---\nBody\n");
        file_put_contents($base . '/section/sub/index.md', "---\ntitle: Sub\n---\nBody\n");

        try {
            $persistence = $this->persistence($base);

            // Only the direct parent directory's index counts as parent id.
            $this->assertSame('', $persistence->findById($team)['data']['parent_id'] ?? null);
        } finally {
            $this->removeDirectory($base);
        }
    }

    /**
     * @covers ::findById
     */
    public function testSortIsDerivedFromPrefixAsLegacyFallback(): void
    {
        $base = sys_get_temp_dir() . '/herbie-persistence-' . bin2hex(random_bytes(8));
        $root = $base . '/pages';
        mkdir($root . '/2-doc', 0755, true);
        file_put_contents($root . '/1-index.md', "---\ntitle: Home\n---\nBody\n");
        file_put_contents($root . '/2-doc/1-index.md', "---\ntitle: Doc\n---\nBody\n");
        file_put_contents($root . '/2-doc/2-setup.md', "---\ntitle: Setup\n---\nBody\n");
        file_put_contents($root . '/2-doc/notes.md', "---\ntitle: Notes\n---\nBody\n");
        file_put_contents($root . '/2-doc/explicit.md', "---\ntitle: Explicit\nsort: 42\nhidden: true\n---\nBody\n");

        try {
            $persistence = $this->persistence($root);

            $this->assertSame(1, $persistence->findById($root . '/1-index.md')['data']['sort'] ?? null);
            $this->assertSame(2, $persistence->findById($root . '/2-doc/1-index.md')['data']['sort'] ?? null);
            $this->assertSame(2, $persistence->findById($root . '/2-doc/2-setup.md')['data']['sort'] ?? null);
            $this->assertFalse($persistence->findById($root . '/2-doc/2-setup.md')['data']['hidden'] ?? null);
            $this->assertArrayNotHasKey('sort', $persistence->findById($root . '/2-doc/notes.md')['data']);
            $this->assertTrue($persistence->findById($root . '/2-doc/notes.md')['data']['hidden'] ?? null);
            $this->assertSame(42, $persistence->findById($root . '/2-doc/explicit.md')['data']['sort'] ?? null);
            $this->assertTrue($persistence->findById($root . '/2-doc/explicit.md')['data']['hidden'] ?? null);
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
