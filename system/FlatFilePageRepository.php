<?php

declare(strict_types=1);

namespace herbie;

final class FlatFilePageRepository implements PageRepositoryInterface
{
    private ?PageList $pageList = null;

    /**
     * FlatfilePageRepository constructor.
     */
    public function __construct(
        private readonly PageFactory $pageFactory,
        private readonly PagePersistenceInterface $pagePersistence,
    ) {}

    /**
     * @param string $id The aliased unique path to the file (i.e. @page/about/company.md)
     */
    #[\Override]
    public function find(string $id): ?Page
    {
        $data = $this->pagePersistence->findById($id);
        return $data ? $this->createPage($data) : null;
    }

    private function createPage(array $data): Page
    {
        return $this->pageFactory->newPage(
            $data['data'],
            $data['segments'],
        );
    }

    #[\Override]
    public function findAll(): PageList
    {
        if ($this->pageList === null) {
            $this->pageList = $this->pageFactory->newPageList();
            $rows = [];
            foreach ($this->pagePersistence->findAll() as $data) {
                $rows[] = $data['data'];
            }
            foreach ($this->sortRows($rows) as $data) {
                $pageItem = $this->pageFactory->newPageItem($data);
                $this->pageList->addItem($pageItem);
            }
        }
        return $this->pageList;
    }

    /**
     * Orders pages depth-first: siblings are sorted by their effective
     * sort value (explicit front matter, or the legacy numeric prefix
     * derived by the persistence layer), falling back to the natural
     * file name. Orphans and cycles are appended at the end.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRows(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[(string)($row['id'] ?? '')] = $row;
        }
        $compare = static function (array $a, array $b): int {
            $sortA = isset($a['sort']) && is_numeric($a['sort']) ? (int)$a['sort'] : PHP_INT_MAX;
            $sortB = isset($b['sort']) && is_numeric($b['sort']) ? (int)$b['sort'] : PHP_INT_MAX;
            return $sortA <=> $sortB ?: strnatcmp(basename((string)($a['path'] ?? '')), basename((string)($b['path'] ?? '')));
        };
        $children = [];
        $roots = [];
        $orphans = [];
        foreach ($rows as $row) {
            $parentId = (string)($row['parent_id'] ?? '');
            if ($parentId !== '' && isset($byId[$parentId])) {
                $children[$parentId][] = $row;
            } elseif ($parentId === '') {
                $roots[] = $row;
            } else {
                $orphans[] = $row;
            }
        }
        foreach ($children as &$group) {
            usort($group, $compare);
        }
        unset($group);
        usort($roots, $compare);
        usort($orphans, $compare);

        $sorted = [];
        $seen = [];
        $visit = function (array $row) use (&$visit, &$sorted, &$seen, $children): void {
            $id = (string)($row['id'] ?? '');
            if (isset($seen[$id])) {
                return;
            }
            $seen[$id] = true;
            $sorted[] = $row;
            foreach ($children[$id] ?? [] as $child) {
                $visit($child);
            }
        };
        foreach ($roots as $root) {
            $visit($root);
        }
        foreach ($orphans as $orphan) {
            $visit($orphan);
        }
        foreach ($rows as $row) {
            $visit($row);
        }
        return $sorted;
    }
}
