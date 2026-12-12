<?php

declare(strict_types=1);

namespace herbie\plugins\admin\types;

use InvalidArgumentException;

/**
 * Validates page type definitions.
 */
final class PageTypeService
{
    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: array{label: string}}
     */
    public function type(array $row): array
    {
        $value = trim((string)($row['value'] ?? ''));
        $label = trim((string)($row['label'] ?? ''));
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $value) !== 1 || $label === '') {
            throw new InvalidArgumentException('Invalid page type.');
        }
        return [$value, ['label' => $label]];
    }
}
