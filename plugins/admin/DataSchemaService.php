<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\Alias;
use InvalidArgumentException;
use RuntimeException;

/**
 * Defines data record schemas in site/config/main.php.
 */
final class DataSchemaService
{
    private const array TYPES = [
        'text' => 'Text',
        'textarea' => 'Textarea',
        'date' => 'Date',
        'checkbox' => 'Checkbox',
        'multitext' => 'Multi text',
        'yaml' => 'YAML',
        'label' => 'Label',
        'dropdownlist' => 'Dropdown',
        'radiolist' => 'Radio list',
        'checkboxlist' => 'Checkbox list',
        'matrix' => 'Matrix',
    ];

    private const array SELECTION_TYPES = ['dropdownlist', 'radiolist', 'checkboxlist'];

    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;

    /** @param array<string, array<string, mixed>> $roles */
    public function __construct(private readonly Alias $alias, array $roles = [])
    {
        $this->roles = $roles === [] ? RoleService::defaults()['roles'] : RoleService::normalize($roles);
    }

    /** @return array<string, string> */
    public function types(): array
    {
        return self::TYPES;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    public function schema(array $rows): array
    {
        $schema = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = trim((string)($row['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                throw new InvalidArgumentException('Invalid field key.');
            }
            if (array_key_exists($key, $schema)) {
                throw new InvalidArgumentException('Duplicate field key.');
            }
            $type = (string)($row['type'] ?? 'text');
            if (!array_key_exists($type, self::TYPES)) {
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
            if (in_array($type, self::SELECTION_TYPES, true)) {
                $field['items'] = $this->map((string)($row['items'] ?? ''), 'Invalid field options.');
            }
            if ($type === 'matrix') {
                $columns = [];
                foreach ($this->map((string)($row['config'] ?? ''), 'Invalid matrix fields.') as $column => $columnType) {
                    if (!array_key_exists($columnType, self::TYPES)) {
                        throw new InvalidArgumentException('Invalid matrix fields.');
                    }
                    $columns[$column] = ['type' => $columnType];
                }
                $field['config'] = $columns;
            }
            $schema[$key] = $field;
        }
        if ($schema === []) {
            throw new InvalidArgumentException('Data schema is empty.');
        }
        return $schema;
    }

    /** @return array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string}> */
    public function users(): array
    {
        $users = [];
        foreach ($this->sectionEntries('users') as $username => $value) {
            $user = UserService::user($value, $this->roles);
            if ($user !== null) {
                $users[(string)$username] = $user;
            }
        }
        return $users;
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user */
    public function saveUser(string $username, array $user): void
    {
        UserService::validateUsername($username);
        $this->validateUser($user);
        $this->saveSectionEntry('users', $username, $user, 'User already exists.');
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user */
    public function updateUser(string $username, array $user): bool
    {
        UserService::validateUsername($username);
        $this->validateUser($user);
        return $this->updateSectionEntry('users', $username, $user);
    }

    public function removeUser(string $username): bool
    {
        return $this->removeSectionEntry('users', $username);
    }

    public function savePasswordHash(string $username, string $hash): void
    {
        UserService::validateUsername($username);
        if (!UserService::isValidPasswordHash($hash)) {
            throw new InvalidArgumentException('Invalid password hash.');
        }
        $users = $this->users();
        if (!isset($users[$username])) {
            throw new RuntimeException('User not found.');
        }
        $user = $users[$username];
        $user['password'] = $hash;
        if (!$this->updateUser($username, $user)) {
            throw new RuntimeException('Site config could not be written.');
        }
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user */
    private function validateUser(array $user): void
    {
        UserService::normalizeRole($user['role'] ?? '', $this->roles);
        if (UserService::user($user, $this->roles) === null) {
            throw new InvalidArgumentException('Invalid password hash.');
        }
        $language = (string)($user['language'] ?? '');
        if ($language !== '' && !Languages::isSupported($language)) {
            throw new InvalidArgumentException('Unsupported language.');
        }
    }

    /** @return array<string, array<string, mixed>> */
    public function pageFields(): array
    {
        return $this->sectionEntries('fields');
    }

    /** @return array<string, array<string, mixed>> */
    public function layouts(): array
    {
        return $this->sectionEntries('layouts');
    }

    /** @return array<string, array<string, mixed>> */
    public function pageTypes(): array
    {
        return $this->sectionEntries('types');
    }

    /** @return array<string, array<string, mixed>> */
    public function contentTypes(): array
    {
        return $this->sectionEntries('contentTypes');
    }

    /** @param array<string, mixed> $field */
    public function savePageField(string $key, array $field): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
            throw new InvalidArgumentException('Invalid field key.');
        }
        $this->saveSectionEntry('fields', $key, $field, 'Duplicate field key.');
    }

    /** @param array<string, mixed> $layout */
    public function saveLayout(string $file, array $layout): void
    {
        $this->saveSectionEntry('layouts', $file, $layout, 'Layout already exists.');
    }

    /** @param array{label: string} $type */
    public function savePageType(string $value, array $type): void
    {
        $this->saveSectionEntry('types', $value, $type, 'Page type already exists.');
    }

    /** @param array{label: string} $contentType */
    public function saveContentType(string $value, array $contentType): void
    {
        $this->saveSectionEntry('contentTypes', $value, $contentType, 'Content type already exists.');
    }

    /** @param array<string, mixed> $field */
    public function updatePageField(string $key, array $field): bool
    {
        return $this->updateSectionEntry('fields', $key, $field);
    }

    /** @param array<string, mixed> $layout */
    public function updateLayout(string $file, array $layout): bool
    {
        return $this->updateSectionEntry('layouts', $file, $layout);
    }

    /** @param array{label: string} $type */
    public function updatePageType(string $value, array $type): bool
    {
        return $this->updateSectionEntry('types', $value, $type);
    }

    /** @param array{label: string} $contentType */
    public function updateContentType(string $value, array $contentType): bool
    {
        return $this->updateSectionEntry('contentTypes', $value, $contentType);
    }

    public function removePageField(string $key): bool
    {
        return $this->removeSectionEntry('fields', $key);
    }

    public function removeLayout(string $file): bool
    {
        return $this->removeSectionEntry('layouts', $file);
    }

    public function removePageType(string $value): bool
    {
        return $this->removeSectionEntry('types', $value);
    }

    public function removeContentType(string $value): bool
    {
        return $this->removeSectionEntry('contentTypes', $value);
    }

    /** @return array<string, array<string, mixed>> */
    private function sectionEntries(string $section): array
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return [];
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->findArray($source, $section, $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return [];
        }
        $literal = substr($source, $entries['open'], $entries['end'] - $entries['open'] + 1);
        $tmp = @tempnam(sys_get_temp_dir(), 'herbie-section-');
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

    /**
     * @param array<string, mixed> $value
     */
    private function saveSectionEntry(string $section, string $key, array $value, string $duplicateMessage): void
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            throw new RuntimeException('Site config not found.');
        }
        $source = (string)file_get_contents($path);
        $plugins = $this->findArray($source, 'plugins');
        try {
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            try {
                $entries = $this->findArray($source, $section, $admin['open'], $admin['end']);
                if ($this->findKey($source, $entries, $key) !== null) {
                    throw new InvalidArgumentException($duplicateMessage);
                }
                $updated = $this->insertEntry($source, $entries, $key, $value);
            } catch (RuntimeException) {
                $updated = $this->insertEntry($source, $admin, $section, [$key => $value]);
            }
        } catch (RuntimeException) {
            $updated = $this->insertEntry($source, $plugins, 'admin', [$section => [$key => $value]]);
        }
        $this->writeFile($path, $updated);
    }

    /** @param array<string, mixed> $value */
    private function updateSectionEntry(string $section, string $key, array $value): bool
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return false;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->findArray($source, $section, $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->replaceEntry($source, $entries, $key, $value);
        if ($updated === null) {
            return false;
        }
        $this->writeFile($path, $updated);
        return true;
    }

    private function removeSectionEntry(string $section, string $key): bool
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return false;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->findArray($source, $section, $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->removeEntry($source, $entries, $key);
        if ($updated === null) {
            return false;
        }
        $this->writeFile($path, $updated);
        return true;
    }

    /** @param array<string, mixed> $schema */
    public function save(string $fileName, array $schema): void
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            throw new RuntimeException('Site config not found.');
        }
        $source = (string)file_get_contents($path);

        $plugins = $this->findArray($source, 'plugins');
        try {
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            try {
                $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
                $section = substr($source, $data['open'], $data['end'] - $data['open']);
                if (preg_match('~[\'"]' . preg_quote($name, '~') . '[\'"]\s*=>~', $section) === 1) {
                    throw new InvalidArgumentException('Data schema already exists.');
                }
                $updated = $this->insertEntry($source, $data, $name, ['config' => $schema]);
            } catch (RuntimeException) {
                $updated = $this->insertEntry($source, $admin, 'data', [$name => ['config' => $schema]]);
            }
        } catch (RuntimeException) {
            $updated = $this->insertEntry(
                $source,
                $plugins,
                'admin',
                ['data' => [$name => ['config' => $schema]]],
            );
        }
        $this->writeFile($path, $updated);
    }

