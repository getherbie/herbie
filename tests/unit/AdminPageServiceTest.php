<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use herbie\Page;
use herbie\PageList;
use herbie\PagePersistenceInterface;
use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;
use herbie\plugins\admin\PageService;
use Psr\Clock\ClockInterface;

/**
 * @coversDefaultClass \herbie\plugins\admin\PageService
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

        $this->assertSame('@page/1-about/team.md', $service->create('1-about', 'team.md', ['title' => 'Team'], 'Hello'));
        $service->update('@page/1-about/team.md', ['title' => 'New'], ['default' => 'Updated']);
        $service->delete('@page/1-about/team.md');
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

        return new PageService(
            $repository,
            $writer ?? $this->createMock(PageWriterInterface::class),
            $persistence,
            $clock,
        );
    }
}
