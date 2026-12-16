<?php

declare(strict_types=1);

namespace herbie\plugins\admin\pagefields;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\support\ManagedConfigService;
use herbie\plugins\admin\support\ManagedControllerBase;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

final class PageFieldsController extends ManagedControllerBase
{
    public function __construct(
        private readonly FieldService $fields,
        ManagedConfigService $managedConfig,
        DataSchemaService $dataSchema,
        Session $session,
        Responder $responder,
    ) {
        parent::__construct($managedConfig, $dataSchema, $session, $responder);
    }

    public function pageFields(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->pageFieldsIndex($request);
            case 'new':
                return $this->pageFieldForm($request, '');
            case 'edit':
                return $this->pageFieldForm($request, $this->pageFieldKey($request));
            case 'delete':
                return $this->pageFieldDelete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function pageFieldsIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $fields = [];
        foreach ($this->managedConfig->entries('pageFields', $filter) as $key => $managed) {
            $definition = $this->fields->allFields()[$key] ?? $managed['definition'];
            $row = $this->pageFieldRow($key, is_array($definition) ? $definition : $managed['definition']);
            $row['managed'] = $managed;
            $row = array_replace($row, $this->managedRowActions(
                'pagefields/edit',
                ['key' => $key],
                'pagefields/delete',
                $managed,
                $filter,
            ));
            $fields[] = $row;
        }
        return $this->responder->render('pagefields/index.twig', array_replace([
            'fields' => $fields,
        ], $this->overviewContext('pagefields/index', $filter, 'noPageFields')));
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, bool|list<string>|string>
     */
    private function pageFieldRow(string $key, array $field): array
    {
        return [
            'key' => $key,
            'label' => (string)($field['label'] ?? ''),
            'type' => (string)($field['type'] ?? 'text'),
            'group' => (string)($field['group'] ?? ''),
            'placeholder' => (string)($field['placeholder'] ?? ''),
            'hint' => (string)($field['hint'] ?? ''),
            'min' => isset($field['min']) && is_scalar($field['min']) ? (string)$field['min'] : '',
            'max' => isset($field['max']) && is_scalar($field['max']) ? (string)$field['max'] : '',
            'step' => isset($field['step']) && is_scalar($field['step']) ? (string)$field['step'] : '',
            'pattern' => (string)($field['pattern'] ?? ''),
            'core' => $this->fields->isCoreField($key),
            'enabled' => array_key_exists('enabled_present', $field)
                ? !empty($field['enabled'])
                : $this->fields->isEnabledField($key),
            'usedBy' => $this->fieldUsedBy($key),
        ];
    }

    private function fieldUsedBy(string $key): string
    {
        $usage = $this->fields->fieldUsage($key);
        if (!$usage['enabled']) {
            return $this->responder->translate('fieldDisabled');
        }
        if ($this->fields->isMandatoryField($key)) {
            return $this->responder->translate('fieldUsedEverywhere');
        }
        if ($this->fields->isPluginCommonField($key)) {
            return $this->responder->translate('fieldPluginCommon');
        }
        if ($usage['pageTypes'] === []) {
            return $this->responder->translate('fieldUnused');
        }
        $parts = [];
        foreach ($usage['pageTypes'] as $value) {
            $definition = $this->fields->pageTypes()[$value] ?? null;
            $label = is_array($definition) ? ($definition['label'] ?? $value) : $value;
            $parts[] = $this->responder->translateLabel(is_scalar($label) ? (string)$label : $value);
        }
        return implode(', ', $parts);
    }

    /**
     * @param array<string, string> $map
     * @return array<string, string>
     */
    private function translateMap(array $map): array
    {
        $translated = [];
        foreach ($map as $key => $label) {
            $translated[$key] = $this->responder->translateLabel($label);
        }
        return $translated;
    }

    /**
     * @param array<string, bool|list<string>|string> $row
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function pageFieldFormContext(
        array $row,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'row' => $row,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->responder->withFilter($this->responder->url('pagefields/index'), $filter),
            'types' => $this->translateMap(FieldService::PAGE_TYPES),
            'groups' => $this->responder->groupLabelsFor(FieldService::PAGE_GROUPS),
        ];
    }

    public function pageFieldKey(ServerRequestInterface $request): string
    {
        return trim((string)($this->responder->query($request)['key'] ?? $this->responder->body($request)['key'] ?? ''));
    }

    public function pageFieldForm(ServerRequestInterface $request, string $key): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $editing = $key !== '';
        $managed = $editing ? $this->managedEntry('pageFields', $key) : null;
        if ($editing && $managed === null) {
            return $this->responder->error($this->responder->translate('fieldNotFound'), 404);
        }
        $action = $this->responder->actionUrl(
            $editing ? 'pagefields/edit' : 'pagefields/new',
            $editing ? ['key' => $key] : [],
            $filter,
        );
        if ($editing && $this->fields->isCoreField($key)) {
            return $this->coreFieldForm($request, $key, $managed, $filter, $action);
        }
        $heading = $this->responder->translate($editing
            ? ($managed['site'] ? 'editField' : 'overwriteField')
            : 'addField');
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('pagefields/form.twig', $this->pageFieldFormContext(
                $this->pageFieldRow($key, $editing ? $managed['definition'] : []),
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        try {
            [$postedKey, $field] = $this->managedFormParse(
                $body,
                $editing,
                $key,
                fn(array $b): array => $this->fields->pageField($b),
                'pageFields',
                'Invalid field key.',
                'Duplicate field key.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updatePageField($key, $field)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->savePageField($postedKey, $field);
            }
        } catch (Throwable $e) {
            return $this->responder->render('pagefields/form.twig', $this->pageFieldFormContext(
                $this->pageFieldRow($editing ? $key : (string)($body['key'] ?? ''), $body),
                $this->pageFieldErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'fieldSaved',
            'pagefields/index',
            $filter,
            'pagefields/edit',
            ['key' => $postedKey],
        );
    }

    /**
     * Reduced edit form for core fields in the unified list: label, group
     * and the enabled switch, plus the widget type except for mandatory
     * fields — the key is structural and stays fixed.
     * Mandatory fields (title/layout/type) always stay enabled.
     *
     * @param array<string, mixed> $managed
     */
    private function coreFieldForm(
        ServerRequestInterface $request,
        string $key,
        array $managed,
        string $filter,
        string $action,
    ): ResponseInterface {
        $definition = $this->fields->allFields()[$key] ?? $managed['definition'];
        $definition = is_array($definition) ? $definition : [];
        $heading = $this->responder->translate($managed['site'] ? 'editCoreField' : 'overwriteCoreField');
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('pagefields/core-form.twig', $this->coreFieldFormContext(
                $key,
                $definition,
                [],
                $action,
                $heading,
                $filter,
                $managed,
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        try {
            [, $field] = $this->managedFormParse(
                $body,
                true,
                $key,
                fn(array $b): array => [$key, $this->fields->coreField($key, $b, $definition)],
                'pageFields',
                'Invalid field key.',
                'Duplicate field key.',
            );
            if ($managed['site']) {
                if (!$this->dataSchema->updatePageField($key, $field)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->savePageField($key, $field);
            }
        } catch (Throwable $e) {
            $row = $definition;
            $row['label'] = (string)($body['label'] ?? '');
            if (!in_array($key, FieldService::MANDATORY_FIELDS, true) && isset($body['type'])) {
                $row['type'] = (string)$body['type'];
            }
            $row['group'] = (string)($body['group'] ?? '');
            $row['enabled'] = !empty($body['enabled']) || in_array($key, FieldService::MANDATORY_FIELDS, true);
            return $this->responder->render('pagefields/core-form.twig', $this->coreFieldFormContext(
                $key,
                $row,
                $this->pageFieldErrors($e),
                $action,
                $heading,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'fieldSaved',
            'pagefields/index',
            $filter,
            'pagefields/edit',
            ['key' => $key],
        );
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<string, string> $errors
     * @param array<string, mixed>|null $managed
     * @return array<string, mixed>
     */
    private function coreFieldFormContext(
        string $key,
        array $definition,
        array $errors,
        string $action,
        string $heading,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        $mandatory = in_array($key, FieldService::MANDATORY_FIELDS, true);
        return [
            'key' => $key,
            'label' => (string)($definition['label'] ?? ''),
            'type' => (string)($definition['type'] ?? 'text'),
            'group' => (string)($definition['group'] ?? ''),
            'enabled' => $mandatory || FieldService::isEnabled($definition),
            'mandatory' => $mandatory,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->responder->withFilter($this->responder->url('pagefields/index'), $filter),
            'groups' => $this->responder->groupLabelsFor(FieldService::PAGE_GROUPS),
            'types' => $this->translateMap(FieldService::PAGE_TYPES),
        ];
    }

    private function pageFieldErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid field key.', 'Duplicate field key.' => 'key',
            'Invalid field type.' => 'type',
            'Invalid field group.' => 'group',
            'Core fields are managed separately.' => 'key',
            default => 'common',
        };
        return [$key => $this->responder->translateException($e)];
    }

    public function pageFieldDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $key = trim((string)($this->responder->body($request)['key'] ?? ''));
        $filter = $this->responder->listFilter($request);
        $managed = $this->managedEntry('pageFields', $key);
        if ($managed === null) {
            return $this->responder->error($this->responder->translate('fieldNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->responder->error($this->responder->translate('fieldCannotDelete'), 400);
        }
        if (!$this->dataSchema->removePageField($key)) {
            return $this->responder->error($this->responder->translate('fieldNotFound'), 404);
        }
        $this->session->flash('success', $this->responder->translate(
            $managed['override'] ? 'fieldDefaultRestored' : 'fieldDeleted',
        ));
        return $this->responder->redirectToList('pagefields/index', $filter);
    }
}
