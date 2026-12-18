<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\Alias;
use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\support\Languages;
use herbie\plugins\admin\trash\TrashService;
use herbie\plugins\admin\users\RoleService;
use herbie\plugins\admin\users\UserService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Defines data record schemas, users and the other admin-managed
 * sections. The storage is JSON under site/config/data/; copies of
 * those sections in site/config/main.php are ignored.
 */
final class DataSchemaService
{
    /** @var array<string, JsonSectionStore> */
    private readonly array $sectionStores;

    /** @var array<string, JsonEntityStore> */
    private readonly array $entityStores;

    private const array DATA_FIELD_TYPES = [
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
        'multitext' => 'Multi text',
        'yaml' => 'YAML',
        'label' => 'Label',
        'dropdownlist' => 'Dropdown',
        'radiolist' => 'Radio list',
        'checkboxlist' => 'Checkbox list',
        'togglegroup' => 'Toggle group',
        'matrix' => 'Matrix',
    ];

    private const array SELECTION_TYPES = ['dropdownlist', 'radiolist', 'checkboxlist', 'togglegroup'];

    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;

    /** @param array<string, array<string, mixed>> $roles */
    public function __construct(
        private readonly Alias $alias,
        array $roles,
        TrashService $safety,
        int $backupKeep = 5,
    ) {
        $this->roles = $roles === [] ? RoleService::defaults()['roles'] : RoleService::normalize($roles);
        $writer = new JsonFileWriter($alias, $safety, $backupKeep);
        $this->sectionStores = [
            'users' => new JsonSectionStore($alias, 'config/data/users.json', $writer, 0600),
            'layouts' => new JsonSectionStore($alias, 'config/data/layouts.json', $writer),
            'contentTypes' => new JsonSectionStore($alias, 'config/data/content-types.json', $writer),
        ];
        $this->entityStores = [
            'pageFields' => new JsonEntityStore($alias, 'config/data/page-fields', '/^[a-z][a-z0-9_]*$/', $writer),
            'pageTypes' => new JsonEntityStore($alias, 'config/data/page-types', '/^[a-z][a-z0-9_-]*$/', $writer),
            'dataSchemas' => new JsonEntityStore($alias, 'config/data/schemas', '/^[a-z0-9][a-z0-9_-]*$/', $writer),
        ];
    }

    private function sectionStore(string $section): JsonSectionStore
    {
        return $this->sectionStores[$section];
    }

    private function entityStore(string $section): JsonEntityStore
    {
        return $this->entityStores[$section];
    }

    /** @return array<string, string> */
    public function dataFieldTypes(): array
    {
        return self::DATA_FIELD_TYPES;
    }

