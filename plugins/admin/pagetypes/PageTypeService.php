<?php

declare(strict_types=1);

namespace herbie\plugins\admin\pagetypes;

use InvalidArgumentException;

/**
 * Validates page type definitions.
 */
final class PageTypeService
{
    /**
     * @param array<string, mixed> $row
     * @param list<string>|null $availableFields Assignable field keys (the
     *        optional core fields and the custom fields) a type may
     *        reference under 'fields'; null skips the reference check.
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function type(array $row, ?array $availableFields = null): array
    {
        $value = trim((string)($row['value'] ?? ''));
        $label = trim((string)($row['label'] ?? ''));
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $value) !== 1 || $label === '') {
            throw new InvalidArgumentException('Invalid page type.');
        }
        $refs = [];
        $rawRefs = $row['fields'] ?? [];
        foreach (is_array($rawRefs) ? $rawRefs : [$rawRefs] as $ref) {
            if (!is_scalar($ref)) {
                throw new InvalidArgumentException('Invalid page type fields.');
            }
            $ref = trim((string)$ref);
            if ($ref === '') {
                continue;
            }
            if ($availableFields !== null && !in_array($ref, $availableFields, true)) {
                throw new InvalidArgumentException('Invalid page type fields.');
            }
            if (!in_array($ref, $refs, true)) {
                $refs[] = $ref;
            }
        }
        $definition = ['label' => $label];
        if ($refs !== []) {
            $definition['fields'] = $refs;
        }
        return [$value, $definition];
    }
}
