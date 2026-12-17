<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Text-level editor for the PHP site/all configuration file: locates
 * top-level keys, replaces/inserts/removes entries and renders values,
 * preserving everything else in the file verbatim.
 *
 * @deprecated Retained only for the users section: admin-managed sections
 * otherwise live as JSON under site/config/data/ (see
 * JsonEntityStore/JsonSectionStore). User credentials stay in main.php
 * (secret area) and are read and written through this editor.
 */
final class PhpConfigEditor
{
    /** @return array{open: int, end: int, key: int} */
    public function findArray(string $source, string $key, int $start = 0, int $limit = PHP_INT_MAX): array
    {
        $pattern = '~[\'"]' . preg_quote($key, '~') . '[\'"]\s*=>\s*\[~';
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $start) === 0) {
            throw new RuntimeException('Site config section not found.');
        }
        $candidates = [];
        foreach ($matches as $match) {
            $keyOffset = $match[0][1];
            $open = $keyOffset + strlen($match[0][0]) - 1;
            if ($open >= $limit) {
                continue;
            }
            $candidates[] = [
                'depth' => $this->bracketDepth($source, $start, $keyOffset),
                'key' => $keyOffset,
                'open' => $open,
            ];
        }
        if ($candidates === []) {
            throw new RuntimeException('Site config section not found.');
        }
        $minDepth = min(array_column($candidates, 'depth'));
        $chosen = null;
        foreach ($candidates as $candidate) {
            if ($candidate['depth'] === $minDepth) {
                $chosen = $candidate;
            }
        }
        if ($chosen === null) {
            throw new RuntimeException('Site config section not found.');
        }
        return [
            'open' => $chosen['open'],
            'end' => $this->arrayEnd($source, $chosen['open']),
            'key' => $chosen['key'],
        ];
    }

    /**
     * Walks $source between $from (inclusive) and $to (exclusive),
     * skipping line/block comments and quoted strings, and yields the
     * significant characters plus quote delimiters with their content
     * start offset. Shared scanner for the config-source helpers.
     *
     * @return iterable<array{type: string, index: int, char: string, quoteStart: int|null}>
     */
    private function scanSignificant(string $source, int $from, int $to): iterable
    {
        $quote = '';
        $quoteStart = 0;
        $comment = '';
        for ($i = $from; $i < $to; $i++) {
            $char = $source[$i];
            $next = $source[$i + 1] ?? '';
            if ($comment === 'line') {
                if ($char === "\n") {
                    $comment = '';
                }
                continue;
            }
            if ($comment === 'block') {
                if ($char === '*' && $next === '/') {
                    $comment = '';
                    $i++;
                }
                continue;
            }
            if ($quote !== '') {
                if ($char === '\\') {
                    $i++;
                    continue;
                }
                if ($char === $quote) {
                    $closing = $quote;
                    $quote = '';
                    yield ['type' => 'quote-end', 'index' => $i, 'char' => $closing, 'quoteStart' => $quoteStart];
                }
                continue;
            }
            if ($char === '/' && $next === '/') {
                $comment = 'line';
                $i++;
                continue;
            }
            if ($char === '#') {
                $comment = 'line';
                continue;
            }
            if ($char === '/' && $next === '*') {
                $comment = 'block';
                $i++;
                continue;
            }
            if ($char === '\'' || $char === '"') {
                $quote = $char;
                $quoteStart = $i + 1;
                yield ['type' => 'quote-start', 'index' => $i, 'char' => $char, 'quoteStart' => $quoteStart];
                continue;
            }
            yield ['type' => 'char', 'index' => $i, 'char' => $char, 'quoteStart' => null];
        }
    }

    private function bracketDepth(string $source, int $start, int $end): int
    {
        $depth = 0;
        foreach ($this->scanSignificant($source, $start, $end) as $event) {
            if ($event['type'] !== 'char') {
                continue;
            }
            if (in_array($event['char'], ['[', '{', '('], true)) {
                $depth++;
            } elseif (in_array($event['char'], [']', '}', ')'], true)) {
                $depth--;
            }
        }
        return $depth;
    }

    public function arrayEnd(string $source, int $open): int
    {
        $depth = 0;
        foreach ($this->scanSignificant($source, $open, strlen($source)) as $event) {
            if ($event['type'] !== 'char') {
                continue;
            }
            if ($event['char'] === '[') {
                $depth++;
            } elseif ($event['char'] === ']') {
                $depth--;
                if ($depth === 0) {
                    return $event['index'];
                }
            }
        }
        throw new RuntimeException('Site config section not closed.');
    }

    /** @return array<int, string> */
    public function topLevelKeys(string $source, int $open, int $end): array
    {
        $keys = [];
        $depth = 0;
        foreach ($this->scanSignificant($source, $open + 1, $end) as $event) {
            if ($event['type'] === 'quote-end') {
                if ($depth === 0 && $event['quoteStart'] !== null) {
                    $i = $event['index'];
                    $key = substr($source, $event['quoteStart'], $i - $event['quoteStart']);
                    $j = $i + 1;
                    while (isset($source[$j]) && ctype_space($source[$j])) {
                        $j++;
                    }
                    if (($source[$j] ?? '') === '=' && ($source[$j + 1] ?? '') === '>') {
                        $keys[] = $key;
                    }
                }
                continue;
            }
            if ($event['type'] !== 'char') {
                continue;
            }
            if (in_array($event['char'], ['[', '{', '('], true)) {
                $depth++;
            } elseif (in_array($event['char'], [']', '}', ')'], true)) {
                $depth--;
            }
        }
        return $keys;
    }

    /** @param array{open: int, end: int, key: int} $array */
    public function findKey(string $source, array $array, string $key): ?int
    {
        $depth = 0;
        foreach ($this->scanSignificant($source, $array['open'] + 1, $array['end']) as $event) {
            if ($event['type'] === 'quote-end') {
                if ($depth === 0 && $event['quoteStart'] !== null
                    && substr($source, $event['quoteStart'], $event['index'] - $event['quoteStart']) === $key) {
                    $j = $event['index'] + 1;
                    while (isset($source[$j]) && ctype_space($source[$j])) {
                        $j++;
                    }
                    if (($source[$j] ?? '') === '=' && ($source[$j + 1] ?? '') === '>') {
                        return $event['quoteStart'] - 1;
                    }
                }
                continue;
            }
            if ($event['type'] !== 'char') {
                continue;
            }
            if (in_array($event['char'], ['[', '{', '('], true)) {
                $depth++;
            } elseif (in_array($event['char'], [']', '}', ')'], true)) {
                $depth--;
            }
        }
        return null;
    }

    /**
     * @param array{open: int, end: int, key: int} $array
     * @param mixed $value
     */
    public function replaceEntry(string $source, array $array, string $key, mixed $value): ?string
    {
        $offset = $this->findKey($source, $array, $key);
        if ($offset === null) {
            return null;
        }
        $arrow = strpos($source, '=>', $offset);
        if ($arrow === false || $arrow + 2 > $array['end']) {
            return null;
        }
        $start = $arrow + 2;
        while (isset($source[$start]) && ctype_space($source[$start])) {
            $start++;
        }
        $end = $this->valueEnd($source, $start, $array['end']);
        $lineStart = strrpos(substr($source, 0, $offset), "\n");
        $indent = $lineStart === false ? '' : substr($source, $lineStart + 1, $offset - $lineStart - 1);
        $replacement = $this->export($value, strlen($indent) + 4);
        return substr($source, 0, $start) . $replacement . substr($source, $end);
    }

    private function valueEnd(string $source, int $start, int $limit): int
    {
        $depth = 0;
        $length = strlen($source);
        foreach ($this->scanSignificant($source, $start, min($limit + 1, $length)) as $event) {
            if ($event['type'] !== 'char') {
                continue;
            }
            $char = $event['char'];
            if ($char === '[' || $char === '{' || $char === '(') {
                $depth++;
                continue;
            }
            if ($char === ']' || $char === '}' || $char === ')') {
                if ($depth === 0) {
                    return $event['index'];
                }
                $depth--;
                continue;
            }
            if ($char === ',' && $depth === 0) {
                return $event['index'];
            }
        }
        return min($limit + 1, $length);
    }

    /** @param array{open: int, end: int, key: int} $array */
    public function removeEntry(string $source, array $array, string $key): ?string
    {
        $offset = $this->findKey($source, $array, $key);
        if ($offset === null) {
            return null;
        }
        $open = strpos($source, '[', $offset);
        if ($open === false || $open >= $array['end']) {
            return null;
        }
        $end = $this->arrayEnd($source, $open);
        $lineStart = strrpos(substr($source, 0, $offset), "\n");
        $start = $lineStart === false ? 0 : $lineStart + 1;
        $after = $end + 1;
        if (($source[$after] ?? '') === ',') {
            $after++;
        }
        if (($source[$after] ?? '') === "\r") {
            $after++;
        }
        if (($source[$after] ?? '') === "\n") {
            $after++;
        }
        return substr($source, 0, $start) . substr($source, $after);
    }

    /**
     * @param array{open: int, end: int, key: int} $array
     * @param mixed $value
     */
    public function insertEntry(string $source, array $array, string $key, mixed $value): string
    {
        if ($this->findKey($source, $array, $key) !== null) {
            throw new InvalidArgumentException('Duplicate config key.');
        }
        $prefix = rtrim(substr($source, 0, $array['end']));
        $position = strlen($prefix);
        $last = substr($prefix, -1);
        $comma = $last === '[' || $last === ',' ? '' : ',';
        $lineStart = strrpos(substr($source, 0, $array['key']), "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $indent = substr($source, $lineStart, $array['key'] - $lineStart);
        $entryIndent = $indent . '    ';
        $insert = $comma . "\n" . $entryIndent . $this->export($key) . ' => '
            . $this->export($value, strlen($entryIndent)) . ',';
        return substr($source, 0, $position) . $insert . substr($source, $position);
    }

    public function map(string $value, string $error): array
    {
        $map = [];
        foreach (preg_split('/\R/', $value) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode(':', $line, 2);
            if (count($parts) !== 2) {
                throw new InvalidArgumentException($error);
            }
            $key = trim($parts[0]);
            $label = trim($parts[1]);
            if ($key === '' || $label === '' || array_key_exists($key, $map)) {
                throw new InvalidArgumentException($error);
            }
            $map[$key] = $label;
        }
        if ($map === []) {
            throw new InvalidArgumentException($error);
        }
        return $map;
    }

    public function export(mixed $value, int $indent = 0): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }
        $lines = "[\n";
        foreach ($value as $key => $item) {
            $prefix = str_repeat(' ', $indent + 4);
            $prefix .= is_int($key) ? '' : $this->export($key) . ' => ';
            $lines .= $prefix . $this->export($item, $indent + 4) . ",\n";
        }
        return $lines . str_repeat(' ', $indent) . ']';
    }

    public function writeFile(string $path, string $content): void
    {
        $this->backupPreviousVersion($path, $content);
        $tmp = @tempnam(dirname($path), '.herbie-config-');
        if ($tmp === false || @file_put_contents($tmp, $content) === false) {
            throw new RuntimeException('Site config could not be written.');
        }
        @chmod($tmp, (int)(fileperms($path) & 0777));
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Site config could not be written.');
        }
        clearstatcache(true, $path);
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /**
     * Keeps a copy of the previous config version before it is replaced,
     * under <site>/runtime/admin-backups/config/ (last five versions).
     * Best effort: a failed backup never blocks the actual write.
     */
    private function backupPreviousVersion(string $path, string $newContent): void
    {
        if (!is_file($path)) {
            return;
        }
        $previous = @file_get_contents($path);
        if ($previous === false || $previous === $newContent) {
            return;
        }
        $backupDir = dirname($path, 2) . '/runtime/admin-backups/config';
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
            return;
        }
        $backup = $backupDir . '/main-' . date('Ymd-His') . '-' . substr(hash('sha256', $previous), 0, 8) . '.php';
        if (is_file($backup) || @file_put_contents($backup, $previous) === false) {
            return;
        }
        $backups = glob($backupDir . '/*.php') ?: [];
        usort($backups, static fn(string $a, string $b): int => (int)@filemtime($b) <=> (int)@filemtime($a));
        foreach (array_slice($backups, 5) as $stale) {
            @unlink($stale);
        }
    }
}
