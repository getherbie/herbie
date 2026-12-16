<?php

declare(strict_types=1);

namespace herbie\plugins\admin\fields;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Page form fields configured under plugins.admin.pageFields (one registry for
 * structural core properties and site-specific custom fields),
 * plugins.admin.pageTypes, plugins.admin.layouts,
 * plugins.admin.contentTypes and plugins.admin.dataSchemas. Field definitions
 * only describe the field itself; which fields a page shows is assigned on
 * the page type definitions (their 'fields' lists) — there is exactly one
 * assignment source, covering custom fields and the optional core fields
 * alike. Core fields are the registry entries whose key is in CORE_FIELDS:
 * fixed key, not deletable; label, group, enabled switch and — except for
 * the mandatory fields title/layout/type, which always show — widget type
 * can be changed. Plugin-declared common fields likewise always show. The
 * layout is not part of field visibility: it stays a presentation concern
 * (segments).
 */
final class FieldService
{
    /** @var array<string, string> */
    public const array PAGE_TYPES = [
        'text' => 'Text',
        'textarea' => 'Textarea',
        'number' => 'Number',
        'email' => 'Email',
        'url' => 'URL',
        'tel' => 'Tel',
        'password' => 'Password',
        'color' => 'Color',
        'range' => 'Range',
        'date' => 'Date',
        'datetime' => 'Date and time',
        'checkbox' => 'Checkbox',
        'togglegroup' => 'Toggle group',
        'multitext' => 'Multi text',
        'yaml' => 'YAML',
        'label' => 'Label',
        'pagelayout' => 'Page layout',
        'pagetype' => 'Page type',
        'contenttype' => 'Content type',
        'pageformat' => 'Page format',
        'mediaimage' => 'Media image',
    ];

    /** Types whose values may be restricted with a `pattern` property. */
    private const array PATTERN_TYPES = ['text', 'textarea', 'email', 'url', 'tel', 'password'];

    /** Types whose values may be restricted with `min`/`max`/`step` properties. */
    private const array NUMBER_TYPES = ['number', 'range'];

    /**
     * Page types whose options come from a fixed source list, mapped to the
     * translation key describing that source.
     *
     * @var array<string, string>
     */
    private const array SOURCE_CONSTRAINT_KEYS = [
        'pagelayout' => 'fieldConstraintLayouts',
        'pagetype' => 'fieldConstraintTypes',
        'contenttype' => 'fieldConstraintContentTypes',
        'pageformat' => 'fieldConstraintFormats',
        'mediaimage' => 'fieldConstraintMedia',
    ];

    /** @var array<int, string> */
    public const array PAGE_GROUPS = ['General', 'Publishing', 'Visibility', 'Media', 'Tags', 'Info', 'Layout'];

    /**
     * Structural core page properties, marked within the single field
     * registry.
     *
     * @var array<int, string>
     */
    public const array CORE_FIELDS = [
        'title', 'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
        'hidden', 'redirect', 'date', 'created', 'modified', 'layout', 'type',
        'format', 'keep_extension', 'content_type', 'twig', 'cached',
        'tags', 'categories', 'authors',
    ];

    /**
     * Core fields that cannot be disabled: they steer the page form itself
     * (title = required identity, layout = rendering/segments, type =
     * field visibility scope).
     *
     * @var array<int, string>
     */
    public const array MANDATORY_FIELDS = ['title', 'layout', 'type'];

    /** @var array<string, mixed> */
    private readonly array $fields;

    /** @var array<string, mixed> */
    private readonly array $pageTypes;

    /** @var list<string> Plugin-declared system fields (shown everywhere). */
    private readonly array $pluginCommonFields;

    private readonly string $configuredDefaultPageType;

