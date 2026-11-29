<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Page;
use herbie\PageList;
use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;
use herbie\plugins\admin\PageService;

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
        $service = new PageService($repository, $this->createMock(PageWriterInterface::class));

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
        $service = new PageService($repository, $writer);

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
        $service = new PageService($repository, $writer);

        $this->assertSame('@page/1-about/team.md', $service->create('1-about', 'team.md', ['title' => 'Team'], 'Hello'));
        $service->update('@page/1-about/team.md', ['title' => 'New'], ['default' => 'Updated']);
        $service->delete('@page/1-about/team.md');
    }
}
