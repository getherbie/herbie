<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\data\DataService;
use herbie\plugins\admin\trash\TrashService;
use herbie\Yaml;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\data\DataService
 */
final class AdminDataServiceTest extends Unit
{
    private string $root;
    private string $dir;
    private DataService $service;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-data-' . bin2hex(random_bytes(8));
        $this->dir = $this->root . '/data';
        mkdir($this->dir, 0755, true);
        $alias = new Alias(['@site' => $this->root]);
        $this->service = new DataService($alias, new TrashService($alias));
    }

    protected function _after(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
        $remove = static function (string $dir) use (&$remove): void {
            foreach (glob($dir . '/*') ?: [] as $file) {
                is_dir($file) ? $remove($file) : unlink($file);
            }
            rmdir($dir);
        };
        if (is_dir($this->root . '/runtime')) {
            $remove($this->root . '/runtime');
        }
        rmdir($this->root);
    }

    /**
     * @covers ::all
     */
    public function testAllListsYamlAndJsonFiles(): void
    {
        file_put_contents($this->dir . '/b.yaml', 'b: 1');
        file_put_contents($this->dir . '/a.yml', 'a: 1');
        file_put_contents($this->dir . '/c.json', '{}');
        file_put_contents($this->dir . '/d.php', '<?php');

        $this->assertSame(['a.yml', 'b.yaml', 'c.json'], array_column($this->service->all(), 'name'));
    }

    /**
     * @covers ::mismatchedFiles
     */
    public function testMismatchedFilesComparesAgainstDefaultExtension(): void
    {
        file_put_contents($this->dir . '/a.yml', 'a: 1');
        file_put_contents($this->dir . '/b.yaml', 'b: 1');
        file_put_contents($this->dir . '/c.json', '{}');

        $this->assertSame(['c.json'], $this->service->mismatchedFiles());

        $jsonService = new DataService($alias = new Alias(['@site' => $this->root]), new TrashService($alias), 'json');
        $this->assertSame(['a.yml', 'b.yaml'], $jsonService->mismatchedFiles());
    }

    /**
     * @covers ::__construct
     * @covers ::defaultExtension
     */
    public function testDefaultExtension(): void
    {
        $this->assertSame('yml', $this->service->defaultExtension());

        $jsonService = new DataService($alias = new Alias(['@site' => $this->root]), new TrashService($alias), 'json');
        $this->assertSame('json', $jsonService->defaultExtension());

        $jsonService->create('empty.' . $jsonService->defaultExtension());
        $this->assertFileExists($this->dir . '/empty.json');
    }

    /**
     * @covers ::recent
     */
    public function testRecentSortsFilesByModificationDate(): void
    {
        file_put_contents($this->dir . '/old.yml', 'old: 1');
        file_put_contents($this->dir . '/new.yml', 'new: 1');
        touch($this->dir . '/old.yml', time() - 3600);
        touch($this->dir . '/new.yml', time());
        clearstatcache(true);

        $recent = $this->service->recent(5);

        $this->assertSame(['new.yml', 'old.yml'], array_column($recent, 'name'));
        $this->assertGreaterThan($recent[1]['modified'], $recent[0]['modified']);
    }

    /**
     * @covers ::create
     * @covers ::read
     */
    public function testCreateAndRead(): void
    {
        $this->service->create('new.yml');

        $this->assertSame([], Yaml::parse((string)$this->service->read('new.yml')));
        $this->assertNull($this->service->read('missing.yml'));
    }

    /**
     * @covers ::create
     */
    public function testCreateRejectsDuplicate(): void
    {
        $this->service->create('new.yml');
        $this->expectException(InvalidArgumentException::class);
        $this->service->create('new.yml');
    }

    /**
     * @covers ::write
     */
    public function testWriteNormalizesYaml(): void
    {
        $this->service->create('new.yml');
        $this->service->write('new.yml', "title: 'Hello'\nitems: [1, 2]\n");

        $result = Yaml::parse((string)$this->service->read('new.yml'));
        $this->assertSame('Hello', $result['title']);
        $this->assertSame([1, 2], $result['items']);
    }

    /**
     * @covers ::write
     */
    public function testWriteAcceptsLists(): void
    {
        $this->service->create('new.yml');
        $this->service->write('new.yml', "- name: one\n- name: two\n");

        $this->assertSame(
            [['name' => 'one'], ['name' => 'two']],
            Yaml::parse((string)$this->service->read('new.yml')),
        );
    }

    /**
     * @covers ::create
     * @covers ::write
     * @covers ::writeRecords
     * @covers ::parse
     */
    public function testJsonFilesAreCreatedParsedAndWrittenAsJson(): void
    {
        $this->service->create('new.json');
        $this->assertSame([], json_decode((string)$this->service->read('new.json'), true));

        $this->service->write('new.json', '[{"name": "one"}]');
        $this->assertSame([['name' => 'one']], json_decode((string)$this->service->read('new.json'), true));

        $this->service->writeRecords('new.json', [['name' => 'two']]);
        $content = (string)$this->service->read('new.json');
        $this->assertSame([['name' => 'two']], json_decode($content, true));
        $this->assertStringStartsWith('[', ltrim($content));
    }

    /**
     * @covers ::write
     */
    public function testWriteRejectsInvalidJson(): void
    {
        $this->service->create('new.json');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Data file is not valid JSON.');
        $this->service->write('new.json', '{invalid');
    }

    /**
     * @covers ::write
     */
    public function testWriteRejectsScalar(): void
    {
        $this->service->create('new.yml');
        $this->expectException(InvalidArgumentException::class);
        $this->service->write('new.yml', "just text\n");
    }

    /**
     * @covers ::read
     */
    public function testRejectsInvalidFileName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->read('../secret.yml');
    }

    /**
     * @covers ::read
     */
    public function testRejectsUnsupportedExtension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->read('secret.php');
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRemovesFile(): void
    {
        $this->service->create('new.yml');
        $this->service->delete('new.yml');

        $this->assertFileDoesNotExist($this->dir . '/new.yml');
    }

    /**
     * @covers ::rename
     */
    public function testRenameMovesFileAndKeepsContent(): void
    {
        file_put_contents($this->dir . '/old.yml', "title: 'Hello'\n");

        $this->service->rename('old.yml', 'new.yml');

        $this->assertFileDoesNotExist($this->dir . '/old.yml');
        $this->assertSame("title: 'Hello'\n", (string)$this->service->read('new.yml'));
    }

    /**
     * @covers ::rename
     */
    public function testRenameRejectsExistingTarget(): void
    {
        file_put_contents($this->dir . '/old.yml', 'old: 1');
        file_put_contents($this->dir . '/new.yml', 'new: 1');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A data file with this name already exists.');
        try {
            $this->service->rename('old.yml', 'new.yml');
        } finally {
            $this->assertFileExists($this->dir . '/old.yml');
            $this->assertFileExists($this->dir . '/new.yml');
        }
    }

    /**
     * @covers ::rename
     */
    public function testRenameRejectsMissingSource(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Data file not found.');
        $this->service->rename('missing.yml', 'new.yml');
    }

    /**
     * @covers ::__construct
     * @covers ::defaultExtension
     */
    public function testDefaultExtensionNormalizesConfiguredValue(): void
    {
        $cases = [
            'yml' => 'yml',
            '.yml' => 'yml',
            'yaml' => 'yaml',
            '.YAML' => 'yaml',
            'JSON' => 'json',
            '.json' => 'json',
            'bogus' => 'yml',
            '' => 'yml',
        ];
        foreach ($cases as $configured => $expected) {
            $service = new DataService($alias = new Alias(['@site' => $this->root]), new TrashService($alias), $configured);
            $this->assertSame($expected, $service->defaultExtension(), $configured);
        }
    }

    /**
     * @covers ::all
     */
    public function testAllSortsByNameAndReportsSizeAndModified(): void
    {
        file_put_contents($this->dir . '/z.yml', 'z: 1');
        file_put_contents($this->dir . '/a.yaml', '12345');
        file_put_contents($this->dir . '/m.json', '{}');
        touch($this->dir . '/a.yaml', 1234567890);
        clearstatcache(true);

        $files = $this->service->all();

        $this->assertSame(['a.yaml', 'm.json', 'z.yml'], array_column($files, 'name'));
        $this->assertSame(5, $files[0]['size']);
        $this->assertSame(1234567890, $files[0]['modified']);
    }

    /**
     * @covers ::recent
     */
    public function testRecentFiltersEpochFilesSortsByModifiedAndHonoursLimit(): void
    {
        file_put_contents($this->dir . '/a-epoch.yml', 'epoch: 1');
        file_put_contents($this->dir . '/b-old.yml', 'old: 1');
        file_put_contents($this->dir . '/c-new.yml', 'new: 1');
        touch($this->dir . '/a-epoch.yml', 0);
        touch($this->dir . '/b-old.yml', time() - 3600);
        touch($this->dir . '/c-new.yml', time());
        clearstatcache(true);

        $this->assertSame(['c-new.yml', 'b-old.yml'], array_column($this->service->recent(5), 'name'));
        $this->assertSame(['c-new.yml'], array_column($this->service->recent(1), 'name'));
        $this->assertSame([], $this->service->recent(0));
        $this->assertSame([], $this->service->recent(-1));
    }

    /**
     * @covers ::parse
     * @covers ::read
     */
    public function testParseValidatesNameAnchorsAndParsesFormats(): void
    {
        $this->assertSame(['a' => 1], $this->service->parse('x.json', '{"a": 1}'));
        $this->assertSame(['a' => 1], $this->service->parse('x.yml', "a: 1\n"));

        foreach (['../evil.yml', '-data.yml', 'data.yml!', 'data.yml.bak', 'UPPER.YML'] as $name) {
            $this->expectInvalidDataName(fn() => $this->service->parse($name, 'a: 1'));
        }
        $this->expectInvalidDataName(fn() => $this->service->read('-data.yml'));
        $this->expectInvalidDataName(fn() => $this->service->read('data.yml!'));
    }

    /**
     * @covers ::writeRecords
     */
    public function testJsonEncodingIsPrettyUnescapedAndEndsWithNewline(): void
    {
        $this->service->create('new.json');
        $this->service->writeRecords('new.json', [
            'url' => 'https://example.com/a-b',
            'city' => 'München',
            'nested' => ['a' => 1],
        ]);

        $content = (string)$this->service->read('new.json');
        $this->assertStringStartsWith('{', $content);
        $this->assertStringEndsWith("\n", $content);
        $this->assertStringContainsString('https://example.com/a-b', $content);
        $this->assertStringContainsString('München', $content);
        $this->assertStringContainsString("\n    \"nested\": {", $content);
    }

    /**
     * @covers ::write
     * @covers ::delete
     * @covers ::backups
     */
    public function testWriteBacksUpWithDefaultKeepFiveAndDeleteUsesTrash(): void
    {
        $safetyRoot = $this->root . '-safety';
        $alias = new Alias(['@site' => $this->root]);
        $safety = new TrashService($alias, $safetyRoot . '/trash', $safetyRoot . '/backups');
        $service = new DataService($alias, $safety, 'yml');

        try {
            $this->assertSame([], $this->service->backups('new.yml'));

            $service->create('new.yml');
            for ($i = 0; $i < 6; $i++) {
                $service->write('new.yml', "version: $i\n", 'ada');
            }

            $backups = $service->backups('new.yml');
            $this->assertCount(5, $backups);
            $this->assertSame('ada', $backups[0]['by']);

            $service->delete('new.yml', 'ada');

            $entries = $safety->entries();
            $this->assertCount(1, $entries);
            $this->assertSame('@site/data/new.yml', $entries[0]['original']);
            $this->assertSame('ada', $entries[0]['deletedBy']);
            $this->assertFileDoesNotExist($this->dir . '/new.yml');
        } finally {
            if (is_dir($safetyRoot)) {
                $this->removeDirectory($safetyRoot);
            }
        }
    }

    /**
     * @covers ::__construct
     * @covers ::create
     */
    public function testDataRootResolvesThroughSymlinkedDirectory(): void
    {
        $linkRoot = $this->root . '-link';
        mkdir($linkRoot);
        symlink($this->dir, $linkRoot . '/data');

        try {
            $service = new DataService($alias = new Alias(['@site' => $linkRoot]), new TrashService($alias));
            $service->create('linked.yml');

            $this->assertFileExists($this->dir . '/linked.yml');
        } finally {
            @unlink($linkRoot . '/data');
            @rmdir($linkRoot);
        }
    }

    /**
     * @covers ::reformat
     */
    public function testReformatFormatsSingleFileInItsOwnFormat(): void
    {
        file_put_contents($this->dir . '/first.yml', "items: [one, two]\n");
        file_put_contents($this->dir . '/first.json', '{"title":"Json","n":1}');

        $this->service->reformat('first.yml');

        $this->assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($this->dir . '/first.yml'),
        );

        $this->service->reformat('first.json');

        $json = (string)file_get_contents($this->dir . '/first.json');
        $this->assertStringStartsWith("{\n", $json);
        $this->assertStringContainsString('"title": "Json"', $json);
    }

    /**
     * @covers ::reformatAll
     * @covers ::reformat
     */
    public function testReformatAllFormatsEveryDataFile(): void
    {
        file_put_contents($this->dir . '/first.yml', "items: [one, two]\n");
        file_put_contents($this->dir . '/second.yaml', "name: test\nflags: {a: true, b: false}\n");
        file_put_contents($this->dir . '/third.json', '{}');

        $this->service->reformatAll();

        $this->assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($this->dir . '/first.yml'),
        );
        $this->assertSame(
            "name: test\nflags:\n  a: true\n  b: false\n",
            (string)file_get_contents($this->dir . '/second.yaml'),
        );
        $this->assertSame("[]\n", (string)file_get_contents($this->dir . '/third.json'));
    }

    private function expectInvalidDataName(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected InvalidArgumentException for invalid data file name.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid data file name.', $e->getMessage());
        }
    }

    private function removeDirectory(string $dir): void
    {
        foreach (array_merge(glob($dir . '/*') ?: [], glob($dir . '/.[!.]*') ?: []) as $file) {
            is_dir($file) && !is_link($file) ? $this->removeDirectory($file) : unlink($file);
        }
        rmdir($dir);
    }
}
