<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;

final class PageService
{
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly PageWriterInterface $pageWriter,
    ) {}

    /**
     * @return array<int, array{id: string, title: string, route: string, parentId: string, depth: int, breadcrumb: string, hasChildren: bool}>
     */
    public function all(): array
    {
        $pages = [];
        $childIds = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $parentId = $page->getParentId();
            if ($parentId !== '') {
                $childIds[$parentId] = true;
            }
            $pages[] = [
                'id' => $page->getId(),
                'title' => $page->getTitle(),
                'route' => $page->getRoute(),
                'parentId' => $parentId,
                'depth' => 0,
                'breadcrumb' => '',
                'hasChildren' => false,
            ];
        }
        $byId = [];
        foreach ($pages as $page) {
            $byId[$page['id']] = $page;
        }
        foreach ($pages as &$page) {
            $page['hasChildren'] = isset($childIds[$page['id']]);
        }
        unset($page);
        foreach ($pages as &$page) {
            $ancestors = [];
            $seen = [$page['id'] => true];
            $parentId = $page['parentId'];
            while ($parentId !== '' && isset($byId[$parentId]) && !isset($seen[$parentId]) && count($ancestors) < 20) {
                $ancestors[] = $byId[$parentId]['title'];
                $seen[$parentId] = true;
                $parentId = $byId[$parentId]['parentId'];
            }
            $page['depth'] = count($ancestors);
            $page['breadcrumb'] = implode(' / ', array_reverse($ancestors));
        }
        unset($page);
        return $pages;
    }

    /** @return array<int, array{id: string, title: string, modified: int}> */
    public function recent(int $limit): array
    {
        $pages = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $modified = strtotime($page->getModified());
            if ($modified === false || $modified <= 0) {
                continue;
            }
            $pages[] = [
                'id' => $page->getId(),
                'title' => $page->getTitle(),
                'modified' => $modified,
            ];
        }
        usort($pages, fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);
        return array_slice($pages, 0, max(0, $limit));
    }

    /** @return array{data: array<string, mixed>, segments: array<string, string>}|null */
    public function find(string $id): ?array
    {
        return $this->pageWriter->read($id);
    }

    public function hasChildren(string $id): bool
    {
        foreach ($this->pageRepository->findAll() as $page) {
            if ($page->getParentId() === $id) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $data */
    public function create(string $parent, string $filename, array $data, string $content): string
    {
        return $this->pageWriter->create($parent, $filename, $data, $content);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    public function update(string $id, array $data, array $segments): void
    {
        $this->pageWriter->update($id, $data, $segments, true);
    }

    public function move(string $id, string $parent, string $filename): string
    {
        return $this->pageWriter->move($id, $parent, $filename);
    }

    public function delete(string $id): void
    {
        $this->pageWriter->delete($id);
    }
}
