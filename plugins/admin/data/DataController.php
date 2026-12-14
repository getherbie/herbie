<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

final class DataController
{
    /** List-context parameters carried through write round trips (s. Responder::listParams). */
    private const array CONTEXT_KEYS = ['q'];

    public function __construct(
        private readonly DataService $data,
        private readonly DataSchemaService $dataSchema,
        private readonly FieldService $fields,
        private readonly Session $session,
        private readonly MediaService $media,
        private readonly Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->dataIndex($request);
            case 'remove_orphan':
                return $this->dataRemoveOrphan($request);
            case 'create_empty':
                return $this->dataCreateEmpty($request);
            case 'edit_orphan':
                return $this->dataEditOrphan($request);
            case 'new':
                return $this->dataNew($request);
            case 'edit':
                return $this->dataForm($request, (string)($this->responder->query($request)['name'] ?? ''));
            case 'rename':
                return $this->dataRename($request);
            case 'delete':
                return $this->dataDelete($request);
            case 'reformat':
                return $this->dataReformat($request);
            case 'record_new':
                return $this->dataRecordNew($request);
            case 'record_edit':
                return $this->dataRecordEdit($request);
            case 'record_delete':
                return $this->dataRecordDelete($request);
            case 'restore_backup':
                return $this->dataRestoreBackup($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function dataIndex(ServerRequestInterface $request): ResponseInterface
    {
        $allFiles = $this->data->all();
        $query = trim((string)($this->responder->query($request)['q'] ?? ''));
        $files = $query === ''
            ? $allFiles
            : array_values(array_filter(
                $allFiles,
                static fn(array $file): bool => mb_stripos($file['name'], $query) !== false,
            ));
        return $this->responder->render('data/index.twig', [
            'files' => $files,
            'hasDataFiles' => $allFiles !== [],
            'reformatAllValue' => DataService::REFORMAT_ALL,
            'orphans' => $this->dataSchema->orphans(array_column($allFiles, 'name')),
            'mismatchedFiles' => $this->data->mismatchedFiles(),
            'query' => $query,
            'listParams' => $this->responder->listParams($request, self::CONTEXT_KEYS),
        ]);
    }

    /**
     * Redirect parameters keeping the index search term (q) across
     * write round trips, merged into the given base parameters.
     *
     * @param array<string, string|int> $params
     * @return array<string, string|int>
     */
    private function searchParams(ServerRequestInterface $request, array $params = []): array
    {
        return array_merge($params, $this->responder->listParams($request, self::CONTEXT_KEYS));
    }

    public function dataRemoveOrphan(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $name = (string)($this->responder->body($request)['name'] ?? '');
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        if (!in_array($name, $orphans, true)) {
            return $this->responder->error($this->responder->translate('notFound'), 400);
        }
        try {
            $removed = $this->dataSchema->remove($name . '.yml');
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        if (!$removed) {
            return $this->responder->error($this->responder->translate('notFound'), 400);
        }
        $this->session->flash('success', $this->responder->translate('orphanEntryRemoved', ['name' => $name]));
        return $this->responder->redirect('data/index', $this->searchParams($request));
    }

    public function dataCreateEmpty(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $name = (string)($this->responder->body($request)['name'] ?? '');
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        if (!in_array($name, $orphans, true)) {
            return $this->responder->error($this->responder->translate('notFound'), 400);
        }
        $fileName = $name . '.' . $this->data->defaultExtension();
        try {
            $this->data->create($fileName);
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('orphanFileCreated', ['name' => $fileName]));
        return $this->responder->redirect('data/index', $this->searchParams($request));
    }

    public function dataEditOrphan(ServerRequestInterface $request): ResponseInterface
    {
        $types = array_map(fn(string $label): string => $this->responder->translateLabel($label), $this->dataSchema->dataFieldTypes());
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        $name = (string)($this->responder->query($request)['name'] ?? '');

        if ($request->getMethod() === 'GET') {
            if (!in_array($name, $orphans, true)) {
                return $this->responder->error($this->responder->translate('notFound'), 404);
            }
            $schema = $this->dataSchema->schemaFor($name . '.yml');
            if ($schema === null) {
                return $this->responder->error($this->responder->translate('notFound'), 404);
            }
            return $this->responder->render('data/new.twig', $this->schemaFormContext($name, $schema, $types, [], true, null, $this->responder->searchQuery($request)));
        }

        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $name = pathinfo(is_string($body['name'] ?? null) ? $body['name'] : '', PATHINFO_FILENAME);
        if (!in_array($name, $orphans, true)) {
            return $this->responder->error($this->responder->translate('notFound'), 400);
        }
        $posted = is_array($body['schema'] ?? null) ? array_values($body['schema']) : [];
        $rows = array_map(static fn(mixed $row): array => is_array($row) ? $row : [], $posted);
        try {
            $schema = $this->dataSchema->schema($rows);
            if (!$this->dataSchema->update($name . '.yml', $schema)) {
                throw new RuntimeException('Schema entry not found.');
            }
        } catch (Throwable $e) {
            $errors = $this->responder->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->responder->render('data/new.twig', $this->schemaFormContext($name, $rows, $types, $errors, true, null, $this->responder->searchQuery($request)), 400);
        }
        $this->session->flash('success', $this->responder->translate('orphanSchemaSaved', ['name' => $name]));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('data/index', $this->searchParams($request))
            : $this->responder->redirect('data/edit_orphan', $this->searchParams($request, ['name' => $name]));
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param array<string, string> $types
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function schemaFormContext(
        string $name,
        array $schema,
        array $types,
        array $errors,
        bool $editing,
        ?array $rows = null,
        string $query = '',
    ): array {
        return [
            'name' => $name === '' ? '' : ($editing ? $name . '.' . $this->data->defaultExtension() : $name),
            'defaultExtension' => $this->data->defaultExtension(),
            'types' => $types,
            'schemaRows' => $rows ?? $this->schemaRows($schema),
            'errors' => $errors,
            'query' => $query,
            'listParams' => $query === '' ? [] : ['q' => $query],
            'formTitle' => $this->responder->translate($editing ? 'editOrphan' : 'newData'),
            'formAction' => $this->responder->url($editing ? 'data/edit_orphan' : 'data/new'),
            'nameReadOnly' => $editing,
        ];
    }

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

    private function mapToText(array $map): string
    {
        $lines = [];
        foreach ($map as $key => $value) {
            $lines[] = $key . ': ' . (is_scalar($value) ? (string)$value : '');
        }
        return implode("\n", $lines);
    }

    public function dataNew(ServerRequestInterface $request): ResponseInterface
    {
        $types = array_map(fn(string $label): string => $this->responder->translateLabel($label), $this->dataSchema->dataFieldTypes());
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('data/new.twig', $this->schemaFormContext('', [], $types, [], false, null, $this->responder->searchQuery($request)));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $rawName = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        $baseName = pathinfo($rawName, PATHINFO_FILENAME);
        $name = $baseName . '.' . $this->data->defaultExtension();
        $posted = is_array($body['schema'] ?? null) ? array_values($body['schema']) : [];
        $rows = array_map(static fn(mixed $row): array => is_array($row) ? $row : [], $posted);
        try {
            if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $rawName) !== 1) {
                throw new InvalidArgumentException('Invalid data file name.');
            }
            $schema = $this->dataSchema->schema($rows);
            if ($this->data->read($name) !== null) {
                throw new InvalidArgumentException('A data file with this name already exists.');
            }
            $this->dataSchema->remove($name);
            $this->dataSchema->save($name, $schema);
            $this->data->create($name);
        } catch (Throwable $e) {
            $errors = $this->responder->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->responder->render('data/new.twig', $this->schemaFormContext($baseName, [], $types, $errors, false, $rows, $this->responder->searchQuery($request)), 400);
        }
        $this->session->flash('success', $this->responder->translate('dataCreated'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('data/index', $this->searchParams($request))
            : $this->responder->redirect('data/edit', $this->searchParams($request, ['name' => $name]));
    }

    public function dataForm(ServerRequestInterface $request, string $name): ResponseInterface
    {
        $configured = $this->fields->dataFields($name);
        $fields = $this->responder->localizeFields($this->fields->withItems($configured, $this->media->imageFiles()));
        if ($request->getMethod() === 'GET') {
            $yaml = $this->data->read($name);
            if ($yaml === null) {
                return $this->responder->error($this->responder->translate('dataNotFound'), 404);
            }
            try {
                $parsed = $this->data->parse($name, $yaml);
            } catch (Throwable) {
                $key = str_ends_with(strtolower($name), '.json') ? 'invalidJson' : 'invalidYaml';
                return $this->responder->error($this->responder->translate($key), 400);
            }
            if ($fields === []) {
                return $this->responder->render('data/form.twig', $this->dataContext($name, [], $yaml, $fields, $configured, [], $this->responder->searchQuery($request)));
            }
            if (!is_array($parsed) || !array_is_list($parsed)) {
                return $this->responder->error($this->responder->translate('notRecordList'), 400);
            }
            $mode = (string)($this->responder->query($request)['mode'] ?? '');
            if ($mode === 'records') {
                return $this->responder->render('data/records.twig', $this->dataRecordListContext($name, $parsed, $configured, $this->responder->searchQuery($request)));
            }
            $records = $this->recordsFromYaml($parsed, $configured);
            if ($records === []) {
                $records = [$this->fields->emptyValues($configured)];
            }
            return $this->responder->render('data/form.twig', $this->dataContext($name, $records, '', $fields, $configured, [], $this->responder->searchQuery($request)));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : $name;
        $configured = $this->fields->dataFields($name);
        $fields = $this->responder->localizeFields($this->fields->withItems($configured, $this->media->imageFiles()));
        try {
            if ($fields === []) {
                $this->data->write($name, (string)($body['raw'] ?? ''), $this->session->user());
            } else {
                $posted = is_array($body['records'] ?? null) ? $body['records'] : [];
                $this->data->writeRecords($name, $this->postedRecords($posted, $configured, $fields), $this->session->user());
            }
        } catch (Throwable $e) {
            $yaml = $this->data->read($name) ?? '';
            try {
                $parsed = $this->data->parse($name, $yaml);
            } catch (Throwable) {
                $parsed = null;
            }
            $records = is_array($parsed) && array_is_list($parsed) ? $this->recordsFromYaml($parsed, $configured) : [];
            return $this->responder->render('data/form.twig', $this->dataContext($name, $records, $yaml, $fields, $configured, $this->responder->fieldErrors($e)), 400);
        }
        $this->session->flash('success', $this->responder->translate('dataSaved'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('data/index', $this->searchParams($request))
            : $this->responder->redirect('data/edit', $this->searchParams($request, ['name' => $name]));
    }

    public function dataRecordNew(ServerRequestInterface $request): ResponseInterface
    {
        $name = (string)($this->responder->query($request)['name'] ?? $this->responder->body($request)['name'] ?? '');
        if ($request->getMethod() === 'GET') {
            $list = $this->dataList($name);
            if ($list instanceof ResponseInterface) {
                return $list;
            }
            return $this->responder->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $this->fields->emptyValues($list['configured']),
                $list['fields'],
                $list['configured'],
                null,
                $this->responder->url('data/record_new'),
                [],
                $this->responder->searchQuery($request),
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        return $this->saveDataRecord($request, null);
    }

    public function dataRecordEdit(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $name = (string)($this->responder->query($request)['name'] ?? '');
            $index = $this->recordIndex($request);
            $list = $this->dataList($name);
            if ($list instanceof ResponseInterface) {
                return $list;
            }
            $rawRecord = $index !== null ? ($list['records'][$index] ?? null) : null;
            if (!is_array($rawRecord)) {
                return $this->responder->error($this->responder->translate('notFound'), 404);
            }
            $record = $this->fields->displayValues(
                $list['configured'],
                array_replace($this->fields->emptyValues($list['configured']), $rawRecord),
            );
            return $this->responder->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $record,
                $list['fields'],
                $list['configured'],
                $index,
                $this->responder->url('data/record_edit'),
                [],
                $this->responder->searchQuery($request),
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        return $this->saveDataRecord($request, $this->recordIndex($request));
    }

    public function dataRecordDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        $index = $this->recordIndex($request);
        $list = $this->dataList($name);
        if ($list instanceof ResponseInterface) {
            return $list;
        }
        if ($index === null || !array_key_exists($index, $list['records'])) {
            return $this->responder->error($this->responder->translate('notFound'), 404);
        }
        $records = $list['records'];
        array_splice($records, $index, 1);
        try {
            $this->data->writeRecords($name, array_values($records), $this->session->user());
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('recordDeleted'));
        return $this->responder->redirect('data/edit', $this->searchParams($request, ['name' => $name, 'mode' => 'records']));
    }

    private function saveDataRecord(ServerRequestInterface $request, ?int $index): ResponseInterface
    {
        $body = $this->responder->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        $list = $this->dataList($name);
        if ($list instanceof ResponseInterface) {
            return $list;
        }
        if ($index !== null && !array_key_exists($index, $list['records'])) {
            return $this->responder->error($this->responder->translate('notFound'), 404);
        }
        $posted = is_array($body['records'] ?? null) ? $body['records'] : [];
        $postedRecord = is_array($posted[0] ?? null) ? $posted[0] : [];
        $records = $list['records'];
        try {
            $validated = $this->postedRecords([$postedRecord], $list['configured'], $list['fields']);
            $value = $validated[0] ?? [];
            if ($index === null) {
                $records[] = $value;
            } else {
                $records[$index] = $value;
            }
            $this->data->writeRecords($name, $records, $this->session->user());
        } catch (Throwable $e) {
            $rawRecord = $index !== null ? ($records[$index] ?? null) : null;
            $record = is_array($rawRecord)
                ? $this->fields->displayValues(
                    $list['configured'],
                    array_replace($this->fields->emptyValues($list['configured']), $rawRecord),
                )
                : $this->fields->emptyValues($list['configured']);
            return $this->responder->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $record,
                $list['fields'],
                $list['configured'],
                $index,
                $index === null ? $this->responder->url('data/record_new') : $this->responder->url('data/record_edit'),
                $this->responder->fieldErrors($e),
                $this->responder->searchQuery($request),
            ), 400);
        }
        $recordIndex = $index ?? count($records) - 1;
        $this->session->flash('success', $this->responder->translate('dataSaved'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('data/edit', $this->searchParams($request, ['name' => $name, 'mode' => 'records']))
            : $this->responder->redirect('data/record_edit', $this->searchParams($request, ['name' => $name, 'index' => $recordIndex]));
    }

    private function recordIndex(ServerRequestInterface $request): ?int
    {
        $raw = $this->responder->body($request)['index'] ?? $this->responder->query($request)['index'] ?? null;
        if (is_int($raw)) {
            return $raw >= 0 ? $raw : null;
        }
        return is_string($raw) && ctype_digit($raw) ? (int)$raw : null;
    }

    /**
     * @return array{records: array<int, mixed>, configured: array<string, mixed>, fields: array<string, mixed>}|ResponseInterface
     */
    private function dataList(string $name): array|ResponseInterface
    {
        $configured = $this->fields->dataFields($name);
        $fields = $this->responder->localizeFields($this->fields->withItems($configured, $this->media->imageFiles()));
        $content = $this->data->read($name);
        if ($content === null) {
            return $this->responder->error($this->responder->translate('dataNotFound'), 404);
        }
        if ($fields === []) {
            return $this->responder->error($this->responder->translate('notRecordList'), 400);
        }
        try {
            $parsed = $this->data->parse($name, $content);
        } catch (Throwable) {
            $key = str_ends_with(strtolower($name), '.json') ? 'invalidJson' : 'invalidYaml';
            return $this->responder->error($this->responder->translate($key), 400);
        }
        if (!is_array($parsed) || !array_is_list($parsed)) {
            return $this->responder->error($this->responder->translate('notRecordList'), 400);
        }
        return ['records' => $parsed, 'configured' => $configured, 'fields' => $fields];
    }

    /**
     * @param array<int, mixed> $parsed
     * @param array<string, array<string, mixed>> $configured
     * @return array<string, mixed>
     */
    private function dataRecordListContext(string $name, array $parsed, array $configured, string $query = ''): array
    {
        $empty = $this->fields->emptyValues($configured);
        $records = [];
        foreach ($parsed as $index => $record) {
            if (!is_array($record)) {
                continue;
            }
            $display = $this->fields->displayValues($configured, array_replace($empty, $record));
            $label = '#' . ($index + 1);
            foreach ($display as $value) {
                if (is_scalar($value) && trim((string)$value) !== '') {
                    $label = (string)$value;
                    break;
                }
            }
            $records[] = ['index' => $index, 'label' => $label];
        }
        return [
            'name' => $name,
            'records' => $records,
            'query' => $query,
            'listParams' => $query === '' ? [] : ['q' => $query],
            'backups' => $this->data->backups($name),
            'backupRestoreUrl' => $this->responder->url('data/restore_backup'),
            'backupHidden' => ['name' => $name],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $configured
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function dataRecordContext(string $name, array $record, array $fields, array $configured, ?int $index, string $action, array $errors = [], string $query = ''): array
    {
        return [
            'name' => $name,
            'record' => $record,
            'fields' => $fields,
            'configured' => $configured,
            'query' => $query,
            'listParams' => $query === '' ? [] : ['q' => $query],
            'fieldGroups' => $this->responder->groupLabels(),
            'errors' => $errors,
            'action' => $action,
            'index' => $index,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $records
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, mixed> $configured
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function dataContext(
        string $name,
        array $records,
        string $raw,
        array $fields,
        array $configured,
        array $errors = [],
        string $query = '',
    ): array {
        return [
            'name' => $name,
            'records' => $records,
            'raw' => $raw,
            'fields' => $fields,
            'configured' => $configured,
            'query' => $query,
            'listParams' => $query === '' ? [] : ['q' => $query],
            'emptyRecord' => $this->fields->emptyValues($configured),
            'fieldGroups' => $this->responder->groupLabels(),
            'errors' => $errors,
            'action' => $this->responder->url('data/edit'),
            'backups' => $name !== '' ? $this->data->backups($name) : [],
            'backupRestoreUrl' => $this->responder->url('data/restore_backup'),
            'backupHidden' => ['name' => $name],
        ];
    }

    /**
     * @param array<int, mixed> $parsed
     * @param array<string, array<string, mixed>> $configured
     * @return array<int, array<string, mixed>>
     */
    private function recordsFromYaml(array $parsed, array $configured): array
    {
        $empty = $this->fields->emptyValues($configured);
        $records = [];
        foreach ($parsed as $record) {
            if (is_array($record)) {
                $records[] = $this->fields->displayValues($configured, array_replace($empty, $record));
            }
        }
        return $records;
    }

    /**
     * @param array<int, mixed> $posted
     * @param array<string, array<string, mixed>> $configured
     * @param array<string, array<string, mixed>> $fields
     * @return array<int, array<string, mixed>>
     */
    private function postedRecords(array $posted, array $configured, array $fields): array
    {
        $records = [];
        foreach ($posted as $record) {
            if (!is_array($record)) {
                continue;
            }
            $values = $this->fields->values($fields, $record);
            $extra = $this->responder->decodeMap($record['__extra'] ?? []);
            $records[] = array_replace($values, $extra);
        }
        return $records;
    }

    public function dataRename(ServerRequestInterface $request): ResponseInterface
    {
        $name = (string)($this->responder->query($request)['name'] ?? $this->responder->body($request)['name'] ?? '');

        if ($request->getMethod() === 'GET') {
            try {
                $exists = $this->data->read($name) !== null;
            } catch (Throwable) {
                $exists = false;
            }
            if (!$exists) {
                return $this->responder->error($this->responder->translate('dataNotFound'), 404);
            }
            return $this->responder->render('data/rename.twig', [
                'name' => $name,
                'baseName' => pathinfo($name, PATHINFO_FILENAME),
                'extension' => pathinfo($name, PATHINFO_EXTENSION),
                'query' => $this->responder->searchQuery($request),
                'listParams' => $this->responder->listParams($request, self::CONTEXT_KEYS),
                'action' => $this->responder->url('data/rename'),
            ]);
        }

        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : $name;
        $newBase = trim(is_string($body['newName'] ?? null) ? $body['newName'] : '');
        $names = array_column($this->data->all(), 'name');
        if (!in_array($name, $names, true)) {
            return $this->responder->error($this->responder->translate('dataNotFound'), 400);
        }
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $newBase) !== 1) {
            return $this->responder->error($this->responder->translate('invalidDataName'), 400);
        }
        $newName = $newBase . '.' . pathinfo($name, PATHINFO_EXTENSION);
        if ($newName !== $name && in_array($newName, $names, true)) {
            return $this->responder->error($this->responder->translate('dataNameExists'), 400);
        }

        try {
            $this->dataSchema->renameSchema($name, $newName);
            $this->data->rename($name, $newName);
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('dataRenamed'));
        return $this->responder->redirect('data/index', $this->searchParams($request));
    }

    public function dataReformat(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        try {
            $name = (string)($this->responder->body($request)['name'] ?? '');
            if ($name === DataService::REFORMAT_ALL) {
                $this->data->reformatAll($this->session->user());
                $messageKey = 'allDataReformatted';
            } else {
                $this->data->reformat($name, $this->session->user());
                $messageKey = 'dataReformatted';
            }
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate($messageKey));
        return $this->responder->redirect('data/index', $this->searchParams($request));
    }

    public function dataDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        try {
            $this->data->delete((string)($this->responder->body($request)['name'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('dataTrashed'));
        return $this->responder->redirect('data/index', $this->searchParams($request));
    }

    public function dataRestoreBackup(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        try {
            $this->data->restoreBackup($name, (string)($body['backup'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('backupRestored'));
        return $this->responder->redirect('data/edit', $this->searchParams($request, ['name' => $name]));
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
