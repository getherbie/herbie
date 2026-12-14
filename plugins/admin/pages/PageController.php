<?php

declare(strict_types=1);

namespace herbie\plugins\admin\pages;

use herbie\Config;
use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\support\MilkdownContext;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\support\UploadLimits;
use herbie\plugins\admin\users\Session;
use herbie\PreviewPayloadStore;
use herbie\PreviewToken;
use herbie\UrlManager;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

use function herbie\str_route_from_url;

final class PageController
{
    /** List-context parameters carried through write round trips (s. Responder::listParams). */
    private const array CONTEXT_KEYS = ['view', 'parent', 'q'];

    public function __construct(
        private readonly PageService $pages,
        private readonly FieldService $fields,
        private readonly MediaService $media,
        private readonly Session $session,
        private readonly Config $config,
        private readonly UrlManager $urlManager,
        private readonly ClockInterface $clock,
        private readonly PreviewPayloadStore $previewPayloads,
        private readonly MilkdownContext $milkdown,
        private readonly UploadLimits $uploadLimits,
        private readonly Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->index($request);
            case 'new':
                return $this->form($request, '');
            case 'edit':
                return $this->form($request, (string)($this->responder->query($request)['id'] ?? $this->responder->body($request)['id'] ?? ''));
            case 'move':
                return $this->move($request);
            case 'clipboard':
                return $this->clipboard($request);
            case 'paste':
                return $this->paste($request);
            case 'reorder':
                return $this->reorder($request);
            case 'delete':
                return $this->delete($request);
            case 'restore_backup':
                return $this->restoreBackup($request);
            case 'preview':
                return $this->preview($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->render('pages/index.twig', $this->pageIndexContext($request));
    }

    /**
     * Index page rows by id and group child ids by parent; pages
     * without a parent are roots, pages whose parent is missing are
     * orphans. Input order is preserved in every list.
     *
     * @param array<int, array<string, mixed>> $pages
     * @return array{byId: array<string, array<string, mixed>>, children: array<string, array<int, string>>, roots: array<int, string>, orphans: array<int, string>}
     */
    private function pageTree(array $pages): array
    {
        $byId = [];
        foreach ($pages as $page) {
            $byId[(string)$page['id']] = $page;
        }
        $children = [];
        $roots = [];
        $orphans = [];
        foreach ($pages as $page) {
            $parentId = (string)$page['parentId'];
            if ($parentId === '') {
                $roots[] = (string)$page['id'];
                continue;
            }
            if (!isset($byId[$parentId])) {
                $orphans[] = (string)$page['id'];
                continue;
            }
            $children[$parentId][] = (string)$page['id'];
        }
        return [
            'byId' => $byId,
            'children' => $children,
            'roots' => $roots,
            'orphans' => $orphans,
        ];
    }

    /**
     * Breadcrumb trail from the selected parent up to the topmost
     * ancestor (the implicit root is skipped), guarded against
     * parent cycles and capped at 20 entries.
     *
     * @param array<string, array<string, mixed>> $byId
     * @return array<int, array{id: string, title: mixed}>
     */
    private function pageTrail(array $byId, string $parent, string $implicitRoot): array
    {
        $trail = [];
        $seen = [];
        $cursor = $parent;
        while ($cursor !== '' && isset($byId[$cursor]) && !isset($seen[$cursor]) && count($trail) < 20) {
            if ($cursor !== $implicitRoot) {
                array_unshift($trail, ['id' => $cursor, 'title' => $byId[$cursor]['title']]);
            }
            $seen[$cursor] = true;
            $cursor = (string)$byId[$cursor]['parentId'];
        }
        return $trail;
    }

    /**
     * Rows shown in the page list plus the effective view: a search
     * always shows the flat result (and reports view "flat"), flat
     * view keeps every page, tree view drills into the selected
     * parent (with the implicit root kept as a row at the top level).
     *
     * @param array<int, array<string, mixed>> $pages
     * @param array<string, array<string, mixed>> $byId
     * @param array<string, array<int, string>> $children
     * @param array<int, string> $roots
     * @return array{0: array<int, array<string, mixed>>, 1: string}
     */
    private function visiblePages(
        array $pages,
        array $byId,
        array $children,
        array $roots,
        string $view,
        string $parent,
        string $implicitRoot,
        string $search,
    ): array {
        // Tree view is a folder drilldown: only direct children of the selected
        // parent are shown. Flat view keeps the full finder order.
        $visibleIds = $parent === ''
            ? ($implicitRoot !== '' ? ($children[$implicitRoot] ?? []) : $roots)
            : ($children[$parent] ?? []);
        // The implicit root is still a real page, so keep it reachable in tree
        // view as a normal row above its children.
        if ($view === 'tree' && $parent === '' && $implicitRoot !== '') {
            array_unshift($visibleIds, $implicitRoot);
        }
        $visible = $search !== ''
            ? array_values(array_filter(
                $pages,
                static fn(array $page): bool => mb_stripos((string)($page['title'] ?? ''), $search) !== false
                    || mb_stripos((string)($page['route'] ?? ''), $search) !== false,
            ))
            : ($view === 'flat'
                ? $pages
                : array_map(static function (string $id) use ($byId): array {
                    $page = $byId[$id];
                    $page['depth'] = 0;
                    return $page;
                }, $visibleIds));
        if ($search !== '') {
            $view = 'flat';
        }
        return [$visible, $view];
    }

    /** @return array<string, mixed> */
    private function pageIndexContext(ServerRequestInterface $request): array
    {
        $query = $this->responder->query($request);
        $view = ($query['view'] ?? '') === 'flat' ? 'flat' : 'tree';
        $originView = $view;
        $parent = (string)($query['parent'] ?? '');
        $search = trim((string)($query['q'] ?? ''));
        $pages = $this->pages->all();
        $previewToken = $this->previewToken();
        foreach ($pages as &$page) {
            $page['previewUrl'] = ($page['publicationState'] ?? 'published') !== 'published'
                ? $this->previewUrl((string)($page['route'] ?? ''), $previewToken)
                : '';
        }
        unset($page);

        ['byId' => $byId, 'children' => $children, 'roots' => $roots, 'orphans' => $orphans] = $this->pageTree($pages);
        // A single root page (usually the homepage) is an implementation detail
        // of the file layout, not a real folder level. Skip it in tree view.
        $implicitRoot = count($roots) === 1 ? $roots[0] : '';
        if ($parent === $implicitRoot) {
            $parent = '';
        }
        if ($parent !== '' && !isset($byId[$parent])) {
            $parent = '';
        }

        $trail = $this->pageTrail($byId, $parent, $implicitRoot);

        [$visible, $view] = $this->visiblePages($pages, $byId, $children, $roots, $view, $parent, $implicitRoot, $search);

        $pageClipboard = $this->session->pageClipboard();
        $pageClipboardTargetName = '';
        if ($pageClipboard !== null) {
            $pageClipboardTargetName = $pageClipboard['isBranch']
                ? basename(dirname($pageClipboard['id']))
                : basename($pageClipboard['id']);
        }
        $pageClipboardTargetPath = $this->levelFolderPath($parent);

        $listUrl = $this->responder->url('pages/index');
        $flatUrl = $listUrl . '?view=flat';
        $treeUrl = $listUrl . '?view=tree' . ($parent === '' ? '' : '&parent=' . rawurlencode($parent));
        $upParent = $parent === '' ? '' : $byId[$parent]['parentId'];
        $upParam = $upParent === '' || $upParent === $implicitRoot || !isset($byId[$upParent])
            ? ''
            : '&parent=' . rawurlencode($upParent);

        return [
            'pages' => $visible,
            'view' => $view,
            'parent' => $parent,
            'parentTitle' => $parent === '' ? '' : $byId[$parent]['title'],
            'homepageId' => $view === 'tree' ? $implicitRoot : '',
            'breadcrumb' => $trail,
            'flatUrl' => $flatUrl,
            'treeUrl' => $treeUrl,
            'upUrl' => $listUrl . '?view=tree' . $upParam,
            // Resetting a search returns to the view it was started from.
            'returnUrl' => $originView === 'tree' ? $treeUrl : $flatUrl,
            'originView' => $originView,
            'originParent' => $originView === 'tree' ? $parent : '',
            'query' => $search,
            'pageClipboard' => $pageClipboard,
            'pageClipboardTargetName' => $pageClipboardTargetName,
            'pageClipboardTargetPath' => $pageClipboardTargetPath,
            'orphanPages' => array_map(static fn(string $id): array => $byId[$id], $orphans),
            'duplicateRoutes' => $this->pages->duplicateRoutes(),
        ];
    }

    /**
     * Required-field errors for the page form: a non-empty title is
     * always required (under both error keys the template reads),
     * a file name only when creating a page.
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function pageFormErrors(array $values, bool $isNew): array
    {
        $errors = [];
        $required = $this->responder->translate('requiredFields');
        $title = $values['data']['title'] ?? null;
        if ($title !== null && (!is_string($title) || trim($title) === '')) {
            $errors['title'] = $required;
            $errors['data[title]'] = $required;
        }
        if ($isNew && $values['filename'] === '') {
            $errors['filename'] = $required;
        }
        return $errors;
    }

    public function form(ServerRequestInterface $request, string $id): ResponseInterface
    {
        $isNew = $id === '';
        if ($request->getMethod() === 'GET') {
            $values = $isNew ? $this->emptyPageValues() : $this->pageValues($id);
            if ($isNew) {
                $duplicateId = (string)($this->responder->query($request)['duplicate'] ?? '');
                if ($duplicateId !== '') {
                    $values = $this->pageValues($duplicateId);
                    if ($values !== null) {
                        $values['filename'] = $this->copyFilename($values);
                    }
                }
            }
            if ($values === null) {
                return $this->responder->error($this->responder->translate('pageNotFound'), 404);
            }
            if ($isNew && array_key_exists('status', $values['data'])) {
                $values['data']['status'] = 'draft';
            }
            if ($isNew && $values['segments'] === []) {
                // Show the content editor right away instead of only after
                // a layout change rebuilds the segment set.
                $values['segments'] = $this->segmentsForLayout($values);
            }
            return $this->responder->render('pages/form.twig', $this->pageContext($values, $id, [], $isNew, $this->listParams($this->responder->query($request))));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $returnParams = $this->listParams([
            'view' => $body['returnView'] ?? '',
            'parent' => $body['returnParent'] ?? '',
            'q' => $body['returnQuery'] ?? '',
        ]);
        $original = $isNew ? null : $this->pageValues($id);
        $legacyType = $this->legacyPageValue($body, $original, 'type');
        $legacyContentType = $this->legacyPageValue($body, $original, 'content_type');
        try {
            $values = $this->pageFormValues($body, $legacyType, $legacyContentType);
        } catch (Throwable $e) {
            // Invalid typed values (e.g. a malformed date/datetime) must
            // surface as a field error, not an unhandled exception.
            $values = $this->postedPageValues($body);
            return $this->responder->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $this->responder->fieldErrors($e),
                $isNew,
                $returnParams,
            ), 400);
        }
        if (!$isNew && $this->pages->find($id) === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        if (($body['form_preview'] ?? '') === '1') {
            $values['segments'] = $this->segmentsForLayout($values);
            foreach ($values['segments'] as $segment) {
                if ($segment['key'] === 'default') {
                    $values['content'] = $segment['content'];
                }
            }
            return $this->responder->render('pages/form.twig', $this->pageContext($values, $id, [], $isNew, $returnParams));
        }
        $errors = $this->pageFormErrors($values, $isNew);
        if ($errors !== []) {
            return $this->responder->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $errors,
                $isNew,
                $returnParams,
            ), 400);
        }
        try {
            $data = $this->pageData($values);
            if (!$isNew && $original !== null) {
                // An unchanged timestamp is no override: drop it so the
                // writer applies its default (preserve/backfill `created`,
                // stamp `modified`). A changed value is kept as override.
                foreach (['created', 'modified'] as $key) {
                    if (
                        array_key_exists($key, $data)
                        && (string)($values['data'][$key] ?? '') === (string)($original['data'][$key] ?? '')
                    ) {
                        unset($data[$key]);
                    }
                }
            }
            if (!array_key_exists('sort', $data)) {
                // Enforce an explicit sort value on save: the effective
                // legacy-derived value becomes part of the front matter.
                $sortValue = $isNew
                    ? $this->pages->derivedSort($values['parent'], $values['filename'])
                    : $this->existingSort($id);
                if ($sortValue !== null) {
                    $data['sort'] = $sortValue;
                }
            }
            if ($isNew) {
                $savedId = $this->pages->create($values['parent'], $values['filename'], $data, $this->pageSegments($values));
            } else {
                $this->pages->update($id, $data, $this->pageSegments($values), $this->session->user());
                $savedId = $id;
            }
        } catch (Throwable $e) {
            return $this->responder->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $this->responder->fieldErrors($e),
                $isNew,
                $returnParams,
            ), 400);
        }
        $this->session->flash('success', $this->responder->translate($isNew ? 'pageCreated' : 'pageUpdated'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('pages/index', $returnParams)
            : $this->responder->redirect('pages/edit', array_merge(['id' => $savedId], $returnParams));
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function pageContext(array $values, string $id, array $errors, bool $isNew, array $returnParams = []): array
    {
        $type = $values['data']['type'] ?? null;
        $contentType = $values['data']['content_type'] ?? null;
        $layout = is_string($values['data']['layout'] ?? null) ? $values['data']['layout'] : '';
        $labels = $this->fields->segmentLabels($layout);
        foreach ($values['segments'] as &$segment) {
            $segment['orphan'] = !array_key_exists((string)($segment['key'] ?? ''), $labels);
        }
        unset($segment);
        return [
            'values' => $values,
            'id' => $id,
            'isNew' => $isNew,
            'errors' => $errors,
            'returnView' => $returnParams['view'] ?? '',
            'returnParent' => $returnParams['parent'] ?? '',
            'returnQuery' => $returnParams['q'] ?? '',
            'query' => $returnParams['q'] ?? '',
            'backUrl' => $this->responder->url('pages/index') . ($returnParams === [] ? '' : '?' . http_build_query($returnParams)),
            'action' => $this->responder->url($isNew ? 'pages/new' : 'pages/edit'),
            'fields' => $this->fieldDefinitions(
                is_string($type) ? $type : null,
                is_string($contentType) ? $contentType : null,
                is_array($values['data'] ?? null) ? $values['data'] : [],
            ),
            'fieldGroups' => $this->responder->groupLabels(),
            'showRawData' => $this->fields->showRawData(),
            'parentOptions' => $this->pages->parentOptions($isNew ? '' : $id),
            'previewUrl' => $this->pagePreviewUrl($id),
            'previewConfigured' => $this->previewToken() !== '',
            'backups' => $id !== '' ? $this->pages->backups($id) : [],
            'backupRestoreUrl' => $this->responder->url('pages/restore_backup'),
            'backupHidden' => ['id' => $id],
            'milkdown' => $this->milkdown->bundleAvailable() && $this->milkdown->isMarkdownPage($values, $id),
            'milkdownFlavor' => $this->milkdown->flavor(),
            'milkdownMediaPathBase' => $this->milkdown->canonicalBase('/media/'),
            'milkdownRoutePathBase' => $this->milkdown->canonicalBase('/', true),
            'editorImageFiles' => $this->media->imageFileEntries(),
            'editorMediaFiles' => $this->media->allFileEntries(),
            'uploadMaxSize' => $this->uploadLimits->maxSize(),
            'editorPages' => $this->milkdown->editorPageOptions(),
        ];
    }

    private function previewToken(): string
    {
        $token = new PreviewToken($this->config, $this->clock);
        if (!$token->isConfigured()) {
            return '';
        }
        try {
            return $token->create();
        } catch (Throwable) {
            return '';
        }
    }

    private function previewUrl(string $route, string $token): string
    {
        if ($token === '') {
            return '';
        }
        $url = $this->urlManager->createUrl($route);
        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . 'preview=' . rawurlencode($token);
    }

    /**
     * Preview the current form state without saving: the posted values
     * are stored as a preview payload and the browser is redirected to
     * the frontend page carrying a preview token. New pages have no
     * route to resolve against yet, so they preview under the virtual
     * "new-page" route instead of a predicted one. (Previews created
     * within the same second share a payload file, since preview
     * tokens are deterministic per expiry second.)
     */
    public function preview(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $id = (string)($body['id'] ?? '');
        $isNew = $id === '';
        $page = $isNew ? null : $this->pages->find($id);
        if (!$isNew && $page === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        $original = $isNew ? null : $this->pageValues($id);
        $legacyType = $this->legacyPageValue($body, $original, 'type');
        $legacyContentType = $this->legacyPageValue($body, $original, 'content_type');
        $values = $this->pageFormValues($body, $legacyType, $legacyContentType);
        $errors = $this->pageFormErrors($values, $isNew);
        if ($errors !== []) {
            return $this->responder->render('pages/form.twig', $this->pageContext($values, $id, $errors, $isNew), 400);
        }
        try {
            $data = $this->pageData($values);
            // Mirror the persistence layer: the format comes from the
            // file extension unless the front matter sets it explicitly;
            // new pages take it from the posted file name instead.
            $data['format'] ??= pathinfo($isNew ? $values['filename'] : $id, PATHINFO_EXTENSION);
            if ($isNew && $data['format'] === '') {
                $data['format'] = 'md';
            }
            $segments = $this->pageSegments($values);
        } catch (Throwable $e) {
            return $this->responder->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $this->responder->fieldErrors($e),
                $isNew,
            ), 400);
        }
        if ($isNew) {
            $route = 'new-page';
        } else {
            $route = '';
            foreach ($this->pages->all() as $candidate) {
                if (($candidate['id'] ?? null) === $id) {
                    $route = (string)($candidate['route'] ?? '');
                    break;
                }
            }
        }
        $token = $this->previewPayloads->store($route, $data, $segments);
        return $this->responder->redirectToUrl($this->previewUrl($route, $token));
    }

