<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\TrashService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\TrashService
 */
final class AdminTrashServiceTest extends Unit
{
    private string $root;
    private string $site;
    private TrashService $service;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-trash-' . bin2hex(random_bytes(8));
        $this->site = $this->root . '/site';
        mkdir($this->site . '/pages/section', 0755, true);
        mkdir($this->site . '/data', 0755, true);
        mkdir($this->site . '/media/pics', 0755, true);
        file_put_contents($this->site . '/pages/section/team.md', "Team\n");
        file_put_contents($this->site . '/data/menu.yml', "menu: 1\n");
        file_put_contents($this->site . '/media/pics/pic.jpg', 'jpg');
        $this->service = new TrashService(
            new Alias(['@site' => $this->site]),
            $this->root . '/trash',
            $this->root . '/backups',
        );
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    /**
     * @covers ::trash
     * @covers ::entries
     * @covers ::restore
     */
    public function testTrashAndRestorePageFile(): void
    {
        $id = $this->service->trash('@site/pages/section/team.md', 'page', 'ada');

        $this->assertNotNull($id);
        // Trash copies the file; the caller's delete removes the original.
        $this->assertFileExists($this->site . '/pages/section/team.md');
        unlink($this->site . '/pages/section/team.md');
        $entries = $this->service->entries();
        $this->assertCount(1, $entries);
        $this->assertSame('page', $entries[0]['type']);
        $this->assertSame('team.md', $entries[0]['name']);
        $this->assertSame('@site/pages/section/team.md', $entries[0]['original']);
        $this->assertSame('ada', $entries[0]['deletedBy']);
        $this->assertFalse($entries[0]['isDir']);

        $restored = $this->service->restore($id);
        $this->assertSame('@site/pages/section/team.md', $restored['restored']);
        $this->assertFalse($restored['renamed']);
        $this->assertSame("Team\n", (string)file_get_contents($this->site . '/pages/section/team.md'));
        $this->assertSame([], $this->service->entries());
    }

    /**
     * @covers ::trash
     * @covers ::restore
     */
    public function testTrashAndRestoreMediaFolder(): void
    {
        $id = $this->service->trash('@site/media/pics', 'media', 'ada');
        $this->assertNotNull($id);
        $this->assertFileExists($this->site . '/media/pics/pic.jpg');
        $this->removeDirectory($this->site . '/media/pics');

        $this->service->restore($id);

        $this->assertSame('jpg', (string)file_get_contents($this->site . '/media/pics/pic.jpg'));
    }

    /**
     * @covers ::restore
     */
    public function testRestoreUsesSuffixedNameWhenTargetExists(): void
    {
        $id = $this->service->trash('@site/data/menu.yml', 'data', 'ada');
        $this->assertNotNull($id);
        file_put_contents($this->site . '/data/menu.yml', "other: 2\n");

        $restored = $this->service->restore($id);

        $this->assertTrue($restored['renamed']);
        $this->assertSame('@site/data/menu-2.yml', $restored['restored']);
        $this->assertSame("other: 2\n", (string)file_get_contents($this->site . '/data/menu.yml'));
        $this->assertSame("menu: 1\n", (string)file_get_contents($this->site . '/data/menu-2.yml'));
    }

    /**
     * @covers ::purge
     * @covers ::purgeExpired
     */
    public function testPurgeRemovesEntryAndExpiredEntriesArePurged(): void
    {
        $old = $this->service->trash('@site/data/menu.yml', 'data', 'ada');
        $this->assertNotNull($old);
        $this->assertSame(0, $this->service->purgeExpired(-1));
        // Backdate the entry beyond the retention window.
        $metaPath = $this->root . '/trash/' . $old . '/meta.json';
        $meta = json_decode((string)file_get_contents($metaPath), true);
        $meta['deletedAt'] = date('c', time() - 31 * 86400);
        file_put_contents($metaPath, json_encode($meta));

        $fresh = $this->service->trash('@site/pages/section/team.md', 'page', 'ada');
        $this->assertNotNull($fresh);
        $this->assertSame(1, $this->service->purgeExpired(30));
        $this->assertCount(1, $this->service->entries());
        $this->assertSame($fresh, $this->service->entries()[0]['id']);

        $this->service->purge($fresh);
        $this->assertSame([], $this->service->entries());
        $this->assertDirectoryDoesNotExist($this->root . '/trash/' . $fresh);
    }

