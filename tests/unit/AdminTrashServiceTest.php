<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\trash\TrashService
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
        $this->assertTrue($this->service->entries()[0]['isDir'] ?? null);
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

    /**
     * @covers ::entries
     */
    public function testEntriesAreSortedNewestFirst(): void
    {
        $older = $this->service->trash('@site/data/menu.yml', 'data', 'ada');
        $newer = $this->service->trash('@site/pages/section/team.md', 'page', 'ada');
        $this->assertNotNull($older);
        $this->assertNotNull($newer);

        foreach ([$older => '2000-01-01T00:00:00+00:00', $newer => '2099-01-01T00:00:00+00:00'] as $id => $deletedAt) {
            $metaPath = $this->root . '/trash/' . $id . '/meta.json';
            $meta = json_decode((string)file_get_contents($metaPath), true);
            $meta['deletedAt'] = $deletedAt;
            file_put_contents($metaPath, json_encode($meta));
        }

        $this->assertSame([$newer, $older], array_column($this->service->entries(), 'id'));
    }

    /**
     * @covers ::entries
     * @covers ::restore
     */
    public function testEntriesSkipCorruptMetadataAndUseDefaults(): void
    {
        $corruptId = '20270101-000000-000000-aaaa1111';
        $corruptDir = $this->root . '/trash/' . $corruptId;
        mkdir($corruptDir . '/payload', 0755, true);
        file_put_contents($corruptDir . '/meta.json', json_encode([
            'original' => '@site/data/menu.yml',
            'type' => 'data',
        ]));

        $minimalId = '20270102-000000-000000-bbbb2222';
        $minimalDir = $this->root . '/trash/' . $minimalId;
        mkdir($minimalDir, 0755, true);
        file_put_contents($minimalDir . '/meta.json', json_encode([
            'original' => '@site/data/menu.yml',
            'type' => 'data',
            'name' => 'menu.yml',
        ]));

        $entries = $this->service->entries();

        $this->assertCount(1, $entries);
        $this->assertSame($minimalId, $entries[0]['id']);
        $this->assertFalse($entries[0]['isDir']);
        $this->assertSame('', $entries[0]['deletedAt']);
        $this->assertSame('', $entries[0]['deletedBy']);

        try {
            $this->service->restore($corruptId);
            $this->fail('Expected InvalidArgumentException for corrupt trash metadata.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Trash entry not found.', $e->getMessage());
        }
    }

    /**
     * @covers ::restore
     */
    public function testRestoreRecreatesDeletedParentDirectory(): void
    {
        $id = $this->service->trash('@site/pages/section/team.md', 'page', 'ada');
        $this->assertNotNull($id);
        $this->removeDirectory($this->site . '/pages/section');

        $restored = $this->service->restore($id);

        $this->assertSame('@site/pages/section/team.md', $restored['restored']);
        $this->assertFileExists($this->site . '/pages/section/team.md');
        $this->assertSame("Team\n", (string)file_get_contents($this->site . '/pages/section/team.md'));
    }

    /**
     * @covers ::purgeExpired
     */
    public function testPurgeExpiredZeroRetentionAndExactBoundary(): void
    {
        $id = $this->service->trash('@site/data/menu.yml', 'data', 'ada');
        $this->assertNotNull($id);

        $this->assertSame(0, $this->service->purgeExpired(0));
        $this->assertCount(1, $this->service->entries());

        $metaPath = $this->root . '/trash/' . $id . '/meta.json';
        $meta = json_decode((string)file_get_contents($metaPath), true);
        $meta['deletedAt'] = date('c', time() - 30 * 86400);
        file_put_contents($metaPath, json_encode($meta));

        $this->assertSame(0, $this->service->purgeExpired(30));
        $this->assertCount(1, $this->service->entries());

        $meta['deletedAt'] = date('c', time() - 30 * 86400 - 1);
        file_put_contents($metaPath, json_encode($meta));

        $this->assertSame(1, $this->service->purgeExpired(30));
        $this->assertSame([], $this->service->entries());
    }

    /**
     * @covers ::backup
     * @covers ::backups
     */
    public function testBackupDefaultKeepIsFiveAndZeroDisables(): void
    {
        $target = $this->site . '/data/menu.yml';
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            file_put_contents($target, "version: $i\n");
            $id = $this->service->backup($target, 'data', 'menu.yml', 'ada');
            $this->assertNotNull($id);
            $ids[] = $id;
        }

        $backups = $this->service->backups('data', 'menu.yml');
        $this->assertCount(5, $backups);
        $this->assertNotContains($ids[0], array_column($backups, 'id'));

        $this->assertNull($this->service->backup($target, 'data', 'menu.yml', 'ada', 0));
        $this->assertCount(5, $this->service->backups('data', 'menu.yml'));
    }

    /**
     * @covers ::backups
     */
    public function testBackupsSkipInvalidMetadataEntries(): void
    {
        $target = $this->site . '/data/menu.yml';
        $legitId = $this->service->backup($target, 'data', 'menu.yml', 'ada', 5);
        $this->assertNotNull($legitId);

        $dir = $this->root . '/backups/data/menu.yml';
        $noFileId = '20270202-000000-000000-bbbb2222';
        file_put_contents($dir . '/' . $noFileId . '.json', json_encode(['id' => $noFileId]));
        $missingPayloadId = '20270303-000000-000000-cccc3333';
        file_put_contents($dir . '/' . $missingPayloadId . '.json', json_encode([
            'id' => $missingPayloadId,
            'file' => $missingPayloadId . '.backup.yml',
        ]));
        $defaultsId = '20270404-000000-000000-dddd4444';
        file_put_contents($dir . '/' . $defaultsId . '.backup.yml', "x\n");
        file_put_contents($dir . '/' . $defaultsId . '.json', json_encode([
            'id' => $defaultsId,
            'file' => $defaultsId . '.backup.yml',
        ]));

        $backups = $this->service->backups('data', 'menu.yml');

        $this->assertSame([$defaultsId, $legitId], array_column($backups, 'id'));
        $this->assertSame('', $backups[0]['createdAt']);
        $this->assertSame('', $backups[0]['by']);
        $this->assertSame(0, $backups[0]['size']);
        $this->assertSame('ada', $backups[1]['by']);
        $this->assertNotSame('', $backups[1]['createdAt']);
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
