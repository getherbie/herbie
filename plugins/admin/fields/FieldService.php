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
        'date' => 'Date',
        'datetime' => 'Date and time',
        'checkbox' => 'Checkbox',
        'multitext' => 'Multi text',
        'yaml' => 'YAML',
        'label' => 'Label',
        'pagelayout' => 'Page layout',
        'pagetype' => 'Page type',
        'contenttype' => 'Content type',
        'pageformat' => 'Page format',
        'mediaimage' => 'Media image',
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
        return $this->fields;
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
        if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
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
        return [$key, $field];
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
            default:
                return is_scalar($posted) ? (string)$posted : '';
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
