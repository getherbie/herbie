<?php

declare(strict_types=1);

namespace herbie\plugins\admin\tools;

use herbie\plugins\admin\data\DataService;
use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\pages\PageService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\trash\TrashController;
use herbie\plugins\admin\users\Session;
use Psr\Http\Message\ResponseInterface;

final class DashboardController
{
    public function __construct(
        private readonly MediaService $media,
        private readonly PageService $pages,
        private readonly DataService $data,
        private readonly Session $session,
        private readonly TrashController $trash,
        private readonly ToolsController $tools,
        private readonly Responder $responder,
    ) {}

    public function index(): ResponseInterface
    {
        $media = $this->media->counts();
        $recent = [];
        foreach ($this->pages->recent(5) as $page) {
            $recent[] = [
                'label' => $page['title'],
                'typeKey' => 'navPages',
                'modified' => $page['modified'],
                'url' => $this->responder->url('pages/edit') . '?id=' . urlencode($page['id']),
            ];
        }
        foreach ($this->data->recent(5) as $file) {
            $recent[] = [
                'label' => $file['name'],
                'typeKey' => 'navData',
                'modified' => $file['modified'],
                'url' => $this->responder->url('data/edit') . '?name=' . urlencode($file['name']),
            ];
        }
        usort($recent, fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return $this->responder->render('tools/dashboard.twig', array_replace([
            'stats' => [
                'pages' => count($this->pages->all()),
                'data' => count($this->data->all()),
                'media' => $media['files'],
                'folders' => $media['folders'],
                'trash' => $this->session->can('trash.view') ? count($this->trash->restorableEntries()) : 0,
            ],
            'recent' => array_slice($recent, 0, 5),
        ], $this->tools->systemContext()));
    }
}
