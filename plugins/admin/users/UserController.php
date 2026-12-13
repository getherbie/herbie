<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\support\Languages;
use herbie\plugins\admin\support\Responder;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

final class UserController
{
    /**
     * @param array<string, array<string, mixed>> $roles
     */
    public function __construct(
        private readonly DataSchemaService $dataSchema,
        private readonly Session $session,
        private readonly array $roles,
        private readonly string $defaultRole,
        private readonly Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->index();
            case 'new':
                return $this->form($request, '');
            case 'edit':
                return $this->form($request, $this->userFromRequest($request));
            case 'delete':
                return $this->delete($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    private function userFromRequest(ServerRequestInterface $request): string
    {
        return trim((string)($this->responder->query($request)['user'] ?? $this->responder->body($request)['user'] ?? ''));
    }

    public function index(): ResponseInterface
    {
        $users = [];
        foreach ($this->dataSchema->users() as $username => $user) {
            $users[] = [
                'user' => (string)$username,
                'role' => $user['role'],
                'language' => $user['language'],
                'firstName' => $user['firstName'],
                'lastName' => $user['lastName'],
                'displayName' => trim($user['firstName'] . ' ' . $user['lastName']),
                'initials' => $this->responder->userInitials($user, (string)$username),
                'avatar' => $this->responder->userAvatarUrl($user['avatar']),
                'readOnly' => $user['readOnly'],
            ];
        }
        return $this->responder->render('users/index.twig', [
            'users' => $users,
            'languages' => Languages::all(),
            'roleLabels' => $this->roleOptions(),
            'currentUser' => $this->session->user(),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function formContext(array $row, array $errors, string $action, string $heading, bool $editing): array
    {
        return [
            'row' => $row,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'languages' => Languages::all(),
            'roles' => $this->roleOptions(),
        ];
    }

    /** @return array<string, string> */
    private function roleOptions(): array
    {
        $options = [];
        foreach ($this->roles as $role => $definition) {
            $labelKey = (string)($definition['labelKey'] ?? '');
            $options[$role] = $labelKey !== ''
                ? $this->responder->translate($labelKey)
                : RoleService::label($role, $definition);
        }
        return $options;
    }

    /** @param array<string, array{role: string, readOnly: bool}> $users */
    private function managerCount(array $users): int
    {
        return count(array_filter(
            $users,
            fn(array $user): bool => !$user['readOnly'] && RoleService::can($this->roles, $user['role'], 'users.update'),
        ));
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} $user */
    private function formRow(string $username, array $user): array
    {
        return [
            'user' => $username,
            'role' => $user['role'],
            'firstName' => $user['firstName'],
            'lastName' => $user['lastName'],
            'avatar' => $user['avatar'],
            'email' => $user['email'],
            'language' => $user['language'],
            'readOnly' => $user['readOnly'],
        ];
    }

    /**
     * Authorization and identity guards for the user form, in check
     * order: role changes, last-admin protection, name identity and
     * duplicates. Throws with the messages the form error mapping
     * expects.
     *
     * @param array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool}> $users
     * @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} $user
     */
    private function assertGuards(bool $editing, string $username, array $users, array $user, string $postedUser): void
    {
        if (
            $editing
            && $user['role'] !== ($users[$username]['role'] ?? '')
            && ($username === $this->session->user() || !$this->session->can('*'))
        ) {
            throw new InvalidArgumentException('Invalid role.');
        }
        if (
            !$editing
            && $user['role'] !== $this->defaultRole
            && !$this->session->can('*')
        ) {
            throw new InvalidArgumentException('Invalid role.');
        }
        if (
            $editing
            && !$users[$username]['readOnly']
            && RoleService::can($this->roles, $users[$username]['role'], 'users.update')
            && ($user['readOnly'] || !RoleService::can($this->roles, $user['role'], 'users.update'))
            && $this->managerCount($users) <= 1
        ) {
            throw new InvalidArgumentException('Cannot remove last admin.');
        }
        if ($editing && $postedUser !== $username) {
            throw new InvalidArgumentException('Invalid user name.');
        }
        if (!$editing && array_key_exists($postedUser, $users)) {
            throw new InvalidArgumentException('User already exists.');
        }
    }

    public function form(ServerRequestInterface $request, string $username): ResponseInterface
    {
        $editing = $username !== '';
        $users = $this->dataSchema->users();
        if ($editing && !isset($users[$username])) {
            return $this->responder->error($this->responder->translate('userNotFound'), 404);
        }
        $action = $this->responder->url($editing ? 'users/edit' : 'users/new');
        if ($editing) {
            $action .= '?user=' . urlencode($username);
        }
        $heading = $this->responder->translate($editing ? 'editUser' : 'addUser');
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('users/form.twig', $this->formContext(
                $editing
                    ? $this->formRow($username, $users[$username])
                    : [
                        'user' => '',
                        'role' => $this->defaultRole,
                        'firstName' => '',
                        'lastName' => '',
                        'avatar' => '',
                        'email' => '',
                        'language' => $this->session->language(),
                        'readOnly' => false,
                    ],
                [],
                $action,
                $heading,
                $editing,
            ));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $body = $this->responder->body($request);
        try {
            [$postedUser, $user] = UserService::fromForm(
                $body,
                $editing ? $users[$username]['password'] : '',
                $this->roles,
                $this->defaultRole,
            );
            $this->assertGuards($editing, $username, $users, $user, $postedUser);
            if ($editing && !$this->dataSchema->updateUser($username, $user)) {
                throw new RuntimeException('Site config section not found.');
            }
            if ($postedUser === $this->session->user()) {
                $this->session->refreshPasswordFingerprint($user['password']);
            }
            if (!$editing) {
                $this->dataSchema->saveUser($postedUser, $user);
            }
        } catch (Throwable $e) {
            return $this->responder->render('users/form.twig', $this->formContext(
                [
                    'user' => (string)($body['user'] ?? ''),
                    'role' => (string)($body['role'] ?? ''),
                    'firstName' => (string)($body['firstName'] ?? ''),
                    'lastName' => (string)($body['lastName'] ?? ''),
                    'avatar' => (string)($body['avatar'] ?? ''),
                    'email' => (string)($body['email'] ?? ''),
                    'language' => (string)($body['language'] ?? ''),
                    'readOnly' => ($body['readOnly'] ?? '') === '1',
                ],
                $this->formErrors($e),
                $action,
                $heading,
                $editing,
            ), 400);
        }
        $this->session->flash('success', $this->responder->translate('userSaved'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('users/index')
            : $this->responder->redirect('users/edit', ['user' => $postedUser]);
    }

    private function formErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid user name.', 'User already exists.' => 'user',
            'Invalid role.', 'Cannot remove last admin.' => 'role',
            'Unsupported language.' => 'language',
            'Invalid avatar.' => 'avatar',
            'Invalid email address.' => 'email',
            'Email already in use.' => 'email',
            'The new password must not be empty.' => 'password',
            'The new passwords do not match.' => 'confirmPassword',
            default => 'common',
        };
        return [$key => $this->responder->translateException($e)];
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        $username = trim((string)($this->responder->body($request)['user'] ?? ''));
        $users = $this->dataSchema->users();
        if ($username === '' || !isset($users[$username])) {
            return $this->responder->error($this->responder->translate('userNotFound'), 404);
        }
        if ($username === $this->session->user()) {
            return $this->responder->error($this->responder->translate('cannotDeleteOwnUser'), 400);
        }
        if (count($users) <= 1) {
            return $this->responder->error($this->responder->translate('cannotDeleteLastUser'), 400);
        }
        if (
            !$users[$username]['readOnly']
            && RoleService::can($this->roles, $users[$username]['role'], 'users.update')
            && $this->managerCount($users) <= 1
        ) {
            return $this->responder->error($this->responder->translate('lastAdmin'), 400);
        }
        if (!$this->dataSchema->removeUser($username)) {
            return $this->responder->error($this->responder->translate('userNotFound'), 404);
        }
        $this->session->flash('success', $this->responder->translate('userDeleted'));
        return $this->responder->redirect('users/index');
    }

    public function password(ServerRequestInterface $request): ResponseInterface
    {
        $username = $this->session->user();
        $profile = $this->session->profile();
        $row = [
            'user' => $username,
            'role' => $profile['role'],
            'language' => $this->session->language(),
            'firstName' => $profile['firstName'],
            'lastName' => $profile['lastName'],
            'avatar' => $profile['avatar'],
            'email' => $profile['email'],
            'readOnly' => $profile['readOnly'],
        ];
        if ($request->getMethod() === 'GET') {
            return $this->responder->render('users/password.twig', $this->profileContext([], $row));
        }
        if (!$this->responder->isPostWithValidCsrf($request)) {
            return $this->responder->error($this->responder->translate('invalidCsrf'), 403);
        }
        if ($profile['readOnly']) {
            return $this->responder->error($this->responder->translate('readOnlyHint'), 403);
        }
        $body = $this->responder->body($request);
        $current = (string)($body['currentPassword'] ?? '');
        $new = (string)($body['newPassword'] ?? '');
        $confirm = (string)($body['confirmPassword'] ?? '');
        $row['firstName'] = trim((string)($body['firstName'] ?? ''));
        $row['lastName'] = trim((string)($body['lastName'] ?? ''));
        $row['avatar'] = trim((string)($body['avatar'] ?? ''));
        $row['email'] = trim((string)($body['email'] ?? ''));
        $row['language'] = trim((string)($body['language'] ?? ''));
        $errors = [];
        if (!$this->session->verifyPassword($current)) {
            $errors['currentPassword'] = $this->responder->translate('currentPasswordInvalid');
        }
        if ($new !== '' && $confirm !== $new) {
            $errors['confirmPassword'] = $this->responder->translate('passwordMismatch');
        }
        if (!Languages::isSupported($row['language'])) {
            $errors['language'] = $this->responder->translate('unsupportedLanguage');
        }
        try {
            $row['avatar'] = UserService::validateAvatar($row['avatar']);
        } catch (Throwable $e) {
            $errors['avatar'] = $this->responder->fieldErrors($e)['avatar'] ?? $this->responder->translateException($e);
        }
        try {
            $row['email'] = UserService::validateEmail($row['email']);
        } catch (Throwable $e) {
            $errors['email'] = $this->responder->fieldErrors($e)['email'] ?? $this->responder->translateException($e);
        }
        if ($errors !== []) {
            return $this->responder->render('users/password.twig', $this->profileContext($errors, $row), 400);
        }
        $user = [
            'password' => $new !== '' ? password_hash($new, PASSWORD_DEFAULT) : $profile['password'],
            'language' => $row['language'],
            'firstName' => $row['firstName'],
            'lastName' => $row['lastName'],
            'avatar' => $row['avatar'],
            'email' => $row['email'],
            'role' => $profile['role'],
            'readOnly' => $profile['readOnly'],
        ];
        try {
            if (!$this->dataSchema->updateUser($username, $user)) {
                throw new RuntimeException('Site config could not be written.');
            }
            $this->session->refreshPasswordFingerprint($user['password']);
            $this->session->setLanguage($row['language']);
        } catch (Throwable $e) {
            $errors = $this->responder->fieldErrors($e);
            return $this->responder->render('users/password.twig', $this->profileContext($errors, $row), 400);
        }
        $this->session->regenerate();
        $this->session->flash('success', $this->responder->translate('profileChanged'));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirect('index')
            : $this->responder->redirect('password');
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function profileContext(array $errors, array $row): array
    {
        return [
            'errors' => $errors,
            'row' => $row,
            'languages' => Languages::all(),
            'roles' => $this->roleOptions(),
        ];
    }

}
