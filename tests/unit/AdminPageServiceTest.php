<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use herbie\Alias;
use herbie\Page;
use herbie\PageList;
use herbie\PagePersistenceInterface;
use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;
use herbie\plugins\admin\pages\PageService;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

/**
 * @coversDefaultClass \herbie\plugins\admin\pages\PageService
 */
final class AdminPageServiceTest extends Unit
{
    /**
     * @covers ::all
     * @covers ::hasChildren
     */
    public function testAllComputesDepthAndFindsChildren(): void
    {
        $parent = new Page([
            'id' => '@page/1-about/index.md',
            'title' => 'About',
            'route' => '1-about',
            'parent_id' => '',
        ]);
        $child = new Page([
            'id' => '@page/1-about/2-team.md',
            'title' => 'Team',
            'route' => '1-about/2-team',
            'parent_id' => '@page/1-about/index.md',
        ]);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$parent, $child]));
        $service = $this->service($repository);

        $pages = $service->all();

        $this->assertSame(0, $pages[0]['depth']);
        $this->assertSame('', $pages[0]['breadcrumb']);
        $this->assertTrue($pages[0]['hasChildren']);
        $this->assertSame(1, $pages[1]['depth']);
        $this->assertSame('About', $pages[1]['breadcrumb']);
        $this->assertFalse($pages[1]['hasChildren']);
        $this->assertTrue($service->hasChildren('@page/1-about/index.md'));
        $this->assertFalse($service->hasChildren('@page/1-about/2-team.md'));
    }

    /**
     * @covers ::recent
     */
    public function testRecentSortsDatedPagesByModificationDate(): void
    {
        $old = new Page([
            'id' => '@page/old.md',
            'title' => 'Old',
            'modified' => '2020-01-01 10:00:00',
        ]);
        $new = new Page([
            'id' => '@page/new.md',
            'title' => 'New',
            'modified' => '2026-01-01 10:00:00',
        ]);
        $undated = new Page(['id' => '@page/undated.md', 'title' => 'Undated']);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$old, $new, $undated]));
        $service = $this->service($repository);

        $recent = $service->recent(5);

        $this->assertCount(2, $recent);
        $this->assertSame('@page/new.md', $recent[0]['id']);
        $this->assertSame('New', $recent[0]['title']);
        $this->assertGreaterThan($recent[1]['modified'], $recent[0]['modified']);
    }

    /**
     * @covers ::move
     */
    public function testMoveUsesPageWriter(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $writer = $this->createMock(PageWriterInterface::class);
        $writer->expects($this->once())
            ->method('move')
            ->with('@page/team.md', '1-about', 'new.md')
            ->willReturn('@page/1-about/new.md');
        $service = $this->service($repository, $writer);

        $this->assertSame('@page/1-about/new.md', $service->move('@page/team.md', '1-about', 'new.md'));
    }

    /**
     * @covers ::create
     * @covers ::update
     * @covers ::delete
     */
    public function testWriteActionsUsePageWriter(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $writer = $this->createMock(PageWriterInterface::class);
        $writer->expects($this->once())
            ->method('create')
            ->with('1-about', 'team.md', ['title' => 'Team'], 'Hello')
            ->willReturn('@page/1-about/team.md');
        $writer->expects($this->once())
            ->method('update')
            ->with('@page/1-about/team.md', ['title' => 'New'], ['default' => 'Updated'], true);
        $writer->expects($this->once())->method('delete')->with('@page/1-about/team.md');
        $service = $this->service($repository, $writer);

        $this->assertSame('@page/1-about/team.md', $service->create('1-about', 'team.md', ['title' => 'Team'], ['default' => 'Hello']));
        $service->update('@page/1-about/team.md', ['title' => 'New'], ['default' => 'Updated']);
        $service->delete('@page/1-about/team.md');
    }

    /**
     * @covers ::create
     */
    public function testCreateWritesAdditionalSegments(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $writer = $this->createMock(PageWriterInterface::class);
        $writer->expects($this->once())
            ->method('create')
            ->with('1-about', 'team.md', ['title' => 'Team'], 'Hello')
            ->willReturn('@page/1-about/team.md');
        $writer->expects($this->once())
            ->method('update')
            ->with('@page/1-about/team.md', ['title' => 'Team'], ['default' => 'Hello', 'sidebar' => 'Side'], true);
        $service = $this->service($repository, $writer);

        $this->assertSame(
            '@page/1-about/team.md',
            $service->create('1-about', 'team.md', ['title' => 'Team'], ['default' => 'Hello', 'sidebar' => 'Side']),
        );
    }

    /**
     * @covers ::all
     */
    public function testAllFlagsSpecialPages(): void
    {
        $plain = new Page([
            'id' => '@page/team.md',
            'title' => 'Team',
            'route' => 'team',
            'parent_id' => '',
        ]);
        $override = new Page([
            'id' => '@page/about.md',
            'title' => 'About',
            'route' => 'custom-route',
            'parent_id' => '',
            'hidden' => true,
            'redirect' => ['/target', 301],
        ]);
        $orphan = new Page([
            'id' => '@page/1-about/ghost.md',
            'title' => 'Ghost',
            'route' => 'about/ghost',
            'parent_id' => '@page/missing/index.md',
        ]);
        $first = new Page([
            'id' => '@page/1-news.md',
            'title' => 'News one',
            'route' => 'news',
            'parent_id' => '',
        ]);
        $second = new Page([
            'id' => '@page/2-news.md',
            'title' => 'News two',
            'route' => 'news',
            'parent_id' => '',
        ]);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$plain, $override, $orphan, $first, $second]));
        $service = $this->service($repository);

        $byId = [];
        foreach ($service->all() as $page) {
            $byId[$page['id']] = $page;
        }

        $this->assertFalse($byId['@page/team.md']['hidden']);
        $this->assertFalse($byId['@page/team.md']['routeOverridden']);
        $this->assertFalse($byId['@page/team.md']['orphan']);
        $this->assertFalse($byId['@page/team.md']['duplicateRoute']);
        $this->assertTrue($byId['@page/about.md']['hidden']);
        $this->assertSame('/target', $byId['@page/about.md']['redirect']);
        $this->assertTrue($byId['@page/about.md']['routeOverridden']);
        $this->assertTrue($byId['@page/1-about/ghost.md']['orphan']);
        $this->assertTrue($byId['@page/1-news.md']['duplicateRoute']);
        $this->assertTrue($byId['@page/2-news.md']['duplicateRoute']);
    }

    /**
     * @covers ::duplicateRoutes
     * @covers ::all
     */
    public function testDuplicateRoutesAreReadFromPersistence(): void
    {
        $page = new Page([
            'id' => '@page/1-news.md',
            'title' => 'News one',
            'route' => 'news',
            'parent_id' => '',
        ]);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$page]));
        $persistence = $this->createMock(PagePersistenceInterface::class);
        $persistence->method('findAll')->willReturn([
            ['data' => ['id' => '@page/1-news.md', 'title' => 'News one', 'route' => 'news']],
            ['data' => ['id' => '@page/2-news.md', 'title' => 'News two', 'route' => 'news']],
        ]);
        $service = $this->service($repository, null, $persistence);

        $duplicates = $service->duplicateRoutes();

        $this->assertCount(1, $duplicates);
        $this->assertSame('news', $duplicates[0]['route']);
        $this->assertSame('@page/2-news.md', $duplicates[0]['pages'][1]['id']);
        $this->assertTrue($service->all()[0]['duplicateRoute']);
    }

    /**
     * @covers ::all
     */
    public function testAllExposesPublicationState(): void
    {
        $draft = new Page(['id' => '@page/draft.md', 'status' => 'draft']);
        $scheduled = new Page(['id' => '@page/scheduled.md', 'publish_at' => '2026-06-01T12:00:00+00:00']);
        $expired = new Page(['id' => '@page/expired.md', 'unpublish_at' => '2026-06-01T10:00:00+00:00']);
        $published = new Page(['id' => '@page/published.md']);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$draft, $scheduled, $expired, $published]));
        $service = $this->service($repository, null, null, new DateTimeImmutable('2026-06-01T11:00:00+00:00'));

        $states = [];
        foreach ($service->all() as $page) {
            $states[$page['id']] = $page['publicationState'];
        }

        $this->assertSame('draft', $states['@page/draft.md']);
        $this->assertSame('scheduled', $states['@page/scheduled.md']);
        $this->assertSame('expired', $states['@page/expired.md']);
        $this->assertSame('published', $states['@page/published.md']);
    }

    /**
     * @covers ::hasDescendants
     * @covers ::isDescendant
     */
    public function testDescendantProtectionFollowsTheFullChain(): void
    {
        $root = new Page(['id' => '@page/1-about/index.md', 'parent_id' => '']);
        $child = new Page(['id' => '@page/1-about/2-team/index.md', 'parent_id' => '@page/1-about/index.md']);
        $grandchild = new Page(['id' => '@page/1-about/2-team/3-member.md', 'parent_id' => '@page/1-about/2-team/index.md']);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$root, $child, $grandchild]));
        $service = $this->service($repository);

        $this->assertTrue($service->hasChildren('@page/1-about/index.md'));
        $this->assertTrue($service->hasDescendants('@page/1-about/index.md'));
        $this->assertTrue($service->isDescendant('@page/1-about/2-team/3-member.md', '@page/1-about/index.md'));
        $this->assertFalse($service->isDescendant('@page/1-about/index.md', '@page/1-about/2-team/3-member.md'));
        $this->assertFalse($service->hasDescendants('@page/1-about/2-team/3-member.md'));
    }

    /**
     * @covers ::deleteBranch
     * @covers ::descendants
     */
    public function testDeleteBranchTrashesFolderAndDeletesDeepestFirst(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-branch-' . bin2hex(random_bytes(8));
        $safetyRoot = $root . '-safety';
        mkdir($root . '/pages/1-about/2-team', 0755, true);
        file_put_contents($root . '/pages/1-about/index.md', "About\n");
        file_put_contents($root . '/pages/1-about/2-team/index.md', "Team\n");
        file_put_contents($root . '/pages/1-about/2-team/3-member.md', "Member\n");

        try {
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $safety = new TrashService($alias, $safetyRoot . '/trash', $safetyRoot . '/backups');
            $branchRoot = new Page(['id' => '@page/1-about/index.md', 'parent_id' => '']);
            $child = new Page(['id' => '@page/1-about/2-team/index.md', 'parent_id' => '@page/1-about/index.md']);
            $grandchild = new Page(['id' => '@page/1-about/2-team/3-member.md', 'parent_id' => '@page/1-about/2-team/index.md']);
            $repository = $this->createMock(PageRepositoryInterface::class);
            $repository->method('findAll')->willReturn(new PageList([$branchRoot, $child, $grandchild]));
            $deleted = [];
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->expects($this->exactly(3))
                ->method('delete')
                ->willReturnCallback(static function (string $id) use (&$deleted): void {
                    $deleted[] = $id;
                });
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $persistence->method('findAll')->willReturn([]);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $service = new PageService($repository, $writer, $persistence, $clock, $safety, $alias);

            $service->deleteBranch('@page/1-about/index.md', 'ada');

            $this->assertSame(
                ['@page/1-about/2-team/3-member.md', '@page/1-about/2-team/index.md', '@page/1-about/index.md'],
                $deleted,
            );
            $entries = $safety->entries();
            $this->assertCount(1, $entries);
            $this->assertSame('@page/1-about', $entries[0]['original']);
            $this->assertTrue($entries[0]['isDir']);
            $this->assertSame('ada', $entries[0]['deletedBy']);
        } finally {
            if (is_dir($safetyRoot)) {
                $this->removeDirectory($safetyRoot);
            }
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::moveBranch
     */
    public function testMoveBranchRenamesFolderWithDescendants(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-move-branch-' . bin2hex(random_bytes(8));
        mkdir($root . '/pages/1-about/2-team', 0755, true);
        file_put_contents($root . '/pages/1-about/index.md', "About\n");
        file_put_contents($root . '/pages/1-about/2-team/index.md', "Team\n");
        file_put_contents($root . '/pages/1-about/2-team/3-member.md', "Member\n");

        try {
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $branchRoot = new Page(['id' => '@page/1-about/index.md', 'parent_id' => '']);
            $child = new Page(['id' => '@page/1-about/2-team/index.md', 'parent_id' => '@page/1-about/index.md']);
            $grandchild = new Page(['id' => '@page/1-about/2-team/3-member.md', 'parent_id' => '@page/1-about/2-team/index.md']);
            $repository = $this->createMock(PageRepositoryInterface::class);
            $repository->method('findAll')->willReturn(new PageList([$branchRoot, $child, $grandchild]));
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->expects($this->once())
                ->method('read')
                ->with('@page/9-company/index.md')
                ->willReturn(['data' => ['title' => 'About'], 'segments' => ['default' => 'About']]);
            $writer->expects($this->once())
                ->method('update')
                ->with('@page/9-company/index.md', ['title' => 'About'], ['default' => 'About'], true);
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $service = new PageService(
                $repository,
                $writer,
                $persistence,
                $clock,
                new TrashService($alias, $root . '/trash', $root . '/backups'),
                $alias,
            );

            try {
                $service->moveBranch('@page/1-about/index.md', '1-about', 'sub');
                $this->fail('Moving a branch into itself must be rejected.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Branch cannot be moved.', $e->getMessage());
            }

            $this->assertSame(
                '@page/9-company/index.md',
                $service->moveBranch('@page/1-about/index.md', '', '9-company'),
            );
            $this->assertFileExists($root . '/pages/9-company/index.md');
            $this->assertFileExists($root . '/pages/9-company/2-team/index.md');
            $this->assertFileExists($root . '/pages/9-company/2-team/3-member.md');
            $this->assertDirectoryDoesNotExist($root . '/pages/1-about');
        } finally {
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::copy
     */
    public function testCopyCreatesDraftWithoutRouteOverride(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([
            new Page(['id' => '@page/1-about/2-team.md', 'parent_id' => '']),
        ]));
        $writer = $this->createMock(PageWriterInterface::class);
        $writer->expects($this->once())
            ->method('read')
            ->with('@page/1-about/2-team.md')
            ->willReturn([
                'data' => ['title' => 'Team', 'status' => 'published', 'route' => 'custom-route'],
                'segments' => ['default' => 'Hello', 'sidebar' => 'Side'],
            ]);
        $writer->expects($this->once())
            ->method('create')
            ->with('', 'team-copy.md', ['title' => 'Team', 'status' => 'draft'], 'Hello')
            ->willReturn('@page/team-copy.md');
        $writer->expects($this->once())
            ->method('update')
            ->with('@page/team-copy.md', ['title' => 'Team', 'status' => 'draft'], ['default' => 'Hello', 'sidebar' => 'Side'], true);
        $service = $this->service($repository, $writer);

        $this->assertSame('@page/team-copy.md', $service->copy('@page/1-about/2-team.md', '', 'team-copy.md'));
    }

    /**
     * @covers ::reorder
     */
    public function testReorderRenumbersSiblingsIncludingBranchFolders(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-reorder-' . bin2hex(random_bytes(8));
        mkdir($root . '/pages/1-about/3-section', 0755, true);
        file_put_contents($root . '/pages/1-about/index.md', "About\n");
        file_put_contents($root . '/pages/1-about/1-alpha.md', "Alpha\n");
        file_put_contents($root . '/pages/1-about/2-beta.md', "Beta\n");
        file_put_contents($root . '/pages/1-about/3-section/index.md', "Section\n");

        try {
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $branchRoot = new Page(['id' => '@page/1-about/index.md', 'parent_id' => '']);
            $alpha = new Page(['id' => '@page/1-about/1-alpha.md', 'parent_id' => '@page/1-about/index.md']);
            $beta = new Page(['id' => '@page/1-about/2-beta.md', 'parent_id' => '@page/1-about/index.md']);
            $section = new Page(['id' => '@page/1-about/3-section/index.md', 'parent_id' => '@page/1-about/index.md']);
            $repository = $this->createMock(PageRepositoryInterface::class);
            $repository->method('findAll')->willReturn(new PageList([$branchRoot, $alpha, $beta, $section]));
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->method('read')->willReturn(['data' => ['title' => 'X'], 'segments' => ['default' => 'X']]);
            $writer->method('move')
                ->willReturnCallback(static function (string $id, string $parent, string $filename) use ($root): string {
                    $target = $root . '/pages/' . ($parent !== '' ? $parent . '/' : '') . $filename;
                    rename($root . '/pages/' . substr($id, strlen('@page/')), $target);
                    return '@page/' . ($parent !== '' ? $parent . '/' : '') . $filename;
                });
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $persistence->method('findAll')->willReturn([]);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $service = new PageService(
                $repository,
                $writer,
                $persistence,
                $clock,
                new TrashService($alias, $root . '/trash', $root . '/backups'),
                $alias,
            );

            $service->reorder('@page/1-about/1-alpha.md', 'down');

            $this->assertFileExists($root . '/pages/1-about/10-beta.md');
            $this->assertFileExists($root . '/pages/1-about/20-alpha.md');
            $this->assertFileExists($root . '/pages/1-about/30-section/index.md');
            $this->assertFileDoesNotExist($root . '/pages/1-about/1-alpha.md');
            $this->assertFileDoesNotExist($root . '/pages/1-about/2-beta.md');
            $this->assertDirectoryDoesNotExist($root . '/pages/1-about/3-section');
        } finally {
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::reorder
     */
    public function testReorderKeepsDefaultHiddenLeafHidden(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-reorder-hidden-' . bin2hex(random_bytes(8));
        mkdir($root . '/pages/1-about', 0755, true);
        file_put_contents($root . '/pages/1-about/index.md', "About\n");
        file_put_contents($root . '/pages/1-about/2-beta.md', "Beta\n");
        file_put_contents($root . '/pages/1-about/notes.md', "Notes\n");

        try {
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $branchRoot = new Page(['id' => '@page/1-about/index.md', 'parent_id' => '']);
            $beta = new Page(['id' => '@page/1-about/2-beta.md', 'parent_id' => '@page/1-about/index.md']);
            $notes = new Page(['id' => '@page/1-about/notes.md', 'parent_id' => '@page/1-about/index.md']);
            $repository = $this->createMock(PageRepositoryInterface::class);
            $repository->method('findAll')->willReturn(new PageList([$branchRoot, $beta, $notes]));
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->method('read')
                ->willReturnCallback(static fn(string $id): array => [
                    'data' => ['title' => str_contains($id, 'notes') ? 'Notes' : 'Beta'],
                    'segments' => ['default' => 'X'],
                ]);
            $writer->method('move')
                ->willReturnCallback(static function (string $id, string $parent, string $filename) use ($root): string {
                    $target = $root . '/pages/' . ($parent !== '' ? $parent . '/' : '') . $filename;
                    rename($root . '/pages/' . substr($id, strlen('@page/')), $target);
                    return '@page/' . ($parent !== '' ? $parent . '/' : '') . $filename;
                });
            $updates = [];
            $writer->method('update')
                ->willReturnCallback(static function (string $id, array $data, array $segments, bool $replace) use (&$updates): void {
                    $updates[] = [$id, $data];
                });
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $persistence->method('findAll')->willReturn([]);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $service = new PageService(
                $repository,
                $writer,
                $persistence,
                $clock,
                new TrashService($alias, $root . '/trash', $root . '/backups'),
                $alias,
            );

            $service->reorder('@page/1-about/notes.md', 'up');

            $this->assertFileExists($root . '/pages/1-about/10-notes.md');
            $this->assertFileExists($root . '/pages/1-about/20-beta.md');
            $hiddenUpdates = array_values(array_filter(
                $updates,
                static fn(array $update): bool => $update[0] === '@page/1-about/10-notes.md' && ($update[1]['hidden'] ?? null) === true,
            ));
            $this->assertCount(1, $hiddenUpdates);
        } finally {
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::refresh
     */
    public function testRefreshRestoredFolderFindsPrefixedIndexPage(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-refresh-' . bin2hex(random_bytes(8));
        mkdir($root . '/pages/1-about', 0755, true);
        file_put_contents($root . '/pages/1-about/1-index.md', "About\n");

        try {
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $repository = $this->createMock(PageRepositoryInterface::class);
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->expects($this->once())
                ->method('read')
                ->with('@page/1-about/1-index.md')
                ->willReturn(['data' => ['title' => 'About'], 'segments' => ['default' => 'About']]);
            $writer->expects($this->once())
                ->method('update')
                ->with('@page/1-about/1-index.md', ['title' => 'About'], ['default' => 'About'], true);
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $service = new PageService(
                $repository,
                $writer,
                $persistence,
                $clock,
                new TrashService($alias, $root . '/trash', $root . '/backups'),
                $alias,
            );

            $service->refresh('@page/1-about');
        } finally {
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::all
     */
    public function testAllComputesCountsBreadcrumbAndExposesPageFields(): void
    {
        $root = new Page([
            'id' => '@page/1-about/index.md',
            'title' => 'About',
            'route' => 'about',
            'parent_id' => '',
            'status' => 'published',
            'publish_at' => '2026-06-01T12:00:00+00:00',
            'unpublish_at' => '2027-06-01T12:00:00+00:00',
        ]);
        $team = new Page([
            'id' => '@page/1-about/2-team.md',
            'title' => 'Team',
            'route' => 'about/team',
            'parent_id' => '@page/1-about/index.md',
        ]);
        $jobs = new Page([
            'id' => '@page/1-about/3-jobs.md',
            'title' => 'Jobs',
            'route' => 'about/jobs',
            'parent_id' => '@page/1-about/index.md',
        ]);
        $member = new Page([
            'id' => '@page/1-about/2-team/4-member.md',
            'title' => 'Member',
            'route' => 'about/team/member',
            'parent_id' => '@page/1-about/2-team.md',
        ]);
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([$root, $team, $jobs, $member]));
        $service = $this->service($repository);

        $byId = [];
        foreach ($service->all() as $page) {
            $byId[$page['id']] = $page;
        }

        $this->assertSame(2, $byId['@page/1-about/index.md']['childCount']);
        $this->assertTrue($byId['@page/1-about/index.md']['hasChildren']);
        $this->assertSame(0, $byId['@page/1-about/index.md']['depth']);
        $this->assertSame('', $byId['@page/1-about/index.md']['breadcrumb']);
        $this->assertSame('published', $byId['@page/1-about/index.md']['status']);
        $this->assertSame('2026-06-01T12:00:00+00:00', $byId['@page/1-about/index.md']['publishAt']);
        $this->assertSame('2027-06-01T12:00:00+00:00', $byId['@page/1-about/index.md']['unpublishAt']);
        $this->assertSame(1, $byId['@page/1-about/2-team.md']['childCount']);
        $this->assertSame(1, $byId['@page/1-about/2-team.md']['depth']);
        $this->assertSame('About', $byId['@page/1-about/2-team.md']['breadcrumb']);
        $this->assertSame(3, $byId['@page/1-about/index.md']['descendantCount']);
        $this->assertSame(1, $byId['@page/1-about/2-team.md']['descendantCount']);
        $this->assertSame(0, $byId['@page/1-about/2-team/4-member.md']['descendantCount']);
        $this->assertSame(0, $byId['@page/1-about/2-team/4-member.md']['childCount']);
        $this->assertFalse($byId['@page/1-about/2-team/4-member.md']['hasChildren']);
        $this->assertSame(2, $byId['@page/1-about/2-team/4-member.md']['depth']);
        $this->assertSame('About / Team', $byId['@page/1-about/2-team/4-member.md']['breadcrumb']);
    }

    /**
     * @covers ::recent
     */
    public function testRecentSkipsUndatedAndEpochPagesAndHonoursLimit(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([
            new Page(['id' => '@page/undated.md', 'title' => 'Undated']),
            new Page(['id' => '@page/epoch.md', 'title' => 'Epoch', 'modified' => '@0']),
            new Page(['id' => '@page/old.md', 'title' => 'Old', 'modified' => '2020-01-01 10:00:00']),
            new Page(['id' => '@page/new.md', 'title' => 'New', 'modified' => '2026-01-01 10:00:00']),
        ]));
        $service = $this->service($repository);

        $this->assertSame(['@page/new.md', '@page/old.md'], array_column($service->recent(5), 'id'));
        $this->assertSame(['@page/new.md'], array_column($service->recent(1), 'id'));
        $this->assertSame([], $service->recent(0));
        $this->assertSame([], $service->recent(-1));
    }

    /**
     * @covers ::all
     */
    public function testAllHandlesSelfParentsCyclesAndCappedDeepChains(): void
    {
        $pages = [
            new Page(['id' => '@page/self.md', 'title' => 'Self', 'route' => 'self', 'parent_id' => '@page/self.md']),
            new Page(['id' => '@page/a.md', 'title' => 'A', 'route' => 'a', 'parent_id' => '@page/b.md']),
            new Page(['id' => '@page/b.md', 'title' => 'B', 'route' => 'b', 'parent_id' => '@page/a.md']),
        ];
        for ($i = 0; $i <= 21; $i++) {
            $pages[] = new Page([
                'id' => '@page/p' . $i . '.md',
                'title' => 'P' . $i,
                'route' => 'p' . $i,
                'parent_id' => $i === 0 ? '' : '@page/p' . ($i - 1) . '.md',
            ]);
        }
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList($pages));
        $service = $this->service($repository);

        $byId = [];
        foreach ($service->all() as $page) {
            $byId[$page['id']] = $page;
        }

        $this->assertSame(0, $byId['@page/self.md']['depth']);
        $this->assertSame('', $byId['@page/self.md']['breadcrumb']);
        $this->assertSame(1, $byId['@page/a.md']['depth']);
        $this->assertSame('B', $byId['@page/a.md']['breadcrumb']);
        $this->assertSame(1, $byId['@page/b.md']['depth']);
        $this->assertSame('A', $byId['@page/b.md']['breadcrumb']);
        $this->assertSame(20, $byId['@page/p21.md']['depth']);
    }

    /**
     * @covers ::all
     */
    public function testAllDoesNotFlagRoutesForPlainDatedOrSlashedIds(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([
            new Page(['id' => 'plain.md', 'title' => 'Plain', 'route' => 'plain', 'parent_id' => '']),
            new Page(['id' => '@page/1-about/index.md', 'title' => 'About', 'route' => 'about', 'parent_id' => '']),
            new Page(['id' => '@page/2026-01-01-news.md', 'title' => 'News', 'route' => '2026-01-01-news', 'parent_id' => '']),
            new Page(['id' => '/team.md', 'title' => 'Team', 'route' => 'team', 'parent_id' => '']),
            new Page(['id' => '@page/team/index/', 'title' => 'Index', 'route' => 'team', 'parent_id' => '']),
        ]));
        $service = $this->service($repository);

        foreach ($service->all() as $page) {
            $this->assertFalse($page['routeOverridden'], $page['id']);
        }
    }

    /**
     * @covers ::duplicateRoutes
     */
    public function testDuplicateRoutesFallBackToRepositoryAndReturnEveryGroup(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([
            new Page(['id' => '@page/1-news.md', 'title' => 'News one', 'route' => 'news']),
            new Page(['id' => '@page/2-news.md', 'title' => 'News two', 'route' => 'news']),
            new Page(['id' => '@page/1-about.md', 'title' => 'About one', 'route' => 'about']),
            new Page(['id' => '@page/2-about.md', 'title' => 'About two', 'route' => 'about']),
            new Page(['id' => '@page/team.md', 'title' => 'Team', 'route' => 'team']),
        ]));
        $service = $this->service($repository);

        $duplicates = $service->duplicateRoutes();

        $this->assertCount(2, $duplicates);
        $this->assertSame(['news', 'about'], array_column($duplicates, 'route'));
        $this->assertSame([
            ['id' => '@page/1-news.md', 'title' => 'News one', 'route' => 'news'],
            ['id' => '@page/2-news.md', 'title' => 'News two', 'route' => 'news'],
        ], $duplicates[0]['pages']);
    }

    /**
     * @covers ::duplicateRoutes
     */
    public function testDuplicateRoutesFromPersistenceCastValuesAndUseDefaults(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([]));
        $persistence = $this->createMock(PagePersistenceInterface::class);
        $persistence->method('findAll')->willReturn([
            ['data' => ['id' => 7, 'title' => 100, 'route' => 42]],
            ['data' => ['id' => 8, 'title' => 200, 'route' => 42]],
            ['data' => []],
            ['data' => ['route' => 'solo']],
            ['data' => []],
        ]);
        $service = $this->service($repository, null, $persistence);

        $duplicates = $service->duplicateRoutes();

        $this->assertCount(2, $duplicates);
        $this->assertSame('42', $duplicates[0]['route']);
        $this->assertSame([
            ['id' => '7', 'title' => '100', 'route' => '42'],
            ['id' => '8', 'title' => '200', 'route' => '42'],
        ], $duplicates[0]['pages']);
        $this->assertSame('', $duplicates[1]['route']);
        $this->assertSame([
            ['id' => '', 'title' => '', 'route' => ''],
            ['id' => '', 'title' => '', 'route' => ''],
        ], $duplicates[1]['pages']);
    }

    /**
     * @covers ::update
     * @covers ::delete
     * @covers ::backups
     */
    public function testUpdateBacksUpWithDefaultKeepFiveAndDeleteTrashes(): void
    {
        $root = sys_get_temp_dir() . '/herbie-admin-page-' . bin2hex(random_bytes(8));
        $safetyRoot = $root . '-safety';
        mkdir($root . '/pages/1-about', 0755, true);
        file_put_contents($root . '/pages/1-about/team.md', "Team\n");

        try {
            $repository = $this->createMock(PageRepositoryInterface::class);
            $repository->method('findAll')->willReturn(new PageList([]));
            $writer = $this->createMock(PageWriterInterface::class);
            $writer->expects($this->exactly(6))->method('update');
            $writer->expects($this->once())->method('delete');
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $persistence->method('findAll')->willReturn([]);
            $clock = $this->createMock(ClockInterface::class);
            $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));
            $alias = new Alias(['@page' => $root . '/pages', '@site' => $root]);
            $safety = new TrashService($alias, $safetyRoot . '/trash', $safetyRoot . '/backups');
            $service = new PageService($repository, $writer, $persistence, $clock, $safety, $alias);

            for ($i = 0; $i < 6; $i++) {
                $service->update('@page/1-about/team.md', ['title' => 'Team'], ['default' => 'Text'], 'ada');
            }
            $this->assertCount(5, $service->backups('@page/1-about/team.md'));
            $this->assertCount(5, glob($safetyRoot . '/backups/pages/1-about/team.md/*.json') ?: []);

            $service->delete('@page/1-about/team.md', 'ada');

            $entries = $safety->entries();
            $this->assertCount(1, $entries);
            $this->assertSame('@page/1-about/team.md', $entries[0]['original']);
            $this->assertSame('ada', $entries[0]['deletedBy']);
        } finally {
            if (is_dir($safetyRoot)) {
                $this->removeDirectory($safetyRoot);
            }
            if (is_dir($root)) {
                $this->removeDirectory($root);
            }
        }
    }

    /**
     * @covers ::update
     * @covers ::delete
     */
    public function testUpdateAndDeleteWithoutExistingFileCreateNoSafetyEntries(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([]));
        $persistence = $this->createMock(PagePersistenceInterface::class);
        $persistence->method('findAll')->willReturn([]);
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-06-01T11:00:00+00:00'));

        $safetyRoot = sys_get_temp_dir() . '/herbie-admin-page-guard-' . bin2hex(random_bytes(8));
        $alias = new Alias(['@page' => sys_get_temp_dir()]);
        $safety = new TrashService(
            $alias,
            $safetyRoot . '/trash',
            $safetyRoot . '/backups',
        );
        $writer = $this->createMock(PageWriterInterface::class);
        $writer->expects($this->once())->method('update');
        $writer->expects($this->once())->method('delete');
        $service = new PageService($repository, $writer, $persistence, $clock, $safety, $alias);
        $service->update('@page/team.md', ['title' => 'Team'], ['default' => 'Text']);
        $service->delete('@page/team.md');
        $this->assertSame([], $safety->entries());
        $this->assertSame([], $safety->backups('pages', 'team.md'));
        $this->assertSame([], $service->backups('@page/team.md'));
        if (is_dir($safetyRoot)) {
            $this->removeDirectory($safetyRoot);
        }
    }

    /**
     * @covers ::isDescendant
     */
    public function testIsDescendantUsesProvidedParentMap(): void
    {
        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('findAll')->willReturn(new PageList([]));
        $service = $this->service($repository);

        $this->assertTrue($service->isDescendant('@page/x.md', '@page/y.md', ['@page/x.md' => '@page/y.md']));
        $this->assertFalse($service->isDescendant('@page/x.md', '@page/y.md'));
    }

    private function removeDirectory(string $dir): void
    {
        foreach (array_merge(glob($dir . '/*') ?: [], glob($dir . '/.[!.]*') ?: []) as $file) {
            is_dir($file) && !is_link($file) ? $this->removeDirectory($file) : unlink($file);
        }
        rmdir($dir);
    }

    private function service(
        PageRepositoryInterface $repository,
        ?PageWriterInterface $writer = null,
        ?PagePersistenceInterface $persistence = null,
        ?DateTimeImmutable $now = null,
    ): PageService {
        if ($persistence === null) {
            $persistence = $this->createMock(PagePersistenceInterface::class);
            $persistence->method('findAll')->willReturn([]);
        }
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn($now ?? new DateTimeImmutable('2026-06-01T11:00:00+00:00'));

        $alias = new Alias(['@site' => sys_get_temp_dir(), '@page' => sys_get_temp_dir()]);

        return new PageService(
            $repository,
            $writer ?? $this->createMock(PageWriterInterface::class),
            $persistence,
            $clock,
            new TrashService($alias),
            $alias,
        );
    }
}