    /** @return array<string, array{label: string, constraints: list<string>}> */
    public function dataFieldTypeCatalog(): array
    {
        $catalog = [];
        foreach (self::DATA_FIELD_TYPES as $type => $label) {
            $constraints = FieldService::typeConstraintKeys($type);
            if (in_array($type, self::SELECTION_TYPES, true) && !in_array('fieldConstraintOptions', $constraints, true)) {
                $constraints[] = 'fieldConstraintOptions';
            }
            if ($type === 'matrix') {
                $constraints[] = 'fieldConstraintMatrix';
            }
            $catalog[$type] = ['label' => $label, 'constraints' => $constraints];
        }

        return $catalog;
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
            if (!array_key_exists($type, self::DATA_FIELD_TYPES)) {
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
            $field += FieldService::fieldConstraints($row, $type);
            if (in_array($type, self::SELECTION_TYPES, true)) {
                $field['items'] = $this->map((string)($row['items'] ?? ''), 'Invalid field options.');
            }
            if ($type === 'matrix') {
                $columns = [];
                foreach ($this->map((string)($row['config'] ?? ''), 'Invalid matrix fields.') as $column => $columnType) {
                    // Selection types need an items list that matrix columns
                    // cannot carry, and a nested matrix has no column config:
                    // both could never hold a value, so reject them here.
                    if (
                        !array_key_exists($columnType, self::DATA_FIELD_TYPES)
                        || $columnType === 'matrix'
                        || in_array($columnType, self::SELECTION_TYPES, true)
                    ) {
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

    /** @return array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool}> */
    public function users(): array
    {
        $users = [];
        foreach ($this->sectionStore('users')->all() as $username => $value) {
            $user = UserService::user($value, $this->roles);
            if ($user !== null) {
                $users[(string)$username] = $user;
            }
        }
        return $users;
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} $user */
    public function saveUser(string $username, array $user): void
    {
        UserService::validateUsername($username);
        $this->validateUser($user);
        $this->assertEmailAvailable($username, $user, $this->users());
        $this->sectionStore('users')->put($username, $user, 'User already exists.');
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} $user */
    public function updateUser(string $username, array $user): bool
    {
        UserService::validateUsername($username);
        $this->validateUser($user);
        $users = $this->users();
        if (isset($users[$username])) {
            $this->assertEmailAvailable($username, $user, $users);
        }
        try {
            return $this->sectionStore('users')->replace($username, $user);
        } catch (RuntimeException) {
            return false;
        }
    }

    public function removeUser(string $username): bool
    {
        try {
            return $this->sectionStore('users')->remove($username);
        } catch (RuntimeException) {
            return false;
        }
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
        try {
            $saved = $this->sectionStore('users')->replace($username, $user);
        } catch (RuntimeException) {
            $saved = false;
        }
        if (!$saved) {
            throw new RuntimeException('Site config could not be written.');
        }
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, array{email: string}> $users Normalized existing users
     */
    private function assertEmailAvailable(string $username, array $user, array $users): void
    {
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            return;
        }
        // Keeping the address the account already has is always allowed
        // (also for legacy duplicates); only taking over another
        // account's address is rejected.
        if (strcasecmp((string)($users[$username]['email'] ?? ''), $email) === 0) {
            return;
        }
        foreach ($users as $name => $existing) {
            if ((string)$name !== $username && strcasecmp((string)($existing['email'] ?? ''), $email) === 0) {
                throw new InvalidArgumentException('Email already in use.');
            }
        }
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} $user */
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
        UserService::validateEmail($user['email'] ?? '');
    }

    /** @return array<string, array<string, mixed>> */
    public function pageFields(): array
    {
        return $this->arrayEntries($this->entityStore('pageFields')->all());
    }

    /** @return array<string, array<string, mixed>> */
    public function layouts(): array
    {
        return $this->arrayEntries($this->sectionStore('layouts')->all());
    }

    /** @return array<string, array<string, mixed>> */
    public function pageTypes(): array
    {
        return $this->arrayEntries($this->entityStore('pageTypes')->all());
    }

    /** @return array<string, array<string, mixed>> */
    public function contentTypes(): array
    {
        return $this->arrayEntries($this->sectionStore('contentTypes')->all());
    }

    /** @param array<string, mixed> $field */
    public function savePageField(string $key, array $field): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
            throw new InvalidArgumentException('Invalid field key.');
        }
        $this->entityStore('pageFields')->put($key, $field, 'Duplicate field key.');
    }

    /** @param array<string, mixed> $layout */
    public function saveLayout(string $file, array $layout): void
    {
        $this->sectionStore('layouts')->put($file, $layout, 'Layout already exists.');
    }

    /** @param array<string, mixed> $type */
    public function savePageType(string $value, array $type): void
    {
        $this->entityStore('pageTypes')->put($value, $type, 'Page type already exists.');
    }

    /** @param array{label: string} $contentType */
    public function saveContentType(string $value, array $contentType): void
    {
        $this->sectionStore('contentTypes')->put($value, $contentType, 'Content type already exists.');
    }

    /** @param array<string, mixed> $field */
    public function updatePageField(string $key, array $field): bool
    {
        try {
            return $this->entityStore('pageFields')->replace($key, $field);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    /** @param array<string, mixed> $layout */
    public function updateLayout(string $file, array $layout): bool
    {
        try {
            return $this->sectionStore('layouts')->replace($file, $layout);
        } catch (RuntimeException) {
            return false;
        }
    }

    /** @param array<string, mixed> $type */
    public function updatePageType(string $value, array $type): bool
    {
        try {
            return $this->entityStore('pageTypes')->replace($value, $type);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    /** @param array{label: string} $contentType */
    public function updateContentType(string $value, array $contentType): bool
    {
        try {
            return $this->sectionStore('contentTypes')->replace($value, $contentType);
        } catch (RuntimeException) {
            return false;
        }
    }

    public function removePageField(string $key): bool
    {
        if (!$this->entityStore('pageFields')->exists($key)) {
            return false;
        }
        // Drop dangling references to the deleted field in the site page
        // type definitions first, so the site config stays consistent
        // (runtime normalization would discard them too). Core fields are
        // exempt: removing their site entry only restores the plugin
        // default, the field (and its type assignments) stays.
        foreach (FieldService::isCoreKeyName($key) ? [] : $this->pageTypes() as $value => $definition) {
            if (!isset($definition['fields']) || !is_array($definition['fields'])) {
                continue;
            }
            $refs = array_values(array_filter(
                $definition['fields'],
                static fn(mixed $field): bool => is_scalar($field) && trim((string)$field) !== $key,
            ));
            if ($refs === array_values($definition['fields'])) {
                continue;
            }
            if ($refs === []) {
                unset($definition['fields']);
            } else {
                $definition['fields'] = $refs;
            }
            $this->updatePageType((string)$value, $definition);
        }
        try {
            return $this->entityStore('pageFields')->remove($key);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    public function removeLayout(string $file): bool
    {
        try {
            return $this->sectionStore('layouts')->remove($file);
        } catch (RuntimeException) {
            return false;
        }
    }

    public function removePageType(string $value): bool
    {
        try {
            return $this->entityStore('pageTypes')->remove($value);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    public function removeContentType(string $value): bool
    {
        try {
            return $this->sectionStore('contentTypes')->remove($value);
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $entries
     * @return array<string, array<string, mixed>>
     */
    private function arrayEntries(array $entries): array
    {
        $arrays = [];
        foreach ($entries as $key => $value) {
            if (is_array($value)) {
                $arrays[(string)$key] = $value;
            }
        }
        return $arrays;
    }

    /**
     * Parses a "key: label" line map (selection items, matrix columns).
     *
     * @return array<string, string>
     */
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

    /** @param array<string, mixed> $schema */
    public function save(string $fileName, array $schema): void
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        if (!$this->entityStore('dataSchemas')->isValidKey($name)) {
            throw new InvalidArgumentException('Invalid data file name.');
        }
        $this->entityStore('dataSchemas')->put($name, $schema, 'Data schema already exists.');
    }

    /**
     * Renames a schema entry when its data file is renamed.
     * Returns false when no schema entry exists for the old name.
     */
    public function renameSchema(string $fileName, string $newFileName): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $newName = pathinfo($newFileName, PATHINFO_FILENAME);
        try {
            return $this->entityStore('dataSchemas')->rename($name, $newName);
        } catch (RuntimeException) {
            return false;
        }
    }

    /** Removes a stale schema entry whose data file no longer exists. */
    public function remove(string $fileName): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        try {
            return $this->entityStore('dataSchemas')->remove($name);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    /** @return array<string, array<string, mixed>>|null */
    public function schemaFor(string $fileName): ?array
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        return $this->entityStore('dataSchemas')->get($name);
    }

    /** @param array<string, array<string, mixed>> $schema */
    public function update(string $fileName, array $schema): bool
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        try {
            return $this->entityStore('dataSchemas')->replace($name, $schema);
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    /** @return array<string, array<string, mixed>> All configured schemas by data name. */
    public function schemas(): array
    {
        $schemas = [];
        foreach ($this->entityStore('dataSchemas')->all() as $name => $schema) {
            if (is_array($schema)) {
                $schemas[(string)$name] = ['config' => $schema];
            }
        }
        return $schemas;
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
        $orphans = [];
        foreach (array_keys($this->entityStore('dataSchemas')->all()) as $name) {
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

}