    /**
     * All definition sources (plugin defaults, plugin-declared fields and
     * site config) pass through one normalization gate here: stale `scope`
     * properties are dropped, all fields lose any visibility properties
     * (`pageTypes` — assignment lives on the page types), mandatory core
     * fields lose any disabling switch, page type `fields` references are
     * resolved against the registry with the mandatory and plugin-common
     * fields stripped (they always show), and plugin-declared common fields
     * are expanded into every page type.
     *
     * @param array<string, mixed> $fields Unified field registry (core + custom).
     * @param array<string, mixed> $layouts
     * @param array<string, mixed> $data
     * @param array<string, mixed> $pageTypes
     * @param array<string, mixed> $contentTypes
     */
    public function __construct(
        array $fields,
        private readonly array $layouts,
        private readonly array $data,
        private readonly bool $showRawData = false,
        array $pageTypes = [],
        private readonly array $contentTypes = [],
        string $defaultPageType = '',
        array $pluginCommonFields = [],
    ) {
        $this->fields = self::normalizeDefinitions($fields);
        $common = [];
        foreach ($pluginCommonFields as $commonKey) {
            if (is_scalar($commonKey)) {
                $commonKey = trim((string)$commonKey);
                if ($commonKey !== '' && array_key_exists($commonKey, $this->fields)
                    && !self::isCoreKeyName($commonKey) && !in_array($commonKey, $common, true)) {
                    $common[] = $commonKey;
                }
            }
        }
        $this->pluginCommonFields = $common;
        $this->pageTypes = $this->normalizePageTypes($pageTypes);
        $this->configuredDefaultPageType = trim($defaultPageType);
    }

    /**
     * @param array<string, mixed> $pageTypes
     * @return array<string, mixed>
     */
    private function normalizePageTypes(array $pageTypes): array
    {
        $normalized = [];
        foreach ($pageTypes as $value => $definition) {
            if (is_array($definition)) {
                unset($definition['scope']);
                $refs = [];
                foreach (self::stringList($definition['fields'] ?? []) as $ref) {
                    if (array_key_exists($ref, $this->fields) && !self::isMandatoryKeyName($ref)) {
                        $refs[] = $ref;
                    }
                }
                // Plugin-declared common fields (e.g. `no_search`) are
                // system fields: shown on every page type by definition,
                // so they are not part of the per-type assignment.
                $refs = array_values(array_filter(
                    $refs,
                    fn(string $ref): bool => !$this->isPluginCommonField($ref),
                ));
                if ($refs === []) {
                    unset($definition['fields']);
                } else {
                    $definition['fields'] = $refs;
                }
            }
            $normalized[$value] = $definition;
        }
        return $normalized;
    }

    public static function isCoreKeyName(string $key): bool
    {
        return in_array($key, self::CORE_FIELDS, true);
    }

    public function isPluginCommonField(string $key): bool
    {
        return in_array($key, $this->pluginCommonFields, true);
    }

    public function isCoreField(string $key): bool
    {
        return self::isCoreKeyName($key);
    }

    public static function isMandatoryKeyName(string $key): bool
    {
        return in_array($key, self::MANDATORY_FIELDS, true);
    }

    public function isMandatoryField(string $key): bool
    {
        return self::isMandatoryKeyName($key);
    }

