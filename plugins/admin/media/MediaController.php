<?php

declare(strict_types=1);

namespace herbie\plugins\admin\media;

use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\support\IconRenderer;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\support\UploadLimits;
use herbie\plugins\admin\users\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

final class MediaController
{
    /** List-context parameters carried through write round trips (s. Responder::listParams). */
    private const array CONTEXT_KEYS = ['q'];

    public function __construct(
        private readonly MediaService $media,
        private readonly Session $session,
        private readonly IconRenderer $icons,
        private readonly UploadLimits $uploadLimits,
        private readonly Responder $responder,
    ) {}

    private function redirectToIndex(string $dir, ServerRequestInterface $request): ResponseInterface
    {
        $params = array_merge(['dir' => $dir], $this->responder->listParams($request, self::CONTEXT_KEYS));
        return $this->responder->redirect('media/index', $params);
    }

    /** @return array{isDir: bool, path: string}|null */
    private function entry(string $dir, string $name): ?array
    {
        $listing = $this->media->all($dir);
        $isDir = in_array($name, $listing['dirs'], true);
        $exists = $isDir;
        foreach ($listing['files'] as $listedFile) {
            $exists = $exists || $listedFile['name'] === $name;
        }
        if ($name === '' || !$exists) {
            return null;
        }
        return [
            'isDir' => $isDir,
            'path' => $dir === '' ? $name : $dir . '/' . $name,
        ];
    }

    public function upload(ServerRequestInterface $request, string $dir, bool $postTooLarge): ResponseInterface
    {
        $wantsJson = str_contains($request->getHeaderLine('Accept'), 'application/json');
        if ($postTooLarge) {
            if ($wantsJson) {
                return $this->responder->jsonResponse(['files' => [], 'errors' => [$this->responder->translate('fileTooLarge')]], 413);
            }
            $this->session->flash('danger', $this->responder->translate('fileTooLarge'));
            return $this->redirectToIndex($dir, $request);
        }
        try {
            $uploadResult = $this->processUpload($dir, $request);
        } catch (\InvalidArgumentException $e) {
            if ($wantsJson) {
                return $this->responder->jsonResponse(['files' => [], 'errors' => [$this->responder->translateException($e)]], 422);
            }
            throw $e;
        }
        if ($wantsJson) {
            $fileIcon = $this->icons->fileIcon(...);
            $files = array_map(
                fn(string $path): array => [
                    'name' => basename($path),
                    'path' => $path,
                    'icon' => $fileIcon($path),
                ],
                $uploadResult['files'] ?? [],
            );
            return $this->responder->jsonResponse(
                ['files' => $files, 'errors' => $uploadResult['errors']],
                $uploadResult['errors'] === [] ? 200 : 422,
            );
        }
        if ($uploadResult['uploaded'] > 0) {
            $this->session->flash('success', $this->responder->translate('uploadSuccess'));
        }
        if ($uploadResult['errors'] !== []) {
            $this->session->flash(
                'danger',
                $this->responder->translate('uploadErrors') . ' ' . implode(', ', $uploadResult['errors']) . '.',
            );
        }
        return $this->redirectToIndex($dir, $request);
    }

    public function index(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        $listing = $this->media->all($dir);
        $query = trim((string)($this->responder->query($request)['q'] ?? ''));
        if ($query !== '') {
            $listing['dirs'] = array_values(array_filter(
                $listing['dirs'],
                static fn(string $name): bool => mb_stripos($name, $query) !== false,
            ));
            $listing['files'] = array_values(array_filter(
                $listing['files'],
                static fn(array $file): bool => mb_stripos((string)$file['name'], $query) !== false,
            ));
        }
        $uploadMaxSize = $this->uploadLimits->maxSize();
        $uploadPostMaxSize = $this->uploadLimits->postMaxSize();
        $paths = [];
        foreach ($listing['dirs'] as $folder) {
            $paths[] = $dir === '' ? $folder : $dir . '/' . $folder;
        }
        foreach ($listing['files'] as $file) {
            $paths[] = $dir === '' ? $file['name'] : $dir . '/' . $file['name'];
        }
        return $this->responder->render('media/index.twig', [
            'dir' => $dir,
            'query' => $query,
            'listParams' => array_merge(['dir' => $dir], $this->responder->listParams($request, self::CONTEXT_KEYS)),
            'referenceCounts' => $this->media->referenceCounts($paths),
            'clipboard' => $this->session->mediaClipboard(),
            'uploadMaxSize' => $uploadMaxSize,
            'uploadPostMaxSize' => $uploadPostMaxSize,
        ] + $listing);
    }

