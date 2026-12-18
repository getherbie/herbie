<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\Application;
use herbie\Config;
use herbie\plugins\admin\support\ManagedConfigService;
use herbie\plugins\admin\users\RoleService;
use herbie\plugins\admin\users\Session;
use herbie\Translator;
use herbie\TwigRenderer;
use herbie\UrlManager;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

use function herbie\str_route_from_url;

final class Responder
{
    private string $activeSection = '';
    private string $currentLanguage;
    private Translator $translator;

    public function __construct(
        private readonly Session $session,
        private readonly TwigRenderer $twigRenderer,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly UrlManager $urlManager,
        private readonly Config $config,
        private readonly string $messagesPath,
        string $defaultLanguage,
        private readonly array $roles = [],
    ) {
        $this->translator = $this->createTranslator($defaultLanguage, $messagesPath);
        $this->currentLanguage = $defaultLanguage;
    }

    private function roleLabel(string $role): string
    {
        if ($role === '') {
            return '';
        }
        $definition = is_array($this->roles[$role] ?? null) ? $this->roles[$role] : [];
        $labelKey = (string)($definition['labelKey'] ?? '');
        return $labelKey !== ''
            ? $this->translate($labelKey)
            : RoleService::label($role, $definition);
    }

    public function setActiveSection(string $section): void
    {
        $this->activeSection = $section;
    }

