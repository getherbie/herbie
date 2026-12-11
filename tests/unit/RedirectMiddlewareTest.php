<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use herbie\Config;
use herbie\middlewares\RedirectMiddleware;
use herbie\Page;
use herbie\PageList;
use herbie\PageRepositoryInterface;
use herbie\PageVisibility;
use herbie\PreviewToken;
use herbie\UrlManager;
use Laminas\Diactoros\Response\TextResponse;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RedirectMiddlewareTest extends Unit
{
    private bool $handled = false;

    public function testRedirectsConfiguredRouteWithoutPage(): void
    {
        $middleware = $this->createMiddleware(['old-page' => ['new-page', 301]], [], 'old-page');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertFalse($this->handled);
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('/new-page', $response->getHeaderLine('Location'));
    }

    public function testPassesThroughWithoutMatchingEntry(): void
    {
        $middleware = $this->createMiddleware(['other' => 'new-page'], [], 'old-page');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertTrue($this->handled);
        $this->assertSame('handler-response', (string)$response->getBody());
    }

    public function testRealPageWinsOverRedirectEntry(): void
    {
        $middleware = $this->createMiddleware(['about' => 'new-page'], ['about'], 'about');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertTrue($this->handled);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testChainIsResolvedToFinalTarget(): void
    {
        $middleware = $this->createMiddleware([
            'old' => ['middle', 301],
            'middle' => ['final', 302],
        ], [], 'old');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertFalse($this->handled);
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('/final', $response->getHeaderLine('Location'));
    }

    public function testCycleFallsThroughToHandler(): void
    {
        $middleware = $this->createMiddleware([
            'a' => 'b',
            'b' => 'a',
        ], [], 'a');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertTrue($this->handled);
        $this->assertSame('handler-response', (string)$response->getBody());
    }

    public function testExternalTargetIsUsedAsIs(): void
    {
        $middleware = $this->createMiddleware(['old' => ['https://example.com/new', 308]], [], 'old');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertFalse($this->handled);
        $this->assertSame(308, $response->getStatusCode());
        $this->assertSame('https://example.com/new', $response->getHeaderLine('Location'));
    }

    public function testInvalidEntryFallsThroughToHandler(): void
    {
        $middleware = $this->createMiddleware(['old' => ['new-page', 200]], [], 'old');

        $response = $middleware->process(new ServerRequest(), $this->handler());

        $this->assertTrue($this->handled);
        $this->assertSame('handler-response', (string)$response->getBody());
    }

    public function testPreviewRequestIsNotRedirected(): void
    {
        $middleware = $this->createMiddleware(['old-page' => ['new-page', 301]], [], 'old-page', true);

        $request = (new ServerRequest())->withQueryParams(['preview' => $this->previewToken()]);
        $response = $middleware->process($request, $this->handler());

        $this->assertTrue($this->handled);
        $this->assertSame('handler-response', (string)$response->getBody());
    }

    /**
     * @param array<string, mixed> $redirects
     * @param string[] $existingRoutes
     */
    private function createMiddleware(array $redirects, array $existingRoutes, string $route, bool $previewConfigured = false): RedirectMiddleware
    {
        $this->handled = false;
        $pages = [];
        foreach ($existingRoutes as $existingRoute) {
            $pages[$existingRoute] = new Page(['route' => $existingRoute, 'title' => $existingRoute]);
        }
        $pageList = new PageList($pages);
        $pageRepository = new class ($pageList) implements PageRepositoryInterface {
            public function __construct(private PageList $pageList) {}

            public function find(string $id): ?Page
            {
                return $this->pageList->getItem($id);
            }

            public function findAll(): PageList
            {
                return $this->pageList;
            }
        };

        return new RedirectMiddleware(
            $this->createUrlManager($route),
            $pageRepository,
            $this->createPageVisibility($previewConfigured),
            new ResponseFactory(),
            $redirects,
        );
    }

    private function createUrlManager(string $route): UrlManager
    {
        return new UrlManager(
            (new ServerRequest())->withUri(new Uri('http://example.com/' . $route)),
            ['rules' => [['(.+)', $route]]],
        );
    }

    private function createPageVisibility(bool $previewConfigured): PageVisibility
    {
        $clock = $this->clock();
        $secret = $previewConfigured ? 'secret' : '';
        $config = new Config(['pages' => ['preview' => ['secret' => $secret, 'ttl' => 3600]]]);

        return new PageVisibility($clock, new PreviewToken($config, $clock), new ServerRequest());
    }

    private function previewToken(): string
    {
        $clock = $this->clock();
        $config = new Config(['pages' => ['preview' => ['secret' => 'secret', 'ttl' => 3600]]]);

        return (new PreviewToken($config, $clock))->create();
    }

    private function clock(): ClockInterface
    {
        return new class (new DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
    }

    private function handler(): RequestHandlerInterface
    {
        return new class ($this) implements RequestHandlerInterface {
            public function __construct(private RedirectMiddlewareTest $test) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->markHandled();

                return new TextResponse('handler-response');
            }
        };
    }

    public function markHandled(): void
    {
        $this->handled = true;
    }
}