    /**
     * Fields that can be assigned to page types via their `fields` lists:
     * the optional core fields and the site-specific custom fields. The
     * mandatory core fields and the plugin-common fields always show and
     * are never part of an assignment.
     *
     * @return array<string, mixed>
     */
    public function assignableFields(): array
    {
        return array_filter(
            $this->fields(),
            fn(mixed $field, string $key): bool => !self::isMandatoryKeyName($key) && !$this->isPluginCommonField($key),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param array<string, mixed> $field */
    public static function isEnabled(array $field): bool
    {
        return ($field['enabled'] ?? true) !== false;
    }

    public function isEnabledField(string $key): bool
    {
        $field = $this->fields()[$key] ?? null;
        return !is_array($field) || self::isEnabled($field);
    }

    /**
     * @param array<string, mixed> $definitions
     * @return array<string, mixed>
     */
    private static function normalizeDefinitions(array $definitions): array
    {
        $normalized = [];
        foreach ($definitions as $key => $field) {
            if (is_array($field)) {
                unset($field['scope']);
                if (self::isCoreKeyName((string)$key)) {
                    unset($field['pageTypes']);
                    if (in_array((string)$key, self::MANDATORY_FIELDS, true)) {
                        unset($field['enabled']);
                    }
                } else {
                    // Visibility of custom fields is assigned on the page
                    // types, not on the field definition; the enabled
                    // switch stays as an independent on/off state.
                    unset($field['pageTypes']);
                    if (($field['enabled'] ?? true) === false) {
                        $field['enabled'] = false;
                    } else {
                        unset($field['enabled']);
                    }
                }
            }
            $normalized[$key] = $field;
        }
        return $normalized;
    }

    /** @return list<string> */
    private static function stringList(mixed $values): array
    {
        $list = [];
        foreach (is_array($values) ? $values : [] as $value) {
            if (is_scalar($value) && trim((string)$value) !== '' && !in_array(trim((string)$value), $list, true)) {
                $list[] = trim((string)$value);
            }
        }
        return $list;
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        // `sort` is managed through reordering and materialized on save; it
        // must never become a visible page form field. A stored value is
        // preserved as an unconfigured (hidden) value instead.
        $fields = $this->fields;
        unset($fields['sort']);
        return $fields;
    }

    /** @return array<string, mixed> */
    public function layouts(): array
    {
        return $this->layouts;
    }

    /** @return array<string, mixed> */
    public function pageTypes(): array
    {
        return $this->pageTypes;
    }

    /** Registry entries that are core fields. @return array<string, mixed> */
    public function coreFields(): array
    {
        return array_filter(
            $this->fields(),
            static fn(mixed $field, string $key): bool => self::isCoreKeyName($key),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array<string, mixed> */
    public function allFields(): array
    {
        return $this->fields();
    }

    /**
     * Page type used for pages without a `type` value: the configured
     * default, then `page`, then the first configured type.
     */
    public function defaultPageType(): string
    {
        $configured = $this->configuredDefaultPageType;
        if ($configured !== '' && array_key_exists($configured, $this->pageTypes)) {
            return $configured;
        }
        if (array_key_exists('page', $this->pageTypes)) {
            return 'page';
        }
        $first = array_key_first($this->pageTypes);
        return $first === null ? '' : (string)$first;
    }

    /**
     * Where an assignable field is used: its enabled state and the page
     * types whose `fields` list contains it. Plugin-common fields report
     * every page type; mandatory fields are never assigned (they always
     * show) and therefore report none.
     *
     * @return array{enabled: bool, pageTypes: list<string>}
     */
    public function fieldUsage(string $key): array
    {
        $field = $this->fields()[$key] ?? null;
        $assigned = [];
        foreach ($this->pageTypes as $value => $definition) {
            if (is_array($definition) && in_array($key, self::stringList($definition['fields'] ?? []), true)) {
                $assigned[] = (string)$value;
            }
        }
        if ($this->isPluginCommonField($key)) {
            $assigned = array_map(static fn(mixed $value): string => (string)$value, array_keys($this->pageTypes));
        }
        return [
            'enabled' => !is_array($field) || self::isEnabled($field),
            'pageTypes' => $assigned,
        ];
    }

    /**
     * Field keys assigned to the effective page type (an empty or unmanaged
     * type resolves to the default page type).
     *
     * @return list<string>
     */
    public function pageTypeFieldKeys(?string $pageType): array
    {
        $type = trim((string)$pageType);
        if ($type === '' || !array_key_exists($type, $this->pageTypes)) {
            $type = $this->defaultPageType();
        }
        $definition = $this->pageTypes[$type] ?? null;
        return is_array($definition) ? self::stringList($definition['fields'] ?? []) : [];
    }

    /**
     * All fields visible on a page of the given type: the mandatory core
     * fields and the plugin-common fields (always, unless disabled), the
     * assignable fields assigned to the effective page type, and any
     * assignable field that has a non-empty value in $data. The last clause is an
     * invariant, not a migration aid: no stored value is ever invisible
     * or uneditable in the page form. (An empty submitted value does not
     * count: it would resurrect a field the user just switched away from
     * via the type preview.) Disabled fields never appear (their type
     * assignment is kept); disabled fields keep their stored values
     * preserved separately by the page form.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function fieldsFor(?string $pageType, array $data = []): array
    {
        $assigned = array_flip($this->pageTypeFieldKeys($pageType));
        $visible = [];
        foreach ($this->fields() as $key => $field) {
            if (is_array($field) && !self::isEnabled($field)) {
                continue;
            }
            if (self::isMandatoryKeyName((string)$key) || $this->isPluginCommonField((string)$key)) {
                $visible[$key] = $field;
                continue;
            }
            $hasValue = array_key_exists($key, $data)
                && $data[$key] !== null && $data[$key] !== '' && $data[$key] !== [];
            if (isset($assigned[$key]) || $hasValue) {
                $visible[$key] = $field;
            }
        }
        return $visible;
    }

    /** @return list<string> Translation keys describing the constraints a type supports. */
    public static function typeConstraintKeys(string $type): array
    {
        $keys = [];
        if (in_array($type, self::PATTERN_TYPES, true)) {
            $keys[] = 'fieldConstraintPattern';
        }
        if (in_array($type, self::NUMBER_TYPES, true)) {
            $keys[] = 'fieldConstraintRange';
        }
        if ($type === 'togglegroup') {
            $keys[] = 'fieldConstraintOptions';
        }
        if (isset(self::SOURCE_CONSTRAINT_KEYS[$type])) {
            $keys[] = self::SOURCE_CONSTRAINT_KEYS[$type];
        }

        return $keys;
    }

    /** @return array<string, array{label: string, constraints: list<string>}> */
    public function pageTypeCatalog(): array
    {
        $catalog = [];
        foreach (self::PAGE_TYPES as $type => $label) {
            $catalog[$type] = ['label' => $label, 'constraints' => self::typeConstraintKeys($type)];
        }

        return $catalog;
    }

    /** @return array<string, mixed> */
    public function contentTypes(): array
    {
        return $this->contentTypes;
    }

    public function showRawData(): bool
    {
        return $this->showRawData;
    }

    /**
     * Validates one generic page field definition.
     *
     * @param array<string, mixed> $row
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pageField(array $row): array
    {
        $key = trim((string)($row['key'] ?? ''));
        if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || $key === 'sort') {
            // `sort` never becomes a visible page form field (s. fields()).
            throw new InvalidArgumentException('Invalid field key.');
        }
        if (self::isCoreKeyName($key)) {
            // Structural core properties are not custom fields and cannot
            // be created, removed or scoped through the custom registry.
            throw new InvalidArgumentException('Core fields are managed separately.');
        }
        $type = (string)($row['type'] ?? 'text');
        if (!array_key_exists($type, self::PAGE_TYPES)) {
            throw new InvalidArgumentException('Invalid field type.');
        }
        $field = [
            'label' => trim((string)($row['label'] ?? '')) ?: $key,
            'type' => $type,
        ];
        foreach (['group', 'placeholder', 'hint'] as $property) {
            $value = trim((string)($row[$property] ?? ''));
            if ($value !== '') {
                $field[$property] = $value;
            }
        }
        $group = (string)($field['group'] ?? '');
        if ($group !== '' && !in_array($group, self::PAGE_GROUPS, true)) {
            throw new InvalidArgumentException('Invalid field group.');
        }
        if (array_key_exists('enabled_present', $row) && empty($row['enabled'])) {
            $field['enabled'] = false;
        }
        return [$key, $field + self::fieldConstraints($row, $type)];
    }

    /**
     * Validates an edited core field definition. The key is structural and
     * preserved; label, group, enabled switch and — except for the
     * mandatory fields, whose widget types steer the page form itself —
     * the widget type can be changed here (partial site overrides merged
     * over the plugin defaults by the config layer). Mandatory fields
     * (title/layout/type) always stay enabled and keep their widget type.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $existing Effective definition (defaults merged with site overrides).
     * @return array<string, mixed>
     */
    public function coreField(string $key, array $row, array $existing): array
    {
        $field = $existing;
        $field['label'] = trim((string)($row['label'] ?? '')) ?: (string)($existing['label'] ?? '');
        if (!in_array($key, self::MANDATORY_FIELDS, true)) {
            $type = trim((string)($row['type'] ?? ($existing['type'] ?? 'text')));
            if (!array_key_exists($type, self::PAGE_TYPES)) {
                throw new InvalidArgumentException('Invalid field type.');
            }
            $field['type'] = $type;
        }
        $group = trim((string)($row['group'] ?? ''));
        if ($group !== '' && !in_array($group, self::PAGE_GROUPS, true)) {
            throw new InvalidArgumentException('Invalid field group.');
        }
        if ($group === '') {
            unset($field['group']);
        } else {
            $field['group'] = $group;
        }
        unset($field['scope'], $field['pageTypes']);
        $enabled = !array_key_exists('enabled_present', $row) || !empty($row['enabled']);
        if (!$enabled && !in_array($key, self::MANDATORY_FIELDS, true)) {
            $field['enabled'] = false;
        } else {
            unset($field['enabled']);
        }
        return $field;
    }

    /**
     * Validates the optional `min`/`max`/`step` (number, range) and
     * `pattern` (text-like types) properties of a field definition and
     * returns them in storage form. Properties that do not apply to the
     * type are ignored; absent properties stay absent.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function fieldConstraints(array $row, string $type): array
    {
        $constraints = [];
        if (in_array($type, self::NUMBER_TYPES, true)) {
            $numbers = [];
            foreach (['min', 'max', 'step'] as $property) {
                $value = $row[$property] ?? null;
                if ($value === null || (is_string($value) && trim($value) === '')) {
                    continue;
                }
                if (!is_numeric($value)) {
                    throw new InvalidArgumentException('Invalid field constraints.');
                }
                $numbers[$property] = $value + 0;
            }
            if (isset($numbers['step']) && $numbers['step'] <= 0) {
                throw new InvalidArgumentException('Invalid field constraints.');
            }
            if (isset($numbers['min'], $numbers['max']) && $numbers['min'] > $numbers['max']) {
                throw new InvalidArgumentException('Invalid field constraints.');
            }
            $constraints += $numbers;
        }
        if (in_array($type, self::PATTERN_TYPES, true)) {
            $pattern = trim((string)($row['pattern'] ?? ''));
            if ($pattern !== '') {
                if (@preg_match(self::patternRegex($pattern), '') === false) {
                    throw new InvalidArgumentException('Invalid field constraints.');
                }
                $constraints['pattern'] = $pattern;
            }
        }
        return $constraints;
    }

    private static function patternRegex(string $pattern): string
    {
        return '~^(?:' . $pattern . ')$~D';
    }

    /** @return array<string, string> */
    public function segmentLabels(string $layout): array
    {
        $segments = $this->layoutDefinition($layout)['segments'] ?? [];
        $labels = [];
        foreach (is_array($segments) ? $segments : [] as $name => $label) {
            $key = (string)$name === '' ? 'default' : (string)$name;
            $labels[$key] = is_scalar($label) ? (string)$label : $key;
        }
        return $labels === [] ? ['default' => 'Content'] : $labels;
    }

    /** @return array<string, mixed> */
    private function layoutDefinition(string $layout): array
    {
        if (isset($this->layouts[$layout]) && is_array($this->layouts[$layout])) {
            return $this->layouts[$layout];
        }
        $name = pathinfo($layout, PATHINFO_FILENAME);
        foreach ($this->layouts as $key => $definition) {
            if (is_array($definition) && pathinfo((string)$key, PATHINFO_FILENAME) === $name) {
                return $definition;
            }
        }
        return [];
    }

    /** @return array<string, mixed> */
    public function dataFields(string $fileName): array
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $config = $this->data[$name]['config'] ?? [];
        return is_array($config) ? $config : [];
    }

    /**
     * Adds the option lists needed by the Twig macros.
     *
     * @param array<string, mixed> $fields
     * @param array<int, string> $mediaImages
     * @return array<string, array<string, mixed>>
     */
    public function withItems(array $fields, array $mediaImages = []): array
    {
        $resolved = [];
        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $field['resolvedItems'] = $this->items((string)($field['type'] ?? 'text'), $mediaImages);
            $resolved[(string)$key] = $field;
        }
        return $resolved;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function emptyValues(array $fields): array
    {
        $values = [];
        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $values[$key] = match ((string)($field['type'] ?? 'text')) {
                'checkbox' => false,
                'checkboxlist', 'multitext', 'matrix' => [],
                default => '',
            };
        }
        return $values;
    }

    /**
     * Converts stored values to form values, e.g. YAML timestamps to date or datetime strings.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function displayValues(array $fields, array $values): array
    {
        foreach ($fields as $key => $field) {
            if (!is_array($field) || !array_key_exists($key, $values)) {
                continue;
            }
            $type = (string)($field['type'] ?? '');
            if ($type === 'date') {
                $values[$key] = $this->displayDate($values[$key]);
            } elseif ($type === 'datetime') {
                $values[$key] = $this->displayDateTime($values[$key]);
            } elseif ($type === 'number') {
                $values[$key] = $this->displayNumber($values[$key], $field, false);
            } elseif ($type === 'range') {
                $values[$key] = $this->displayRange($values[$key], $field);
            } elseif ($type === 'color') {
                $values[$key] = $this->normalizeColor(is_scalar($values[$key]) ? trim((string)$values[$key]) : '') ?? '#000000';
            } elseif (in_array($type, ['email', 'url', 'tel'], true)) {
                $values[$key] = is_scalar($values[$key]) ? trim((string)$values[$key]) : '';
            }
        }
        return $values;
    }

    /**
     * Converts posted form values to their configured types.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $posted
     * @return array<string, mixed>
     */
    public function values(array $fields, array $posted): array
    {
        $values = [];
        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $values[$key] = $this->value((string)($field['type'] ?? 'text'), $posted[$key] ?? null, $field, (string)$key);
        }
        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function items(string $type, array $mediaImages): array
    {
        if ($type === 'pagelayout') {
            $items = ['' => '[Default]'];
            foreach (array_keys($this->layouts) as $layout) {
                $name = pathinfo((string)$layout, PATHINFO_FILENAME);
                $items[$name] = $name;
            }
            return $items;
        }
        if ($type === 'pagetype') {
            $items = ['' => '[Default]'];
            foreach ($this->pageTypes as $value => $definition) {
                $label = is_array($definition) ? ($definition['label'] ?? $value) : $definition;
                $items[(string)$value] = is_scalar($label) ? (string)$label : (string)$value;
            }
            return $items;
        }
        if ($type === 'contenttype') {
            $items = ['' => '[Default]'];
            foreach ($this->contentTypes as $value => $definition) {
                $label = is_array($definition) ? ($definition['label'] ?? $value) : $definition;
                $items[(string)$value] = is_scalar($label) ? (string)$label : (string)$value;
            }
            return $items;
        }
        if ($type === 'pageformat') {
            return [
                '' => '[Default]',
                'markdown' => 'Markdown',
                'rst' => 'reStructuredText',
                'textile' => 'Textile',
                'raw' => 'Raw',
            ];
        }
        if ($type === 'mediaimage') {
            $items = ['' => ''];
            foreach ($mediaImages as $image) {
                $items[$image] = $image;
            }
            return $items;
        }
        return [];
    }

    private function value(string $type, mixed $posted, array $field, string $key): mixed
    {
        switch ($type) {
            case 'checkbox':
                return $posted !== null && $posted !== '' && $posted !== false && $posted !== '0';
            case 'checkboxlist':
                return $this->checkboxList($posted, $field, $key);
            case 'radiolist':
            case 'dropdownlist':
            case 'togglegroup':
            case 'pagelayout':
            case 'pagetype':
            case 'contenttype':
            case 'pageformat':
            case 'mediaimage':
                return $this->selection($posted, $field, $key);
            case 'multitext':
                return $this->textList($posted);
            case 'matrix':
                return $this->matrix($posted, $field, $key);
            case 'yaml':
                return $this->yaml($posted, $key);
            case 'label':
                return $this->decode($posted);
            case 'date':
                return $this->dateValue($posted, $key);
            case 'datetime':
                return $this->datetimeValue($posted, $key);
            case 'number':
                return $this->numberValue($posted, $field, $key);
            case 'range':
                return $this->numberValue($posted, $field, $key, true);
            case 'email':
                return $this->emailValue($posted, $field, $key);
            case 'url':
                return $this->urlValue($posted, $field, $key);
            case 'tel':
                return $this->telValue($posted, $field, $key);
            case 'password':
                return $this->patternValue(is_scalar($posted) ? (string)$posted : '', $field, $key);
            case 'color':
                return $this->colorValue($posted, $key);
            case 'textarea':
                return $this->patternValue(is_scalar($posted) ? (string)$posted : '', $field, $key);
            default:
                return $this->patternValue(is_scalar($posted) ? (string)$posted : '', $field, $key);
        }
    }

    /** @return array<int, string> */
    private function checkboxList(mixed $posted, array $field, string $key): array
    {
        $items = is_array($field['items'] ?? null) && $field['items'] !== []
            ? $field['items']
            : (is_array($field['resolvedItems'] ?? null) ? $field['resolvedItems'] : []);
        $values = [];
        foreach ($this->arrayValue($posted) as $value) {
            $value = is_scalar($value) ? (string)$value : '';
            if ($value !== '' && array_key_exists($value, $items) && !in_array($value, $values, true)) {
                $values[] = $value;
            }
        }
        return $values;
    }

    private function selection(mixed $posted, array $field, string $key): string
    {
        $value = is_scalar($posted) ? (string)$posted : '';
        if ($value === '') {
            return '';
        }
        $items = is_array($field['items'] ?? null) && $field['items'] !== []
            ? $field['items']
            : (is_array($field['resolvedItems'] ?? null) ? $field['resolvedItems'] : []);
        if (!array_key_exists($value, $items)) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $value;
    }

    /** @return array<int, string> */
    private function textList(mixed $posted): array
    {
        $values = [];
        foreach ($this->arrayValue($posted) as $value) {
            if (is_scalar($value) && trim((string)$value) !== '') {
                $values[] = (string)$value;
            }
        }
        return $values;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function matrix(mixed $posted, array $field, string $key): array
    {
        $columns = is_array($field['config'] ?? null) ? $field['config'] : [];
        $rows = [];
        foreach ($this->arrayValue($posted) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $converted = $this->values($this->withItems($columns), $row);
            $converted = array_filter($converted, static fn(mixed $value): bool => $value !== '' && $value !== [] && $value !== false);
            if ($converted !== []) {
                $rows[] = $converted;
            }
        }
        return $rows;
    }

    private function displayDate(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_int($value)) {
            return gmdate('Y-m-d', $value);
        }
        $value = is_scalar($value) ? trim((string)$value) : '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    private function dateValue(mixed $posted, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        if ($value === '') {
            return '';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $value;
    }

    private function displayDateTime(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d\TH:i');
        }
        if (is_int($value)) {
            return gmdate('Y-m-d\TH:i', $value);
        }
        $value = is_scalar($value) ? trim((string)$value) : '';
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value . 'T00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(?:[+-]\d{2}:\d{2}|Z)?$/', $value) !== 1) {
            return '';
        }
        try {
            return (new DateTimeImmutable($value))->format('Y-m-d\TH:i');
        } catch (Throwable) {
            return '';
        }
    }

    private function datetimeValue(mixed $posted, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $value .= 'T00:00';
        }
        foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(substr($format, 1)) === $value) {
                return $date->format('Y-m-d\TH:i');
            }
        }
        throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
    }

    private function numberValue(mixed $posted, array $field, string $key, bool $isRange = false): int|float|string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        if ($value === '') {
            return '';
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        $number = $value + 0;
        $min = $isRange ? ($this->numberProp($field, 'min') ?? 0.0) : $this->numberProp($field, 'min');
        $max = $isRange ? ($this->numberProp($field, 'max') ?? 100.0) : $this->numberProp($field, 'max');
        if (($min !== null && $number < $min) || ($max !== null && $number > $max)) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        $step = $this->numberProp($field, 'step');
        if ($step !== null && $step > 0) {
            $quotient = ($number - ($min ?? 0.0)) / $step;
            if (abs($quotient - round($quotient)) > 1e-9) {
                throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
            }
        }
        return $number;
    }

    private function emailValue(mixed $posted, array $field, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $this->patternValue($value, $field, $key);
    }

    private function urlValue(mixed $posted, array $field, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        // Absolute URLs pass filter_var; site-internal absolute paths
        // ("/contact") are accepted as well.
        $valid = $value === ''
            || filter_var($value, FILTER_VALIDATE_URL) !== false
            || (str_starts_with($value, '/') && preg_match('/[\s\x00-\x1F\x7F]/', $value) !== 1);
        if (!$valid) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $this->patternValue($value, $field, $key);
    }

    private function telValue(mixed $posted, array $field, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        $digits = preg_replace('/\D/', '', $value) ?? '';
        $valid = $value === ''
            || (strlen($digits) >= 3 && preg_match('/^\+?[0-9\s\-()\/\.]+$/', $value) === 1);
        if (!$valid) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $this->patternValue($value, $field, $key);
    }

    private function colorValue(mixed $posted, string $key): string
    {
        $value = is_scalar($posted) ? trim((string)$posted) : '';
        $color = $this->normalizeColor($value);
        if ($value !== '' && $color === null) {
            throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
        }
        return $color ?? '';
    }

    private function normalizeColor(string $value): ?string
    {
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $value, $matches) === 1) {
            return '#' . strtolower($matches[1]);
        }
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $value, $matches) === 1) {
            return '#' . strtolower($matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3]);
        }
        return null;
    }

    private function patternValue(string $value, array $field, string $key): string
    {
        $pattern = $field['pattern'] ?? null;
        if ($value !== '' && is_string($pattern) && $pattern !== '') {
            $result = @preg_match(self::patternRegex($pattern), $value);
            if ($result !== 1) {
                throw new InvalidArgumentException(sprintf('Invalid value for field "%s".', $key));
            }
        }
        return $value;
    }

    /** @param array<string, mixed> $field */
    private function numberProp(array $field, string $property): ?float
    {
        $value = $field[$property] ?? null;
        return is_numeric($value) ? (float)$value : null;
    }

    /** @param array<string, mixed> $field */
    private function displayRange(mixed $value, array $field): string
    {
        $displayed = $this->displayNumber($value, $field, true);
        if ($displayed !== '') {
            return $displayed;
        }
        // An empty range is shown at its midpoint (the browser default),
        // snapped to the configured step grid.
        $min = $this->numberProp($field, 'min') ?? 0.0;
        $max = $this->numberProp($field, 'max') ?? 100.0;
        $step = $this->numberProp($field, 'step');
        $step = $step !== null && $step > 0 ? $step : 1.0;
        $number = $min + round((($min + $max) / 2 - $min) / $step) * $step;
        $number = max($min, min($max, $number));
        if ($number === floor($number)) {
            $number = (int)$number;
        }
        return (string)$number;
    }

    /** @param array<string, mixed> $field */
    private function displayNumber(mixed $value, array $field, bool $isRange): string
    {
        if (is_bool($value) || !is_scalar($value)) {
            return '';
        }
        $value = trim((string)$value);
        if ($value === '' || !is_numeric($value)) {
            return '';
        }
        $number = $value + 0;
        if ($isRange) {
            $min = $this->numberProp($field, 'min') ?? 0.0;
            $max = $this->numberProp($field, 'max') ?? 100.0;
            $number = max($min, min($max, (float)$number));
            if (is_int($number) || $number === floor($number)) {
                $number = (int)$number;
            }
        }
        return (string)$number;
    }

    private function yaml(mixed $posted, string $key): mixed
    {
        $yaml = is_scalar($posted) ? (string)$posted : '';
        if (trim($yaml) === '') {
            return null;
        }
        try {
            return Yaml::parse($yaml);
        } catch (Throwable) {
            throw new InvalidArgumentException(sprintf('Invalid YAML value for field "%s".', $key));
        }
    }

    /** @return array<int, mixed> */
    private function arrayValue(mixed $posted): array
    {
        return is_array($posted) ? array_values($posted) : [];
    }

    private function decode(mixed $posted): mixed
    {
        $json = is_scalar($posted) ? (string)$posted : '';
        if ($json === '') {
            return null;
        }
        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $json;
        }
    }
}
