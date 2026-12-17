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
 * Defines data record schemas and the other admin-managed sections.
 * The storage is JSON under site/config/data/; copies of those sections
 * in site/config/main.php are ignored. User credentials are the
 * permanent exception: they stay in the gitignored main.php (secret
 * area) and are written there.
 */
final class DataSchemaService
{
    private readonly PhpConfigEditor $editor;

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
        $this->editor = new PhpConfigEditor();
        $this->roles = $roles === [] ? RoleService::defaults()['roles'] : RoleService::normalize($roles);
        $writer = new JsonFileWriter($alias, $safety, $backupKeep);
        $this->sectionStores = [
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
                $field['items'] = $this->editor->map((string)($row['items'] ?? ''), 'Invalid field options.');
            }
            if ($type === 'matrix') {
                $columns = [];
                foreach ($this->editor->map((string)($row['config'] ?? ''), 'Invalid matrix fields.') as $column => $columnType) {
                    if (!array_key_exists($columnType, self::DATA_FIELD_TYPES)) {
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
        foreach ($this->mainUsersEntries() ?? [] as $username => $value) {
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
        $this->saveSectionEntry('users', $username, $user, 'User already exists.');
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
     * Reader for the users section in site/config/main.php (user
     * credentials permanently stay there). Returns null when the file
     * is missing and [] when the section is absent.
     *
     * @return array<string, mixed>|null
     */
    private function mainUsersEntries(): ?array
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            return null;
        }
        $source = (string)file_get_contents($path);
        try {
            $plugins = $this->editor->findArray($source, 'plugins');
            $admin = $this->editor->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->editor->findArray($source, 'users', $admin['open'], $admin['end']);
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
     * Writes a users entry into site/config/main.php. Users are the one
     * admin-managed section that permanently stays there (credentials
     * belong to the secret area next to the other secrets in that file).
     *
     * @param array<string, mixed> $value
     */
    private function saveSectionEntry(string $section, string $key, array $value, string $duplicateMessage): void
    {
        $path = $this->alias->get('@site/config/main.php');
        if (!is_file($path)) {
            throw new RuntimeException('Site config not found.');
        }
        $source = (string)file_get_contents($path);
        $plugins = $this->editor->findArray($source, 'plugins');
        try {
            $admin = $this->editor->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            try {
                $entries = $this->editor->findArray($source, $section, $admin['open'], $admin['end']);
                if ($this->editor->findKey($source, $entries, $key) !== null) {
                    throw new InvalidArgumentException($duplicateMessage);
                }
                $updated = $this->editor->insertEntry($source, $entries, $key, $value);
            } catch (RuntimeException) {
                $updated = $this->editor->insertEntry($source, $admin, $section, [$key => $value]);
            }
        } catch (RuntimeException) {
            $updated = $this->editor->insertEntry($source, $plugins, 'admin', [$section => [$key => $value]]);
        }
        $this->editor->writeFile($path, $updated);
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
            $plugins = $this->editor->findArray($source, 'plugins');
            $admin = $this->editor->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->editor->findArray($source, $section, $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->editor->replaceEntry($source, $entries, $key, $value);
        if ($updated === null) {
            return false;
        }
        $this->editor->writeFile($path, $updated);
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
            $plugins = $this->editor->findArray($source, 'plugins');
            $admin = $this->editor->findArray($source, 'admin', $plugins['open'], $plugins['end']);
            $entries = $this->editor->findArray($source, $section, $admin['open'], $admin['end']);
        } catch (RuntimeException) {
            return false;
        }
        $updated = $this->editor->removeEntry($source, $entries, $key);
        if ($updated === null) {
            return false;
        }
        $this->editor->writeFile($path, $updated);
        return true;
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
