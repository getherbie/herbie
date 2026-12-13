<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\events\LayoutRenderedEvent;
use herbie\PageRepositoryInterface;
use herbie\plugins\admin\users\Session;
use herbie\UrlManager;

final class FrontendBar
{
    public function __construct(
        private readonly bool $enabled,
        private readonly Session $session,
        private readonly Responder $responder,
        private readonly IconRenderer $icons,
        private readonly UrlManager $urlManager,
        private readonly PageRepositoryInterface $pageRepository,
    ) {}

    public function onLayoutRendered(LayoutRenderedEvent $event): void
    {
        if (!$this->enabled) {
            return;
        }
        if (!$this->session->hasSessionCookie()) {
            return;
        }
        $this->session->start();
        $this->responder->applyLanguage();
        if (!$this->session->isLoggedIn()) {
            return;
        }
        $content = $event->getContent();
        if (!str_contains($content, '</body>')) {
            return;
        }
        [$route] = $this->urlManager->parseRequest();
        $page = $this->pageRepository->findAll()->getItem($route);
        $edit = '';
        if ($page !== null && $page->getId() !== '' && $this->session->can('pages.update')) {
            $edit = '<a class="admin-icon-label" href="' . htmlspecialchars($this->responder->url('pages/edit') . '?id=' . urlencode($page->getId()), ENT_QUOTES) . '">'
                . $this->icons->icon('edit') . $this->responder->translate('editPage') . '</a>';
        }
        $bar = '<div class="admin-bar"><a class="admin-icon-label" href="' . htmlspecialchars($this->responder->url('index'), ENT_QUOTES) . '">'
            . $this->icons->icon('pages') . $this->responder->translate('admin') . '</a>'
            . $edit . '<form method="post" action="' . htmlspecialchars($this->responder->url('logout'), ENT_QUOTES) . '" class="admin-logout">'
            . '<input type="hidden" name="_csrf" value="' . htmlspecialchars($this->session->csrfToken(), ENT_QUOTES) . '">'
            . '<button type="submit" class="admin-icon-label">' . $this->icons->icon('logout') . $this->responder->translate('logout') . '</button></form></div>';
        // Frontend layouts do not load admin.css, so ship the bar styles inline.
        $style = '<style>'
            . '.admin-bar{position:fixed;right:1rem;bottom:1rem;display:flex;align-items:center;gap:.75rem;padding:.5rem .75rem;background:#1f2d3d;color:#fff;border-radius:6px;box-shadow:0 4px 12px rgb(0 0 0 / 25%);font:13px/1.45 system-ui,sans-serif;z-index:9999}'
            . '.admin-bar a,.admin-bar button{display:inline-flex;align-items:center;gap:.5rem;color:#fff;text-decoration:none}'
            . '.admin-bar a:hover,.admin-bar a:focus{text-decoration:underline}'
            . '.admin-bar form{margin:0}'
            . '.admin-bar button{border:0;background:none;cursor:pointer;font:inherit;padding:0}'
            . '.admin-bar .admin-icon{width:1em;height:1em;flex:none;vertical-align:-.15em;pointer-events:none}'
            . '</style>';
        $content = str_ireplace('</head>', $style . '</head>', $content, $headCount);
        if ($headCount === 0) {
            $bar = $style . $bar;
        }
        $event->setContent(str_ireplace('</body>', $bar . '</body>', $content));
    }
}
