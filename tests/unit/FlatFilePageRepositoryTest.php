<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Cache;
use herbie\Finder;
use herbie\FlatFilePagePersistence;
use herbie\FlatFilePageRepository;
use herbie\NullCache;
use herbie\PageFactory;

/**
 * @coversDefaultClass \herbie\FlatFilePageRepository
 */
final class FlatFilePageRepositoryTest extends Unit
{
    private string $base;

    protected function _before(): void
    {
        $this->base = sys_get_temp_dir() . '/herbie-repository-' . bin2hex(random_bytes(8));
        mkdir($this->base . '/pages/2-doc', 0755, true);
        file_put_contents($this->base . '/pages/1-index.md', "---\ntitle: Home\n---\nBody\n");
        file_put_contents($this->base . '/pages/2-doc/1-index.md', "---\ntitle: Doc\n---\nBody\n");
        file_put_contents($this->base . '/pages/2-doc/2-setup.md', "---\ntitle: Setup\n---\nBody\n");
        file_put_contents($this->base . '/pages/2-doc/1-intro.md', "---\ntitle: Intro\nsort: 99\n---\nBody\n");
        file_put_contents($this->base . '/pages/2-doc/notes.md', "---\ntitle: Notes\n---\nBody\n");
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->base);
    }

    /**
     * @covers ::findAll
     */
    public function testFindAllOrdersSiblingsByEffectiveSort(): void
    {
        $alias = new Alias(['@page' => $this->base . '/pages']);
        $persistence = new FlatFilePagePersistence(
            $alias,
            new Cache(new NullCache()),
            new Finder(['path' => $this->base . '/pages', 'extensions' => ['md']]),
        );
        $repository = new FlatFilePageRepository(new PageFactory(), $persistence);

        $ids = [];
        foreach ($repository->findAll() as $page) {
            $ids[] = $page->getId();
        }

        $this->assertSame([
            '@page/1-index.md',
            '@page/2-doc/1-index.md',
            '@page/2-doc/2-setup.md',
            '@page/2-doc/1-intro.md',
            '@page/2-doc/notes.md',
        ], $ids);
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
