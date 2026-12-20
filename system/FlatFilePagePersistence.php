<?php

declare(strict_types=1);

namespace herbie;

use Exception;
use RecursiveIteratorIterator;
use Symfony\Component\Finder\SplFileInfo;
use UnexpectedValueException;

/**
 * Loads the whole page.
 */
final class FlatFilePagePersistence implements PagePersistenceInterface
{
    private const string UTF8_BOM = "\xEF\xBB\xBF";

    private readonly bool $cacheEnable;
    private readonly int $cacheTTL;
    /** @var array<int, string>|null */
    private ?array $parentsCache = null;

    public function __construct(
        private readonly Alias $alias,
        private readonly Cache $cache,
        private readonly Finder $finder,
        array $options = [],
    ) {
        $this->cacheEnable = (bool)($options['cache'] ?? false);
        $this->cacheTTL = (int)($options['cacheTTL'] ?? 0);
    }

    /**
     * @param string $id The aliased unique path to the file (i.e. @page/1-about/2-company.md)
     */
    #[\Override]
    public function findById(string $id): ?array
    {
        try {
            $root = $this->alias->get('@page');
            $rootReal = realpath($root);
            $idReal = realpath($id);
            // Prevent path traversal outside of the page root.
            if (
                $rootReal === false || $idReal === false
                || !str_starts_with($idReal, $rootReal . DIRECTORY_SEPARATOR)
            ) {
                return null;
            }
            $relativePathName = str_replace($root, '', $id);
            $relativePath = dirname($relativePathName);
            $fileInfo = new SplFileInfo($id, ltrim($relativePath, '/'), ltrim($relativePathName, '/'));
            return $this->readFile($fileInfo);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readFile(SplFileInfo $fileInfo): array
    {
        [$yaml, $segments] = self::parseFileContent($fileInfo->getContents());

        return [
            'data' => $this->buildData($fileInfo, $yaml),
            'segments' => $segments,
        ];
    }

    /**
     * Reads only the front matter, without parsing the content segments.
     * Used for page lists, where segments are not needed.
     *
     * @return array<string, mixed>
     */
    private function readFileMeta(SplFileInfo $fileInfo): array
    {
        $split = self::splitFrontMatter(self::readMetaContent($fileInfo));

        return [
            'data' => $this->buildData($fileInfo, $split[0] ?? ''),
        ];
    }

    /**
     * Reads the file content, but stops after the first chunk when the front
     * matter has already been seen: page lists need the front matter only,
     * not the (possibly large) page body.
     */
    private static function readMetaContent(SplFileInfo $fileInfo): string
    {
        $handle = @fopen($fileInfo->getPathname(), 'rb');
        if ($handle === false) {
            // Keep the exception behavior of SplFileInfo::getContents().
            return $fileInfo->getContents();
        }
        try {
            $chunk = (string)fread($handle, 65536);
            // Only a file that starts with front matter can have the closing
            // delimiter beyond the first chunk; read the rest in that case.
            if (preg_match('/^[' . self::UTF8_BOM . ']*-{3}\r?\n/', $chunk) === 1 && self::splitFrontMatter($chunk) === null) {
                return $chunk . (string)stream_get_contents($handle);
            }
            return $chunk;
        } finally {
            fclose($handle);
        }
    }

    /** @return array<string, mixed> */
    private function buildData(SplFileInfo $fileInfo, string $yaml): array
    {
        $basename = basename($fileInfo->getBasename('.' . $fileInfo->getExtension()));
        $path = $fileInfo->getPathname();
        $relativePath = $fileInfo->getRelativePathname();
        $alias = '@page/' . $relativePath;

        $data = Yaml::parse($yaml);

        $data['format'] ??= pathinfo($path, PATHINFO_EXTENSION);

        $data['path'] ??= $path;

        $data['created'] ??= date_format('c', file_mtime($path));
        $data['modified'] ??= date_format('c', file_mtime($path));

        if (!isset($data['date'])) {
            if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}).*$/', $basename, $matches)) {
                $data['date'] = date_format('c', time_from_string($matches[1]));
            } else {
                $data['date'] = date_format('c', file_mtime($path));
            }
        }

