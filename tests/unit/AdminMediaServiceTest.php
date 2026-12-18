<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use GuzzleHttp\Psr7\UploadedFile;
use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\media\MediaService
 */
final class AdminMediaServiceTest extends Unit
{
    private string $dir;
    private string $webDir;
    private MediaService $service;

    protected function _before(): void
    {
        $this->dir = sys_get_temp_dir() . '/herbie-admin-media-' . bin2hex(random_bytes(8));
        $this->webDir = sys_get_temp_dir() . '/herbie-admin-web-' . bin2hex(random_bytes(8));
        mkdir($this->dir . '/pics', 0755, true);
        mkdir($this->webDir, 0755, true);
        file_put_contents($this->dir . '/note.txt', 'text');
        copy(codecept_data_dir() . '/site/media/formats/bild-grafik.png', $this->dir . '/pics/pic.png');

        $config = new Config([
            'urls' => [
                'web' => '/',
            ],
            'plugins' => [
                'admin' => [
                    'mediaExtensions' => 'txt,png',
                    'mediaMaxSize' => 5,
                ],
            ],
        ]);
        $mediaAlias = new Alias(['@media' => $this->dir, '@web' => $this->webDir]);
        $this->service = new MediaService(
            $mediaAlias,
            $config,
            new TrashService($mediaAlias, $this->dir . '-trash', $this->dir . '-backups'),
        );
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->dir);
        $this->removeDirectory($this->webDir);
        if (is_dir($this->dir . '-trash')) {
            $this->removeDirectory($this->dir . '-trash');
        }
        if (is_dir($this->dir . '-backups')) {
            $this->removeDirectory($this->dir . '-backups');
        }
    }

    /**
     * @covers ::all
     */
    public function testAllListsDirectoriesAndFiles(): void
    {
        $result = $this->service->all();

        $this->assertSame(['pics'], $result['dirs']);
        $this->assertSame(['note.txt'], array_column($result['files'], 'name'));
    }

    /**
     * @covers ::counts
     */
    public function testCountsIncludeFilesInSubfolders(): void
    {
        $this->assertSame(['files' => 2, 'folders' => 1], $this->service->counts());
    }

    /**
     * @covers ::recent
     */
    public function testRecentReturnsNewestFilesFromSubfolders(): void
    {
        file_put_contents($this->dir . '/pics/new.txt', 'new');
        mkdir($this->dir . '/_private', 0755);
        file_put_contents($this->dir . '/_private/hidden.txt', 'hidden');
        touch($this->dir . '/note.txt', 1700000000);
        touch($this->dir . '/pics/pic.png', 1700000100);
        touch($this->dir . '/pics/new.txt', 1700000200);
        touch($this->dir . '/_private/hidden.txt', 1700000300);

        $this->assertSame([
            ['name' => 'pics/new.txt', 'modified' => 1700000200],
            ['name' => 'pics/pic.png', 'modified' => 1700000100],
            ['name' => 'note.txt', 'modified' => 1700000000],
        ], $this->service->recent(5));
        $this->assertSame([['name' => 'pics/new.txt', 'modified' => 1700000200]], $this->service->recent(1));
        $this->assertSame([], $this->service->recent(0));
    }

    /**
     * @covers ::imageFiles
     */
    public function testImageFilesIncludesImagesFromSubfolders(): void
    {
        mkdir($this->dir . '/pics/inner', 0755);
        mkdir($this->dir . '/_private', 0755);
        file_put_contents($this->dir . '/logo.svg', 'svg');
        file_put_contents($this->dir . '/pics/inner/deep.avif', 'avif');
        file_put_contents($this->dir . '/pics/notes.txt', 'text');
        file_put_contents($this->dir . '/_private/hidden.png', 'hidden');

        $this->assertSame(
            ['logo.svg', 'pics/inner/deep.avif', 'pics/pic.png'],
            $this->service->imageFiles(),
        );
    }

    /**
     * @covers ::allFileEntries
     */
    public function testAllFileEntriesIncludeSizes(): void
    {
        $entries = $this->service->allFileEntries();

        $this->assertSame(['note.txt', 'pics/pic.png'], array_column($entries, 'path'));
        $this->assertSame(4, $entries[0]['size']);
        $this->assertSame((int)filesize($this->dir . '/pics/pic.png'), $entries[1]['size']);
    }

    /**
     * @covers ::imageFileEntries
     */
    public function testImageFileEntriesIncludeSizes(): void
    {
        $entries = $this->service->imageFileEntries();

        $this->assertSame(['pics/pic.png'], array_column($entries, 'path'));
        $this->assertSame((int)filesize($this->dir . '/pics/pic.png'), $entries[0]['size']);
    }

    /**
     * @covers ::imageFiles
     */
    public function testImageFilesSkipsSymlinkedFolders(): void
    {
        symlink($this->dir, $this->dir . '/pics/loop');

        $this->assertSame(['pics/pic.png'], $this->service->imageFiles());
    }

    /**
     * @covers ::all
     */
    public function testAllRejectsTraversal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->all('../etc');
    }

    /**
     * @covers ::thumbnailUrl
     */
    public function testThumbnailUrlCreatesACachedPng(): void
    {
        $url = $this->service->thumbnailUrl('pics/pic.png');

        $this->assertSame('/cache/imagine/media/pics/pic-png-admin-media-thumb.png', $url);
        $file = $this->webDir . '/cache/imagine/media/pics/pic-png-admin-media-thumb.png';
        $this->assertFileExists($file);
        $size = getimagesize($file);
        $this->assertNotFalse($size);
        $this->assertSame(96, $size[0]);
        $this->assertSame(96, $size[1]);
    }

    /**
     * @covers ::thumbnailUrl
     */
    public function testThumbnailIsRegeneratedWhenTheSourceIsNewer(): void
    {
        $cacheFile = $this->webDir . '/cache/imagine/media/pics/pic-png-admin-media-thumb.png';
        $this->service->thumbnailUrl('pics/pic.png');
        touch($cacheFile, 1000);
        touch($this->dir . '/pics/pic.png', 2000);
        clearstatcache();

        $this->service->thumbnailUrl('pics/pic.png');

        clearstatcache(true, $cacheFile);
        $this->assertGreaterThan(1000, (int)filemtime($cacheFile));
    }

    /**
     * @covers ::thumbnailUrl
     */
    public function testThumbnailUrlFallsBackForSvgAndMissingFiles(): void
    {
        file_put_contents($this->dir . '/pics/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->assertSame('', $this->service->thumbnailUrl('pics/logo.svg'));
        $this->assertSame('', $this->service->thumbnailUrl('pics/missing.png'));
        $this->assertSame('', $this->service->thumbnailUrl('../pics/pic.png'));
    }

    /**
     * @covers ::createFolder
     */
    public function testCreateFolderRejectsInvalidName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->createFolder('', '../evil');
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRemovesNonEmptyFolderRecursively(): void
    {
        mkdir($this->dir . '/pics/inner', 0755);
        file_put_contents($this->dir . '/pics/inner/nested.txt', 'nested');

        $this->service->delete('', 'pics');

        $this->assertDirectoryDoesNotExist($this->dir . '/pics');
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRemovesSymlinkToFolderWithoutFollowingIt(): void
    {
        $outside = $this->dir . '-outside';
        mkdir($outside, 0755);
        file_put_contents($outside . '/keep.txt', 'keep');
        symlink($outside, $this->dir . '/linkdir');

        try {
            $this->service->delete('', 'linkdir');

            $this->assertDirectoryDoesNotExist($this->dir . '/linkdir');
            $this->assertFileExists($outside . '/keep.txt');
        } finally {
            @unlink($outside . '/keep.txt');
            @rmdir($outside);
        }
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRemovesFile(): void
    {
        $this->service->delete('', 'note.txt');
        $this->assertFileDoesNotExist($this->dir . '/note.txt');
    }

    /**
     * @covers ::move
     */
    public function testMoveRenamesFileWithinDirectory(): void
    {
        $this->assertSame('renamed.txt', $this->service->move('', 'note.txt', 'renamed.txt'));
        $this->assertFileDoesNotExist($this->dir . '/note.txt');
        $this->assertFileExists($this->dir . '/renamed.txt');
    }

    /**
     * @covers ::move
     */
    public function testMoveFileToAnotherDirectory(): void
    {
        $this->assertSame('pics/moved.txt', $this->service->move('', 'note.txt', 'pics/moved.txt'));
        $this->assertFileDoesNotExist($this->dir . '/note.txt');
        $this->assertFileExists($this->dir . '/pics/moved.txt');
    }

    /**
     * @covers ::move
     */
    public function testMoveRenamesFolder(): void
    {
        $this->assertSame('photos', $this->service->move('', 'pics', 'photos'));
        $this->assertDirectoryDoesNotExist($this->dir . '/pics');
        $this->assertFileExists($this->dir . '/photos/pic.png');
    }

    /**
     * @covers ::move
     */
    public function testMoveFolderToAnotherDirectory(): void
    {
        mkdir($this->dir . '/archive', 0755);
        $this->assertSame('archive/photos', $this->service->move('', 'pics', 'archive/photos'));
        $this->assertDirectoryDoesNotExist($this->dir . '/pics');
        $this->assertFileExists($this->dir . '/archive/photos/pic.png');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsExistingTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This name is already in use.');
        $this->service->move('', 'note.txt', 'pics/pic.png');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsFolderIntoItself(): void
    {
        mkdir($this->dir . '/pics/inner', 0755);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid directory path.');
        $this->service->move('', 'pics', 'pics/inner/pics');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsDisallowedExtension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This file extension is not allowed.');
        $this->service->move('', 'note.txt', 'note.php');
    }

    /**
     * Files whose extension is not on the upload whitelist (e.g. JSON) can
     * still be renamed or moved as long as the extension does not change.
     *
     * @covers ::move
     */
    public function testMoveAllowsUnlistedExtensionWhenUnchanged(): void
    {
        file_put_contents($this->dir . '/data.json', '{}');

        $this->assertSame('pics/data.json', $this->service->move('', 'data.json', 'pics/data.json'));

        $this->assertFileDoesNotExist($this->dir . '/data.json');
        $this->assertFileExists($this->dir . '/pics/data.json');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsTraversalTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->move('', 'note.txt', '../outside.txt');
    }

    /**
     * @covers ::rename
     */
    public function testRenameFileWithinDirectory(): void
    {
        $this->assertSame('renamed.txt', $this->service->rename('', 'note.txt', 'renamed.txt'));
        $this->assertFileDoesNotExist($this->dir . '/note.txt');
        $this->assertFileExists($this->dir . '/renamed.txt');
    }

    /**
     * @covers ::rename
     */
    public function testRenameFolderWithinDirectory(): void
    {
        $this->assertSame('photos', $this->service->rename('', 'pics', 'photos'));
        $this->assertDirectoryDoesNotExist($this->dir . '/pics');
        $this->assertFileExists($this->dir . '/photos/pic.png');
    }

    /**
     * @covers ::rename
     */
    public function testRenameRejectsPathWithDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->rename('', 'note.txt', 'pics/renamed.txt');
    }

    /**
     * @covers ::copy
     */
    public function testCopyFileToAnotherDirectoryWithNewName(): void
    {
        $this->assertSame('pics/copied.txt', $this->service->copy('', 'note.txt', 'pics', 'copied.txt'));
        $this->assertFileExists($this->dir . '/note.txt');
        $this->assertFileExists($this->dir . '/pics/copied.txt');
    }

    /**
     * @covers ::copy
     */
    public function testCopyFolderRecursively(): void
    {
        mkdir($this->dir . '/pics/inner', 0755);
        file_put_contents($this->dir . '/pics/inner/nested.txt', 'nested');

        $this->assertSame('photos', $this->service->copy('', 'pics', '', 'photos'));

        $this->assertFileExists($this->dir . '/pics/pic.png');
        $this->assertFileExists($this->dir . '/photos/pic.png');
        $this->assertFileExists($this->dir . '/photos/inner/nested.txt');
    }

    /**
     * A top-level symlink must not be followed out of the media root,
     * neither for files nor for folders (nested symlinks are skipped,
     * see the folder copy test above).
     *
     * @covers ::copy
     */
    public function testCopyRejectsTopLevelSymlinks(): void
    {
        $outside = $this->dir . '-outside';
        mkdir($outside . '/dir', 0755, true);
        file_put_contents($outside . '/secret.txt', 'secret');
        file_put_contents($outside . '/dir/nested.txt', 'nested');
        symlink($outside . '/secret.txt', $this->dir . '/link.txt');
        symlink($outside . '/dir', $this->dir . '/linkdir');

        try {
            $this->expectMediaInvalid(
                fn() => $this->service->copy('', 'link.txt', 'pics', 'copied.txt'),
                'Invalid file name.',
            );
            $this->expectMediaInvalid(
                fn() => $this->service->copy('', 'linkdir', '', 'copieddir'),
                'Invalid file name.',
            );
            $this->assertFileDoesNotExist($this->dir . '/pics/copied.txt');
            $this->assertFileDoesNotExist($this->dir . '/copieddir');
        } finally {
            @unlink($this->dir . '/link.txt');
            @unlink($this->dir . '/linkdir');
            @unlink($outside . '/secret.txt');
            @unlink($outside . '/dir/nested.txt');
            @rmdir($outside . '/dir');
            @rmdir($outside);
        }
    }

    /**
     * @covers ::copy
     */
    public function testCopyRejectsExistingTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This name is already in use.');
        $this->service->copy('', 'note.txt', 'pics', 'pic.png');
    }

    /**
     * @covers ::copy
     */
    public function testCopyRejectsNewDisallowedExtension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This file extension is not allowed.');
        $this->service->copy('', 'note.txt', 'pics', 'note.php');
    }

    /**
     * @covers ::copy
     */
    public function testCopyRejectsFolderIntoItself(): void
    {
        mkdir($this->dir . '/pics/inner', 0755);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid directory path.');
        $this->service->copy('', 'pics', 'pics/inner', 'pics');
    }

    /**
     * @covers ::upload
     */
    public function testUploadMovesAllowedFile(): void
    {
        $source = $this->dir . '/upload-source.txt';
        file_put_contents($source, 'abc');
        $file = new UploadedFile($source, 3, UPLOAD_ERR_OK, 'new note.txt', 'text/plain');
        $this->service->upload('pics', $file);

        $this->assertFileExists($this->dir . '/pics/new-note.txt');
        $this->assertSame('abc', file_get_contents($this->dir . '/pics/new-note.txt'));
    }

    /**
     * @covers ::upload
     */
    public function testUploadReplacesExistingFileWhenOverwriteEnabled(): void
    {
        $source = $this->dir . '/upload-source.txt';
        file_put_contents($source, 'new');
        $file = new UploadedFile($source, 3, UPLOAD_ERR_OK, 'note.txt', 'text/plain');

        $this->service->upload('', $file, true);

        $this->assertSame('new', file_get_contents($this->dir . '/note.txt'));
    }

    /**
     * @covers ::upload
     */
    public function testUploadRejectsExistingFileWithoutOverwrite(): void
    {
        $source = $this->dir . '/upload-source.txt';
        file_put_contents($source, 'new');
        $file = new UploadedFile($source, 3, UPLOAD_ERR_OK, 'note.txt', 'text/plain');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A file with this name already exists.');
        $this->service->upload('', $file);
    }

    /**
     * @covers ::upload
     */
    public function testUploadRejectsDisallowedExtension(): void
    {
        $file = new UploadedFile('content', 7, UPLOAD_ERR_OK, 'evil.php', 'text/plain');
        $this->expectException(InvalidArgumentException::class);
        $this->service->upload('', $file);
    }

    /**
     * @covers ::upload
     */
    public function testUploadMapsIniSizeErrorToTooLarge(): void
    {
        $file = new UploadedFile('x', 1, UPLOAD_ERR_INI_SIZE, 'big.txt', 'text/plain');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The file is too large.');
        $this->service->upload('', $file);
    }

    /**
     * @covers ::upload
     */
    public function testUploadRejectsOversizedFile(): void
    {
        $file = new UploadedFile('too large', 9, UPLOAD_ERR_OK, 'large.txt', 'text/plain');
        $this->expectException(InvalidArgumentException::class);
        $this->service->upload('', $file);
    }

    /**
     * @covers ::all
     */
    public function testAllSortsResultsAndSkipsHiddenEntries(): void
    {
        mkdir($this->dir . '/zdir');
        mkdir($this->dir . '/adir');
        mkdir($this->dir . '/_dir');
        mkdir($this->dir . '/.hdir');
        file_put_contents($this->dir . '/z.txt', 'z');
        file_put_contents($this->dir . '/a.txt', '12345');
        file_put_contents($this->dir . '/_hidden.txt', 'hidden');
        file_put_contents($this->dir . '/.hidden.txt', 'hidden');
        touch($this->dir . '/a.txt', 1234567890);
        clearstatcache();

        $result = $this->service->all();

        $this->assertSame(['adir', 'pics', 'zdir'], $result['dirs']);
        $this->assertSame(['a.txt', 'note.txt', 'z.txt'], array_column($result['files'], 'name'));
        $this->assertSame(5, $result['files'][0]['size']);
        $this->assertSame(1234567890, $result['files'][0]['modified']);
    }

    /**
     * @covers ::counts
     */
    public function testCountsIgnoreHiddenUnderscoreAndSymlinkedEntries(): void
    {
        $outside = $this->dir . '-outside';
        mkdir($outside);
        file_put_contents($outside . '/keep.txt', 'keep');
        mkdir($this->dir . '/_private');
        file_put_contents($this->dir . '/_private/hidden.txt', 'hidden');
        mkdir($this->dir . '/.hidden-dir');
        file_put_contents($this->dir . '/.hidden-dir/hidden.txt', 'hidden');
        mkdir($this->dir . '/pics/inner');
        file_put_contents($this->dir . '/pics/inner/deep.txt', 'deep');
        symlink($outside, $this->dir . '/linkdir');
        symlink($this->dir . '/note.txt', $this->dir . '/link.txt');

        try {
            $this->assertSame(['files' => 3, 'folders' => 2], $this->service->counts());
        } finally {
            @unlink($this->dir . '/linkdir');
            @unlink($this->dir . '/link.txt');
            @unlink($outside . '/keep.txt');
            @rmdir($outside);
        }
    }

    /**
     * @covers ::imageFiles
     */
    public function testImageFilesMatchesExtensionsCaseInsensitively(): void
    {
        foreach (['a.JPG', 'b.jpeg', 'c.webp', 'd.gif', 'e.SVG', 'f.avif'] as $name) {
            file_put_contents($this->dir . '/' . $name, 'image');
        }
        file_put_contents($this->dir . '/notes.txt', 'text');

        $this->assertSame(
            ['a.JPG', 'b.jpeg', 'c.webp', 'd.gif', 'e.SVG', 'f.avif', 'pics/pic.png'],
            $this->service->imageFiles(),
        );
    }

    /**
     * @covers ::all
     */
    public function testDirectoryRejectsJunkSegmentsAndOutsideSymlinks(): void
    {
        foreach (['pics!', '-pics', 'pics//inner', 'pics\\inner', 'pics/../pics', 'pics '] as $dir) {
            $this->expectMediaInvalid(fn() => $this->service->all($dir), 'Invalid directory path.');
        }

        $outside = $this->dir . '-outside';
        mkdir($outside);
        file_put_contents($outside . '/keep.txt', 'keep');
        symlink($outside, $this->dir . '/linkdir');

        try {
            $this->expectMediaInvalid(
                fn() => $this->service->all('linkdir'),
                'Directory does not exist or is outside of the media root.',
            );
        } finally {
            @unlink($this->dir . '/linkdir');
            @unlink($outside . '/keep.txt');
            @rmdir($outside);
        }
    }

    /**
     * @covers ::createFolder
     * @covers ::delete
     * @covers ::move
     */
    public function testFileOperationsRejectInvalidNamesAndHiddenTargets(): void
    {
        $this->expectMediaInvalid(fn() => $this->service->delete('', 'pics/pic.png'), 'Invalid file name.');
        $this->expectMediaInvalid(fn() => $this->service->delete('', '..'), 'Invalid file name.');
        file_put_contents($this->dir . '/existing', 'x');
        $this->expectMediaInvalid(fn() => $this->service->createFolder('', 'existing'), 'This name is already in use.');
        $this->expectMediaInvalid(fn() => $this->service->createFolder('', 'bad!'), 'Invalid folder name.');
        $this->expectMediaInvalid(fn() => $this->service->move('', 'note.txt', '.hidden.txt'), 'Invalid file name.');
        $this->expectMediaInvalid(fn() => $this->service->move('', 'pics', 'bad!'), 'Invalid folder name.');
        $this->expectMediaInvalid(fn() => $this->service->copy('', 'pics', '', '.hidden'), 'Invalid folder name.');
    }

    /**
     * @covers ::move
     * @covers ::copy
     */
    public function testExtensionChangeChecksAreCaseInsensitive(): void
    {
        file_put_contents($this->dir . '/data.JSON', '{}');

        $this->assertSame('pics/DATA.json', $this->service->move('', 'data.JSON', 'pics/DATA.json'));
        $this->assertFileExists($this->dir . '/pics/DATA.json');

        $this->assertSame('pics/renamed.TXT', $this->service->move('', 'note.txt', 'pics/renamed.TXT'));
        $this->assertFileExists($this->dir . '/pics/renamed.TXT');
    }

    /**
     * @covers ::move
     */
    public function testMoveRejectsSameFolderAndBrokenSymlinkDestination(): void
    {
        $this->expectMediaInvalid(fn() => $this->service->move('', 'pics', 'pics'), 'Invalid directory path.');

        symlink($this->dir . '/missing-target', $this->dir . '/pics/broken.txt');
        $this->expectMediaInvalid(
            fn() => $this->service->move('', 'note.txt', 'pics/broken.txt'),
            'This name is already in use.',
        );
    }

    /**
     * @covers ::copy
     */
    public function testCopyFolderSkipsSymlinkedEntries(): void
    {
        mkdir($this->dir . '/pics/inner');
        file_put_contents($this->dir . '/pics/inner/nested.txt', 'nested');
        symlink($this->dir . '/pics/inner/nested.txt', $this->dir . '/pics/linked.txt');
        symlink($this->dir . '/pics', $this->dir . '/pics/linkdir');

        $this->assertSame('photos', $this->service->copy('', 'pics', '', 'photos'));
        $this->assertFileExists($this->dir . '/photos/inner/nested.txt');
        $this->assertFileDoesNotExist($this->dir . '/photos/linked.txt');
        $this->assertFalse(is_link($this->dir . '/photos/linkdir'));
    }

    /**
     * @covers ::delete
     */
    public function testDeleteRejectsMissingFileAndUnlinksSymlinkItself(): void
    {
        $this->expectMediaInvalid(
            fn() => $this->service->delete('', 'missing.txt'),
            'Media file could not be deleted.',
        );

        symlink($this->dir . '/note.txt', $this->dir . '/linknote.txt');
        $this->service->delete('', 'linknote.txt');

        $this->assertFalse(is_link($this->dir . '/linknote.txt'));
        $this->assertFileExists($this->dir . '/note.txt');
    }

    /**
     * @covers ::thumbnailUrl
     */
    public function testThumbnailUrlNormalizesPathsAndRejectsOutsideSymlinks(): void
    {
        $this->assertSame(
            '/cache/imagine/media/pics/pic-png-admin-media-thumb.png',
            $this->service->thumbnailUrl('/pics\\pic.png/'),
        );

        copy($this->dir . '/pics/pic.png', $this->dir . '/pics/UPPER.PNG');
        $this->assertSame(
            '/cache/imagine/media/pics/UPPER-png-admin-media-thumb.png',
            $this->service->thumbnailUrl('pics/UPPER.PNG'),
        );

        $outside = $this->dir . '-outside';
        mkdir($outside);
        copy($this->dir . '/pics/pic.png', $outside . '/pic.png');
        symlink($outside . '/pic.png', $this->dir . '/pics/outside.png');

        try {
            $this->assertSame('', $this->service->thumbnailUrl('pics/outside.png'));
        } finally {
            @unlink($this->dir . '/pics/outside.png');
            @unlink($outside . '/pic.png');
            @rmdir($outside);
        }
    }

    /**
     * @covers ::upload
     */
    public function testUploadAcceptsExactSizeAndSanitizesClientName(): void
    {
        $cases = [
            ['exact.txt', 'exact.txt'],
            ['LOUD.TXT', 'LOUD.txt'],
            ['../../my file!.txt', 'my-file.txt'],
        ];
        foreach ($cases as $index => [$clientName, $storedName]) {
            $source = $this->dir . '/upload-source-' . $index . '.txt';
            file_put_contents($source, str_repeat('a', 5));

            $this->service->upload('pics', new UploadedFile($source, 5, UPLOAD_ERR_OK, $clientName, 'text/plain'));

            $this->assertFileExists($this->dir . '/pics/' . $storedName);
        }

        $this->expectMediaInvalid(
            fn() => $this->service->upload('', new UploadedFile('x', 1, UPLOAD_ERR_PARTIAL, 'partial.txt')),
            'The upload failed.',
        );
    }

    /**
     * @covers ::__construct
     * @covers ::upload
     */
    public function testUploadUsesTrimmedConfiguredExtensionsAndZeroSizeDisablesLimit(): void
    {
        $config = new Config([
            'urls' => ['web' => '/'],
            'plugins' => ['admin' => ['mediaExtensions' => ' TXT, , PnG ', 'mediaMaxSize' => 0]],
        ]);
        $service = new MediaService($alias = new Alias(['@media' => $this->dir, '@web' => $this->webDir]), $config, new TrashService($alias, $this->dir . '-trash', $this->dir . '-backups'));

        $source = $this->dir . '/upload-big.txt';
        file_put_contents($source, str_repeat('a', 100));
        $service->upload('pics', new UploadedFile($source, 100, UPLOAD_ERR_OK, 'UPPER.PNG', 'image/png'));

        $this->assertSame(100, (int)filesize($this->dir . '/pics/UPPER.png'));
    }

    /**
     * @covers ::upload
     */
    public function testUploadAcceptsVideoAndOfficeFilesWithPluginDefaults(): void
    {
        /** @var array<string, mixed> $pluginConfig */
        $pluginConfig = require __DIR__ . '/../../plugins/admin/config.php';
        $alias = new Alias(['@media' => $this->dir, '@web' => $this->webDir]);
        $service = new MediaService(
            $alias,
            new Config(['plugins' => ['admin' => [
                'mediaExtensions' => (string)($pluginConfig['mediaExtensions'] ?? ''),
                'mediaMaxSize' => 0,
            ]]]),
            new TrashService($alias, $this->dir . '-trash', $this->dir . '-backups'),
        );

        foreach (['clip.mp4', 'clip.webm', 'clip.mov', 'document.docx', 'sheet.xlsx', 'slides.pptx', 'notes.odt'] as $index => $clientName) {
            $source = $this->dir . '/upload-default-' . $index;
            file_put_contents($source, 'content-' . $index);

            $service->upload('pics', new UploadedFile($source, 10, UPLOAD_ERR_OK, $clientName));

            $this->assertFileExists($this->dir . '/pics/' . $clientName);
        }
    }

    /**
     * @covers ::delete
     * @covers ::upload
     */
    public function testDeleteAndOverwriteGoThroughTheSafetyNet(): void
    {
        $safetyRoot = $this->dir . '-safety';
        $alias = new Alias(['@media' => $this->dir, '@web' => $this->webDir]);
        $safety = new TrashService($alias, $safetyRoot . '/trash', $safetyRoot . '/backups');
        $service = new MediaService($alias, new Config([
            'urls' => ['web' => '/'],
            'plugins' => ['admin' => ['mediaExtensions' => 'txt,png', 'mediaMaxSize' => 5]],
        ]), $safety, 2);

        try {
            $source = $this->dir . '/overwrite-source.png';
            file_put_contents($source, 'new!');
            $service->upload('pics', new UploadedFile($source, 4, UPLOAD_ERR_OK, 'pic.png'), true, 'ada');

            $backups = $safety->backups('media', 'pics/pic.png');
            $this->assertCount(1, $backups);
            $this->assertSame('ada', $backups[0]['by']);

            $service->delete('pics', 'pic.png', 'ada');

            $entries = $safety->entries();
            $this->assertCount(1, $entries);
            $this->assertSame('@media/pics/pic.png', $entries[0]['original']);
            $this->assertSame('ada', $entries[0]['deletedBy']);
            $this->assertFileDoesNotExist($this->dir . '/pics/pic.png');
        } finally {
            if (is_dir($safetyRoot)) {
                $this->removeDirectory($safetyRoot);
            }
        }
    }

    /**
     * @covers ::references
     */
    public function testReferencesFindsPagesAndDataFilesUsingTheMediaFile(): void
    {
        $site = $this->dir . '-site';
        mkdir($site . '/pages/1-about', 0755, true);
        mkdir($site . '/data', 0755, true);
        file_put_contents($site . '/pages/1-about/2-team.md', "![Team](/media/pics/pic.png)\n");
        file_put_contents($site . '/pages/notes.md', "Siehe pic.png im Text\n");
        file_put_contents($site . '/pages/extra.txt', "pic.png als Textdatei\n");
        file_put_contents($site . '/pages/unrelated.md', "Kein Bezug\n");
        file_put_contents($site . '/data/menu.yml', "image: pics/pic.png\n");
        file_put_contents($site . '/data/info.json', '{"image":"pic.png"}');
        file_put_contents($this->dir . '/pics/note.txt', "pic.png in der Mediendatei selbst\n");

        try {
            $alias = new Alias(['@media' => $this->dir, '@web' => $this->webDir, '@site' => $site]);
            $service = new MediaService(
                $alias,
                new Config([
                    'urls' => ['web' => '/'],
                    'plugins' => ['admin' => ['mediaExtensions' => 'txt,png', 'mediaMaxSize' => 5]],
                ]),
                new TrashService($alias),
            );

            $this->assertSame(
                ['@page/1-about/2-team.md', '@page/extra.txt', '@page/notes.md', '@site/data/info.json', '@site/data/menu.yml'],
                $service->references('pics/pic.png'),
            );

            // The global fileExtensions.pages setting wins over the fallback list.
            $markdownOnly = new MediaService(
                $alias,
                new Config([
                    'fileExtensions' => ['pages' => 'md'],
                    'plugins' => ['admin' => ['mediaExtensions' => 'txt,png', 'mediaMaxSize' => 5]],
                ]),
                new TrashService($alias),
            );
            $this->assertSame(
                ['@page/1-about/2-team.md', '@page/notes.md', '@site/data/info.json', '@site/data/menu.yml'],
                $markdownOnly->references('pics/pic.png'),
            );
            $this->assertSame(
                ['@page/1-about/2-team.md', '@site/data/menu.yml'],
                $service->references('pics'),
            );
            $this->assertSame([], $service->references('pics/missing.png'));

            $this->expectMediaInvalid(fn() => $service->references('../pic.png'), 'Invalid directory path.');
        } finally {
            $this->removeDirectory($site);
        }
    }

    /**
     * @covers ::referenceCounts
     */
    public function testReferenceCountsAggregatesPerPath(): void
    {
        $site = $this->dir . '-site';
        mkdir($site . '/pages/1-about', 0755, true);
        mkdir($site . '/data', 0755, true);
        file_put_contents($site . '/pages/1-about/2-team.md', "![Team](/media/pics/pic.png)\n");
        file_put_contents($site . '/pages/notes.md', "Siehe pic.png im Text\n");
        file_put_contents($site . '/data/menu.yml', "image: pics/pic.png\n");
        file_put_contents($this->dir . '/pics/note.txt', "pic.png in der Mediendatei selbst\n");

        try {
            $alias = new Alias(['@media' => $this->dir, '@web' => $this->webDir, '@site' => $site]);
            $service = new MediaService(
                $alias,
                new Config([
                    'urls' => ['web' => '/'],
                    'plugins' => ['admin' => ['mediaExtensions' => 'txt,png', 'mediaMaxSize' => 5]],
                ]),
                new TrashService($alias),
            );

            $this->assertSame(
                ['pics/pic.png' => 3, 'pics/note.txt' => 0, 'pics/missing.png' => 0],
                $service->referenceCounts(['pics/pic.png', 'pics/note.txt', 'pics/missing.png']),
            );
            $this->assertSame(2, $service->referenceCounts(['pics'])['pics'] ?? null);
        } finally {
            $this->removeDirectory($site);
        }
    }

    private function expectMediaInvalid(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail('Expected InvalidArgumentException: ' . $message);
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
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
