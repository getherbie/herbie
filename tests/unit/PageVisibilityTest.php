<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use herbie\Config;
use herbie\Page;
use herbie\PageList;
use herbie\PageRepositoryInterface;
use herbie\PageVisibility;
use herbie\PreviewToken;
use Laminas\Diactoros\ServerRequest;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;

final class PageVisibilityTest extends Unit
{
    private ClockInterface $clock;
    private Config $config;
    private PreviewToken $previewToken;

    public function testDraftParentHidesPublishedChildren(): void
    {
        $pages = $this->createList([
            ['route' => 'folder', 'status' => 'draft'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
            ['route' => 'folder/child/grandchild', 'parent_route' => 'folder/child'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder')));
        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder/child')));
        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder/child/grandchild')));
    }

    public function testScheduledParentHidesPublishedChildBeforePublishAt(): void
    {
        $pages = $this->createList([
            ['route' => 'folder', 'publish_at' => '2026-06-01T13:00:00+00:00'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder')));
        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testExpiredParentHidesPublishedChild(): void
    {
        $pages = $this->createList([
            ['route' => 'folder', 'unpublish_at' => '2026-06-01T11:00:00+00:00'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testPublishedChildWithPublishedParentIsPublic(): void
    {
        $pages = $this->createList([
            ['route' => 'folder'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertTrue($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testMissingParentDoesNotHideChild(): void
    {
        $pages = $this->createList([
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertTrue($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testPageWithoutRepositoryIsPublicDespiteParentRoute(): void
    {
        $pages = $this->createList([
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = new PageVisibility($this->clock, $this->previewToken, new ServerRequest());

        $this->assertTrue($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testParentLoopIsNotPublic(): void
    {
        $pages = $this->createList([
            ['route' => 'a', 'parent_route' => 'b'],
            ['route' => 'b', 'parent_route' => 'a'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'a')));
        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'b')));
    }

    public function testExplicitPageListTakesPrecedenceOverRepository(): void
    {
        $repositoryPages = $this->createList([
            ['route' => 'folder'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);
        $visibility = $this->createVisibility($repositoryPages);
        $explicitPages = $this->createList([
            ['route' => 'folder', 'status' => 'draft'],
            ['route' => 'folder/child', 'parent_route' => 'folder'],
        ]);

        $this->assertFalse($visibility->isPagePublic($this->page($explicitPages, 'folder/child'), $explicitPages));
    }

    public function testExplicitRequestTakesPrecedenceInPreviewCheck(): void
    {
        $pages = $this->createList([['route' => 'public']]);
        $visibility = $this->createVisibility($pages);
        $request = (new ServerRequest())->withQueryParams([
            'preview' => $this->previewToken->create(3600),
        ]);

        $this->assertTrue($visibility->isPreview($request));
        $this->assertFalse($visibility->isPreview());
    }

    public function testSelfReferencingAncestorIsNotPublic(): void
    {
        $pages = $this->createList([
            ['route' => 'a', 'parent_route' => 'b'],
            ['route' => 'b', 'parent_route' => 'b'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'a')));

        $loopPages = $this->createList([
            ['route' => 'loop', 'parent_route' => 'loop'],
        ]);
        $loopVisibility = $this->createVisibility($loopPages);

        $this->assertFalse($loopVisibility->isPagePublic($this->page($loopPages, 'loop')));
    }

    public function testUnpublishedPageItselfIsNotPublicEvenWithPublishedParent(): void
    {
        $pages = $this->createList([
            ['route' => 'folder'],
            ['route' => 'folder/child', 'parent_route' => 'folder', 'status' => 'draft'],
        ]);
        $visibility = $this->createVisibility($pages);

        $this->assertFalse($visibility->isPagePublic($this->page($pages, 'folder/child')));
    }

    public function testPreviewTokenExplicitTtlTakesPrecedenceOverConfig(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $token = $this->previewToken->create(60, $now);

        $this->assertStringStartsWith($now->getTimestamp() + 60 . '.', $token);
        $this->assertTrue($this->previewToken->isValid($token, $now));
        $this->assertTrue($this->previewToken->isValid($token, $now->modify('+60 seconds')));
        $this->assertFalse($this->previewToken->isValid($token, $now->modify('+61 seconds')));
    }

    public function testPreviewTokenAcceptsTtlOfOneSecond(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $token = $this->previewToken->create(1, $now);

        $this->assertStringStartsWith($now->getTimestamp() + 1 . '.', $token);
        $this->assertTrue($this->previewToken->isValid($token, $now));
        $this->assertFalse($this->previewToken->isValid($token, $now->modify('+2 seconds')));
    }

    public function testPreviewTokenExplicitNowTakesPrecedenceOverClock(): void
    {
        $now = new DateTimeImmutable('2027-01-01T12:00:00+00:00');

        $token = $this->previewToken->create(null, $now);

        $this->assertStringStartsWith($now->getTimestamp() + 3600 . '.', $token);
        $this->assertTrue($this->previewToken->isValid($token, $now));
    }

    public function testPreviewTokenRejectsTokensWithSurroundingCharacters(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');
        $token = $this->previewToken->create(60, $now);

        $this->assertFalse($this->previewToken->isValid('x' . $token, $now));
        $this->assertFalse($this->previewToken->isValid($token . 'x', $now));
    }

    public function testPreviewTokensAreUniquePerCallWithinSameSecond(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $first = $this->previewToken->create(60, $now);
        $second = $this->previewToken->create(60, $now);

        $this->assertNotSame($first, $second);
        $this->assertTrue($this->previewToken->isValid($first, $now));
        $this->assertTrue($this->previewToken->isValid($second, $now));
    }

    public function testPreviewTokenAcceptsLegacyNoncelessFormat(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');
        $expires = $now->getTimestamp() + 60;
        $legacy = $expires . '.' . substr(hash_hmac('sha256', (string)$expires, 'secret'), 0, 16);

        $this->assertTrue($this->previewToken->isValid($legacy, $now));
        $this->assertTrue($this->previewToken->isValid($legacy, $now->modify('+60 seconds')));
        $this->assertFalse($this->previewToken->isValid($legacy, $now->modify('+61 seconds')));
    }

    public function testPreviewTokenTrimsSecretWhitespace(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');
        $padded = new PreviewToken(new Config(['pages' => ['preview' => ['secret' => ' secret ', 'ttl' => 3600]]]), $this->clock);

        $token = $padded->create(60, $now);

        $this->assertTrue($this->previewToken->isValid($token, $now));
    }

    public function testFilterHidesUnpublishedPagesForPublicRequests(): void
    {
        $pages = $this->createList([
            ['route' => 'public'],
            ['route' => 'draft', 'status' => 'draft'],
            ['route' => 'future', 'publish_at' => '2026-06-01T13:00:00+00:00'],
        ]);
        $visibility = $this->createVisibility($pages);

        $filtered = $visibility->filter($pages);

        $this->assertNotNull($filtered->getItem('public'));
        $this->assertNull($filtered->getItem('draft'));
        $this->assertNull($filtered->getItem('future'));
    }

    public function testFilterKeepsUnpublishedPagesForPreviewRequests(): void
    {
        $pages = $this->createList([
            ['route' => 'public'],
            ['route' => 'draft', 'status' => 'draft'],
            ['route' => 'future', 'publish_at' => '2026-06-01T13:00:00+00:00'],
        ]);
        $request = (new ServerRequest())->withQueryParams([
            'preview' => $this->previewToken->create(3600),
        ]);
        $visibility = $this->createVisibility($pages, $request);

        $filtered = $visibility->filter($pages);

        $this->assertSame(3, $filtered->count());
    }

    private function createVisibility(PageList $pages, ?ServerRequestInterface $request = null): PageVisibility
    {
        $repository = new class ($pages) implements PageRepositoryInterface {
            public function __construct(private PageList $pages) {}

            public function findAll(): PageList
            {
                return $this->pages;
            }

            public function find(string $path, bool $strict = false): ?Page
            {
                return $this->pages->getItem($path);
            }
        };

        return new PageVisibility(
            $this->clock,
            $this->previewToken,
            $request ?? new ServerRequest(),
            $repository,
        );
    }

    private function page(PageList $pages, string $route): Page
    {
        $page = $pages->getItem($route);
        $this->assertInstanceOf(Page::class, $page);
        return $page;
    }

    /**
     * @param array<int, array<string, mixed>> $data
     */
    private function createList(array $data): PageList
    {
        $list = new PageList();
        foreach ($data as $item) {
            $list->addItem(new Page($item));
        }
        return $list;
    }

    protected function _before(): void
    {
        $this->clock = new class (new DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
        $this->config = new Config(['pages' => ['preview' => ['secret' => 'secret', 'ttl' => 3600]]]);
        $this->previewToken = new PreviewToken($this->config, $this->clock);
    }
}
