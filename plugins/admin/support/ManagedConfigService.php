<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

/**
 * Merges plugin defaults with site config entries for the managed config lists.
 */
final class ManagedConfigService
{
    public const array FILTERS = ['all', 'site', 'overrides', 'defaults'];

    /** @param array<string, mixed> $defaults */
    public function __construct(
        private readonly array $defaults,
        private readonly array $site,
    ) {}

    /**
     * @return array<string, array{
     *     definition: array<string, mixed>,
     *     default: bool,
     *     site: bool,
     *     override: bool,
     *     source: string,
     *     status: string
     * }>
     */
    public function entries(string $section, string $filter = 'all'): array
    {
        $defaults = $this->definitions($section, $this->defaults);
        $site = $this->definitions($section, $this->site);
        $entries = [];
        foreach (array_replace($defaults, $site) as $key => $definition) {
            $isDefault = array_key_exists($key, $defaults);
            $isSite = array_key_exists($key, $site);
            $entries[(string)$key] = [
                'definition' => $definition,
                'default' => $isDefault,
                'site' => $isSite,
                'override' => $isDefault && $isSite,
                'source' => $isDefault ? ($isSite ? 'pluginSite' : 'plugin') : 'site',
                'status' => $isSite ? ($isDefault ? 'overridden' : 'site') : 'default',
            ];
        }
        if (!in_array($filter, self::FILTERS, true)) {
            $filter = 'all';
        }
        if ($filter === 'all') {
            return $entries;
        }
        return array_filter($entries, static function (array $entry) use ($filter): bool {
            if ($filter === 'site') {
                return $entry['site'];
            }
            if ($filter === 'overrides') {
                return $entry['override'];
            }
            return $entry['default'] && !$entry['site'];
        });
    }

    /** @return array{definition: array<string, mixed>, default: bool, site: bool, override: bool, source: string, status: string}|null */
    public function entry(string $section, string $key): ?array
    {
        return $this->entries($section)[$key] ?? null;
    }

    /** @param array<string, mixed> $config */
    private function definitions(string $section, array $config): array
    {
        $sectionConfig = $config[$section] ?? [];
        if (!is_array($sectionConfig)) {
            return [];
        }
        $definitions = [];
        foreach ($sectionConfig as $key => $definition) {
            if (is_array($definition)) {
                $definitions[(string)$key] = $definition;
            }
        }
        return $definitions;
    }
}
