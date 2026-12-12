<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\plugins\admin\support\Responder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

use function trim;

/**
 * Public password reset flow: request a reset link by user name or
 * email, then set a new password from the emailed token link.
 */
final class PasswordResetController
{
    public function __construct(
        private readonly PasswordResetService $resets,
        private readonly Session $session,
        private readonly Responder $responder,
    ) {}

    public function forgot(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->session->isLoggedIn()) {
            return $this->responder->redirect('index');
        }
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('users/forgot.twig', []);
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            $this->session->flash('danger', $this->responder->translate('invalidCsrf'));
            return $this->responder->redirect('password/forgot');
        }
        $identifier = trim((string)($this->responder->body($request)['identifier'] ?? ''));
        $ip = (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $this->resets->request($identifier, $ip, $this->resetUrl($request));
        // Same message whether or not the identifier matched an account
        // with an email address, so the form reveals nothing about users.
        $this->session->flash('success', $this->responder->translate('passwordResetSent'));
        return $this->responder->redirect('password/forgot');
    }

    public function reset(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->session->isLoggedIn()) {
            return $this->responder->redirect('index');
        }
        if ($request->getMethod() === 'GET') {
            $token = (string)($this->responder->query($request)['token'] ?? '');
            if ($this->resets->tokenIsValid($token)) {
                return $this->responder->render('users/reset.twig', ['tokenValid' => true, 'token' => $token, 'errors' => []]);
            }
            return $this->responder->render('users/reset.twig', [
                'tokenValid' => false,
                'token' => '',
                'errors' => ['common' => $this->responder->translate('passwordResetInvalid')],
            ], 400);
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            $this->session->flash('danger', $this->responder->translate('invalidCsrf'));
            return $this->responder->redirect('password/reset', [
                'token' => (string)($this->responder->body($request)['token'] ?? ''),
            ]);
        }
        $body = $this->responder->body($request);
        $token = (string)($body['token'] ?? '');
        $new = (string)($body['newPassword'] ?? '');
        $confirm = (string)($body['confirmPassword'] ?? '');
        $errors = [];
        if ($new === '') {
            $errors['newPassword'] = $this->responder->translate('passwordEmpty');
        } elseif ($confirm !== $new) {
            $errors['confirmPassword'] = $this->responder->translate('passwordMismatch');
        }
        if ($errors === []) {
            try {
                $username = $this->resets->consume($token, $new);
            } catch (Throwable $e) {
                $errors['common'] = $this->responder->translateException($e);
                $username = null;
            }
            if ($errors === [] && $username === null) {
                $errors['common'] = $this->responder->translate('passwordResetInvalid');
            }
        }
        if ($errors !== []) {
            $valid = $this->resets->tokenIsValid($token);
            return $this->responder->render('users/reset.twig', [
                'tokenValid' => $valid,
                'token' => $valid ? $token : '',
                'errors' => $errors,
            ], 400);
        }
        $this->session->flash('success', $this->responder->translate('passwordResetSuccess'));
        return $this->responder->redirect('login');
    }

    private function resetUrl(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        $authority = $uri->getHost();
        $port = $uri->getPort();
        $scheme = $uri->getScheme();
        if ($port !== null && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
            $authority .= ':' . $port;
        }
        return $scheme . '://' . $authority . $this->responder->url('password/reset');
    }
}
