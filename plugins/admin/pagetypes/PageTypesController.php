<?php

declare(strict_types=1);

namespace herbie\plugins\admin\pagetypes;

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

final class PageTypesController extends ManagedControllerBase
{
    public function __construct(
        private readonly PageTypeService $pageTypes,
        private readonly FieldService $fields,
        ManagedConfigService $managedConfig,
        DataSchemaService $dataSchema,
        Session $session,
        Responder $responder,
    ) {
        parent::__construct($managedConfig, $dataSchema, $session, $responder);
    }

    public function pageTypes(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->pageTypesIndex($request);
            case 'new':
                return $this->typeForm($request, '');
            case 'edit':
                return $this->typeForm($request, $this->typeValue($request));
            case 'delete':
                return $this->typeDelete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function pageTypesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $types = [];
        foreach ($this->managedConfig->entries('pageTypes', $filter) as $value => $managed) {
            $types[] = array_replace([
                'value' => (string)$value,
                'label' => $this->typeLabel($value, $managed['definition']),
                'managed' => $managed,
            ], $this->managedRowActions(
                'pagetypes/edit',
                ['value' => $value],
                'pagetypes/delete',
                $managed,
                $filter,
            ));
        }
        return $this->responder->render('pagetypes/index.twig', array_replace([
            'pageTypes' => $types,
        ], $this->overviewContext('pagetypes/index', $filter, 'noTypes')));
    }

    public function typeValue(ServerRequestInterface $request): string
    {
        return trim((string)($this->responder->query($request)['value'] ?? $this->responder->body($request)['value'] ?? ''));
    }

    /**
     * @param array<string, string> $errors
     * @param list<string> $selectedFields
     * @return array<string, mixed>
     */
    private function typeFormContext(
        string $value,
        string $label,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
        array $selectedFields = [],
    ): array {
        return [
            'value' => $value,
            'label' => $label,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->responder->withFilter($this->responder->url('pagetypes/index'), $filter),
            'customFieldGroups' => $this->fieldGroups($this->assignableCustomFields()),
            'coreFieldGroups' => $this->fieldGroups($this->assignableCoreFields()),
            'systemFieldOptions' => $this->systemFieldOptions(),
            'selectedFields' => $selectedFields,
        ];
    }

