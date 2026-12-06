<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use GuzzleHttp\Psr7\UploadedFile;
use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\MediaService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\MediaService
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
        $this->service = new MediaService(
            new Alias(['@media' => $this->dir, '@web' => $this->webDir]),
            $config,
        );
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->dir);
        $this->removeDirectory($this->webDir);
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

    private function removeDirectory(string $dir): void
    {
        foreach (array_merge(glob($dir . '/*') ?: [], glob($dir . '/.[!.]*') ?: []) as $file) {
            is_dir($file) && !is_link($file) ? $this->removeDirectory($file) : unlink($file);
        }
        rmdir($dir);
    }
}
