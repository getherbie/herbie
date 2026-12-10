<?php

declare(strict_types=1);

namespace herbie\middlewares;

use herbie\PageRepositoryInterface;
use herbie\PageVisibility;
use herbie\PreviewPayloadStore;
use herbie\UrlManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class PageResolverMiddleware implements MiddlewareInterface
{
    public const string HERBIE_REQUEST_ATTRIBUTE_PAGE = 'HERBIE_PAGE';
    public const string HERBIE_REQUEST_ATTRIBUTE_ROUTE = 'HERBIE_ROUTE';
    public const string HERBIE_REQUEST_ATTRIBUTE_ROUTE_PARAMS = 'HERBIE_ROUTE_PARAMS';
    public const string HERBIE_REQUEST_ATTRIBUTE_PREVIEW = 'HERBIE_PREVIEW';

    /**
     * PageResolverMiddleware constructor.
     */
    public function __construct(
        private PageRepositoryInterface $pageRepository,
        private UrlManager $urlManager,
        private PageVisibility $pageVisibility,
        private PreviewPayloadStore $previewPayloads,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        [$route, $routeParams] = $this->urlManager->parseRequest();

        $page = $this->pageRepository->findAll()->getItem($route);

        $isPreview = $this->pageVisibility->isPreview($request);

        if ($isPreview) {
            $page = $this->previewPayloads->load($request, $route) ?? $page;
        }

        $request = $request
            ->withAttribute(self::HERBIE_REQUEST_ATTRIBUTE_PAGE, $page)
            ->withAttribute(self::HERBIE_REQUEST_ATTRIBUTE_ROUTE, $route)
            ->withAttribute(self::HERBIE_REQUEST_ATTRIBUTE_ROUTE_PARAMS, $routeParams)
            ->withAttribute(self::HERBIE_REQUEST_ATTRIBUTE_PREVIEW, $isPreview);

        return $handler->handle($request);
    }
}
