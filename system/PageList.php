<?php

declare(strict_types=1);

namespace herbie;

use ArrayIterator;
use Countable;
use DateTimeInterface;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<string, Page>
 */
final class PageList implements IteratorAggregate, Countable
{
    /** @var array<string, PageTrail> */
    private array $pageTrails = [];

    private ?PageTree $pageTree = null;

    /** @param array<string, Page> $items */
    public function __construct(private array $items = []) {}

    public function addItem(Page $item): void
    {
        $route = $item->getRoute();
        $this->items[$route] = $item;
        $this->pageTrails = [];
        $this->pageTree = null;
    }

    /** @return \ArrayIterator<string, Page> */
    #[\Override]
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->items);
    }

    #[\Override]
    public function count(): int
    {
        return count($this->items);
    }

    public function query(): QueryBuilder
    {
        return (new QueryBuilder())->from($this);
    }

    /**
     * Run a filter over each of the items.
     *
     * @param callable|string|null $key
     * @param mixed $value
     */
    public function filter($key = null, $value = null): PageList
    {
        if (is_callable($key)) {
            return new self(array_filter($this->items, $key));
        }
        if (is_string($key) && is_scalar($value)) {
            return new self(
                array_filter($this->items, function (\herbie\Page $val) use ($key, $value): bool {
                    if ($val->{$key} === $value) {
                        return true;
                    }
                    return false;
                }),
            );
        }
        return new self(array_filter($this->items));
    }

    /**
     * Returns the pages that may be shown publicly at the given time.
     *
     * A page is only public when all of its ancestors are public too, so a
     * draft folder cannot expose reachable child pages.
     */
    public function publicAt(DateTimeInterface $now): PageList
    {
        $status = [];
        $isPublic = function (string $route) use (&$isPublic, &$status, $now): bool {
            if (array_key_exists($route, $status)) {
                return $status[$route];
            }

            $page = $this->items[$route] ?? null;
            if ($page === null) {
                return $status[$route] = true;
            }

            // Guard against invalid parent loops in custom page data.
            $status[$route] = false;
            $public = $page->isPublicAt($now);
            $parentRoute = $page->getParentRoute();
            if ($public && $parentRoute !== '' && $parentRoute !== $route) {
                $public = $isPublic($parentRoute);
            }

            return $status[$route] = $public;
        };

        $items = [];
        foreach ($this->items as $route => $page) {
            if ($isPublic((string)$route)) {
                $items[$route] = $page;
            }
        }
        return new self($items);
    }

    /**
     * Shuffle the items in the list. The keys (the routes) are preserved,
     * so a page can still be found by its route afterwards.
     */
    public function shuffle(): PageList
    {
        $items = $this->items;
        uksort($items, static fn(): int => random_int(0, 1) <=> 0);
        return new self($items);
    }

    /**
     * @param callable|string|null $mixed
     */
    public function sort($mixed = null, string $direction = 'asc'): PageList
    {
        $items = $this->items;

        if (is_callable($mixed)) {
            uasort($items, $mixed);
            return new self($items);
        }

        $field = is_string($mixed) ? $mixed : 'title';
        uasort($items, function ($a, $b) use ($field, $direction): int {
            if ($a->{$field} === $b->{$field}) {
                return 0;
            }
            if ($direction === 'asc') {
                return ($a->{$field} < $b->{$field}) ? -1 : 1;
            } else {
                return ($b->{$field} < $a->{$field}) ? -1 : 1;
            }
        });

        return new self($items);
    }

    public function getAuthors(?string $type = null): array
    {
        $type ??= '__all__';
        $authorsPerType = $this->createTaxonomyFor('authors');
        $authors = $authorsPerType[$type] ?? [];
        ksort($authors);
        return $authors;
    }

    private function createTaxonomyFor(string $dataType): array
    {
        $items = ['__all__' => []];
        foreach ($this->items as $page) {
            $pageType = $page->getType();
            foreach ($page->{$dataType} as $item) {
                // for all
                if (isset($items['__all__'][$item])) {
                    $items['__all__'][$item]++;
                } else {
                    $items['__all__'][$item] = 1;
                }

                $items[$pageType] ??= [];
                // per type
                if (isset($items[$pageType][$item])) {
                    $items[$pageType][$item]++;
                } else {
                    $items[$pageType][$item] = 1;
                }
            }
        }
        return $items;
    }

    public function getCategories(?string $type = null): array
    {
        $type ??= '__all__';
        $categoriesPerType = $this->createTaxonomyFor('categories');
        $categories = $categoriesPerType[$type] ?? [];
        ksort($categories);
        return $categories;
    }

    public function getTags(?string $type = null): array
    {
        $type ??= '__all__';
        $tagsPerType = $this->createTaxonomyFor('tags');
        $tags = $tagsPerType[$type] ?? [];
        ksort($tags);
        return $tags;
    }

    public function getYears(): array
    {
        $years = [];
        foreach ($this->items as $item) {
            $key = substr($item->getDate(), 0, 4);
            if (array_key_exists($key, $years)) {
                $count = $years[$key] + 1;
            } else {
                $count = 1;
            }
            $years[$key] = $count;
        }
        return $years;
    }

    public function getMonths(?string $type = null): array
    {
        $type ??= '__all__';

        // get items
        $items = ['__all__' => []];
        foreach ($this->items as $page) {
            $pageType = $page->getType();

            $year = substr($page->getDate(), 0, 4);
            $month = substr($page->getDate(), 5, 2);
            $key = $year . '-' . $month;

            $item = [
                'year' => $year,
                'month' => $month,
                'date' => $page->getDate(),
                'count' => 1,
            ];

            // for all
            if (isset($items['__all__'][$key])) {
                $items['__all__'][$key]['count']++;
            } else {
                $items['__all__'][$key] = $item;
            }

            $items[$pageType] ??= [];
            // per type
            if (isset($items[$pageType][$key])) {
                $items[$pageType][$key]['count']++;
            } else {
                $items[$pageType][$key] = $item;
            }
        }

        $months = $items[$type] ?? [];
        krsort($months);
        return $months;
    }

    public function getPageTree(): PageTree
    {
        $this->pageTree ??= (new PageFactory())->newPageTree($this);
        return $this->pageTree;
    }

    public function getPageTrail(string $requestRoute): PageTrail
    {
        if (!isset($this->pageTrails[$requestRoute])) {
            $items = [];

            $segments = explode('/', rtrim($requestRoute, '/'));
            $route = '';
            $delim = '';
            foreach ($segments as $segment) {
                $route .= $delim . $segment;
                $delim = '/';

                $item = $this->getItem($route);
                if (isset($item)) {
                    $items[] = $item;
                }
            }

            $this->pageTrails[$requestRoute] = (new PageFactory())->newPageTrail($items);
        }

        return $this->pageTrails[$requestRoute];
    }

    public function getItem(string $route): ?Page
    {
        return $this->items[$route] ?? null;
    }
}
