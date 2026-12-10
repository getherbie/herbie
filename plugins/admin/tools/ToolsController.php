<?php

declare(strict_types=1);

namespace herbie\plugins\admin\tools;

use herbie\Application;
use herbie\Config;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class ToolsController
{
    public function __construct(
        private readonly ToolsService $tools,
        private readonly Session $session,
        private readonly Config $config,
        private readonly Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        if ($action === 'index') {
            return $this->index();
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        switch ($action) {
            case 'reformat':
                return $this->reformat($request);
            case 'clear':
            case 'cache':
            case 'twig_cache':
                return $this->clear($request, $action);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function index(): ResponseInterface
    {
        return $this->responder->render('tools/index.twig', array_replace([
            'files' => $this->tools->dataFiles(),
            'allValue' => ToolsService::REFORMAT_ALL,
        ], $this->systemContext()));
    }

    public function reformat(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->responder->body($request);
        try {
            $name = (string)($body['name'] ?? '');
            if ($name === ToolsService::REFORMAT_ALL) {
                $this->tools->reformatAll();
                $messageKey = 'allDataReformatted';
            } else {
                $this->tools->reformat($name);
                $messageKey = 'dataReformatted';
            }
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate($messageKey));
        return $this->responder->redirect('tools/index');
    }

    public function clear(ServerRequestInterface $request, string $action): ResponseInterface
    {
        $body = $this->responder->body($request);
        try {
            $target = $action === 'clear'
                ? (string)($body['target'] ?? 'all')
                : ($action === 'cache' ? 'system' : 'twig');
            if (!in_array($target, ToolsService::CLEAR_TARGETS, true)) {
                return $this->responder->error($this->responder->translate('invalidCacheTarget'), 400);
            }
            $this->tools->clear($target);
            $messageKey = [
                'system' => 'cacheCleared',
                'twig' => 'twigCacheCleared',
                'images' => 'imageCacheCleared',
                'assets' => 'assetsCleared',
                'all' => 'allCachesCleared',
            ][$target];
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate($messageKey));
        return $this->responder->redirect('tools/index');
    }

    /**
     * @return array{
     *     systemInfo: array<int, array{labelKey: string, value?: string, valueKey?: string}>,
     *     cacheSizes: array<int, array{labelKey: string, value: string}>,
     *     activePlugins: string
     * }
     */
    public function systemContext(): array
    {
        $systemInfo = $this->tools->systemInfo(Application::VERSION_SEMVER);
        $systemInfo[0]['labelKey'] = 'herbieVersion';
        $sizes = $this->tools->cacheSizes();
        $plugins = array_filter(array_map('trim', explode(',', $this->config->getAsString('enabledPlugins'))));

        return [
            'systemInfo' => $systemInfo,
            'cacheSizes' => [
                ['labelKey' => 'systemCache', 'value' => $this->formatBytes($sizes['system'])],
                ['labelKey' => 'twigCache', 'value' => $this->formatBytes($sizes['twig'])],
                ['labelKey' => 'imageCache', 'value' => $this->formatBytes($sizes['images'])],
                ['labelKey' => 'webAssets', 'value' => $this->formatBytes($sizes['assets'])],
            ],
            'activePlugins' => implode(', ', $plugins),
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return (string)round($bytes / 1024) . ' KB';
        }
        return number_format($bytes / 1048576, 1, '.', '') . ' MB';
    }
}
