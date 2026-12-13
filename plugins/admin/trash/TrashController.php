<?php

declare(strict_types=1);

namespace herbie\plugins\admin\trash;

use herbie\plugins\admin\pages\PageService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class TrashController
{
    public function __construct(
        private readonly TrashService $safety,
        private readonly Session $session,
        private readonly PageService $pages,
        private readonly int $retentionDays,
        private readonly Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->index();
            case 'restore':
                return $this->restore($request);
            case 'purge':
                return $this->purge($request, false);
            case 'purge_expired':
                return $this->purgeExpiredEntries($request);
            case 'purge_all':
                return $this->purge($request, true);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    public function index(): ResponseInterface
    {
        // Purely reading: the expiry purge is a separate POST action
        // (purge_expired), so viewing the list never deletes anything -
        // for read-only accounts or anyone else.
        return $this->responder->render('trash/index.twig', [
            'entries' => $this->restorableEntries(),
            'hasExpired' => $this->hasExpiredEntries(),
        ]);
    }

    private function hasExpiredEntries(): bool
    {
        if ($this->retentionDays <= 0) {
            return false;
        }
        $threshold = time() - $this->retentionDays * 86400;
        foreach ($this->safety->entries() as $entry) {
            $deletedAt = strtotime($entry['deletedAt']);
            if ($deletedAt !== false && $deletedAt < $threshold) {
                return true;
            }
        }
        return false;
    }

    public function purgeExpiredEntries(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $purged = $this->safety->purgeExpired($this->retentionDays);
        $this->session->flash('success', $this->responder->translate('trashExpiredPurged', ['count' => $purged]));
        return $this->responder->redirect('trash/index');
    }

    /**
     * Restoring a trash entry undoes a deletion, so it requires the delete
     * permission of the entry's area (on top of `trash.update`); purging
     * permanently stays behind `trash.delete` (route gate).
     *
     * @param array{type: string} $entry
     */
    private function canRestore(array $entry): bool
    {
        return match ($entry['type']) {
            'page' => $this->session->can('pages.delete'),
            'media' => $this->session->can('media.delete'),
            'data' => $this->session->can('data.record.delete'),
            default => false,
        };
    }

    public function restorableEntries(): array
    {
        return array_values(array_filter(
            $this->safety->entries(),
            fn(array $entry): bool => $this->canRestore($entry),
        ));
    }

    /**
     * Restorable entries whose permanent purge falls within the given
     * number of days (already-expired entries excluded), soonest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function expiringSoonEntries(int $withinDays = 7): array
    {
        if ($this->retentionDays <= 0 || $withinDays < 0) {
            return [];
        }
        $now = time();
        $entries = [];
        foreach ($this->restorableEntries() as $entry) {
            $deletedAt = strtotime($entry['deletedAt']);
            if ($deletedAt === false) {
                continue;
            }
            $expiresAt = $deletedAt + $this->retentionDays * 86400;
            if ($expiresAt > $now && $expiresAt <= $now + $withinDays * 86400) {
                $entry['expiresAt'] = date('c', $expiresAt);
                $entries[] = $entry;
            }
        }
        usort($entries, static fn(array $a, array $b): int => strtotime($a['deletedAt']) <=> strtotime($b['deletedAt']));

        return $entries;
    }

    /**
     * Number of restorable entries whose permanent purge falls within the
     * given number of days (already-expired entries excluded).
     */
    public function expiringSoonCount(int $withinDays = 7): int
    {
        return count($this->expiringSoonEntries($withinDays));
    }

    public function restore(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $trashId = (string)($this->responder->body($request)['id'] ?? '');
        foreach ($this->safety->entries() as $entry) {
            if ($entry['id'] === $trashId && !$this->canRestore($entry)) {
                return $this->responder->error($this->responder->translate('accessDenied'), 403);
            }
        }
        try {
            $restored = $this->safety->restore($trashId);
            if ($restored['type'] === 'page') {
                $this->pages->refresh($restored['restored']);
            }
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('trashRestored'));
        return $this->responder->redirect('trash/index');
    }

    public function purge(ServerRequestInterface $request, bool $all): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        try {
            if ($all) {
                foreach ($this->safety->entries() as $entry) {
                    $this->safety->purge($entry['id']);
                }
            } else {
                $this->safety->purge((string)($this->responder->body($request)['id'] ?? ''));
            }
        } catch (Throwable $e) {
            return $this->responder->error($this->responder->translateException($e), 400);
        }
        $this->session->flash('success', $this->responder->translate('trashPurged'));
        return $this->responder->redirect('trash/index');
    }
}
