<?php

declare(strict_types=1);

namespace herbie\middlewares;

use herbie\PageRepositoryInterface;
use herbie\PageVisibility;
use herbie\UrlManager;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Redirects routes configured under the `redirects` setting
 * (route => target route/URL, or [target, status]) to their target
 * when no real page exists at the requested route. Chains are
 * resolved to their final target; cycles fall through to normal
 * page handling. Preview requests are never redirected.
 */
final readonly class RedirectMiddleware implements MiddlewareInterface
{
    /**
     * @param array<array-key, mixed> $redirects Map of route => target or [target, status].
     */
    public function __construct(
        private UrlManager $urlManager,
        private PageRepositoryInterface $pageRepository,
        private PageVisibility $pageVisibility,
        private ResponseFactoryInterface $responseFactory,
        private array $redirects = [],
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->redirects === [] || $this->pageVisibility->isPreview($request)) {
            return $handler->handle($request);
        }

        [$route] = $this->urlManager->parseRequest();
        $route = trim($route, '/');

        $map = [];
        foreach ($this->redirects as $from => $entry) {
            $map[trim((string)$from, '/')] = $entry;
        }
        if (!isset($map[$route]) || $this->pageRepository->findAll()->getItem($route) !== null) {
            return $handler->handle($request);
        }

        $visited = [$route => true];
        $current = $route;
        $status = 302;
        $location = null;
        while (isset($map[$current])) {
            $parsed = $this->parseEntry($map[$current]);
            if ($parsed === null) {
                return $handler->handle($request);
            }
            [$target, $entryStatus] = $parsed;
            if (count($visited) === 1) {
                $status = $entryStatus;
            }
            if (preg_match('#^https?://#i', $target) === 1 || str_starts_with($target, '//')) {
                $location = $target;
                break;
            }
            $targetRoute = trim($target, '/');
            if (isset($visited[$targetRoute])) {
                return $handler->handle($request);
            }
            $visited[$targetRoute] = true;
            $current = $targetRoute;
            $location = '/' . $current;
            if (!isset($map[$current]) || $this->pageRepository->findAll()->getItem($current) !== null) {
                break;
            }
        }

        if ($location === null) {
            return $handler->handle($request);
        }

        return $this->responseFactory->createResponse($status)->withHeader('Location', $location);
    }

    /**
     * @return array{0: string, 1: int}|null Target and status code, or null for invalid entries.
     */
    private function parseEntry(mixed $entry): ?array
    {
        if (is_string($entry)) {
            $target = trim($entry);
            return $target !== '' ? [$target, 302] : null;
        }
        if (!is_array($entry) || !isset($entry[0]) || !is_string($entry[0])) {
            return null;
        }
        $target = trim($entry[0]);
        if ($target === '') {
            return null;
        }
        $status = isset($entry[1]) && is_numeric($entry[1]) ? (int)$entry[1] : 302;
        return $status >= 300 && $status <= 308 ? [$target, $status] : null;
    }
}