    private const array MESSAGE_KEYS = [
        'Unauthorized.' => 'unauthorized',
        'Not found.' => 'notFound',
        'Invalid CSRF token.' => 'invalidCsrf',
        'Page not found.' => 'pageNotFound',
        'Data file not found.' => 'dataNotFound',
        'Data file is not valid YAML.' => 'invalidYaml',
        'Data file is not valid JSON.' => 'invalidJson',
        'Data file is not a list of records.' => 'notRecordList',
        'No file uploaded.' => 'noUpload',
        'Unsupported language.' => 'unsupportedLanguage',
        'A data file with this name already exists.' => 'dataNameExists',
        'A data file must contain a YAML mapping or list.' => 'dataNotMapping',
        'Data file could not be deleted.' => 'dataDeleteFailed',
        'Data file could not be renamed.' => 'dataRenameFailed',
        'Data file could not be written.' => 'dataWriteFailed',
        'Data file could not be saved.' => 'dataSaveFailed',
        'Invalid data file name.' => 'invalidDataName',
        'Data file points outside of the data directory.' => 'dataOutsideRoot',
        'Data schema is empty.' => 'schemaEmpty',
        'Invalid field key.' => 'invalidFieldKey',
        'Core fields are managed separately.' => 'invalidCoreField',
        'Invalid page type fields.' => 'invalidPageTypeFields',
        'Duplicate field key.' => 'duplicateFieldKey',
        'Invalid field type.' => 'invalidFieldType',
        'Invalid field group.' => 'invalidFieldGroup',
        'Invalid field options.' => 'invalidFieldOptions',
        'Invalid matrix fields.' => 'invalidMatrixFields',
        'Data schema already exists.' => 'schemaExists',
        'Invalid layout file name.' => 'invalidLayoutFile',
        'Layout file not found.' => 'layoutFileMissing',
        'Layout already exists.' => 'layoutExists',
        'Invalid layout segment.' => 'invalidSegment',
        'Invalid page type.' => 'invalidPageType',
        'Page type already exists.' => 'typeExists',
        'Page type not found.' => 'typeNotFound',
        'Invalid content type.' => 'invalidContentType',
        'Content type already exists.' => 'contentTypeExists',
        'Content type not found.' => 'contentTypeNotFound',
        'Site config not found.' => 'siteConfigNotFound',
        'Site config section not found.' => 'siteConfigSectionMissing',
        'Site config section not closed.' => 'siteConfigSectionMissing',
        'Site config could not be written.' => 'siteConfigWriteFailed',
        'Invalid cache target.' => 'invalidCacheTarget',
        'Invalid image cache path.' => 'invalidImageCachePath',
        'Image cache could not be cleared.' => 'imageCacheClearFailed',
        'Web assets could not be cleared.' => 'assetsClearFailed',
        'Twig cache could not be cleared.' => 'twigCacheClearFailed',
        'Invalid folder name.' => 'invalidFolderName',
        'This name is already in use.' => 'nameInUse',
        'Folder could not be created.' => 'folderCreateFailed',
        'Folder could not be deleted.' => 'folderDeleteFailed',
        'Media file could not be deleted.' => 'mediaDeleteFailed',
        'Media item could not be moved.' => 'mediaMoveFailed',
        'Media item could not be copied.' => 'mediaCopyFailed',
        'Media clipboard is empty.' => 'mediaClipboardEmpty',
        'The upload failed.' => 'uploadFailed',
        'The file is too large.' => 'fileTooLarge',
        'This file extension is not allowed.' => 'extensionNotAllowed',
        'A file with this name already exists.' => 'fileExists',
        'Invalid directory path.' => 'invalidDirectory',
        'Directory does not exist or is outside of the media root.' => 'directoryOutsideRoot',
        'Invalid file name.' => 'invalidFileName',
        'A page with this name already exists.' => 'pageExists',
        'Page directory could not be created.' => 'pageDirFailed',
        'Page could not be moved.' => 'pageMoveFailed',
        'Branch cannot be moved.' => 'pageBranchCannotMove',
        'Branch cannot be copied.' => 'pageBranchCannotCopy',
        'Invalid direction.' => 'invalidDirection',
        'Page clipboard is empty.' => 'pageClipboardEmpty',
        'Page could not be deleted.' => 'pageDeleteFailed',
        'Invalid parent path.' => 'invalidParentPath',
        'Invalid page file name.' => 'invalidPageFileName',
        'Invalid page extension.' => 'invalidPageExtension',
        'Page id must start with @page/.' => 'pageIdPrefix',
        'Invalid page id.' => 'invalidPageId',
        'Page id points outside of the page root.' => 'pageIdOutsideRoot',
        'Invalid segment name or content.' => 'invalidSegment',
        'Invalid user name.' => 'invalidUserName',
        'Invalid avatar.' => 'invalidAvatar',
        'Invalid email address.' => 'invalidEmail',
        'Email already in use.' => 'emailAlreadyInUse',
        'Invalid role.' => 'invalidRole',
        'Invalid password hash.' => 'invalidPasswordHash',
        'User already exists.' => 'userExists',
        'User not found.' => 'userNotFound',
        'Temporary page file could not be created.' => 'tempFileFailed',
        'Page could not be written.' => 'pageWriteFailed',
        'Page could not be saved.' => 'pageSaveFailed',
        'Trash entry not found.' => 'trashNotFound',
        'Trash entry could not be moved.' => 'trashMoveFailed',
        'Invalid trash type.' => 'trashNotFound',
        'Invalid trash path.' => 'trashNotFound',
        'Backup not found.' => 'backupNotFound',
        'Backup could not be saved.' => 'backupSaveFailed',
        'Backup could not be restored.' => 'backupRestoreFailed',
    ];

    /** Messages that belong to a specific form control. */
    private const array ERROR_FIELD_KEYS = [
        'Invalid data file name.' => 'name',
        'A data file with this name already exists.' => 'name',
        'Data schema already exists.' => 'name',
        'Data file points outside of the data directory.' => 'name',
        'Invalid field key.' => 'schema',
        'Duplicate field key.' => 'schema',
        'Invalid field type.' => 'schema',
        'Invalid field options.' => 'schema',
        'Invalid matrix fields.' => 'schema',
        'Data schema is empty.' => 'schema',
        'Invalid parent path.' => 'parent',
        'Invalid page file name.' => 'filename',
        'Invalid folder name.' => 'filename',
        'Invalid page extension.' => 'filename',
        'Page id must start with @page/.' => 'filename',
        'Invalid page id.' => 'filename',
        'Page id points outside of the page root.' => 'filename',
        'Invalid segment name or content.' => 'segments',
        'Current password is incorrect.' => 'currentPassword',
        'Invalid email address.' => 'email',
        'Email already in use.' => 'email',
        'The new password must not be empty.' => 'newPassword',
        'The new passwords do not match.' => 'confirmPassword',
    ];