    private function pagePreviewUrl(string $id): string
    {
        if ($id === '') {
            return '';
        }
        foreach ($this->pages->all() as $page) {
            if ($page['id'] === $id) {
                return ($page['publicationState'] ?? 'published') !== 'published'
                    ? $this->previewUrl((string)($page['route'] ?? ''), $this->previewToken())
                    : '';
            }
        }
        return '';
    }

    private function existingSort(string $id): ?int
    {
        foreach ($this->pages->all() as $page) {
            if ($page['id'] === $id) {
                return $page['sort'];
            }
        }
        return null;
    }

    /**
     * Suggest a collision-free "-copy" file name for a duplicated page
     * in the same parent folder.
     *
     * @param array<string, mixed> $values
     */
    private function copyFilename(array $values): string
    {
        $filename = (string)($values['filename'] ?? '');
        $parent = trim((string)($values['parent'] ?? ''), '/');
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        if ($stem === '') {
            return $filename;
        }
        $existing = [];
        foreach ($this->pages->all() as $page) {
            $existing[(string)$page['id']] = true;
        }
        $prefix = $parent !== '' ? $parent . '/' : '';
        $suffix = $extension !== '' ? '.' . $extension : '';
        $candidate = $stem . '-copy' . $suffix;
        $number = 2;
        while (isset($existing['@page/' . $prefix . $candidate])) {
            $candidate = $stem . '-copy-' . $number . $suffix;
            $number++;
        }
        return $candidate;
    }

