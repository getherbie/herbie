<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\DataService;
use herbie\Yaml;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\DataService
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
        $this->service = new DataService(new Alias(['@site' => $this->root]));
    }

    protected function _after(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
        rmdir($this->root);
    }

    /**
     * @covers ::all
     */
    public function testAllListsYamlFilesOnly(): void
    {
        file_put_contents($this->dir . '/b.yaml', 'b: 1');
        file_put_contents($this->dir . '/a.yml', 'a: 1');
        file_put_contents($this->dir . '/c.json', '{}');

        $this->assertSame(['a.yml', 'b.yaml'], array_column($this->service->all(), 'name'));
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
}