    private const array GROUP_LABEL_KEYS = [
        'Tags' => 'groupTags',
    ];

    public function translate(string $key, array $params = []): string
    {
        return $this->translator->t('admin', $key, $params);
    }

    private function createTranslator(string $language, string $messagesPath): Translator
    {
        $translator = new Translator($language);
        $translator->addPath('admin', $messagesPath);
        return $translator->init();
    }

    public function applyLanguage(): void
    {
        $language = $this->session->language();
        if ($language === $this->currentLanguage) {
            return;
        }
        $this->translator = $this->createTranslator($language, $this->messagesPath);
        $this->currentLanguage = $language;
    }

    public function translateException(Throwable $e): string
    {
        $message = $e->getMessage();
        if (preg_match('/^Invalid value for field "(.+)"\.$/', $message, $matches) === 1) {
            return $this->translate('invalidValue', ['field' => $matches[1]]);
        }
        if (preg_match('/^Invalid YAML value for field "(.+)"\.$/', $message, $matches) === 1) {
            return $this->translate('invalidYamlValue', ['field' => $matches[1]]);
        }
        $key = self::MESSAGE_KEYS[$message] ?? '';
        return $key === '' ? $message : $this->translate($key);
    }

    /** @return array<string, string> */
    public function fieldErrors(Throwable $e): array
    {
        $message = $this->translateException($e);
        $raw = $e->getMessage();
        if (preg_match('/^Invalid (?:YAML )?value for field "(.+)"\.$/', $raw, $matches) === 1) {
            $key = $matches[1];
        } else {
            $key = self::ERROR_FIELD_KEYS[$raw] ?? '';
        }
        if ($key === '') {
            return ['common' => $message];
        }
        return [$key => $message, 'data[' . $key . ']' => $message];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context, int $status = 200): ResponseInterface
    {
        $flashes = $this->session->takeFlashes();
        $username = $this->session->user();
        $profile = $this->session->profile();
        $displayName = trim($profile['firstName'] . ' ' . $profile['lastName']);
        $context = array_replace([
            'urls' => $this->urls(),
            'user' => $username,
            'userRole' => $profile['role'],
            'userRoleLabel' => $this->roleLabel((string)($profile['role'] ?? '')),
            'readOnly' => $profile['readOnly'],
            'userAvatar' => $this->userAvatarUrl($profile['avatar']),
            'userInitials' => $this->userInitials($profile, $username),
            'userDisplayName' => $displayName,
            'csrfToken' => $this->session->csrfToken(),
            'active' => $this->activeSection,
            'adminLanguage' => $this->currentLanguage,
            'adminLanguages' => Languages::all(),
            'version' => Application::VERSION_SEMVER,
        ], $context);
        $inlineAlerts = $context['alerts'] ?? [];
        $context['alerts'] = array_merge(array_reverse($flashes), is_array($inlineAlerts) ? $inlineAlerts : []);
        $commonError = $context['errors']['common'] ?? null;
        if (is_string($commonError) && $commonError !== '') {
            $context['alerts'] = array_merge(
                [['type' => 'danger', 'message' => $commonError]],
                $context['alerts'],
            );
        }
        $content = $this->twigRenderer->renderTemplate('@plugin/admin/templates/' . $template, $context);
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write($content);
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function error(string $message, int $status): ResponseInterface
    {
        return $this->render('error.twig', [
            'message' => $message,
            'status' => $status,
        ], $status);
    }

    /** @param array<string, string|int> $params */
    public function redirect(string $route, array $params = []): ResponseInterface
    {
        $url = $this->url($route);
        if ($params !== []) {
            $url .= '?' . http_build_query($params);
        }
        return $this->responseFactory
            ->createResponse(303)
            ->withHeader('Location', $url);
    }

    public function redirectToList(string $route, string $filter): ResponseInterface
    {
        return $this->redirect($route, $filter === 'all' ? [] : ['filter' => $filter]);
    }

    public function redirectToUrl(string $url): ResponseInterface
    {
        return $this->responseFactory
            ->createResponse(303)
            ->withHeader('Location', $url);
    }

    public function jsonResponse(array $data, int $status = 200): ResponseInterface
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}';
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write($body);