    public function typeForm(ServerRequestInterface $request, string $value): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $editing = $value !== '';
        $managed = $editing ? $this->managedEntry('pageTypes', $value) : null;
        if ($editing && $managed === null) {
            return $this->responder->error($this->responder->translate('typeNotFound'), 404);
        }
        $action = $this->responder->actionUrl(
            $editing ? 'pagetypes/edit' : 'pagetypes/new',
            $editing ? ['value' => $value] : [],
            $filter,
        );
        $heading = $this->responder->translate($editing
            ? ($managed['site'] ? 'editType' : 'overwriteType')
            : 'addType');
        if ($request->getMethod() === 'GET') {
            $label = $editing ? $this->typeLabel($value, $managed['definition']) : '';
            return $this->responder->render('pagetypes/form.twig', $this->typeFormContext(
                $value,
                $label,
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
                $editing
                    ? $this->definitionFields($managed['definition'] ?? [])
                    : array_keys($this->assignableCoreFields()),
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        try {
            [$postedValue, $type] = $this->managedFormParse(
                $body,
                $editing,
                $value,
                fn(array $b): array => $this->pageTypes->type($b, array_keys($this->fields->assignableFields())),
                'pageTypes',
                'Invalid page type.',
                'Page type already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updatePageType($value, $type)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->savePageType($postedValue, $type);
            }
        } catch (Throwable $e) {
            return $this->responder->render('pagetypes/form.twig', $this->typeFormContext(
                $editing ? $value : (string)($body['value'] ?? ''),
                (string)($body['label'] ?? ''),
                $this->typeErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
                $this->definitionFields($body),
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'typeSaved',
            'pagetypes/index',
            $filter,
            'pagetypes/edit',
            ['value' => $postedValue],
        );
    }

    private function typeErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid page type.', 'Page type already exists.' => 'value',
            'Invalid page type fields.' => 'fields',
            default => 'common',
        };
        return [$key => $this->responder->translateException($e)];
    }

    /** @return array<string, mixed> Assignable custom fields for the type form checkboxes. */
    private function assignableCustomFields(): array
    {
        return array_filter(
            $this->fields->assignableFields(),
            static fn(mixed $field, string $key): bool => !FieldService::isCoreKeyName($key),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array<string, mixed> Assignable optional core fields for the type form checkboxes. */
    private function assignableCoreFields(): array
    {
        return array_filter(
            $this->fields->assignableFields(),
            static fn(mixed $field, string $key): bool => FieldService::isCoreKeyName($key),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Checkbox options grouped by field group (in the canonical group
     * order, ungrouped fields last under an empty heading) so the picker
     * scans by the same groups as the page form.
     *
     * @param array<string, mixed> $fields
     * @return array<string, array<string, array{label: string, disabled: bool}>>
     */
    private function fieldGroups(array $fields): array
    {
        $groups = [];
        $grouped = [];
        foreach (FieldService::PAGE_GROUPS as $group) {
            $inGroup = array_filter(
                $fields,
                static fn(mixed $field): bool => is_array($field) && (string)($field['group'] ?? '') === $group,
                ARRAY_FILTER_USE_BOTH,
            );
            if ($inGroup !== []) {
                $groups[$this->responder->translateGroup($group)] = $this->fieldOptions($inGroup);
                $grouped = array_replace($grouped, $inGroup);
            }
        }
        $ungrouped = array_diff_key($fields, $grouped);
        if ($ungrouped !== []) {
            $groups[''] = $this->fieldOptions($ungrouped);
        }
        return $groups;
    }

    /**
     * Fields that always show and are never assigned per type: the
     * mandatory core fields and the enabled plugin-common system fields.
     * Shown as a read-only overview in the type form.
     *
     * @return array<string, string>
     */
    private function systemFieldOptions(): array
    {
        $options = [];
        foreach ($this->fields->fields() as $key => $field) {
            $always = $this->fields->isMandatoryField((string)$key) || $this->fields->isPluginCommonField((string)$key);
            if (!$always || (is_array($field) && !FieldService::isEnabled($field))) {
                continue;
            }
            $label = is_array($field) ? (string)($field['label'] ?? $key) : (string)$key;
            $options[$key] = $this->responder->translateLabel($label);
        }
        return $options;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, array{label: string, disabled: bool}>
     */
    private function fieldOptions(array $fields): array
    {
        $options = [];
        foreach ($fields as $key => $field) {
            $label = is_array($field) ? (string)($field['label'] ?? $key) : $key;
            $options[$key] = [
                'label' => $this->responder->translateLabel($label),
                'disabled' => is_array($field) && !FieldService::isEnabled($field),
            ];
        }
        return $options;
    }

    /**
     * @param array<string, mixed> $definition
     * @return list<string>
     */
    private function definitionFields(array $definition): array
    {
        $refs = $definition['fields'] ?? [];
        $list = [];
        foreach (is_array($refs) ? $refs : [] as $ref) {
            if (is_scalar($ref) && trim((string)$ref) !== '') {
                $list[] = trim((string)$ref);
            }
        }
        return $list;
    }

    public function typeDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $value = $this->typeValue($request);
        $filter = $this->responder->listFilter($request);
        $managed = $this->managedEntry('pageTypes', $value);
        if ($managed === null) {
            return $this->responder->error($this->responder->translate('typeNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->responder->error($this->responder->translate('typeCannotDelete'), 400);
        }
        if (!$this->dataSchema->removePageType($value)) {
            return $this->responder->error($this->responder->translate('typeNotFound'), 404);
        }
        $this->session->flash('success', $this->responder->translate(
            $managed['override'] ? 'typeDefaultRestored' : 'typeDeleted',
        ));
        return $this->responder->redirectToList('pagetypes/index', $filter);
    }
}
