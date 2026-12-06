<?php

declare(strict_types=1);

namespace herbie;

use DateTimeImmutable;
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

    public function isPagePublic(Page $page, ?PageList $pages = null): bool
    {
        $now = $this->clock->now();
        if (!$page->isPublicAt($now)) {
            return false;
        }

        $pages ??= $this->pageRepository?->findAll();
        if ($pages === null) {
            return true;
        }

        $parentRoute = $page->getParentRoute();
        $seen = [$page->getRoute() => true];
        while ($parentRoute !== '' && !isset($seen[$parentRoute])) {
            $seen[$parentRoute] = true;
            $parent = $pages->getItem($parentRoute);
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

    public function filter(PageList $pages, ?ServerRequestInterface $request = null): PageList
    {
        if ($this->isPreview($request)) {
            return $pages;
        }
        return $pages->publicAt($this->clock->now());
    }
}
