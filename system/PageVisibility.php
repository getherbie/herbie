<?php

declare(strict_types=1);

namespace herbie;

use DateTimeImmutable;
use DateTimeInterface;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class PageVisibility
{
    public function __construct(
        private ClockInterface $clock,
        private PreviewToken $previewToken,
        private ServerRequestInterface $request,
        private ?PageRepositoryInterface $pageRepository = null,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function isPreview(?ServerRequestInterface $request = null): bool
    {
        return $this->previewToken->isPreviewRequest($request ?? $this->request);
    }

    /**
     * @param callable(string): ?Page $findParentByRoute
     */
    public static function isPublicConsideringAncestors(Page $page, DateTimeInterface $now, callable $findParentByRoute): bool
    {
        if (!$page->isPublicAt($now)) {
            return false;
        }

        $parentRoute = $page->getParentRoute();
        $seen = [$page->getRoute() => true];
        while ($parentRoute !== '' && !isset($seen[$parentRoute])) {
            $seen[$parentRoute] = true;
            $parent = $findParentByRoute($parentRoute);
            if ($parent === null) {
                return true;
            }
            if (!$parent->isPublicAt($now)) {
                return false;
            }
            $nextParentRoute = $parent->getParentRoute();
            if ($nextParentRoute === $parentRoute) {
                return false;
            }
            $parentRoute = $nextParentRoute;
        }

        return !isset($seen[$parentRoute]) || $parentRoute === '';
    }

    public function isPagePublic(Page $page, ?PageList $pages = null): bool
    {
        $now = $this->clock->now();
        $pages ??= $this->pageRepository?->findAll();
        if ($pages === null) {
            return $page->isPublicAt($now);
        }

        return self::isPublicConsideringAncestors($page, $now, static fn(string $route) => $pages->getItem($route));
    }

    public function filter(PageList $pages, ?ServerRequestInterface $request = null): PageList
    {
        if ($this->isPreview($request)) {
            return $pages;
        }
        return $pages->publicAt($this->clock->now());
    }
}
