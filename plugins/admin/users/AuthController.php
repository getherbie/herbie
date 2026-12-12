<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\plugins\admin\support\Responder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class AuthController
{
    public function __construct(
        private readonly Session $session,
        private readonly Responder $responder,
    ) {}

    public function changeLanguage(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            $this->session->flash('danger', $this->responder->translate('invalidCsrf'));
            return $this->responder->redirect($this->session->isLoggedIn() ? 'index' : 'login');
        }
        if (!$this->session->setLanguage((string)($this->responder->body($request)['language'] ?? ''))) {
            return $this->responder->error($this->responder->translate('unsupportedLanguage'), 400);
        }
        $this->responder->applyLanguage();
        $this->session->flash('success', $this->responder->translate('languageChanged'));
        return $this->responder->redirect($this->session->isLoggedIn() ? 'index' : 'login');
    }

    public function login(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->session->isLoggedIn()) {
            return $this->responder->redirect('index');
        }
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('users/login.twig', []);
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            $this->session->flash('danger', $this->responder->translate('invalidCsrf'));
            return $this->responder->redirect('login');
        }
        $body = $this->responder->body($request);
        $username = (string)($body['username'] ?? '');
        if ($this->session->login($username, (string)($body['password'] ?? ''))) {
            $this->responder->applyLanguage();
            $this->session->flash('success', $this->responder->translate('loginSuccess'));
            return $this->responder->redirect('index');
        }
        // The lockout message is shown for locked user names or IPs only;
        // because unknown user names are throttled too, it reveals nothing
        // about whether the account exists. Post/Redirect/Get: flashing the
        // error and redirecting to the plain GET form keeps a browser
        // refresh (Ctrl+R) from resubmitting the POST (and counting it as
        // another failed attempt).
        $messageKey = $this->session->isLoginLocked($username) || $this->session->isIpLocked()
            ? 'loginLocked'
            : 'loginFailed';
        $this->session->flash('danger', $this->responder->translate($messageKey));
        return $this->responder->redirect('login');
    }

    public function logout(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $this->session->logout();
        $this->session->flash('success', $this->responder->translate('logoutSuccess'));
        return $this->responder->redirect('login');
    }
}
