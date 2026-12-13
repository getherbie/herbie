<?php

declare(strict_types=1);

namespace herbie\plugins\admin\contenttypes;

use InvalidArgumentException;

/**
 * Validates content type definitions.
 */
final class ContentTypeService
{
    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: array{label: string}}
     */
    public function type(array $row): array
    {
        $value = trim((string)($row['value'] ?? ''));
        $label = trim((string)($row['label'] ?? ''));
        if (
            preg_match('~^[a-z][a-z0-9!#$&^_.+-]*/[a-z0-9!#$&^_.+-]+$~', $value) !== 1
            || $label === ''
        ) {
            throw new InvalidArgumentException('Invalid content type.');
        }
        return [$value, ['label' => $label]];
    }
}
