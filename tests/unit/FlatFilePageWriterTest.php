<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use herbie\Alias;
use herbie\Cache;
use herbie\Finder;
use herbie\FlatFilePagePersistence;
use herbie\FlatFilePageWriter;
use herbie\NullCache;
use herbie\PageWriteException;
use herbie\Yaml;

/**
 * @coversDefaultClass \herbie\FlatFilePageWriter
 */
class FlatFilePageWriterTest extends Unit
{
    private string $dir;
    private FlatFilePageWriter $writer;

    protected function _before(): void
    {
        $this->dir = sys_get_temp_dir() . '/herbie-writer-' . bin2hex(random_bytes(8));
        mkdir($this->dir . '/pages', 0755, true);

        $alias = new Alias(['@page' => $this->dir . '/pages']);
        $cache = new Cache(new NullCache());
        $persistence = new FlatFilePagePersistence(
            $alias,
            $cache,
            new Finder(['extensions' => ['md'], 'path' => $this->dir . '/pages']),
        );
        $now = new DateTimeImmutable('2026-06-01T12:00:00', new DateTimeZone('Europe/Zurich'));
        $clock = new class ($now) implements \Psr\Clock\ClockInterface {
            public function __construct(private readonly DateTimeImmutable $now) {}

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
        $this->writer = new FlatFilePageWriter($alias, $cache, $persistence, ['extensions' => ['md']], $clock);
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->dir);
    }

    /**
     * @covers ::create
     */
    public function testCreateWritesValidFrontMatter(): void
    {
        $title = "A: \"B\" # C\nSecond line";
        $id = $this->writer->create('1-about', 'team.md', ['title' => $title], "Hello\n");

        $this->assertSame('@page/1-about/team.md', $id);
        $content = (string)file_get_contents($this->dir . '/pages/1-about/team.md');
        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent($content);
        $this->assertSame($title, Yaml::parse($yaml)['title']);
        $this->assertSame("Hello\n", $segments['default']);
    }

    /**
     * @covers ::create
     */
    public function testCreateRejectsDuplicate(): void
    {
        $this->writer->create('', 'team.md', ['title' => 'First']);

        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(409);
        $this->writer->create('', 'team.md', ['title' => 'Second']);
    }

    /**
     * @covers ::create
     */
    public function testCreateRejectsTraversal(): void
    {
        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(400);
        $this->writer->create('../outside', 'evil.md', ['title' => 'Nope']);
    }

    /**
     * @covers ::create
     */
    public function testCreateRejectsUnknownExtension(): void
    {
        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(400);
        $this->writer->create('', 'team.php', ['title' => 'Nope']);
    }

    /**
     * @covers ::update
     */
    public function testUpdateKeepsOtherDataAndSegments(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\ncustom: keep\n---\nDefault\n--- box ---\nBox\n");

        $this->writer->update('@page/existing.md', ['title' => 'New'], ['default' => "Updated\n"]);

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('New', $data['title']);
        $this->assertSame('keep', $data['custom']);
        $this->assertSame('Updated', $segments['default']);
        $this->assertStringContainsString('Box', $segments['box']);
    }

