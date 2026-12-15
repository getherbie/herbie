<?php

declare(strict_types=1);

namespace herbie\plugins\admin\dataschemas;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\data\DataService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

/**
 * Schema (structure) management for data files, separated from editing
 * the data records themselves (see DataController): defining a schema is
 * admin/design work, maintaining records in existing files is content
 * work. A schema here is the `data.<name>.config` entry in the site
 * config, whether or not its data file already exists.
 */
final class DataschemasController
{
    public function __construct(
        private readonly DataService $data,
        private readonly DataSchemaService $dataSchema,
        private readonly Session $session,
        private readonly Responder $responder,
    ) {}

    public function dataschemas(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->dataschemasIndex($request);
            case 'new':
                return $this->dataschemaNew($request);
            case 'edit':
                return $this->dataschemaEdit($request, $this->dataschemaName($request));
            case 'delete':
                return $this->dataschemaDelete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function dataschemasIndex(ServerRequestInterface $request): ResponseInterface
    {
        $fileNames = array_map(
            static fn(array $file): string => pathinfo((string)$file['name'], PATHINFO_FILENAME),
            $this->data->all(),
        );
        $schemas = $this->dataSchema->schemas();
        ksort($schemas);
        $rows = [];
        foreach ($schemas as $name => $entry) {
            $config = is_array($entry) ? ($entry['config'] ?? []) : [];
            $rows[] = [
                'name' => (string)$name,
                'fieldCount' => is_array($config) ? count($config) : 0,
                'hasFile' => in_array((string)$name, $fileNames, true),
            ];
        }
        return $this->responder->render('dataschemas/index.twig', [
            'schemas' => $rows,
        ]);
    }

    public function dataschemaName(ServerRequestInterface $request): string
    {
        $raw = (string)($this->responder->query($request)['name'] ?? $this->responder->body($request)['name'] ?? '');
        return pathinfo(trim($raw), PATHINFO_FILENAME);
    }

    public function dataschemaNew(ServerRequestInterface $request): ResponseInterface
    {
        $types = $this->fieldTypes();
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('dataschemas/form.twig', $this->schemaFormContext('', [], $types, [], false, null));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $rawName = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        $baseName = pathinfo($rawName, PATHINFO_FILENAME);
        $rows = $this->postedRows($body);
        try {
            if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $rawName) !== 1) {
                throw new InvalidArgumentException('Invalid data file name.');
            }
            $schema = $this->dataSchema->schema($rows);
            if ($this->dataSchema->schemaFor($baseName . '.yml') !== null) {
                throw new InvalidArgumentException('Data schema already exists.');
            }
            if ($this->data->read($baseName . '.' . $this->data->defaultExtension()) !== null) {
                throw new InvalidArgumentException('A data file with this name already exists.');
            }
            $this->dataSchema->save($baseName, $schema);
        } catch (Throwable $e) {
            $errors = $this->responder->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->responder->render('dataschemas/form.twig', $this->schemaFormContext($baseName, [], $types, $errors, false, $rows), 400);
        }
        $this->session->flash('success', $this->responder->translate('dataschemaCreated', ['name' => $baseName]));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('dataschemas/index')
            : $this->responder->redirect('dataschemas/edit', ['name' => $baseName]);
    }

    public function dataschemaEdit(ServerRequestInterface $request, string $name): ResponseInterface
    {
        $types = $this->fieldTypes();
        $schema = $name === '' ? null : $this->dataSchema->schemaFor($name . '.yml');
        if ($schema === null) {
            return $this->responder->error($this->responder->translate('dataschemaNotFound'), 404);
        }
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('dataschemas/form.twig', $this->schemaFormContext($name, $schema, $types, [], true, null));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $rawName = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        $postedName = pathinfo($rawName, PATHINFO_FILENAME);
        $rows = $this->postedRows($body);
        $originalName = $name;
        $schemaRenamed = false;
        $fileRenamed = false;
        try {
            if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $rawName) !== 1) {
                throw new InvalidArgumentException('Invalid data file name.');
            }
            $newSchema = $this->dataSchema->schema($rows);
            if ($postedName !== $name) {
                // Renaming a schema renames its data file with it: the name
                // is the identifier templates and code refer to, so this
                // stays an admin action in the schema form, not a content
                // operation on the data file.
                if ($this->dataSchema->schemaFor($postedName . '.yml') !== null) {
                    throw new InvalidArgumentException('Data schema already exists.');
                }
                $existingFile = null;
                foreach ($this->data->all() as $file) {
                    $base = pathinfo((string)$file['name'], PATHINFO_FILENAME);
                    if ($base === $name) {
                        $existingFile = (string)$file['name'];
                    }
                    if ($base === $postedName) {
                        throw new InvalidArgumentException('A data file with this name already exists.');
                    }
                }
                // Schema entry first: a missing entry must fail before
                // the data file is moved.
                if (!$this->dataSchema->renameSchema($name . '.yml', $postedName . '.yml')) {
                    throw new RuntimeException('Schema entry not found.');
                }
                $name = $postedName;
                $schemaRenamed = true;
                if ($existingFile !== null) {
                    $this->data->rename($existingFile, $postedName . '.' . pathinfo($existingFile, PATHINFO_EXTENSION));
                    $fileRenamed = true;
                }
            }
            if (!$this->dataSchema->update($name . '.yml', $newSchema)) {
                throw new RuntimeException('Schema entry not found.');
            }
        } catch (Throwable $e) {
            // If the schema entry was renamed but its data file could not
            // be moved, roll the entry back so config and file stay in
            // sync and the form points at the (still valid) old name.
            if ($schemaRenamed && !$fileRenamed
                && $this->dataSchema->renameSchema($name . '.yml', $originalName . '.yml')) {
                $name = $originalName;
            }
            $errors = $this->responder->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->responder->render('dataschemas/form.twig', $this->schemaFormContext($name, $rows, $types, $errors, true, $rows), 400);
        }
        $this->session->flash('success', $this->responder->translate('orphanSchemaSaved', ['name' => $name]));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('dataschemas/index')
            : $this->responder->redirect('dataschemas/edit', ['name' => $name]);
    }

    public function dataschemaDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $name = $this->dataschemaName($request);
        if ($name === '' || $this->dataSchema->schemaFor($name . '.yml') === null) {
            return $this->responder->error($this->responder->translate('dataschemaNotFound'), 400);
        }
        $fileNames = array_map(
            static fn(array $file): string => pathinfo((string)$file['name'], PATHINFO_FILENAME),
            $this->data->all(),
        );
        if (in_array($name, $fileNames, true)) {
            return $this->responder->error($this->responder->translate('dataschemaNotOrphan'), 400);
        }
        try {
            $removed = $this->dataSchema->remove($name . '.yml');
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        if (!$removed) {
            return $this->responder->error($this->responder->translate('dataschemaNotFound'), 400);
        }
        $this->session->flash('success', $this->responder->translate('orphanEntryRemoved', ['name' => $name]));
        return $this->responder->redirect('dataschemas/index');
    }

    /** @return array<string, string> */
    private function fieldTypes(): array
    {
        return array_map(
            fn(string $label): string => $this->responder->translateLabel($label),
            $this->dataSchema->dataFieldTypes(),
        );
    }

    /**
     * @param array<string, mixed> $body
     * @return array<int, array<string, mixed>>
     */
    private function postedRows(array $body): array
    {
        $posted = is_array($body['schema'] ?? null) ? array_values($body['schema']) : [];
        return array_map(static fn(mixed $row): array => is_array($row) ? $row : [], $posted);
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param array<string, string> $types
     * @param array<string, string> $errors
     * @param array<int, array<string, mixed>>|null $rows
     * @return array<string, mixed>
     */
    private function schemaFormContext(
        string $name,
        array $schema,
        array $types,
        array $errors,
        bool $editing,
        ?array $rows = null,
    ): array {
        return [
            'name' => $name,
            'defaultExtension' => $this->data->defaultExtension(),
            'types' => $types,
            'schemaRows' => $rows ?? $this->schemaRows($schema),
            'errors' => $errors,
            'formTitle' => $this->responder->translate($editing ? 'editDataschema' : 'addDataschema'),
            'formAction' => $this->responder->url($editing ? 'dataschemas/edit' : 'dataschemas/new') . ($editing ? '?name=' . urlencode($name) : ''),
            'nameReadOnly' => false,
            'indexUrl' => $this->responder->url('dataschemas/index'),
        ];
    }

    /**
     * @param array<array-key, mixed> $schema
     * @return array<int, array<string, mixed>>
     */
    private function schemaRows(array $schema): array
    {
        $rows = [];
        foreach ($schema as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $row = ['key' => (string)$key] + $field;
            if (isset($field['items']) && is_array($field['items'])) {
                $row['items'] = $this->mapToText($field['items']);
            }
            if (isset($field['config']) && is_array($field['config'])) {
                $columns = [];
                foreach ($field['config'] as $column => $definition) {
                    $columns[$column] = is_array($definition) ? ($definition['type'] ?? 'text') : (string)$definition;
                }
                $row['config'] = $this->mapToText($columns);
            }
            $rows[] = $row;
        }
        return $rows === [] ? [[]] : $rows;
    }

    /** @param array<string, mixed> $map */
    private function mapToText(array $map): string
    {
        $lines = [];
        foreach ($map as $key => $value) {
            $lines[] = $key . ': ' . (is_scalar($value) ? (string)$value : '');
        }
        return implode("\n", $lines);
    }

    /** @param array<int, array<string, mixed>> $rows */
    public function schemaErrorKey(array $rows, string $message): string
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = trim((string)($row['key'] ?? ''));
            $type = (string)($row['type'] ?? 'text');
            if ($message === 'Invalid field key.' && $key !== '' && preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                return "schema[$index][key]";
            }
            if ($message === 'Duplicate field key.' && isset($seen[$key])) {
                return "schema[$index][key]";
            }
            if ($key !== '') {
                $seen[$key] = true;
            }
            if ($message === 'Invalid field type.' && !array_key_exists($type, $this->dataSchema->dataFieldTypes())) {
                return "schema[$index][type]";
            }
            if ($message === 'Invalid field options.' && in_array($type, ['dropdownlist', 'radiolist', 'checkboxlist'], true)) {
                return "schema[$index][items]";
            }
            if ($message === 'Invalid matrix fields.' && $type === 'matrix') {
                return "schema[$index][config]";
            }
            if ($message === 'Invalid field constraints.') {
                $pattern = trim((string)($row['pattern'] ?? ''));
                if ($pattern !== '' && @preg_match('~^(?:' . $pattern . ')$~D', '') === false) {
                    return "schema[$index][pattern]";
                }
                foreach (['min', 'max', 'step'] as $property) {
                    $value = $row[$property] ?? null;
                    if ($value !== null && !(is_string($value) && trim($value) === '') && !is_numeric($value)) {
                        return "schema[$index][$property]";
                    }
                }
                return "schema[$index][min]";
            }
        }
        return '';
    }
}
