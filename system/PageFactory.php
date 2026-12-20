<?php

declare(strict_types=1);

namespace herbie;

use Ausi\SlugGenerator\SlugGenerator;
use DateTimeZone;

final readonly class PageFactory
{
    public function __construct(
        private ?SlugGenerator $slugGenerator = null,
        private ?DateTimeZone $timezone = null,
    ) {}

    public function newPage(array $data, array $segments): Page
    {
        return new Page($data, $segments, $this->slugGenerator, $this->timezone);
    }

    public function newPageItem(array $data = []): Page
    {
        return new Page($data, null, $this->slugGenerator, $this->timezone);
    }

    public function newPageList(array $items = []): PageList
    {
        return new PageList($items);
    }

    public function newPageTree(PageList $pageList): PageTree
    {
        $tree = new PageTree();
        $pages = iterator_to_array($pageList, false);

        // Children grouped by parent route, plus the position of each page.
        $children = [];
        $routeIndex = [];
        foreach ($pages as $i => $page) {
            $children[$page->getParentRoute()][] = $i;
            $routeIndex[$page->getRoute()] ??= $i;
        }

        // Pass number of the original repeated-scan algorithm: a page is
        // attached in its parent's pass when it is listed after the parent,
        // otherwise one pass later. The root exists before the first pass.
        $pass = [];
        $routePass = [];
        $queue = [''];
        for ($q = 0; $q < count($queue); $q++) {
            $route = $queue[$q];
            $parentIndex = $route === '' ? -1 : $routeIndex[$route];
            $parentPass = $route === '' ? 0 : $routePass[$route];
            foreach ($children[$route] ?? [] as $i) {
                $pass[$i] = $parentIndex < $i ? $parentPass : $parentPass + 1;
                $routePass[$pages[$i]->getRoute()] ??= $pass[$i];
                $queue[] = $pages[$i]->getRoute();
            }
            unset($children[$route]);
        }

        // Attach in the original order (pass, page position).
        $order = [];
        foreach ($pass as $i => $passNumber) {
            $order[] = [$passNumber, $i];
        }
        usort($order, static fn(array $a, array $b): int => $a <=> $b);

        $nodes = ['' => $tree];
        foreach ($order as [, $i]) {
            $page = $pages[$i];
            $parent = $nodes[$page->getParentRoute()] ?? null;
            if ($parent === null) {
                continue;
            }
            $node = new PageTree($page);
            $parent->addChild($node);
            $nodes[$page->getRoute()] ??= $node;
        }

        return $tree;
    }

    public function newPageTrail(array $pages): PageTrail
    {
        return new PageTrail($pages);
    }
}