    /**
     * @covers ::restore
     * @covers ::purge
     */
    public function testUnknownAndMalformedIdsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->restore('../../etc');
    }

    /**
     * @covers ::backup
     * @covers ::backups
     * @covers ::restoreBackup
     */
    public function testBackupAndRestoreKeepsCurrentStateAsNewBackup(): void
    {
        $target = $this->site . '/pages/section/team.md';
        $first = $this->service->backup($target, 'pages', 'section/team.md', 'ada', 5);
        $this->assertNotNull($first);

        file_put_contents($target, "Changed\n");
        $second = $this->service->backup($target, 'pages', 'section/team.md', 'ada', 5);
        $this->assertNotNull($second);

        $backups = $this->service->backups('pages', 'section/team.md');
        $this->assertCount(2, $backups);
        $this->assertSame($second, $backups[0]['id']);
        $this->assertSame('ada', $backups[0]['by']);

        $this->service->restoreBackup($target, 'pages', 'section/team.md', $first, 'ada', 5);
        $this->assertSame("Team\n", (string)file_get_contents($target));
        // The pre-restore content was backed up as the newest version.
        $afterRestore = $this->service->backups('pages', 'section/team.md');
        $this->assertCount(3, $afterRestore);
    }

    /**
     * @covers ::backup
     */
    public function testBackupPrunesToKeepCount(): void
    {
        $target = $this->site . '/data/menu.yml';
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            file_put_contents($target, "version: $i\n");
            $id = $this->service->backup($target, 'data', 'menu.yml', 'ada', 2);
            $this->assertNotNull($id);
            $ids[] = $id;
        }

        $backups = $this->service->backups('data', 'menu.yml');
        $this->assertCount(2, $backups);
        $this->assertSame([$ids[3], $ids[2]], array_column($backups, 'id'));
    }

    /**
     * @covers ::backup
     * @covers ::restoreBackup
     */
    public function testJsonBackupRestoresFileContentInsteadOfMetadata(): void
    {
        $target = $this->site . '/data/menu.json';
        $original = "{\"title\": \"Original\"}\n";
        file_put_contents($target, $original);

        $backupId = $this->service->backup($target, 'data', 'menu.json', 'ada', 5);
        $this->assertNotNull($backupId);

        // Payload and metadata must not share a filename for .json files.
        $dir = $this->root . '/backups/data/menu.json';
        $this->assertFileExists($dir . '/' . $backupId . '.json');
        $this->assertSame($original, (string)file_get_contents($dir . '/' . $backupId . '.backup.json'));
        $this->assertCount(1, $this->service->backups('data', 'menu.json'));

        file_put_contents($target, "{\"title\": \"Changed\"}\n");
        $this->service->restoreBackup($target, 'data', 'menu.json', $backupId, 'ada', 5);

        $this->assertSame($original, (string)file_get_contents($target));
    }

    /**
     * @covers ::backups
     * @covers ::restoreBackup
     */
    public function testLegacyJsonBackupWithOverwrittenPayloadIsIgnored(): void
    {
        $target = $this->site . '/data/menu.json';
        $current = "{\"title\": \"Current\"}\n";
        file_put_contents($target, $current);

        // Simulate a pre-fix .json backup: payload and metadata share one file.
        $legacyId = '20260101-000000-000000-abcd1234';
        $dir = $this->root . '/backups/data/menu.json';
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/' . $legacyId . '.json', json_encode([
            'id' => $legacyId,
            'file' => $legacyId . '.json',
            'group' => 'data',
            'relative' => 'menu.json',
            'createdAt' => '2026-01-01T00:00:00+00:00',
            'by' => 'ada',
            'size' => 24,
        ]));

        $this->assertSame([], $this->service->backups('data', 'menu.json'));

        try {
            $this->service->restoreBackup($target, 'data', 'menu.json', $legacyId, 'ada', 5);
            $this->fail('Expected InvalidArgumentException for legacy JSON backup.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Backup not found.', $e->getMessage());
        }
        $this->assertSame($current, (string)file_get_contents($target));
    }

    /**
     * @covers ::restoreBackup
     */
    public function testRestoreBackupWorksWhenOnlyOneVersionIsKept(): void
    {
        $target = $this->site . '/pages/section/team.md';
        $first = $this->service->backup($target, 'pages', 'section/team.md', 'ada', 1);
        $this->assertNotNull($first);

        file_put_contents($target, "Changed\n");
        $this->service->restoreBackup($target, 'pages', 'section/team.md', $first, 'ada', 1);

        $this->assertSame("Team\n", (string)file_get_contents($target));
    }

    /**
     * @covers ::backup
     * @covers ::backups
     */
    public function testBackupRejectsTraversalInRelativePath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->backups('pages', '../secret.md');
    }

    /**
     * @covers ::trash
     */
    public function testTrashIgnoresMissingPathsAndSymlinks(): void
    {
        $this->assertNull($this->service->trash('@site/pages/missing.md', 'page', 'ada'));
        symlink($this->site . '/pages/section/team.md', $this->site . '/pages/link.md');
        $this->assertNull($this->service->trash('@site/pages/link.md', 'page', 'ada'));
        $this->assertFileExists($this->site . '/pages/link.md');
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
