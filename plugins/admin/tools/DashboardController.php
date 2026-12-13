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
        $pages = $this->pages->all();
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
        foreach ($this->media->recent(5) as $file) {
            $recent[] = [
                'label' => $file['name'],
                'typeKey' => 'navMedia',
                'modified' => $file['modified'],
                'url' => $this->responder->mediaUrl($file['name']),
            ];
        }
        usort($recent, fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);

        $drafts = 0;
        $draftEntries = [];
        $orphans = 0;
        $orphanEntries = [];
        $scheduledCount = 0;
        $scheduled = [];
        $editUrl = fn(array $page): string => $this->responder->url('pages/edit') . '?id=' . urlencode((string)$page['id']);
        foreach ($pages as $page) {
            if (($page['publicationState'] ?? '') === 'draft') {
                $drafts++;
                if (count($draftEntries) < 5) {
                    $draftEntries[] = ['label' => (string)$page['title'], 'url' => $editUrl($page)];
                }
            }
            if (!empty($page['orphan'])) {
                $orphans++;
                if (count($orphanEntries) < 5) {
                    $orphanEntries[] = ['label' => (string)$page['title'], 'url' => $editUrl($page)];
                }
            }
            if (($page['publicationState'] ?? '') === 'scheduled') {
                $scheduledCount++;
                $timestamp = strtotime((string)($page['publishAt'] ?? ''));
                $scheduled[] = [
                    'label' => (string)$page['title'],
                    'date' => (string)($page['publishAt'] ?? ''),
                    'timestamp' => $timestamp !== false ? $timestamp : PHP_INT_MAX,
                    'url' => $editUrl($page),
                ];
            }
        }
        usort($scheduled, static fn(array $a, array $b): int => $a['timestamp'] <=> $b['timestamp']);
        $scheduled = array_map(
            static fn(array $entry): array => ['label' => $entry['label'], 'date' => $entry['date'], 'url' => $entry['url']],
            array_slice($scheduled, 0, 5),
        );
        $duplicateGroups = $this->pages->duplicateRoutes();
        $duplicateEntries = [];
        foreach ($duplicateGroups as $group) {
            foreach ($group['pages'] as $duplicate) {
                if (count($duplicateEntries) >= 5) {
                    break 2;
                }
                $duplicateEntries[] = [
                    'label' => (string)$duplicate['title'],
                    'url' => $this->responder->url('pages/edit') . '?id=' . urlencode((string)$duplicate['id']),
                ];
            }
        }
        $canTrash = $this->session->can('trash.view');
        $trashExpiringEntries = $canTrash ? $this->trash->expiringSoonEntries() : [];
        $trashEntries = array_map(
            static fn(array $entry): array => [
                'label' => (string)$entry['name'],
                'date' => (string)($entry['expiresAt'] ?? ''),
            ],
            array_slice($trashExpiringEntries, 0, 5),
        );

        return $this->responder->render('tools/dashboard.twig', array_replace([
            'stats' => [
                'pages' => count($pages),
                'data' => count($this->data->all()),
                'media' => $media['files'],
                'trash' => $canTrash ? count($this->trash->restorableEntries()) : 0,
            ],
            'attention' => [
                'drafts' => $drafts,
                'draftEntries' => $draftEntries,
                'scheduledCount' => $scheduledCount,
                'scheduled' => $scheduled,
                'orphans' => $orphans,
                'orphanEntries' => $orphanEntries,
                'duplicateRoutes' => count($duplicateGroups),
                'duplicateEntries' => $duplicateEntries,
                'trashExpiring' => count($trashExpiringEntries),
                'trashEntries' => $trashEntries,
            ],
            'recent' => array_slice($recent, 0, 5),
        ], $this->tools->systemContext()));
    }
}