    /**
     * @covers ::create
     */
    public function testCreateStampsTimestampsAndRespectsOverrides(): void
    {
        $this->writer->create('', 'stamped.md', ['title' => 'Stamped']);
        $path = $this->dir . '/pages/stamped.md';
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['created']);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['modified']);

        $this->writer->create('', 'overridden.md', [
            'title' => 'Overridden',
            'created' => '2001-02-03T04:05:06+00:00',
            'modified' => '2002-03-04T05:06:07+00:00',
        ]);
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->dir . '/pages/overridden.md'));
        $data = Yaml::parse($yaml);
        // Overrides are normalized to the clock timezone, instant unchanged.
        $this->assertSame('2001-02-03T05:05:06+01:00', $data['created']);
        $this->assertSame('2002-03-04T06:06:07+01:00', $data['modified']);
    }

    /**
     * @covers ::update
     */
    public function testUpdatePreservesCreatedAndStampsModified(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\ncreated: '2010-05-06T07:08:09+00:00'\nmodified: '2011-05-06T07:08:09+00:00'\ncustom: keep\n---\nDefault\n");

        $this->writer->update('@page/existing.md', ['title' => 'New'], ['default' => "Updated\n"]);

        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2010-05-06T09:08:09+02:00', $data['created']);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['modified']);
        $this->assertSame('keep', $data['custom']);
    }

    /**
     * @covers ::update
     */
    public function testUpdateBackfillsCreatedFromFileTime(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\n---\nDefault\n");
        touch($path, (int)strtotime('2020-01-01T12:00:00Z'));

        $this->writer->update('@page/existing.md', ['title' => 'New'], ['default' => "Updated\n"]);

        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2020-01-01T13:00:00+01:00', $data['created']);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['modified']);
    }

    /**
     * @covers ::update
     */
    public function testUpdateRespectsTimestampOverrides(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\ncreated: '2010-05-06T07:08:09+00:00'\nmodified: '2011-05-06T07:08:09+00:00'\n---\nDefault\n");

        $this->writer->update('@page/existing.md', [
            'title' => 'New',
            'created' => '2001-02-03T04:05:06+00:00',
            'modified' => '2002-03-04T05:06:07+00:00',
        ], ['default' => "Updated\n"]);

        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2001-02-03T05:05:06+01:00', $data['created']);
        $this->assertSame('2002-03-04T06:06:07+01:00', $data['modified']);
    }

    /**
     * @covers ::update
     */
    public function testUpdateWithoutChangesDoesNotTouchFile(): void
    {
        $path = $this->dir . '/pages/existing.md';
        $content = "---\ntitle: Old\ncustom: keep\n---\nDefault\n--- box ---\nBox\n";
        file_put_contents($path, $content);
        $mtime = (int)strtotime('2020-01-01T12:00:00Z');
        touch($path, $mtime);

        $this->writer->update('@page/existing.md', ['title' => 'Old'], ['default' => "Default\n"]);
        $this->writer->update('@page/existing.md', ['title' => 'Old', 'custom' => 'keep'], ['default' => "Default\n", 'box' => "Box\n"], true);

        clearstatcache(true, $path);
        $this->assertSame($mtime, filemtime($path));
        // Neither timestamps nor any other content were written.
        $this->assertSame($content, (string)file_get_contents($path));
    }

    /**
     * @covers ::update
     */
    public function testUpdateWithChangedSegmentWritesAndStamps(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\n---\nDefault\n");
        $mtime = (int)strtotime('2020-01-01T12:00:00Z');
        touch($path, $mtime);

        $this->writer->update('@page/existing.md', ['title' => 'Old'], ['default' => "Changed\n"]);

        clearstatcache(true, $path);
        $this->assertNotSame($mtime, filemtime($path));
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['modified']);
    }

    /**
     * @covers ::update
     */
    public function testUpdateWithOnlyTimestampOverrideWrites(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\n---\nDefault\n");
        $mtime = (int)strtotime('2020-01-01T12:00:00Z');
        touch($path, $mtime);

        $this->writer->update('@page/existing.md', ['title' => 'Old', 'modified' => '2001-02-03T04:05:06+00:00'], ['default' => "Default\n"]);

        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('2001-02-03T05:05:06+01:00', $data['modified']);
        $this->assertSame('2020-01-01T13:00:00+01:00', $data['created']);
    }

    /**
     * @covers ::read
     */
    public function testReadReturnsDataAndSegments(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\ncustom: keep\n---\nDefault\n--- box ---\nBox\n");

        $page = $this->writer->read('@page/existing.md');

        $this->assertNotNull($page);
        $this->assertSame('Old', $page['data']['title']);
        $this->assertSame('Default', trim($page['segments']['default']));
        $this->assertSame('Box', trim($page['segments']['box']));
    }

    /**
     * @covers ::update
     */
    public function testUpdateCanReplaceWholePage(): void
    {
        $path = $this->dir . '/pages/existing.md';
        file_put_contents($path, "---\ntitle: Old\ncustom: drop\n---\nDefault\n");
        touch($path, (int)strtotime('2020-01-01T12:00:00Z'));

        $this->writer->update('@page/existing.md', ['title' => 'New'], ['default' => 'Only'], true);

        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        $data = Yaml::parse($yaml);
        $this->assertSame('New', $data['title']);
        $this->assertArrayNotHasKey('custom', $data);
        // Replace still preserves/backfills created and stamps modified.
        $this->assertSame('2020-01-01T13:00:00+01:00', $data['created']);
        $this->assertSame('2026-06-01T12:00:00+02:00', $data['modified']);
        $this->assertSame(['default' => "Only\n"], $segments);
    }

    /**
     * @covers ::move
     */
    public function testMoveRenamesAndRelocatesPage(): void
    {
        $this->writer->create('', 'old.md', ['title' => 'Kept'], "Body\n");

        $id = $this->writer->move('@page/old.md', '1-about', 'new.md');

        $this->assertSame('@page/1-about/new.md', $id);
        $this->assertFileDoesNotExist($this->dir . '/pages/old.md');
        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent(
            (string)file_get_contents($this->dir . '/pages/1-about/new.md'),
        );
        $this->assertSame('Kept', Yaml::parse($yaml)['title']);
        $this->assertSame("Body\n", $segments['default']);
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsDuplicate(): void
    {
        $this->writer->create('', 'first.md', ['title' => 'First']);
        $this->writer->create('', 'second.md', ['title' => 'Second']);

        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(409);
        $this->writer->move('@page/first.md', '', 'second.md');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsMissingPage(): void
    {
        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(404);
        $this->writer->move('@page/missing.md', '', 'new.md');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsInvalidTarget(): void
    {
        $this->writer->create('', 'old.md', ['title' => 'Old']);

        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(400);
        $this->writer->move('@page/old.md', '../outside', 'new.md');
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRemovesPage(): void
    {
        $this->writer->create('', 'gone.md', ['title' => 'Gone']);
        $path = $this->dir . '/pages/gone.md';

        $this->writer->delete('@page/gone.md');

        $this->assertFileDoesNotExist($path);
    }

    /**
     * @covers ::delete
     */
    public function testDeleteMissingPageFails(): void
    {
        $this->expectException(PageWriteException::class);
        $this->expectExceptionCode(404);
        $this->writer->delete('@page/missing.md');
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
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
