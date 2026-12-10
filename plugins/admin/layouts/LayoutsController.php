<?php

declare(strict_types=1);

namespace herbie\plugins\admin\layouts;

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

final class LayoutsController extends ManagedControllerBase
{
    public function __construct(
        private readonly LayoutService $layoutService,
        ManagedConfigService $managedConfig,
        DataSchemaService $dataSchema,
        Session $session,
        Responder $responder,
    ) {
        parent::__construct($managedConfig, $dataSchema, $session, $responder);
    }

    public function layouts(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->layoutsIndex($request);
            case 'new':
                return $this->layoutForm($request, '');
            case 'edit':
                return $this->layoutForm($request, $this->layoutFile($request));
            case 'delete':
                return $this->layoutDelete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function layoutsIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $layouts = [];
        foreach ($this->managedConfig->entries('layouts', $filter) as $file => $managed) {
            $layouts[] = array_replace([
                'file' => (string)$file,
                'name' => pathinfo((string)$file, PATHINFO_FILENAME),
                'segments' => $this->layoutSegments($managed['definition']),
                'exists' => $this->layoutService->exists((string)$file),
                'managed' => $managed,
            ], $this->managedRowActions(
                'layouts/edit',
                ['file' => $file],
                'layouts/delete',
                $managed,
                $filter,
            ));
        }
        return $this->responder->render('layouts/index.twig', array_replace([
            'layouts' => $layouts,
        ], $this->overviewContext('layouts/index', $filter, 'noLayouts')));
    }

    public function layoutFile(ServerRequestInterface $request): string
    {
        return trim((string)($this->responder->query($request)['file'] ?? $this->responder->body($request)['file'] ?? ''));
    }

    /**
     * @param array<int, array{key: string, label: string}> $segments
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function layoutFormContext(
        string $file,
        array $segments,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'file' => $file,
            'layoutName' => $file !== '' ? pathinfo($file, PATHINFO_FILENAME) : '',
            'segments' => $segments,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->responder->withFilter($this->responder->url('layouts/index'), $filter),
        ];
    }

    public function layoutForm(ServerRequestInterface $request, string $file): ResponseInterface
    {
        $filter = $this->responder->listFilter($request);
        $editing = $file !== '';
        $managed = $editing ? $this->managedEntry('layouts', $file) : null;
        if ($editing && $managed === null) {
            return $this->responder->error($this->responder->translate('layoutNotFound'), 404);
        }
        $action = $this->responder->actionUrl(
            $editing ? 'layouts/edit' : 'layouts/new',
            $editing ? ['file' => $file] : [],
            $filter,
        );
        $heading = $this->responder->translate($editing
            ? ($managed['site'] ? 'editLayout' : 'overwriteLayout')
            : 'addLayout');
        if ($request->getMethod() === 'GET') {
            $segments = $editing
                ? $this->layoutSegments($managed['definition'])
                : [['key' => '', 'label' => $this->responder->translateLabel('Content')]];
            return $this->responder->render('layouts/form.twig', $this->layoutFormContext(
                $file,
                $segments,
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
            [$postedFile, $layout] = $this->managedFormParse(
                $body,
                $editing,
                $file,
                fn(array $b): array => $this->layoutService->layout($b),
                'layouts',
                'Invalid layout file name.',
                'Layout already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updateLayout($file, $layout)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->saveLayout($postedFile, $layout);
            }
        } catch (Throwable $e) {
            return $this->responder->render('layouts/form.twig', $this->layoutFormContext(
                $editing ? $file : (string)($body['file'] ?? ''),
                $this->postedSegmentRows($body),
                $this->layoutErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'layoutSaved',
            'layouts/index',
            $filter,
            'layouts/edit',
            ['file' => $postedFile],
        );
    }

    private function postedSegmentRows(array $body): array
    {
        $posted = is_array($body['segments'] ?? null) ? array_values($body['segments']) : [];
        $rows = [];
        foreach ($posted as $row) {
            if (is_array($row)) {
                $rows[] = [
                    'key' => (string)($row['key'] ?? ''),
                    'label' => (string)($row['label'] ?? ''),
                ];
            }
        }
        return $rows === [] ? [['key' => '', 'label' => '']] : $rows;
    }

    /**
     * @param array<string, mixed> $layout
     * @return array<int, array{key: string, label: string}>
     */
    private function layoutSegments(array $layout): array
    {
        $segments = $layout['segments'] ?? [];
        $rows = [];
        foreach (is_array($segments) ? $segments : [] as $key => $label) {
            $rows[] = [
                'key' => (string)$key,
                'label' => $this->responder->translateLabel(is_scalar($label) ? (string)$label : (string)$key),
            ];
        }
        return $rows === [] ? [['key' => '', 'label' => $this->responder->translateLabel('Content')]] : $rows;
    }

    private function layoutErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid layout file name.', 'Layout file not found.', 'Layout already exists.' => 'file',
            'Invalid layout segment.' => 'segments',
            default => 'common',
        };
        return [$key => $this->responder->translateException($e)];
    }

    public function layoutDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $file = $this->layoutFile($request);
        $filter = $this->responder->listFilter($request);
        $managed = $this->managedEntry('layouts', $file);
        if ($managed === null) {
            return $this->responder->error($this->responder->translate('layoutNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->responder->error($this->responder->translate('layoutCannotDelete'), 400);
        }
        if (!$this->dataSchema->removeLayout($file)) {
            return $this->responder->error($this->responder->translate('layoutNotFound'), 404);
        }
        $this->session->flash('success', $this->responder->translate(
            $managed['override'] ? 'layoutDefaultRestored' : 'layoutDeleted',
        ));
        return $this->responder->redirectToList('layouts/index', $filter);
    }
}
