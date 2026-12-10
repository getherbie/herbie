<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\Config;
use herbie\plugins\admin\pages\PageService;
use herbie\UrlManager;

use function herbie\str_route_from_url;

final class MilkdownContext
{
    public function __construct(
        private readonly Config $config,
        private readonly UrlManager $urlManager,
        private readonly PageService $pages,
    ) {}

    /**
     * The Milkdown bundle is built on demand (see assets-src/milkdown) and
     * is not part of the distributed files. Without it, the page forms fall
     * back to plain textareas.
     */
    public function bundleAvailable(): bool
    {
        $dir = dirname(__DIR__) . '/assets/vendor/milkdown';

        return is_file($dir . '/milkdown.min.js') && is_file($dir . '/milkdown.min.css');
    }

    /**
     * Only Markdown pages may round-trip through the Milkdown editor. Other
     * formats (txt, textile, rst, html, xml, ...) would be rewritten as
     * Markdown on save and lose their native syntax.
     *
     * @param array<string, mixed> $values
     */
    public function isMarkdownPage(array $values, string $id): bool
    {
        $filename = $id !== '' ? $id : (is_string($values['filename'] ?? null) ? $values['filename'] : '');
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // New pages without a file name yet default to Markdown.
        return $extension === '' || $extension === 'md' || $extension === 'markdown';
    }

    /**
     * Resolves which Milkdown preset the editor must use so its dialect
     * matches the website renderer: GFM when the Markdown plugin renders
     * the GFM constructs (flavor or equivalent extensions), CommonMark
     * otherwise. Unknown flavors fall back to CommonMark, mirroring
     * MarkdownPlugin.
     */
    public function flavor(): string
    {
        $flavor = $this->config->getAsString('plugins.markdown.flavor', 'commonmark');
        if ($flavor === 'gfm') {
            return 'gfm';
        }

        $extensions = $this->config->getAsArray('plugins.markdown.extensions');
        $hasBundleExtension = in_array(
            \League\CommonMark\Extension\GithubFlavoredMarkdownExtension::class,
            $extensions,
            true,
        );
        $hasIndividualExtensions = array_diff([
            \League\CommonMark\Extension\Table\TableExtension::class,
            \League\CommonMark\Extension\Strikethrough\StrikethroughExtension::class,
            \League\CommonMark\Extension\TaskList\TaskListExtension::class,
            \League\CommonMark\Extension\Autolink\AutolinkExtension::class,
        ], $extensions) === [];

        return ($hasBundleExtension || $hasIndividualExtensions) ? 'gfm' : 'commonmark';
    }

    /**
     * Canonical (script-name-free) base for path insertions by the editor
     * picker: the media route (or page route) below the web root, e.g.
     * "/media/" or, in a subdirectory installation, "/blog/media/".
     */
    public function canonicalBase(string $fallback, bool $route = false): string
    {
        $sample = '__milkdown_preview__';
        if ($route) {
            $url = $this->urlManager->createWebUrl($sample);
        } else {
            $mediaRoute = trim(str_route_from_url(
                $this->config->getAsString('urls.media'),
                $this->config->getAsString('urls.web'),
            ), '/');
            if ($mediaRoute === '') {
                return $fallback;
            }
            $url = $this->urlManager->createWebUrl($mediaRoute . '/' . $sample);
        }
        $base = str_ends_with($url, $sample) ? substr($url, 0, -strlen($sample)) : '';

        return $base === '' ? $fallback : $base;
    }

    /**
     * Pages offered by the editor link picker (route + title).
     *
     * @return array<int, array{route: string, title: string}>
     */
    public function editorPageOptions(): array
    {
        $pages = [];
        foreach ($this->pages->all() as $page) {
            $route = trim((string)($page['route'] ?? ''), '/');
            if ($route === '') {
                continue;
            }
            $pages[] = [
                'route' => $route,
                'title' => trim((string)($page['title'] ?? '')) ?: $route,
                'id' => (string)($page['id'] ?? ''),
                'hasChildren' => (bool)($page['hasChildren'] ?? false),
            ];
        }
        usort($pages, static fn(array $a, array $b): int => strcmp($a['route'], $b['route']));

        return $pages;
    }
}