    /**
     * Renames a schema entry when its data file is renamed.
     * Returns false when no schema entry exists for the old name.
     */
    public function renameSchema(string $fileName, string $newFileName): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $newName = pathinfo($newFileName, PATHINFO_FILENAME);
        if ($name === $newName) {
            return false;
        }
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return false;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $offset = $this->findKey($source, $data, $name);
        if ($offset === null) {
            return false;
        }
        $arrow = strpos($source, '=>', $offset);
        if ($arrow === false || $arrow > $data['end']) {
            return false;
        }
        $keyEnd = $offset + strlen(rtrim(substr($source, $offset, $arrow - $offset)));
        $updated = substr($source, 0, $offset) . $this->export($newName) . substr($source, $keyEnd);
        $this->writeFile($path, $updated);
        return true;
    }

    /** Removes a stale schema entry whose data file no longer exists. */
    public function remove(string $fileName): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return false;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->removeEntry($source, $data, $name);
        if ($updated === null) {
            return false;
        }
        $this->writeFile($path, $updated);
        return true;
    }

    /** @return array<string, array<string, mixed>>|null */
    public function schemaFor(string $fileName): ?array
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return null;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return null;
        }
        $pattern = '~[\'"]' . preg_quote($name, '~') . '[\'"]\s*=>~';
        if (preg_match($pattern, $source, $match, PREG_OFFSET_CAPTURE, $data['open']) !== 1
            || $match[0][1] >= $data['end']
        ) {
            return null;
        }
        $open = strpos($source, '[', $match[0][1]);
        if ($open === false || $open >= $data['end']) {
            return null;
        }
        $entry = substr($source, $open, $this->arrayEnd($source, $open) - $open + 1);

        // A temporary file avoids a stale opcache entry for the site config.
        $tmp = @tempnam(sys_get_temp_dir(), 'herbie-schema-');
        if ($tmp === false || @file_put_contents($tmp, '<?php return ' . $entry . ';') === false) {
            return null;
        }
        try {
            $value = require $tmp;
        } finally {
            @unlink($tmp);
        }
        $schema = is_array($value) ? ($value['config'] ?? null) : null;
        return is_array($schema) ? $schema : null;
    }

    /** @param array<string, array<string, mixed>> $schema */
    public function update(string $fileName, array $schema): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return false;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->replaceEntry($source, $data, $name, ['config' => $schema]);
        if ($updated === null) {
            return false;
        }
        $this->writeFile($path, $updated);
        return true;
    }

    /**
     * @param array<int, string> $fileNames
     * @return array<int, string>
     */
    public function orphans(array $fileNames): array
    {
        $existing = [];
        foreach ($fileNames as $fileName) {
            $existing[pathinfo($fileName, PATHINFO_FILENAME)] = true;
        }
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return [];
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->findArray($source, 'plugins');
            $admin = $this->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $data = $this->findArray($source, 'data', $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return [];
        }
        $orphans = [];
        foreach ($this->topLevelKeys($source, $data['open'], $data['end']) as $name) {
            if (!is_string($name) || $name === '' || isset($existing[$name])) {
                continue;
            }
            if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $name) !== 1) {
                continue;
            }
            $orphans[] = $name;
        }
        return $orphans;
    }

    /** @return array{open: int, end: int, key: int} */
    private function findArray(string $source, string $key, int $start = 0, int $limit = PHP_INT_MAX): array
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

    private function bracketDepth(string $source, int $start, int $end): int
    {
        $depth = 0;
        $quote = '';
        $comment = '';
        for ($i = $start; $i < $end; $i++) {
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
                    $quote = '';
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
                continue;
            }
            if ($char === '[' || $char === '{' || $char === '(') {
                $depth++;
                continue;
            }
            if ($char === ']' || $char === '}' || $char === ')') {
                $depth--;
            }
        }
        return $depth;
    }

    private function arrayEnd(string $source, int $open): int
    {
        $depth = 0;
        $length = strlen($source);
        $quote = '';
        $comment = '';
        for ($i = $open; $i < $length; $i++) {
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
                    $quote = '';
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
                continue;
            }
            if ($char === '[') {
                $depth++;
                continue;
            }
            if ($char === ']') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        throw new RuntimeException('Site config section not closed.');
    }

    /** @return array<int, string> */
    private function topLevelKeys(string $source, int $open, int $end): array
    {
        $keys = [];
        $depth = 0;
        $quote = '';
        $keyStart = 0;
        $comment = '';
        for ($i = $open + 1; $i < $end; $i++) {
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
                    if ($depth === 0) {
                        $key = substr($source, $keyStart, $i - $keyStart);
                        $j = $i + 1;
                        while (isset($source[$j]) && ctype_space($source[$j])) {
                            $j++;
                        }
                        if (($source[$j] ?? '') === '=' && ($source[$j + 1] ?? '') === '>') {
                            $keys[] = $key;
                        }
                    }
                    $quote = '';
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
                $keyStart = $i + 1;
                continue;
            }
            if ($char === '[' || $char === '{' || $char === '(') {
                $depth++;
                continue;
            }
            if ($char === ']' || $char === '}' || $char === ')') {
                $depth--;
                continue;
            }
        }
        return $keys;
    }

    /** @param array{open: int, end: int, key: int} $array */
    private function findKey(string $source, array $array, string $key): ?int
    {
        $depth = 0;
        $quote = '';
        $comment = '';
        $keyStart = 0;
        for ($i = $array['open'] + 1; $i < $array['end']; $i++) {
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
                    if ($depth === 0 && substr($source, $keyStart, $i - $keyStart) === $key) {
                        $j = $i + 1;
                        while (isset($source[$j]) && ctype_space($source[$j])) {
                            $j++;
                        }
                        if (($source[$j] ?? '') === '=' && ($source[$j + 1] ?? '') === '>') {
                            return $keyStart - 1;
                        }
                    }
                    $quote = '';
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
                $keyStart = $i + 1;
                continue;
            }
            if ($char === '[' || $char === '{' || $char === '(') {
                $depth++;
                continue;
            }
            if ($char === ']' || $char === '}' || $char === ')') {
                $depth--;
            }
        }
        return null;
    }

    /**
     * @param array{open: int, end: int, key: int} $array
     * @param mixed $value
     */
    private function replaceEntry(string $source, array $array, string $key, mixed $value): ?string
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
        $quote = '';
        $comment = '';
        $length = strlen($source);
        for ($i = $start; $i <= $limit && $i < $length; $i++) {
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
                    $quote = '';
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
                continue;
            }
            if ($char === '[' || $char === '{' || $char === '(') {
                $depth++;
                continue;
            }
            if ($char === ']' || $char === '}' || $char === ')') {
                if ($depth === 0) {
                    return $i;
                }
                $depth--;
                continue;
            }
            if ($char === ',' && $depth === 0) {
                return $i;
            }
        }
        return min($limit + 1, $length);
    }

    /** @param array{open: int, end: int, key: int} $array */
    private function removeEntry(string $source, array $array, string $key): ?string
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
    private function insertEntry(string $source, array $array, string $key, mixed $value): string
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

    private function map(string $value, string $error): array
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

    private function export(mixed $value, int $indent = 0): string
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

    private function writeFile(string $path, string $content): void
    {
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
}
