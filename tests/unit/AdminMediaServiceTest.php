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
    public function testDeleteRejectsNonEmptyFolder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->delete('', 'pics');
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
    public function testUploadRejectsDisallowedExtension(): void
    {
        $file = new UploadedFile('content', 7, UPLOAD_ERR_OK, 'evil.php', 'text/plain');
        $this->expectException(InvalidArgumentException::class);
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
