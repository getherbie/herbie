<?php

declare(strict_types=1);

namespace herbie\middlewares;

use herbie\Cache;
use herbie\EventManager;
use herbie\events\ContentRenderedEvent;
use herbie\events\LayoutRenderedEvent;
use herbie\events\RenderLayoutEvent;
use herbie\events\RenderPageEvent;
use herbie\events\RenderSegmentEvent;
use herbie\HttpException;
use herbie\Page;
use herbie\PageVisibility;
use herbie\UrlManager;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function herbie\file_mtime;

final readonly class PageRendererMiddleware implements MiddlewareInterface
{
    private bool $cacheEnable;
    private int $cacheTTL;

    /**
     * PageRendererMiddleware constructor.
     */
    public function __construct(
        private Cache $cache,
        private EventManager $eventManager,
        private ResponseFactoryInterface $responseFactory,
        private UrlManager $urlManager,
        array $options = [],
        private PageVisibility $pageVisibility,
    ) {
        $this->cacheEnable = (bool)($options['cache'] ?? false);
        $this->cacheTTL = (int)($options['cacheTTL'] ?? 0);
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        /** @var string $route */
        $route = $request->getAttribute(PageResolverMiddleware::HERBIE_REQUEST_ATTRIBUTE_ROUTE, '');

        /** @var array $routeParams */
        $routeParams = $request->getAttribute(PageResolverMiddleware::HERBIE_REQUEST_ATTRIBUTE_ROUTE_PARAMS, []);

        /** @var Page|null $page */
        $page = $request->getAttribute(PageResolverMiddleware::HERBIE_REQUEST_ATTRIBUTE_PAGE);

        if ($page === null) {
            throw HttpException::notFound($route);
        }

        $isPreview = (bool)$request->getAttribute(PageResolverMiddleware::HERBIE_REQUEST_ATTRIBUTE_PREVIEW, false);
        if (!$isPreview) {
            $isPreview = $this->pageVisibility->isPreview($request);
        }

        if (!$isPreview && !$this->pageVisibility->isPagePublic($page)) {
            throw HttpException::notFound($route);
        }

        return $this->renderPage($page, $route, $routeParams, $isPreview);
    }

    private function renderPage(Page $page, string $route, array $routeParams, bool $isPreview = false): ResponseInterface
    {
        $redirect = $page->getRedirect();

        if (!empty($redirect)) {
            $response = $this->createRedirectResponse(...$redirect);
            return $this->withPreviewHeaders($response, $isPreview);
        }

        $path = $page->getPath();
        $cacheEnabled = !$isPreview && $this->cacheEnable && !empty($page->getCached());

        if ($cacheEnabled) {
            $content = $this->cache->remember(
                'page_' . md5($page->getCacheId()),
                is_file($path) ? file_mtime($path) : 0,
                fn(): string => $this->renderContent($page, $route, $routeParams),
                $this->cacheTTL,
            );
        } else {
            $content = $this->renderContent($page, $route, $routeParams);
        }

        $response = $this->responseFactory->createResponse();
        $response->getBody()->write($content);
        $response = $response->withHeader('Content-Type', $page->getContentType());
        return $this->withPreviewHeaders($response, $isPreview);
    }

    private function withPreviewHeaders(ResponseInterface $response, bool $isPreview): ResponseInterface
    {
        if (!$isPreview) {
            return $response;
        }
        return $response
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }

    private function renderContent(Page $page, string $route, array $routeParams): string
    {
        $this->eventManager->dispatch(new RenderPageEvent($page, $route, $routeParams));

        // render segments
        $segments = [];
        foreach ($page->getSegments() as $segmentId => $segment) {
            /** @var RenderSegmentEvent $event */
            $event = $this->eventManager->dispatch(
                new RenderSegmentEvent($page, $segment, $segmentId, $this->urlManager),
            );
            $renderedSegment = $event->getSegment();
            $segments[$segmentId] = $renderedSegment;
        }

        /** @var ContentRenderedEvent $event */
        $event = $this->eventManager->dispatch(new ContentRenderedEvent($segments));
        $segments = $event->getSegments();

        // render layout
        if (empty($page->getLayout())) {
            $content = implode('', $segments);
        } else {
            /** @var RenderLayoutEvent $event */
            $event = $this->eventManager->dispatch(new RenderLayoutEvent($segments, $page->getLayout()));
            $content = $event->getContent();
        }

        /** @var LayoutRenderedEvent $event */
        $event = $this->eventManager->dispatch(new LayoutRenderedEvent($content));
        return $event->getContent();
    }

    private function createRedirectResponse(string $url, int $status): ResponseInterface
    {
        if (str_starts_with($url, 'http')) { // A valid URL? Take it.
            $location = $url;
        } else {
            $location = $this->urlManager->createUrl($url); // An internal route? Generate URL.
        }
        return $this->responseFactory
            ->createResponse($status)
            ->withHeader('Location', $location);
    }
}