        $data['hidden'] ??= !preg_match('/^[0-9]+-/', $basename);

        if (!isset($data['sort'])) {
            // Legacy fallback: derive the sort value from the numeric
            // file/folder prefix until explicit sort values are written.
            $sortSegment = $basename;
            if (preg_replace('/^[0-9]+-+/', '', $basename) === 'index') {
                $folder = dirname($relativePath);
                if ($folder !== '.' && $folder !== '') {
                    $sortSegment = basename($folder);
                }
            }
            if (preg_match('/^([0-9]+)-+/', $sortSegment, $sortMatches) === 1) {
                $data['sort'] = (int)$sortMatches[1];
            }
        }

        if (!isset($data['route'])) {
            $trimExtension = empty($data['keep_extension']);
            $data['route'] = $this->createRoute($alias, $trimExtension);
        }

        $data['parent_route'] ??= trim(dirname($data['route']), '.');

        $data['id'] ??= $alias;

        $data['parent_id'] ??= $this->determineParentId($alias);

        return $data;
    }

    /**
     * Splits the front matter block from the page body.
     *
     * @return array{0: string, 1: string}|null [yaml, body] or null without front matter
     */
    private static function splitFrontMatter(string $content): ?array
    {
        $matched = preg_match('/^[' . self::UTF8_BOM . ']*-{3}\r?\n(.*?)\r?\n-{3}\R(.*)/s', $content, $matches);

        return ($matched === 1 && count($matches) === 3) ? [$matches[1], $matches[2]] : null;
    }

    public static function parseFileContent(string $content): array
    {
        $yaml = '';
        $segments = [];

        $split = self::splitFrontMatter($content);

        if ($split !== null) {
            [$yaml, $content] = $split;

            // Protect fenced code blocks so that segment separators (--- name ---)
            // inside them are not interpreted as content segment boundaries.
            $fencedBlocks = [];
            $protected = preg_replace_callback(
                '/(^`{3,}[^\\n]*\\n[\\s\\S]*?^`{3,})|(^~{3,}[^\\n]*\\n[\\s\\S]*?^~{3,})/m',
                static function (array $match) use (&$fencedBlocks): string {
                    $fencedBlocks[] = $match[0];
                    return '@@CODEBLOCK' . (count($fencedBlocks) - 1) . '@@';
                },
                $content,
            );
            $protected ??= $content;

            $splitContent = preg_split('/^-{3} (.+) -{3}\\R?$/m', $protected, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($splitContent === false) {
                throw new UnexpectedValueException('Error at reading file content');
            }

            $count = count($splitContent);
            if ($count % 2 === 0) {
                throw new UnexpectedValueException('Error at reading file content');
            }

            $segments['default'] = array_shift($splitContent);
            $splitContentCount = count($splitContent);
            for ($i = 0; $i < $splitContentCount; $i = $i + 2) {
                $key = $splitContent[$i];
                $value = $splitContent[$i + 1];
                if (array_key_exists($key, $segments)) {
                    $segments[$key] .= $value;
                } else {
                    $segments[$key] = $value;
                }
            }

            // Restore protected fenced code blocks in every segment.
            foreach ($segments as $key => $segment) {
                $segments[$key] = preg_replace_callback(
                    '/@@CODEBLOCK(\\d+)@@/',
                    static function (array $match) use ($fencedBlocks): string {
                        $index = (int)$match[1];
                        return $fencedBlocks[$index] ?? $match[0];
                    },
                    (string)$segment,
                );
            }

            $i = 0;
            $last = count($segments) - 1;
            foreach ($segments as $key => $segment) {
                /** @var string $segment */
                if ($i === $last) {
                    $segments[$key] = $segment;
                } else {
                    $replaced = preg_replace('/\R?$/', '', $segment, 1);
                    if ($replaced !== null) {
                        $segments[$key] = $replaced;
                    }
                }
                $i++;
            }
        }

        return [$yaml, $segments];
    }

    private function createRoute(string $path, bool $trimExtension = false): string
    {
        $route = str_unleading_slash($path);

        $segments = str_explode_filtered($route, '/');

        if (isset($segments[0])) {
            if (str_starts_with($segments[0], '@')) {
                unset($segments[0]);
            }
        }

        foreach ($segments as $i => $segment) {
            /** @var string $segment */
            if (!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}).*$/', $segment)) {
                $segments[$i] = preg_replace('/^[0-9]+-/', '', $segment);
            }
        }
        $imploded = implode('/', $segments);

        // trim extension
        $pos = strrpos($imploded, '.');
        if ($trimExtension && ($pos !== false)) {
            $imploded = substr($imploded, 0, $pos);
        }

        // remove last "/index" from route
        $route = preg_replace('#\/index$#', '', trim($imploded, '\/'));

        // handle index route
        return ($route === null || $route === 'index') ? '' : $route;
    }

    private function determineParentId(string $alias): string
    {
        $parents = $this->findParents($this->alias->get('@page'), '@page');
        $filename = $this->getFilenameWithoutPrefix($alias);

        if ($filename === 'index') {
            $segment = dirname($alias, 2);
        } else {
            $segment = dirname($alias);
        }

        if ($segment === '.') {
            return '';
        }

        $segmentDepth = substr_count($segment, '/');

        foreach ($parents as $parent) {
            if (!str_starts_with($parent, $segment)) {
                continue;
            }
            $parentDepth = substr_count($parent, '/');
            if ($parentDepth > ($segmentDepth + 1)) {
                continue;
            }
            $basename = basename($parent);
            if (preg_match('/^([0-9]+[-]+)?index\.[A-Za-z0-9]+$/', $basename) === 1) {
                return $parent;
            }
        }

        return '';
    }

    private function findParents(string $folder, string $alias): array
    {
        if ($this->parentsCache !== null) {
            return $this->parentsCache;
        }
        $parents = [];
        foreach ($this->finder->pageFileList() as $file) {
            $filename = $file->getFilenameWithoutExtension();
            $filename = preg_replace('/^([0-9]+[-]+)?(.+)$/', '\\2', $filename);
            if ($filename === 'index') {
                $parents[] = str_replace($folder, $alias, $file->getPathname());
            }
        }
        sort($parents);
        return $this->parentsCache = $parents;
    }

    public function clearParentsCache(): void
    {
        $this->parentsCache = null;
    }

    private function getFilenameWithoutPrefix(string $filepath): string
    {
        $filename = pathinfo($filepath, PATHINFO_FILENAME);
        return (string)preg_replace('/^([0-9]+[-]+)(.+)$/', '\\2', $filename);
    }

    #[\Override]
    public function findAll(): array
    {
        $useCache = $this->cacheEnable && $this->cacheTTL > 0;
        $modified = $useCache ? $this->finder->pagesModified() : 0;

        // The cached pages contain absolute paths. Include the page root so a
        // cache written from another checkout (e.g. Docker mounting /app) is
        // never reused for a different application path.
        $items = $this->cache->remember(
            'pagelist_' . md5(__METHOD__ . $this->alias->get('@page')),
            $modified,
            fn(): array => $this->loadPages(),
            $this->cacheTTL,
            enabled: $useCache,
        );

        if ($useCache) {
            $this->cache->set('herbie_pages_modified', $modified, $this->cacheTTL);
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadPages(): array
    {
        $items = [];
        foreach ($this->finder->pageFileList() as $page) {
            $items[] = $this->readFileMeta($page);
        }
        return $items;
    }
}
