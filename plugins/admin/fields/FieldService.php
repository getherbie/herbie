<?php

declare(strict_types=1);

namespace herbie\plugins\admin\fields;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Typed form fields configured under plugins.admin.fields/layouts/types/contentTypes/data.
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
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $layouts
     * @param array<string, mixed> $data
     * @param array<string, mixed> $types
     * @param array<string, mixed> $contentTypes
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $layouts,
        private readonly array $data,
        private readonly bool $showRawData = false,
        private readonly array $types = [],
        private readonly array $contentTypes = [],
    ) {}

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
    public function types(): array
    {
        return $this->types;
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
        return [$key, $field + self::fieldConstraints($row, $type)];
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
            foreach ($this->types as $value => $definition) {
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