    public function rename(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $name = (string)($this->responder->query($request)['name'] ?? '');
            $entry = $this->entry($dir, $name);
            if ($entry === null) {
                return $this->responder->error($this->responder->translate('notFound'), 404);
            }
            $actionUrl = $this->responder->url('media/rename');
            return $this->responder->render('media/rename.twig', [
                'dir' => $dir,
                'name' => $name,
                'query' => $this->responder->searchQuery($request),
                'listParams' => $this->responder->listParams($request, self::CONTEXT_KEYS),
                'isDir' => $entry['isDir'],
                'action' => $actionUrl,
            ]);
        }
        $this->media->rename(
            $dir,
            (string)($this->responder->body($request)['name'] ?? ''),
            (string)($this->responder->body($request)['newName'] ?? ''),
        );
        $this->session->flash('success', $this->responder->translate('mediaRenamed'));
        return $this->redirectToIndex($dir, $request);
    }

    public function references(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            return $this->responder->error($this->responder->translate('notFound'), 404);
        }
        $name = (string)($this->responder->query($request)['name'] ?? '');
        $entry = $this->entry($dir, $name);
        if ($entry === null) {
            return $this->responder->error($this->responder->translate('notFound'), 404);
        }

        return $this->responder->render('media/references.twig', [
            'dir' => $dir,
            'name' => $name,
            'query' => $this->responder->searchQuery($request),
            'listParams' => $this->responder->listParams($request, self::CONTEXT_KEYS),
            'isDir' => $entry['isDir'],
            'path' => $entry['path'],
            'references' => $this->media->references($entry['path']),
        ]);
    }

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        // An oversized POST body is discarded by PHP including the CSRF token;
        // the upload case below then reports the size problem instead of a 403.
        $postTooLarge = $action === 'upload' && $this->uploadLimits->exceedsPostSizeLimit($request);
        if (
            $action !== 'index'
            && !($action === 'rename' && $request->getMethod() === 'GET')
            && !($action === 'references' && $request->getMethod() === 'GET')
            && !$postTooLarge
        ) {
            if (!$this->responder->isPostWithValidCsrf($request)) {
                return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
            }
        }
        $dir = (string)($this->responder->body($request)['dir'] ?? $this->responder->query($request)['dir'] ?? '');
        try {
            switch ($action) {
                case 'index':
                    return $this->index($request, $dir);
                case 'folder':
                    $this->media->createFolder($dir, (string)($this->responder->body($request)['name'] ?? ''));
                    $this->session->flash('success', $this->responder->translate('folderCreated'));
                    return $this->redirectToIndex($dir, $request);
                case 'upload':
                    return $this->upload($request, $dir, $postTooLarge);
                case 'delete':
                    $this->media->delete($dir, (string)($this->responder->body($request)['name'] ?? ''), $this->session->user());
                    $this->session->flash('success', $this->responder->translate('mediaTrashed'));
                    return $this->redirectToIndex($dir, $request);
                case 'references':
                    return $this->references($request, $dir);
                case 'rename':
                    return $this->rename($request, $dir);
                case 'clipboard':
                    $mode = (string)($this->responder->body($request)['mode'] ?? '');
                    if ($mode === 'cut' || $mode === 'copy') {
                        $clipName = (string)($this->responder->body($request)['name'] ?? '');
                        $isDir = in_array($clipName, $this->media->all($dir)['dirs'], true);
                        $this->session->setMediaClipboard($dir, $clipName, $mode, $isDir);
                    } else {
                        $this->session->clearMediaClipboard();
                    }
                    return $this->redirectToIndex($dir, $request);
                case 'paste':
                    $clipboard = $this->session->mediaClipboard();
                    if ($clipboard === null) {
                        throw new \InvalidArgumentException('Media clipboard is empty.');
                    }
                    $targetName = (string)($this->responder->body($request)['targetName'] ?? $clipboard['name']);
                    if ($clipboard['mode'] === 'cut') {
                        $target = ($dir === '' ? '' : $dir . '/') . $targetName;
                        $this->media->move($clipboard['dir'], $clipboard['name'], $target);
                        $this->session->clearMediaClipboard();
                        $this->session->flash('success', $this->responder->translate('mediaMoved'));
                    } else {
                        $this->media->copy($clipboard['dir'], $clipboard['name'], $dir, $targetName);
                        $this->session->flash('success', $this->responder->translate('mediaCopied'));
                    }
                    return $this->redirectToIndex($dir, $request);
                default:
                    return $this->responder->error($this->responder->translate('notFound'), 404);
            }
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
    }

    /** @return array{uploaded: int, errors: array<int, string>} */
    private function processUpload(string $dir, ServerRequestInterface $request): array
    {
        $uploaded = $request->getUploadedFiles()['files'] ?? null;
        if ($uploaded instanceof UploadedFileInterface) {
            $uploaded = [$uploaded];
        }
        if (!is_array($uploaded) || $uploaded === []) {
            throw new \InvalidArgumentException('No file uploaded.');
        }
        $overwrite = ($this->responder->body($request)['overwrite'] ?? '') === '1';
        $result = ['uploaded' => 0, 'errors' => [], 'files' => []];
        foreach ($uploaded as $file) {
            if (!$file instanceof UploadedFileInterface) {
                continue;
            }
            try {
                $name = $this->media->upload($dir, $file, $overwrite, $this->session->user());
                $result['uploaded']++;
                $result['files'][] = $dir === '' ? $name : $dir . '/' . $name;
            } catch (Throwable $exception) {
                $clientName = (string)$file->getClientFilename();
                $result['errors'][] = ($clientName === '' ? 'file' : $clientName)
                    . ' (' . $this->responder->translateException($exception) . ')';
            }
        }
        return $result;
    }
}
