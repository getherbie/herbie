<?php

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\JsonDataRepository;
use herbie\SystemException;
use herbie\YamlDataRepository;

final class DataRepositoryTest extends Unit
{
    private string $fixturePath;

    public function testLoadYamlFile(): void
    {
        $repository = new YamlDataRepository($this->fixturePath);

        $data = $repository->load('media');

        $this->assertSame(['image' => 'photo.jpg', 'title' => 'A photo'], $data);
    }

    public function testLoadReturnsEmptyArrayForUnknownName(): void
    {
        $repository = new YamlDataRepository($this->fixturePath);

        $this->assertSame([], $repository->load('not-existing'));
    }

    public function testLoadIsCaseInsensitive(): void
    {
        $repository = new YamlDataRepository($this->fixturePath);

        $this->assertNotSame([], $repository->load('MEDIA'));
    }

    public function testLoadYamlWithYamlExtension(): void
    {
        $repository = new YamlDataRepository($this->fixturePath);

        $data = $repository->load('menu');

        $this->assertSame(['name' => 'Home', 'route' => ''], $data);
    }

    public function testLoadParsesOnlyRequestedFileAndCachesTheResult(): void
    {
        $repo = new class ($this->fixturePath) extends YamlDataRepository {
            public int $parseCount = 0;

            protected function parseData(string $contents): array
            {
                $this->parseCount++;
                return parent::parseData($contents);
            }
        };

        $repo->load('media');
        $this->assertSame(1, $repo->parseCount);

        $repo->load('media');
        $this->assertSame(1, $repo->parseCount);

        $repo->load('not-existing');
        $this->assertSame(1, $repo->parseCount);

        $repo->loadAll();
        $this->assertSame(2, $repo->parseCount);

        $repo->loadAll();
        $this->assertSame(2, $repo->parseCount);
    }

    public function testLoadAllPreservesOriginalCasingAndCachesMissingNames(): void
    {
        $dir = sys_get_temp_dir() . '/herbie-data-repo-' . bin2hex(random_bytes(8));
        mkdir($dir, 0755, true);

        try {
            file_put_contents($dir . '/MiXeD.yml', "name: Mixed\n");
            $repo = new YamlDataRepository($dir);

            $this->assertSame(['name' => 'Mixed'], $repo->load('mixed'));
            $this->assertArrayHasKey('MiXeD', $repo->loadAll());

            $this->assertSame([], $repo->load('missing'));
            file_put_contents($dir . '/missing.yml', "name: Late\n");
            $this->assertSame([], $repo->load('missing'));
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    public function testLoadAll(): void
    {
        $repository = new YamlDataRepository($this->fixturePath);

        $data = $repository->loadAll();

        $this->assertArrayHasKey('media', $data);
        $this->assertArrayHasKey('menu', $data);
        $this->assertSame(['name' => 'Home', 'route' => ''], $data['menu']);
    }

    public function testMissingDirectoryThrows(): void
    {
        $this->expectException(SystemException::class);
        new YamlDataRepository($this->fixturePath . '/not-existing');
    }

    public function testLoadJsonFile(): void
    {
        $repository = new JsonDataRepository($this->fixturePath);

        $data = $repository->load('json');

        $this->assertSame(['image' => 'photo.jpg', 'title' => 'A photo'], $data);
    }

    public function testJsonRepositoryIgnoresYamlFiles(): void
    {
        $repository = new JsonDataRepository($this->fixturePath);

        $this->assertSame([], $repository->load('menu'));
    }

    /**
     * The scanned files were kept in a static variable before, so the first
     * repository in a process defined the result for all others, regardless
     * of the path and the extension.
     */
    public function testRepositoriesDoNotShareTheScannedFiles(): void
    {
        $yaml = new YamlDataRepository($this->fixturePath);
        $json = new JsonDataRepository($this->fixturePath);

        $this->assertArrayHasKey('media', $yaml->loadAll());
        $this->assertArrayNotHasKey('media', $json->loadAll());
        $this->assertArrayHasKey('json', $json->loadAll());
    }

    public function testJsonRepositoryDoesNotCheckTheDirectory(): void
    {
        // the constructor of the parent class is not called, so a missing
        // directory is not detected while constructing
        $repository = new JsonDataRepository($this->fixturePath . '/not-existing');

        $this->assertInstanceOf(JsonDataRepository::class, $repository);
    }

    protected function _before(): void
    {
        $this->fixturePath = dirname(__DIR__) . '/_data/data';
    }
}
