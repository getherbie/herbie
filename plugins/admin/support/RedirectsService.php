<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\Alias;
use herbie\plugins\admin\data\JsonFileWriter;
use herbie\plugins\admin\data\JsonSectionStore;
use herbie\plugins\admin\trash\TrashService;
use RuntimeException;

/**
 * Maintains the central `redirects` map in site/config/data/redirects.json:
 * route => [target route, status]. Recording a move collapses chains
 * (entries pointing at the old route are retargeted) and drops the entry
 * for the new route, which is now served by the moved page itself.
 */
final class RedirectsService
{
    private readonly JsonSectionStore $store;

    public function __construct(
        Alias $alias,
        TrashService $safety,
        int $backupKeep = 5,
    ) {
        $writer = new JsonFileWriter($alias, $safety, $backupKeep);
        $this->store = new JsonSectionStore($alias, 'config/data/redirects.json', $writer);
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

        try {
            $this->store->update(static function (array $map) use ($pairs): array {
                foreach ($pairs as [$old, $new]) {
                    unset($map[$new]);
                    foreach ($map as $from => $entry) {
                        if (self::targetRoute($entry) === $old) {
                            $map[$from] = [$new, 301];
                        }
                    }
                    $map[$old] = [$new, 301];
                }
                return $map;
            });
        } catch (RuntimeException) {
            // Recording a redirect is best effort: a broken or unwritable
            // config data file must not fail the page move itself.
        }
    }

    private static function targetRoute(mixed $entry): ?string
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
