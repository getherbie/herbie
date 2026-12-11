<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\Alias;
use herbie\plugins\admin\data\PhpConfigEditor;
use RuntimeException;

/**
 * Maintains the central `redirects` map in the site config: route =>
 * [target route, status]. Recording a move collapses chains (entries
 * pointing at the old route are retargeted) and drops the entry for
 * the new route, which is now served by the moved page itself.
 */
final class RedirectsService
{
    private readonly PhpConfigEditor $editor;

    public function __construct(
        private readonly Alias $alias,
    ) {
        $this->editor = new PhpConfigEditor();
    }

    /**
     * @param array<string, string> $pairs Old route => new route (both without leading slash).
     */
    public function record(array $pairs): void
    {
        $pairs = array_filter(
            array_map(
                static fn(mixed $key, mixed $value): array => [trim((string)$key, '/'), trim((string)$value, '/')],
                array_keys($pairs),
                $pairs,
            ),
            static fn(array $pair): bool => $pair[0] !== '' && $pair[1] !== '' && $pair[0] !== $pair[1],
        );
        if ($pairs === []) {
            return;
        }

        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return;
        }
        $source = (string)file_get_contents($path);
        $map = $this->entries($source);
        foreach ($pairs as [$old, $new]) {
            unset($map[$new]);
            foreach ($map as $from => $entry) {
                if ($this->targetRoute($entry) === $old) {
                    $map[$from] = [$new, 301];
                }
            }
            $map[$old] = [$new, 301];
        }

        try {
            $section = $this->editor->findArray($source, 'redirects');
            $root = $this->rootArray($source);
            $updated = $this->editor->replaceEntry($source, $root, 'redirects', $map);
            if ($updated === null) {
                return;
            }
        } catch (RuntimeException) {
            $updated = $this->editor->insertEntry($source, $this->rootArray($source), 'redirects', $map);
        }
        $this->editor->writeFile($path, $updated);
    }

    /** @return array<string, array{0: string, 1: int}|string> Normalized route => entry map as stored. */
    private function entries(string $source): array
    {
        try {
            $section = $this->editor->findArray($source, 'redirects');
        } catch (RuntimeException) {
            return [];
        }
        $literal = substr($source, $section['open'], $section['end'] - $section['open'] + 1);
        $tmp = @tempnam(sys_get_temp_dir(), 'herbie-redirects-');
        if ($tmp === false || @file_put_contents($tmp, '<?php return ' . $literal . ';') === false) {
            return [];
        }
        try {
            $value = require $tmp;
        } finally {
            @unlink($tmp);
        }
        return is_array($value) ? $value : [];
    }

    /** @return array{open: int, end: int, key: int} */
    private function rootArray(string $source): array
    {
        if (preg_match('~return\s*\[~', $source, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Site config root array not found.');
        }
        $open = $matches[0][1] + strlen($matches[0][0]) - 1;
        $end = $this->editor->arrayEnd($source, $open);
        $keys = $this->editor->topLevelKeys($source, $open, $end);
        $key = $keys !== [] ? (string)$this->editor->findKey($source, ['open' => $open, 'end' => $end, 'key' => $open], $keys[0]) : $open + 1;

        return ['open' => $open, 'end' => $end, 'key' => (int)$key];
    }

    private function targetRoute(mixed $entry): ?string
    {
        if (is_string($entry)) {
            return trim($entry, '/');
        }
        if (is_array($entry) && isset($entry[0]) && is_string($entry[0])) {
            return trim($entry[0], '/');
        }
        return null;
    }
}
