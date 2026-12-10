<?php

declare(strict_types=1);

namespace herbie\plugins\admin\contenttypes;

use herbie\plugins\admin\support\ManagedConfigService;
use herbie\plugins\admin\support\ManagedControllerBase;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

final class ContentTypesController extends ManagedControllerBase
{
    public function __construct(
        private readonly ContentTypeService $contentTypes,
        ManagedConfigService $managedConfig,
        DataSchemaService $dataSchema,
        Session $session,
        Responder $responder,
    ) {
        parent::__construct($managedConfig, $dataSchema, $session, $responder);
    }

    public function contentTypes(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->contentTypesIndex($request);
            case 'new':
                return $this->contentTypeForm($request, '');
            case 'edit':
                return $this->contentTypeForm($request, $this->contentTypeValue($request));
            case 'delete':
                return $this->contentTypeDelete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function contentTypesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $contentTypes = [];
        foreach ($this->managedConfig->entries('contentTypes', $filter) as $value => $managed) {
            $contentTypes[] = array_replace([
                'value' => (string)$value,
                'label' => $this->typeLabel($value, $managed['definition']),
                'managed' => $managed,
            ], $this->managedRowActions(
                'contenttypes/edit',
                ['value' => $value],
                'contenttypes/delete',
                $managed,
                $filter,
            ));
        }
        return $this->responder->render('content-types/index.twig', array_replace([
            'contentTypes' => $contentTypes,
        ], $this->overviewContext('contenttypes/index', $filter, 'noContentTypes')));
    }

    public function contentTypeValue(ServerRequestInterface $request): string
    {
        return trim((string)($this->responder->query($request)['value'] ?? $this->responder->body($request)['value'] ?? ''));
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function contentTypeFormContext(
        string $value,
        string $label,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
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
            'indexUrl' => $this->responder->withFilter($this->responder->url('contenttypes/index'), $filter),
        ];
    }

    public function contentTypeForm(ServerRequestInterface $request, string $value): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $editing = $value !== '';
        $managed = $editing ? $this->managedEntry('contentTypes', $value) : null;
        if ($editing && $managed === null) {
            return $this->responder->error($this->responder->translate('contentTypeNotFound'), 404);
        }
        $action = $this->responder->actionUrl(
            $editing ? 'contenttypes/edit' : 'contenttypes/new',
            $editing ? ['value' => $value] : [],
            $filter,
        );
        $heading = $this->responder->translate($editing
            ? ($managed['site'] ? 'editContentType' : 'overwriteContentType')
            : 'addContentType');
        if ($request->getMethod() === 'GET') {
            $label = $editing ? $this->typeLabel($value, $managed['definition']) : '';
            return $this->responder->render('content-types/form.twig', $this->contentTypeFormContext(
                $value,
                $label,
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
            [$postedValue, $contentType] = $this->managedFormParse(
                $body,
                $editing,
                $value,
                fn(array $b): array => $this->contentTypes->type($b),
                'contentTypes',
                'Invalid content type.',
                'Content type already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updateContentType($value, $contentType)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->saveContentType($postedValue, $contentType);
            }
        } catch (Throwable $e) {
            return $this->responder->render('content-types/form.twig', $this->contentTypeFormContext(
                $editing ? $value : (string)($body['value'] ?? ''),
                (string)($body['label'] ?? ''),
                $this->contentTypeErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'contentTypeSaved',
            'contenttypes/index',
            $filter,
            'contenttypes/edit',
            ['value' => $postedValue],
        );
    }

    private function contentTypeErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid content type.', 'Content type already exists.' => 'value',
            default => 'common',
        };
        return [$key => $this->responder->translateException($e)];
    }

    public function contentTypeDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $value = $this->contentTypeValue($request);
        $filter = $this->responder->listFilter($request);
        $managed = $this->managedEntry('contentTypes', $value);
        if ($managed === null) {
            return $this->responder->error($this->responder->translate('contentTypeNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->responder->error($this->responder->translate('contentTypeCannotDelete'), 400);
        }
        if (!$this->dataSchema->removeContentType($value)) {
            return $this->responder->error($this->responder->translate('contentTypeNotFound'), 404);
        }
        $this->session->flash('success', $this->responder->translate(
            $managed['override'] ? 'contentTypeDefaultRestored' : 'contentTypeDeleted',
        ));
        return $this->responder->redirectToList('contenttypes/index', $filter);
    }
}
