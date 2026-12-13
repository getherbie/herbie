<?php

declare(strict_types=1);

namespace herbie\plugins\admin\pages;

use herbie\Alias;
use herbie\PagePersistenceInterface;
use herbie\PageRepositoryInterface;
use herbie\PageWriteException;
use herbie\PageWriterInterface;
use herbie\plugins\admin\support\RedirectsService;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Throwable;

final class PageService
{
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly PageWriterInterface $pageWriter,
        private readonly PagePersistenceInterface $pagePersistence,
        private readonly ClockInterface $clock,
        private readonly TrashService $safety,
        private readonly Alias $alias,
        private readonly int $backupKeep = 5,
        private readonly ?RedirectsService $redirects = null,
    ) {}

    /**
     * @return array<int, array{
     *     id: string, title: string, route: string, parentId: string, sort: ?int,
     *     depth: int, breadcrumb: string, hasChildren: bool, childCount: int, descendantCount: int,
     *     hasPreviousSibling: bool, hasNextSibling: bool,
     *     hidden: bool, redirect: string, routeOverridden: bool,
     *     status: string, publicationState: string,
     *     publishAt: string, unpublishAt: string,
     *     orphan: bool, duplicateRoute: bool
     * }>
     */
    public function all(): array
    {
        $now = $this->clock->now();
        $pages = [];
        $duplicateRoutes = [];
        foreach ($this->duplicateRoutes() as $entry) {
            $duplicateRoutes[$entry['route']] = true;
        }
        foreach ($this->pageRepository->findAll() as $page) {
            $route = $page->getRoute();
            $redirect = $page->getRedirect();
            $pages[] = [
                'id' => $page->getId(),
                'title' => $page->getTitle(),
                'route' => $route,
                'parentId' => $page->getParentId(),
                'sort' => $page->getSort(),
                'depth' => 0,
                'breadcrumb' => '',
                'hasChildren' => false,
                'childCount' => 0,
                'descendantCount' => 0,
                'hasPreviousSibling' => false,
                'hasNextSibling' => false,
                'hidden' => $page->getHidden(),
                'redirect' => (string)($redirect[0] ?? ''),
                'routeOverridden' => $route !== $this->expectedRoute($page->getId(), !$page->getKeepExtension()),
                'status' => $page->getStatus(),
                'publicationState' => $page->publicationStateAt($now),
                'publishAt' => $page->getPublishAt(),
                'unpublishAt' => $page->getUnpublishAt(),
                'orphan' => false,
                'duplicateRoute' => false,
            ];
        }
        $byId = [];
        foreach ($pages as $page) {
            $byId[$page['id']] = $page;
        }
        $childCounts = [];
        $childrenMap = [];
        foreach ($pages as $page) {
            if ($page['parentId'] !== '' && isset($byId[$page['parentId']])) {
                $childCounts[$page['parentId']] = ($childCounts[$page['parentId']] ?? 0) + 1;
                $childrenMap[$page['parentId']][] = $page['id'];
            }
        }
        $siblingTotals = [];
        $siblingPositions = [];
        $siblingCounters = [];
        foreach ($pages as $page) {
            $siblingTotals[$page['parentId']] = ($siblingTotals[$page['parentId']] ?? 0) + 1;
            $position = $siblingCounters[$page['parentId']] ?? 0;
            $siblingPositions[$page['id']] = $position;
            $siblingCounters[$page['parentId']] = $position + 1;
        }
        foreach ($pages as &$page) {
            $page['hasPreviousSibling'] = ($siblingPositions[$page['id']] ?? 0) > 0;
            $page['hasNextSibling'] = ($siblingPositions[$page['id']] ?? 0) < ($siblingTotals[$page['parentId']] ?? 1) - 1;
            $page['childCount'] = $childCounts[$page['id']] ?? 0;
            $page['descendantCount'] = 0;
            $stack = [$page['id']];
            $seen = [$page['id'] => true];
            while ($stack !== []) {
                $current = array_pop($stack);
                foreach ($childrenMap[$current] ?? [] as $childId) {
                    if (!isset($seen[$childId])) {
                        $seen[$childId] = true;
                        $page['descendantCount']++;
                        $stack[] = $childId;
                    }
                }
            }
            $page['hasChildren'] = $page['childCount'] > 0;
            $page['orphan'] = $page['parentId'] !== '' && !isset($byId[$page['parentId']]);
            $page['duplicateRoute'] = isset($duplicateRoutes[$page['route']]);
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

    /**
     * The page list is keyed by route, so collisions are invisible there. The
     * persistence list keeps every page file and is used to report them.
     *
     * @return array<int, array{route: string, pages: array<int, array{id: string, title: string, route: string}>}>
     */
    public function duplicateRoutes(): array
    {
        $groups = [];
        $items = $this->pagePersistence->findAll();
        if ($items !== []) {
            foreach ($items as $item) {
                /** @var array<string, mixed> $data */
                $data = $item['data'] ?? [];
                $route = (string)($data['route'] ?? '');
                $groups[$route][] = [
                    'id' => (string)($data['id'] ?? ''),
                    'title' => (string)($data['title'] ?? ''),
                    'route' => $route,
                ];
            }
        } else {
            foreach ($this->pageRepository->findAll() as $page) {
                $groups[$page->getRoute()][] = [
                    'id' => $page->getId(),
                    'title' => $page->getTitle(),
                    'route' => $page->getRoute(),
                ];
            }
        }
        $duplicates = [];
        foreach ($groups as $route => $pages) {
            if (count($pages) > 1) {
                $duplicates[] = ['route' => (string)$route, 'pages' => $pages];
            }
        }
        return $duplicates;
    }

    /**
     * Mirrors FlatFilePagePersistence::createRoute() so the admin can flag an
     * overridden route without changing the persistence layer.
     */
    private function expectedRoute(string $id, bool $trimExtension): string
    {
        $segments = explode('/', ltrim($id, '/'));
        if (($segments[0] ?? '') === '@page') {
            array_shift($segments);
        }
        foreach ($segments as $i => $segment) {
            if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}).*$/', $segment) !== 1) {
                $segments[$i] = (string)preg_replace('/^[0-9]+-/', '', $segment);
            }
        }
        $route = implode('/', $segments);
        if ($trimExtension && ($pos = strrpos($route, '.')) !== false) {
            $route = substr($route, 0, $pos);
        }
        $route = (string)preg_replace('#\/index$#', '', trim($route, '/'));
        return $route === '' || $route === 'index' ? '' : $route;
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

    /**
     * Effective `created`/`modified` timestamps (front matter value, or the
     * persistence layer's file-time fallback) for display in the page form.
     *
     * @return array{created: string, modified: string}
     */
    public function timestamps(string $id): array
    {
        foreach ($this->pageRepository->findAll() as $page) {
            if ($page->getId() === $id) {
                return ['created' => $page->getCreated(), 'modified' => $page->getModified()];
            }
        }
        return ['created' => '', 'modified' => ''];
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

    public function hasDescendants(string $id): bool
    {
        $parents = $this->parentMap();
        foreach ($parents as $childId => $parentId) {
            if ($childId !== $id && $this->isDescendant($childId, $id, $parents)) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] Descendant page ids, deepest first. */
    public function descendants(string $id): array
    {
        $parents = $this->parentMap();
        $descendants = [];
        foreach (array_keys($parents) as $childId) {
            if ($childId !== $id && $this->isDescendant($childId, $id, $parents)) {
                $descendants[] = $childId;
            }
        }
        usort(
            $descendants,
            static fn(string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/') ?: strcmp($a, $b),
        );
        return $descendants;
    }

    /** @return string[] */
    public function parentOptions(string $excludeId = ''): array
    {
        $options = [''];
        $parents = $excludeId !== '' ? $this->parentMap() : null;
        foreach ($this->pageRepository->findAll() as $page) {
            $id = $page->getId();
            if (!str_starts_with($id, '@page/')) {
                continue;
            }
            if ($excludeId !== '' && ($id === $excludeId || $this->isDescendant($id, $excludeId, $parents))) {
                continue;
            }
            $relative = substr($id, 6);
            $dir = dirname($relative);
            if ($dir === '.' || $dir === '/') {
                continue;
            }
            $options[] = $dir;
            while (($dir = dirname($dir)) !== '.' && $dir !== '/' && $dir !== '') {
                $options[] = $dir;
            }
        }
        $options = array_values(array_unique($options));
        sort($options);
        return $options;
    }

    /**
     * @param array<string, string>|null $parents
     * @param array<string, bool> $seen
     */
    public function isDescendant(string $id, string $ancestorId, ?array $parents = null, array $seen = []): bool
    {
        if ($id === '' || $ancestorId === '' || $id === $ancestorId) {
            return false;
        }
        $parents ??= $this->parentMap();
        $cursor = $id;
        $localSeen = $seen;
        while (isset($parents[$cursor]) && $parents[$cursor] !== '') {
            $cursor = $parents[$cursor];
            if ($cursor === $ancestorId) {
                return true;
            }
            if (isset($localSeen[$cursor])) {
                return false;
            }
            $localSeen[$cursor] = true;
        }
        return false;
    }

    /** @return array<string, string> */
    private function parentMap(): array
    {
        $parents = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $parents[$page->getId()] = $page->getParentId();
        }
        return $parents;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    public function create(string $parent, string $filename, array $data, array $segments): string
    {
        $savedId = $this->pageWriter->create($parent, $filename, $data, $segments['default'] ?? '');
        if (count($segments) > 1 || ($segments !== [] && !array_key_exists('default', $segments))) {
            $this->pageWriter->update($savedId, $data, $segments, true);
        }
        return $savedId;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    public function update(string $id, array $data, array $segments, string $by = ''): void
    {
        // A save without changes must not touch the page or create a backup.
        if ($this->isUnchanged($id, $data, $segments)) {
            return;
        }
        $this->backupPage($id, $by);
        $this->pageWriter->update($id, $data, $segments, true);
    }

    /**
     * Whether replacing the page with $data/$segments would leave its
     * content unchanged, ignoring the automatic timestamps. Mirrors the
     * writer's no-op detection (FlatFilePagePersistence segment parsing
     * included); a non-empty timestamp in $data counts as an override.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    private function isUnchanged(string $id, array $data, array $segments): bool
    {
        if (!empty($data['created']) || !empty($data['modified'])) {
            return false;
        }
        $current = $this->find($id);
        if ($current === null) {
            return false;
        }
        $currentData = $current['data'];
        unset($currentData['created'], $currentData['modified'], $data['created'], $data['modified']);
        if ($data != $currentData) {
            return false;
        }
        return $this->canonicalSegments($segments) === $this->canonicalSegments($current['segments']);
    }

    /**
     * @param array<string, string> $segments
     * @return array<string, string>
     */
    private function canonicalSegments(array $segments): array
    {
        ksort($segments);
        foreach ($segments as $name => $segment) {
            if (is_string($segment)) {
                $segment = str_replace("\r\n", "\n", $segment);
                if ($name !== 'default' && str_starts_with($segment, "\n")) {
                    $segment = substr($segment, 1);
                }
                $segments[$name] = str_ends_with($segment, "\n") ? $segment : $segment . "\n";
            }
        }
        return $segments;
    }

    public function move(string $id, string $parent, string $filename, bool $createRedirects = false): string
    {
        $captures = $createRedirects ? $this->routeCaptures([$id]) : [];
        $newId = $this->pageWriter->move($id, $parent, $filename);
        if ($createRedirects) {
            $this->recordRedirects($captures, [$id => $newId]);
        }
        return $newId;
    }

    /**
     * Captures the effective routes of the given pages before a move,
     * including whether their route is pinned by a frontmatter override.
     *
     * @param string[] $ids
     * @return array<string, array{route: string, keepExtension: bool, hasRouteOverride: bool}>
     */
    private function routeCaptures(array $ids): array
    {
        $pages = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $pages[$page->getId()] = $page;
        }
        $captures = [];
        foreach ($ids as $id) {
            $page = $pages[$id] ?? null;
            $current = $this->pageWriter->read($id);
            $captures[$id] = [
                'route' => $page?->getRoute() ?? '',
                'keepExtension' => $page?->getKeepExtension() ?? false,
                'hasRouteOverride' => $current !== null && array_key_exists('route', $current['data']),
            ];
        }
        return $captures;
    }

    /**
     * @param array<string, array{route: string, keepExtension: bool, hasRouteOverride: bool}> $captures
     * @param array<string, string> $newIdByOldId
     */
    private function recordRedirects(array $captures, array $newIdByOldId): void
    {
        if ($this->redirects === null) {
            return;
        }
        $pairs = [];
        foreach ($captures as $oldId => $capture) {
            if ($capture['hasRouteOverride'] || !isset($newIdByOldId[$oldId])) {
                continue;
            }
            $newRoute = $this->expectedRoute($newIdByOldId[$oldId], !$capture['keepExtension']);
            if ($capture['route'] !== '' && $capture['route'] !== $newRoute) {
                $pairs[$capture['route']] = $newRoute;
            }
        }
        try {
            $this->redirects->record($pairs);
        } catch (Throwable) {
            // The move itself already succeeded; a failed redirect
            // write must not report the move as failed.
            error_log('Failed to record page redirects after move.');
        }
    }

    /**
     * Moves a whole branch by renaming its folder: the index page stays
     * put inside the folder and every descendant keeps its relative path.
     * Returns the new id of the branch root page.
     */
    public function moveBranch(string $id, string $parent, string $folderName, bool $createRedirects = false): string
    {
        $sourceFolderId = dirname($id);
        if (!str_starts_with($id, '@page/') || $sourceFolderId === '@page') {
            throw new InvalidArgumentException('Branch cannot be moved.');
        }
        $targetFolderId = $this->targetFolderId($parent, $folderName);
        if ($targetFolderId === $sourceFolderId) {
            return $id;
        }
        if (str_starts_with($targetFolderId, $sourceFolderId . '/')) {
            throw new InvalidArgumentException('Branch cannot be moved.');
        }
        $affectedIds = [$id, ...$this->descendants($id)];
        $captures = $createRedirects ? $this->routeCaptures($affectedIds) : [];
        $existing = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $existing[$page->getId()] = true;
        }
        foreach ($affectedIds as $pageId) {
            $mappedId = $targetFolderId . substr($pageId, strlen($sourceFolderId));
            if (isset($existing[$mappedId])) {
                throw new PageWriteException('A page with this name already exists.', 409);
            }
        }
        $sourcePath = $this->alias->get($sourceFolderId);
        $targetPath = $this->alias->get($targetFolderId);
        if (file_exists($targetPath) && !is_dir($targetPath)) {
            throw new PageWriteException('A page with this name already exists.', 409);
        }
        $targetParent = dirname($targetPath);
        if (!is_dir($targetParent) && !@mkdir($targetParent, 0755, true) && !is_dir($targetParent)) {
            throw new PageWriteException('Page directory could not be created.');
        }
        if (!@rename($sourcePath, $targetPath)) {
            throw new PageWriteException('Page could not be moved.');
        }
        clearstatcache(true, $sourcePath);
        clearstatcache(true, $targetPath);
        $newId = $targetFolderId . '/' . basename($id);
        $this->refresh($newId);
        if ($createRedirects) {
            $newIdByOldId = [];
            foreach ($affectedIds as $pageId) {
                $newIdByOldId[$pageId] = $targetFolderId . substr($pageId, strlen($sourceFolderId));
            }
            $this->recordRedirects($captures, $newIdByOldId);
        }
        return $newId;
    }

    /**
     * Copies a page — or a whole branch by folder — as a new draft.
     * A stored route override is not carried over to the copy.
     *
     * @return string Id of the copied root page.
     */
    public function copy(string $id, string $parent, string $targetName): string
    {
        $isBranch = $this->hasDescendants($id);
        $sourceFolderId = dirname($id);
        $parent = trim($parent, '/');
        if ($isBranch) {
            if (!str_starts_with($id, '@page/') || $sourceFolderId === '@page') {
                throw new InvalidArgumentException('Branch cannot be copied.');
            }
            $targetFolderId = $this->targetFolderId($parent, $targetName);
            if ($targetFolderId === $sourceFolderId || str_starts_with($targetFolderId, $sourceFolderId . '/')) {
                throw new InvalidArgumentException('Branch cannot be copied.');
            }
        }
        $sources = $isBranch ? [$id, ...$this->descendants($id)] : [$id];
        $existing = [];
        foreach ($this->pageRepository->findAll() as $page) {
            $existing[$page->getId()] = true;
        }
        $mapped = [];
        foreach ($sources as $sourceId) {
            $mappedId = $isBranch
                ? $targetFolderId . substr($sourceId, strlen($sourceFolderId))
                : '@page/' . ($parent !== '' ? $parent . '/' : '') . $targetName;
            if (isset($existing[$mappedId]) || is_file($this->alias->get($mappedId))) {
                throw new PageWriteException('A page with this name already exists.', 409);
            }
            $mapped[$sourceId] = $mappedId;
        }
        $newId = '';
        foreach ($sources as $sourceId) {
            $current = $this->pageWriter->read($sourceId);
            if ($current === null) {
                throw new PageWriteException('Page not found.', 404);
            }
            $data = $current['data'];
            unset($data['route']);
            if (array_key_exists('status', $data)) {
                $data['status'] = 'draft';
            }
            if (!array_key_exists('sort', $data)) {
                $relative = substr($mapped[$sourceId], strlen('@page/'));
                $derivedSort = $this->derivedSort(dirname($relative) === '.' ? '' : dirname($relative), basename($relative));
                if ($derivedSort !== null) {
                    $data['sort'] = $derivedSort;
                }
            }
            $relative = substr($mapped[$sourceId], strlen('@page/'));
            $targetParent = dirname($relative);
            $createdId = $this->create(
                $targetParent === '.' ? '' : $targetParent,
                basename($relative),
                $data,
                $current['segments'],
            );
            if ($sourceId === $sources[0]) {
                $newId = $createdId;
            }
        }
        return $newId;
    }

    /**
     * Derives the legacy sort value from a file/folder prefix, mirroring
     * the persistence layer's fallback (index pages derive from their
     * folder segment).
     */
    public function derivedSort(string $parent, string $filename): ?int
    {
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $segment = $stem;
        if ((string)preg_replace('/^[0-9]+-+/', '', $stem) === 'index') {
            $parent = trim($parent, '/');
            if ($parent !== '') {
                $segment = basename($parent);
            }
        }
        return preg_match('/^([0-9]+)-+/', $segment, $matches) === 1 ? (int)$matches[1] : null;
    }

    /**
     * Moves a page one position up or down among its siblings by
     * renumbering their explicit sort values sequentially in the
     * front matter. File names (and thus routes and visibility) stay
     * untouched; a legacy-derived hidden state becomes explicit.
     */
    public function reorder(string $id, string $direction): void
    {
        if ($direction !== 'up' && $direction !== 'down') {
            throw new InvalidArgumentException('Invalid direction.');
        }
        $pages = $this->all();
        $target = null;
        foreach ($pages as $page) {
            if ($page['id'] === $id) {
                $target = $page;
                break;
            }
        }
        if ($target === null) {
            throw new PageWriteException('Page not found.', 404);
        }
        $siblings = array_values(array_filter(
            $pages,
            static fn(array $page): bool => $page['parentId'] === $target['parentId'],
        ));
        $index = array_search($id, array_column($siblings, 'id'), true);
        if ($index === false) {
            return;
        }
        $neighborIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (!isset($siblings[$neighborIndex])) {
            return;
        }
        $entry = $siblings[$index];
        array_splice($siblings, $index, 1);
        array_splice($siblings, $neighborIndex, 0, [$entry]);

        foreach ($siblings as $position => $page) {
            $assignedSort = $position + 1;
            $current = $this->pageWriter->read($page['id']);
            if ($current === null) {
                throw new PageWriteException('Page not found.', 404);
            }
            $data = $current['data'];
            $data['sort'] = $assignedSort;
            // Make a legacy-derived hidden state explicit on first write,
            // so visibility cannot flip when the fallback goes away.
            if (!array_key_exists('hidden', $data)) {
                $data['hidden'] = $page['hidden'];
            }
            $this->pageWriter->update($page['id'], $data, $current['segments'], true);
        }
    }
    private function targetFolderId(string $parent, string $folderName): string
    {
        $parent = trim($parent, '/');
        if ($parent !== '') {
            foreach (explode('/', $parent) as $segment) {
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $segment) !== 1) {
                    throw new InvalidArgumentException('Invalid parent path.');
                }
            }
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $folderName) !== 1) {
            throw new InvalidArgumentException('Invalid folder name.');
        }
        return '@page/' . ($parent !== '' ? $parent . '/' : '') . $folderName;
    }

    public function delete(string $id, string $by = ''): void
    {
        $this->safety->trash($id, 'page', $by);
        $this->pageWriter->delete($id);
    }

    /**
     * Deletes a page together with all its descendants: the branch folder
     * is trashed as a whole first, then every page file in it is removed.
     * The root index page is refused — its folder is the entire page tree.
     */
    public function deleteBranch(string $id, string $by = ''): void
    {
        $folderId = dirname($id);
        if (!str_starts_with($id, '@page/') || $folderId === '@page') {
            throw new InvalidArgumentException('Branch cannot be deleted.');
        }
        $this->safety->trash($folderId, 'page', $by);
        foreach ([...$this->descendants($id), $id] as $pageId) {
            $this->pageWriter->delete($pageId);
        }
        $this->removeEmptyDirectories($this->alias->get($folderId));
    }

    private function removeEmptyDirectories(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            return;
        }
        $dirs = [$path];
        $collect = static function (string $dir) use (&$collect, &$dirs): void {
            foreach (glob($dir . '/*') ?: [] as $entry) {
                if (is_dir($entry) && !is_link($entry)) {
                    $dirs[] = $entry;
                    $collect($entry);
                }
            }
        };
        $collect($path);
        usort(
            $dirs,
            static fn(string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'),
        );
        foreach ($dirs as $dir) {
            if (is_dir($dir) && !is_link($dir) && (scandir($dir) ?: []) === ['.', '..']) {
                @rmdir($dir);
            }
        }
    }

    /**
     * Rewrites the page through the writer so caches are invalidated after
     * its file was restored from the trash or a backup outside the writer.
     * A restored branch folder refreshes through its index page.
     */
    public function refresh(string $id): void
    {
        $path = $this->alias->get($id);
        if (is_dir($path)) {
            $indexId = null;
            foreach (glob($path . '/*') ?: [] as $entry) {
                if (is_file($entry) && preg_match('/^(?:[0-9]+-+)?index\.[A-Za-z0-9]+$/', basename($entry)) === 1) {
                    $indexId = rtrim($id, '/') . '/' . basename($entry);
                    break;
                }
            }
            if ($indexId === null) {
                return;
            }
            $id = $indexId;
        }
        $current = $this->pageWriter->read($id);
        if ($current !== null) {
            $this->pageWriter->update($id, $current['data'], $current['segments'], true);
        }
    }

    /** @return array<int, array{id: string, createdAt: string, by: string, size: int}> */
    public function backups(string $id): array
    {
        return $this->safety->backups('pages', $this->relative($id));
    }

    public function restoreBackup(string $id, string $backupId, string $by = ''): void
    {
        $this->safety->restoreBackup(
            $this->alias->get($id),
            'pages',
            $this->relative($id),
            $backupId,
            $by,
            $this->backupKeep,
        );
        $this->refresh($id);
    }

    private function backupPage(string $id, string $by): void
    {
        $this->safety->backup(
            $this->alias->get($id),
            'pages',
            $this->relative($id),
            $by,
            $this->backupKeep,
        );
    }

    private function relative(string $id): string
    {
        return str_starts_with($id, '@page/') ? substr($id, 6) : basename($id);
    }
}