        return $response->withHeader('Content-Type', 'application/json');
    }

    /** @return array<string, string> */
    public function urls(): array
    {
        $urls = [];
        foreach (['index', 'login', 'logout', 'language', 'password', 'password/forgot', 'password/reset', 'pages/index', 'pages/new', 'pages/edit', 'pages/move', 'pages/clipboard', 'pages/paste', 'pages/reorder', 'pages/delete', 'pagefields/index', 'fieldtypes/index', 'pagefields/new', 'pagefields/edit', 'pagefields/delete', 'layouts/index', 'layouts/new', 'layouts/edit', 'layouts/delete', 'pagetypes/index', 'pagetypes/new', 'pagetypes/edit', 'pagetypes/delete', 'contenttypes/index', 'contenttypes/new', 'contenttypes/edit', 'contenttypes/delete', 'users/index', 'users/new', 'users/edit', 'users/delete', 'data/index', 'data/create_file', 'data/edit', 'dataschemas/index', 'dataschemas/new', 'dataschemas/edit', 'dataschemas/delete', 'data/delete', 'data/reformat', 'data/record_new', 'data/record_edit', 'data/record_delete', 'media/index', 'media/folder', 'media/upload', 'media/delete', 'media/rename', 'media/references', 'media/clipboard', 'media/paste', 'tools/index', 'tools/clear', 'tools/cache', 'tools/twig_cache', 'trash/index', 'trash/restore', 'trash/purge', 'trash/purge_expired', 'trash/purge_all', 'pages/preview', 'pages/restore_backup', 'data/restore_backup'] as $route) {
            $urls[str_replace('/', '_', $route)] = $this->url($route);
        }
        $urls['frontend'] = $this->urlManager->createUrl('');
        return $urls;
    }

    public function url(string $route): string
    {
        return $this->urlManager->createUrl('admin/' . $route);
    }

    /**
     * Absolute admin URL for out-of-band links (e.g. password reset
     * mails). Uses the configured urls.origin when set, so a forged
     * request Host cannot poison the link.
     */
    public function absoluteUrl(string $route): string
    {
        return $this->urlManager->createAbsoluteUrl('admin/' . $route);
    }

    public function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        return is_array($body) ? $body : [];
    }

    public function query(ServerRequestInterface $request): array
    {
        return $request->getQueryParams();
    }

    public function id(ServerRequestInterface $request): string
    {
        return (string)($this->query($request)['id'] ?? $this->body($request)['id'] ?? '');
    }

    private function isCsrfValid(ServerRequestInterface $request): bool
    {
        return $this->session->isCsrfValid($this->body($request)['_csrf'] ?? null);
    }

    public function isPostWithValidCsrf(ServerRequestInterface $request): bool
    {
        return $request->getMethod() === 'POST' && $this->isCsrfValid($request);
    }

    public function saveCloseRequested(ServerRequestInterface $request): bool
    {
        return ($this->body($request)['save_close'] ?? '') === '1';
    }

    public function mediaUrl(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) === 1) {
            return '';
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }
            $segments[] = rawurlencode($segment);
        }
        $route = trim(str_route_from_url(
            $this->config->getAsString('urls.media'),
            $this->config->getAsString('urls.web'),
        ), '/');
        if ($segments === [] || $route === '') {
            return '';
        }
        return $this->urlManager->createUrl($route . '/' . implode('/', $segments));
    }

    public function userAvatarUrl(string $avatar): string
    {
        if ($avatar === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $avatar) === 1) {
            return $avatar;
        }
        return $this->mediaUrl($avatar);
    }

    public function userInitials(array $user, string $username): string
    {
        $initials = '';
        if ($user['firstName'] !== '') {
            $initials .= $user['firstName'][0];
        }
        if ($user['lastName'] !== '') {
            $initials .= $user['lastName'][0];
        }
        if ($initials === '') {
            $clean = preg_replace('~[^A-Za-z0-9]~', '', $username) ?? '';
            $initials = substr($clean, 0, 2);
        }
        return strtoupper($initials);
    }

    public function groupLabels(): array
    {
        return $this->groupLabelsFor(self::FIELD_GROUPS);
    }

    /**
     * @param array<int, string> $groups
     * @return array<string, string>
     */
    public function groupLabelsFor(array $groups): array
    {
        $labels = [];
        foreach ($groups as $group) {
            $labels[$group] = $this->translateGroup($group);
        }
        return $labels;
    }

    public function translateGroup(string $value): string
    {
        $key = self::GROUP_LABEL_KEYS[$value] ?? '';
        return $key === '' ? $this->translateLabel($value) : $this->translate($key);
    }

    private const array FIELD_GROUPS = ['General', 'Publishing', 'Visibility', 'Media', 'Tags', 'Info', 'Layout'];

    private const array LABEL_KEYS = [
        'Title' => 'title',
        'Menu title' => 'menuTitle',
        'Date' => 'date',
        'Redirect' => 'redirect',
        'Excerpt' => 'excerpt',
        'Hide in menus' => 'hideInMenus',
        'Layout' => 'layout',
        'Type' => 'type',
        'Format' => 'format',
        'Keep extension' => 'keepExtension',
        'Content type' => 'contentType',
        'HTML' => 'contentTypeHtml',
        'JSON' => 'contentTypeJson',
        'Plain text' => 'contentTypePlain',
        'XML' => 'contentTypeXml',
        'Tags' => 'tags',
        'Categories' => 'categories',
        'Authors' => 'authors',
        'Cached' => 'cached',
        'Created' => 'created',
        'Automatically set on creation. Change only to override.' => 'createdHint',
        'Automatically set on save. Change only to override.' => 'modifiedHint',
        'Status' => 'status',
        'Publish at' => 'publishAt',
        'Unpublish at' => 'unpublishAt',
        'Published' => 'published',
        'Draft' => 'draft',
        'Exclude from search' => 'noSearch',
        'Path' => 'path',
        'Twig' => 'twig',
        'General' => 'groupGeneral',
        'Publishing' => 'groupPublishing',
        'Visibility' => 'groupVisibility',
        'Media' => 'navMedia',
        'Info' => 'groupInfo',
        'Content' => 'content',
        'YYYY-MM-DD' => 'datePlaceholder',
        '[Default]' => 'defaultOption',
        'Markdown' => 'optionMarkdown',
        'reStructuredText' => 'optionRst',
        'Textile' => 'optionTextile',
        'Raw' => 'optionRaw',
        'Text' => 'typeText',
        'Textarea' => 'typeTextarea',
        'Number' => 'typeNumber',
        'Email' => 'typeEmail',
        'URL' => 'typeUrl',
        'Tel' => 'typeTel',
        'Password' => 'password',
        'Color' => 'typeColor',
        'Range' => 'typeRange',
        'Toggle group' => 'typeTogglegroup',
        'Checkbox' => 'typeCheckbox',
        'Multi text' => 'typeMultitext',
        'YAML' => 'typeYaml',
        'Dropdown' => 'typeDropdown',
        'Radio list' => 'typeRadiolist',
        'Checkbox list' => 'typeCheckboxlist',
        'Matrix' => 'typeMatrix',
        'Label' => 'typeLabel',
        'Page layout' => 'typePageLayout',
        'Page type' => 'typePageType',
        'Page format' => 'typePageFormat',
        'Media image' => 'typeMediaImage',
        'Date and time' => 'typeDateTime',
        'Page' => 'typePage',
        'Navigation' => 'typeNavigation',
        'Search' => 'typeSearch',
        'RSS' => 'typeRss',
        'Data page' => 'typeData',
        'Site page' => 'typeSite',
    ];

    public function translateLabel(string $value): string
    {
        $key = self::LABEL_KEYS[$value] ?? '';
        return $key === '' ? $value : $this->translate($key);
    }

    public function listFilter(ServerRequestInterface $request): string
    {
        $filter = (string)($this->query($request)['filter'] ?? $this->body($request)['filter'] ?? 'all');
        return in_array($filter, ManagedConfigService::FILTERS, true) ? $filter : 'all';
    }

    /**
     * Current list search term, carried through write round trips as a
     * hidden form field (body) or from the index URL (query).
     */
    public function searchQuery(ServerRequestInterface $request): string
    {
        return $this->listParams($request, ['q'])['q'] ?? '';
    }

    /**
     * Whitelisted list-context parameters (search term today, filters
     * tomorrow) carried through write round trips: read from the posted
     * hidden form fields (body) or the index URL (query), non-empty
     * values only. Controllers merge the result into redirects and pass
     * it to templates as `listParams`; forms render it back as hidden
     * fields, so a new context parameter needs only a whitelist entry
     * here plus its filter logic in the index action — no template or
     * redirect changes.
     *
     * @param string[] $keys
     * @return array<string, string>
     */
    public function listParams(ServerRequestInterface $request, array $keys): array
    {
        $params = [];
        foreach ($keys as $key) {
            $value = trim((string)($this->body($request)[$key] ?? $this->query($request)[$key] ?? ''));
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        return $params;
    }

    public function withFilter(string $url, string $filter): string
    {
        if ($filter === 'all') {
            return $url;
        }
        return $url . (str_contains($url, '?') ? '&' : '?') . 'filter=' . urlencode($filter);
    }

    /** @param array<string, string|int> $params */
    public function actionUrl(string $route, array $params, string $filter): string
    {
        if ($filter !== 'all') {
            $params['filter'] = $filter;
        }
        $url = $this->url($route);
        return $params === [] ? $url : $url . '?' . http_build_query($params);
    }

    /** @param array<string, mixed> $fields */
    public function localizeFields(array $fields): array
    {
        foreach ($fields as &$field) {
            if (!is_array($field)) {
                continue;
            }
            foreach (['label', 'placeholder', 'hint'] as $property) {
                if (isset($field[$property]) && is_string($field[$property])) {
                    $field[$property] = $this->translateLabel($field[$property]);
                }
            }
            if (isset($field['group']) && is_string($field['group'])) {
                $field['group'] = $this->translateGroup($field['group']);
            }
            foreach (['items', 'resolvedItems'] as $list) {
                if (!is_array($field[$list] ?? null)) {
                    continue;
                }
                foreach ($field[$list] as &$label) {
                    if (is_string($label)) {
                        $label = $this->translateLabel($label);
                    }
                }
                unset($label);
            }
        }
        unset($field);
        return $fields;
    }

    public function decodeMap(mixed $posted): array
    {
        $result = [];
        if (!is_array($posted)) {
            return $result;
        }
        foreach ($posted as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $json = is_scalar($value) ? (string)$value : '';
            try {
                $result[$key] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                $result[$key] = $json;
            }
        }
        return $result;
    }
}