    /** @return array{filename: string, parent: string} */
    private function pageLocation(string $id): array
    {
        if (!str_starts_with($id, '@page/')) {
            return ['filename' => '', 'parent' => ''];
        }
        $relative = substr($id, 6);
        $parent = dirname($relative);
        return [
            'filename' => basename($relative),
            'parent' => $parent === '.' || $parent === '/' ? '' : $parent,
        ];
    }

    public function move(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $id = $this->responder->id($request);
            if ($id === '' || $this->pages->find($id) === null) {
                return $this->responder->error($this->responder->translate('pageNotFound'), 404);
            }
            $location = $this->pageLocation($id);
            ['byId' => $byId, 'roots' => $roots] = $this->pageTree($this->pages->all());
            $implicitRoot = count($roots) === 1 ? $roots[0] : '';
            $breadcrumb = $this->pageTrail($byId, (string)($byId[$id]['parentId'] ?? ''), $implicitRoot);
            $query = $this->responder->query($request);
            $returnParams = $this->listParams($query);
            $hasDescendants = $this->pages->hasDescendants($id);
            // A branch root moves as a folder: the form then edits the
            // containing folder and the folder name, not the file name.
            $moveBranch = $hasDescendants && dirname($id) !== '@page';
            $folderName = basename($location['parent']);
            $parent = $location['parent'];
            if ($moveBranch) {
                $containing = dirname($parent);
                $parent = ($containing === '.' || $containing === '/') ? '' : $containing;
            }
            return $this->responder->render('pages/move.twig', [
                'id' => $id,
                'filename' => $location['filename'],
                'folderName' => $folderName,
                'parent' => $parent,
                'action' => $this->responder->url('pages/move'),
                'hasDescendants' => $hasDescendants,
                'moveBranch' => $moveBranch,
                'descendantCount' => count($this->pages->descendants($id)),
                'breadcrumb' => $breadcrumb,
                'pageTitle' => (string)($byId[$id]['title'] ?? ''),
                'returnView' => $returnParams['view'] ?? '',
                'returnParent' => $returnParams['parent'] ?? '',
                'returnQuery' => $returnParams['q'] ?? '',
                'backUrl' => $this->responder->url('pages/index') . ($returnParams === [] ? '' : '?' . http_build_query($returnParams)),
                'parentOptions' => $this->pages->parentOptions($id),
            ]);
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $id = (string)($body['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        $moveBranch = ($body['moveBranch'] ?? '') === '1';
        if ($this->pages->hasDescendants($id) && (!$moveBranch || dirname($id) === '@page')) {
            return $this->responder->error($this->responder->translate('pageHasChildrenMove'), 409);
        }
        $parentPath = (string)($body['parent'] ?? '');
        try {
            $createRedirects = ($body['createRedirects'] ?? '') === '1';
            if ($moveBranch) {
                $this->pages->moveBranch($id, $parentPath, (string)($body['filename'] ?? ''), $createRedirects);
            } else {
                $this->pages->move($id, $parentPath, (string)($body['filename'] ?? ''), $createRedirects);
            }
        } catch (Throwable $e) {
            $this->session->flash('danger', $this->responder->translateException($e));
            $returnParams = $this->listParams([
                'view' => $body['returnView'] ?? '',
                'parent' => $body['returnParent'] ?? '',
                'q' => $body['returnQuery'] ?? '',
            ]);
            return $this->responder->redirect('pages/move', array_merge(['id' => $id], $returnParams));
        }
        $this->session->flash('success', $this->responder->translate('pageMoved'));
        $params = [];
        $returnView = (string)($body['returnView'] ?? '');
        if ($returnView === 'flat' || $returnView === 'tree') {
            $params['view'] = $returnView;
        }
        $returnParent = (string)($body['returnParent'] ?? '');
        if ($returnParent !== '') {
            $params['parent'] = $returnParent;
        }
        $returnQuery = trim((string)($body['returnQuery'] ?? ''));
        if ($returnQuery !== '') {
            $params['q'] = $returnQuery;
        }
        return $this->responder->redirect('pages/index', $params);
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $id = (string)($this->responder->body($request)['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        $withDescendants = ($this->responder->body($request)['withDescendants'] ?? '') === '1';
        if ($this->pages->hasDescendants($id) && !$withDescendants) {
            return $this->responder->error($this->responder->translate('pageHasChildren'), 409);
        }
        try {
            if ($withDescendants) {
                $this->pages->deleteBranch($id, $this->session->user());
            } else {
                $this->pages->delete($id, $this->session->user());
            }
        } catch (Throwable $e) {
            $this->session->flash('danger', $this->responder->translateException($e));
            return $this->responder->redirect('pages/index', $this->listParams($this->responder->body($request)));
        }
        $this->session->flash('success', $this->responder->translate('pageTrashed'));
        return $this->responder->redirect('pages/index', $this->listParams($this->responder->body($request)));
    }

    /**
     * List view parameters (view/parent/search) carried through
     * clipboard and delete round trips.
     *
     * @param array<string, mixed> $body
     * @return array<string, string>
     */
    private function listParams(array $body): array
    {
        $params = [];
        foreach (self::CONTEXT_KEYS as $key) {
            $value = trim((string)($body[$key] ?? ''));
            if ($value === '' || ($key === 'view' && $value !== 'flat' && $value !== 'tree')) {
                continue;
            }
            $params[$key] = $value;
        }
        return $params;
    }

    private function levelFolderPath(string $parentId): string
    {
        if ($parentId === '') {
            return '';
        }
        return $this->pageLocation($parentId)['parent'];
    }

    /**
     * Marks a page for moving via the clipboard (mirrors the media
     * manager): the paste bar on the page list then provides the target
     * name, the destination is the level currently being viewed.
     */
    public function clipboard(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $mode = (string)($body['mode'] ?? '');
        if ($mode === 'cut' || $mode === 'copy') {
            $id = (string)($body['id'] ?? '');
            if ($id === '' || $this->pages->find($id) === null) {
                return $this->responder->error($this->responder->translate('pageNotFound'), 404);
            }
            $this->session->setPageClipboard($id, $mode, $this->pages->hasDescendants($id));
        } else {
            $this->session->clearPageClipboard();
        }
        return $this->responder->redirect('pages/index', $this->listParams($body));
    }

    public function paste(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $clipboard = $this->session->pageClipboard();
        if ($clipboard === null) {
            return $this->responder->error($this->responder->translate('pageClipboardEmpty'), 400);
        }
        $id = $clipboard['id'];
        if ($this->pages->find($id) === null) {
            $this->session->clearPageClipboard();
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        $targetName = trim((string)($body['targetName'] ?? ''));
        $targetParent = array_key_exists('targetParent', $body)
            ? trim((string)$body['targetParent'], '/')
            : $this->levelFolderPath((string)($body['parent'] ?? ''));
        try {
            if ($clipboard['mode'] === 'copy') {
                $this->pages->copy($id, $targetParent, $targetName);
            } elseif ($this->pages->hasDescendants($id)) {
                $this->pages->moveBranch($id, $targetParent, $targetName, ($body['createRedirects'] ?? '') === '1');
            } else {
                $this->pages->move($id, $targetParent, $targetName, ($body['createRedirects'] ?? '') === '1');
            }
        } catch (Throwable $e) {
            $this->session->flash('danger', $this->responder->translateException($e));
            return $this->responder->redirect('pages/index', $this->listParams($body));
        }
        if ($clipboard['mode'] === 'copy') {
            $this->session->flash('success', $this->responder->translate('pageCopied'));
            return $this->responder->redirect('pages/index', $this->listParams($body));
        }
        $this->session->clearPageClipboard();
        $this->session->flash('success', $this->responder->translate('pageMoved'));
        return $this->responder->redirect('pages/index', $this->listParams($body));
    }

    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $id = (string)($body['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        try {
            $this->pages->reorder($id, (string)($body['direction'] ?? ''));
        } catch (Throwable $e) {
            $this->session->flash('danger', $this->responder->translateException($e));
            return $this->responder->redirect('pages/index', $this->listParams($body));
        }
        $this->session->flash('success', $this->responder->translate('pageReordered'));
        return $this->responder->redirect('pages/index', $this->listParams($body));
    }

    public function restoreBackup(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        $id = (string)($body['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->responder->error($this->responder->translate('pageNotFound'), 404);
        }
        $returnParams = $this->listParams([
            'view' => $body['returnView'] ?? '',
            'parent' => $body['returnParent'] ?? '',
            'q' => $body['returnQuery'] ?? '',
        ]);
        try {
            $this->pages->restoreBackup($id, (string)($body['backup'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            $this->session->flash('danger', $this->responder->translateException($e));
            return $this->responder->redirect('pages/edit', array_merge(['id' => $id], $returnParams));
        }
        $this->session->flash('success', $this->responder->translate('backupRestored'));
        return $this->responder->redirect('pages/edit', array_merge(['id' => $id], $returnParams));
    }

    /**
     * @return array{
     *     id: string, parent: string, filename: string,
     *     data: array<string, mixed>, unconfigured: array<string, mixed>,
     *     content: string, segments: array<int, array{key: string, label: string, content: string}>
     * }
     */
    private function emptyPageValues(): array
    {
        return [
            'id' => '',
            'parent' => '',
            'filename' => '',
            'data' => $this->defaultPageData($this->fields->fieldsFor(null)),
            'unconfigured' => [],
            'content' => '',
            'segments' => [],
        ];
    }

    /**
     * @param array<string, mixed> $definitions
     * @return array<string, mixed>
     */
    private function defaultPageData(array $definitions): array
    {
        $data = $this->fields->emptyValues($definitions);
        if (array_key_exists('type', $data) && ($data['type'] ?? '') === '') {
            // An empty type resolves to the default page type for field
            // visibility; preselect it so the form shows the effective type.
            $data['type'] = $this->fields->defaultPageType();
        }
        if (array_key_exists('twig', $data)) {
            $data['twig'] = true;
        }
        if (array_key_exists('cached', $data)) {
            $data['cached'] = true;
        }
        if (array_key_exists('status', $data) && $this->statusDefaultsToPublished($definitions)) {
            // An empty status means published in the core; show that
            // default instead of an unselected selection field.
            $data['status'] = 'published';
        }
        return $data;
    }

    /**
     * @param array<string, mixed> $definitions
     */
    private function statusDefaultsToPublished(array $definitions): bool
    {
        $status = $definitions['status'] ?? null;
        if (!is_array($status)) {
            return false;
        }
        $type = $status['type'] ?? null;
        if ($type !== 'togglegroup' && $type !== 'dropdownlist') {
            return false;
        }
        $items = $status['items'] ?? null;
        return is_array($items) && array_key_exists('published', $items);
    }

    /** @return array<string, mixed>|null */
    private function pageValues(string $id): ?array
    {
        $page = $this->pages->find($id);
        if ($page === null) {
            return null;
        }
        $values = $this->emptyPageValues();
        $data = is_array($page['data'] ?? null) ? $page['data'] : [];
        $configured = $this->fields->allFields();
        // Fields only appear for matching page types; a stored (non-empty)
        // value stays visible so it can still be edited or cleared.
        $visible = $this->fields->fieldsFor(
            is_string($data['type'] ?? null) ? $data['type'] : null,
            $data,
        );
        foreach ($visible as $key => $field) {
            if (array_key_exists($key, $data)) {
                $values['data'][$key] = $data[$key];
            }
        }
        // Show the effective timestamps (including the file-time fallback
        // for pages without front matter values), not just the raw ones.
        foreach ($this->pages->timestamps($id) as $key => $value) {
            if ($value !== '') {
                $values['data'][$key] = $value;
            }
        }
        $values['data'] = $this->fields->displayValues($configured, $values['data']);
        if (($values['data']['status'] ?? null) === '' && $this->statusDefaultsToPublished($configured)) {
            $values['data']['status'] = 'published';
        }
        $known = ['title', 'menu_title', 'layout', 'type', 'date', 'redirect', 'hidden', 'format', 'path', 'modified', 'route', 'parent_route', 'id', 'parent_id', 'created', 'cached', 'twig'];
        foreach ($data as $key => $value) {
            // Disabled fields are not rendered, but their stored values
            // must survive a replace-save: carry them as unconfigured
            // (hidden) values like unknown front matter keys.
            $disabled = is_array($configured[$key] ?? null) && !FieldService::isEnabled($configured[$key]);
            if ($disabled || (!array_key_exists($key, $configured) && !in_array($key, $known, true))) {
                $values['unconfigured'][$key] = $value;
            }
        }
        if (str_starts_with($id, '@page/')) {
            $relative = substr($id, 6);
            $values['filename'] = basename($relative);
            $parent = dirname($relative);
            $values['parent'] = $parent === '.' || $parent === '/' ? '' : $parent;
        }
        $segments = is_array($page['segments'] ?? null) ? $page['segments'] : [];
        $values['content'] = is_string($segments['default'] ?? null) ? $segments['default'] : '';
        $layout = is_string($data['layout'] ?? null) ? $data['layout'] : '';
        $labels = $this->fields->segmentLabels($layout);
        foreach ($labels as $key => $label) {
            $values['segments'][] = [
                'key' => $key,
                'label' => $this->responder->translateLabel($label),
                'content' => is_string($segments[$key] ?? null) ? $segments[$key] : '',
            ];
        }
        foreach ($segments as $key => $content) {
            $key = (string)$key;
            if ($key === 'default' || array_key_exists($key, $labels) || !is_string($content)) {
                continue;
            }
            $values['segments'][] = ['key' => $key, 'label' => $key, 'content' => $content];
        }
        return $values;
    }

    /** @param array<string, mixed>|null $original */
    private function legacyPageValue(array $body, ?array $original, string $key): ?string
    {
        if ($original === null) {
            return null;
        }
        $posted = is_array($body['data'] ?? null) ? ($body['data'][$key] ?? null) : null;
        if (!is_string($posted) || $posted === '' || ($original['data'][$key] ?? null) !== $posted) {
            return null;
        }
        return $posted;
    }

    /**
     * Best-effort form values from the raw POST body, used to re-render the
     * form after a typed-field validation error (when pageFormValues()
     * itself threw and no converted values exist).
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function postedPageValues(array $body): array
    {
        $values = $this->emptyPageValues();
        $values['id'] = is_string($body['id'] ?? null) ? $body['id'] : '';
        $values['parent'] = is_string($body['parent'] ?? null) ? $body['parent'] : '';
        $values['filename'] = is_string($body['filename'] ?? null) ? $body['filename'] : '';
        $postedData = is_array($body['data'] ?? null) ? $body['data'] : [];
        $values['data'] = $this->defaultPageData($this->fields->fieldsFor(
            is_string($postedData['type'] ?? null) ? $postedData['type'] : null,
            $postedData,
        ));
        foreach ($postedData as $key => $value) {
            if (is_scalar($value) && array_key_exists($key, $values['data'])) {
                $values['data'][$key] = (string)$value;
            }
        }
        $values['unconfigured'] = $this->responder->decodeMap($body['unconfigured'] ?? []);
        $postedSegments = is_array($body['segments'] ?? null) ? $body['segments'] : [];
        foreach ($postedSegments as $key => $segment) {
            if (!is_array($segment)) {
                continue;
            }
            $values['segments'][] = [
                'key' => (string)$key,
                'label' => is_string($segment['label'] ?? null) ? $segment['label'] : (string)$key,
                'content' => is_string($segment['content'] ?? null) ? $segment['content'] : '',
            ];
            if ((string)$key === 'default') {
                $values['content'] = is_string($segment['content'] ?? null) ? $segment['content'] : '';
            }
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $body
     * @param string|null $legacyType A stored page type that is no longer managed.
     * @param string|null $legacyContentType A stored content type that is no longer managed.
     * @return array<string, mixed>
     */
    private function pageFormValues(
        array $body,
        ?string $legacyType = null,
        ?string $legacyContentType = null,
    ): array {
        $values = $this->emptyPageValues();
        $values['id'] = is_string($body['id'] ?? null) ? $body['id'] : '';
        $values['parent'] = is_string($body['parent'] ?? null) ? $body['parent'] : '';
        $values['filename'] = is_string($body['filename'] ?? null) ? $body['filename'] : '';
        $postedData = is_array($body['data'] ?? null) ? $body['data'] : [];
        $values['data'] = $this->fields->values(
            $this->fieldDefinitions($legacyType, $legacyContentType, $postedData),
            $postedData,
        );
        $values['unconfigured'] = $this->responder->decodeMap($body['unconfigured'] ?? []);
        $postedSegments = is_array($body['segments'] ?? null) ? $body['segments'] : [];
        foreach ($postedSegments as $key => $segment) {
            $key = (string)$key;
            if (!is_array($segment)) {
                continue;
            }
            $values['segments'][] = [
                'key' => $key,
                'label' => is_string($segment['label'] ?? null) ? $segment['label'] : $key,
                'content' => is_string($segment['content'] ?? null) ? $segment['content'] : '',
            ];
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function pageData(array $values): array
    {
        $data = array_filter(
            $values['data'],
            static fn(mixed $value): bool => $value !== '' && $value !== [] && $value !== null,
        );
        return array_replace($data, $values['unconfigured']);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function pageSegments(array $values): array
    {
        $segments = [];
        foreach ($values['segments'] as $segment) {
            $key = trim($segment['key']);
            if ($key === '') {
                $key = 'default';
            }
            if (preg_match('/^[A-Za-z0-9_-]+$/', $key) === 1) {
                $segments[$key] = $segment['content'];
            }
        }
        if (!isset($segments['default'])) {
            $segments['default'] = $values['content'];
        }
        return $segments;
    }

    /**
     * Rebuilds the segment editors for the posted layout, keeping posted
     * contents by segment key. Segments not defined by the layout are kept.
     *
     * @param array<string, mixed> $values
     * @return array<int, array{key: string, label: string, content: string}>
     */
    private function segmentsForLayout(array $values): array
    {
        $posted = [];
        foreach ($values['segments'] as $segment) {
            $key = trim((string)($segment['key'] ?? ''));
            if ($key === '') {
                $key = 'default';
            }
            $posted[$key] = [
                'label' => (string)($segment['label'] ?? $key),
                'content' => (string)($segment['content'] ?? ''),
            ];
        }
        $layout = is_string($values['data']['layout'] ?? null) ? $values['data']['layout'] : '';
        $segments = [];
        foreach ($this->fields->segmentLabels($layout) as $key => $label) {
            $segments[] = [
                'key' => $key,
                'label' => $this->responder->translateLabel($label),
                'content' => $posted[$key]['content'] ?? '',
            ];
            unset($posted[$key]);
        }
        foreach ($posted as $key => $segment) {
            $segments[] = [
                'key' => $key,
                'label' => $segment['label'],
                'content' => $segment['content'],
            ];
        }
        return $segments;
    }

    /**
     * Field definitions visible for the page described by $data (its `type`
     * front matter value, plus keys with a value already present in $data).
     *
     * @param string|null $legacyType A stored page type that is no longer managed.
     * @param string|null $legacyContentType A stored content type that is no longer managed.
     * @param array<string, mixed> $data
     * @return array<string, array<string, mixed>>
     */
    private function fieldDefinitions(
        ?string $legacyType = null,
        ?string $legacyContentType = null,
        array $data = [],
    ): array {
        $visible = $this->fields->fieldsFor(
            is_string($data['type'] ?? null) ? $data['type'] : null,
            $data,
        );
        $fields = $this->responder->localizeFields($this->fields->withItems($visible, $this->media->imageFiles()));
        $fields = $this->withLegacyItem($fields, 'type', $legacyType);
        return $this->withLegacyItem($fields, 'content_type', $legacyContentType);
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, array<string, mixed>>
     */
    private function withLegacyItem(array $fields, string $key, ?string $value): array
    {
        if ($value === null || $value === '' || !isset($fields[$key]['resolvedItems'])) {
            return $fields;
        }
        $items = is_array($fields[$key]['resolvedItems']) ? $fields[$key]['resolvedItems'] : [];
        if (!array_key_exists($value, $items)) {
            $items[$value] = $value;
            $fields[$key]['resolvedItems'] = $items;
        }
        return $fields;
    }
}
