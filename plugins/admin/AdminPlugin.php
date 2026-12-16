<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use Closure;
use herbie\AbstractPlugin;
use herbie\Alias;
use herbie\Application;
use herbie\Cache;
use herbie\Config;
use herbie\events\LayoutRenderedEvent;
use herbie\PageFactory;
use herbie\PagePersistenceInterface;
use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;
use herbie\Plugin;
use herbie\plugins\admin\contenttypes\ContentTypesController;
use herbie\plugins\admin\contenttypes\ContentTypeService;
use herbie\plugins\admin\data\DataController;
use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\data\DataService;
use herbie\plugins\admin\dataschemas\DataschemasController;
use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\fieldtypes\FieldTypesController;
use herbie\plugins\admin\layouts\LayoutsController;
use herbie\plugins\admin\layouts\LayoutService;
use herbie\plugins\admin\media\MediaController;
use herbie\plugins\admin\media\MediaService;
use herbie\plugins\admin\pagefields\PageFieldsController;
use herbie\plugins\admin\pages\PageController;
use herbie\plugins\admin\pages\PageService;
use herbie\plugins\admin\pagetypes\PageTypesController;
use herbie\plugins\admin\pagetypes\PageTypeService;
use herbie\plugins\admin\support\FrontendBar;
use herbie\plugins\admin\support\IconRenderer;
use herbie\plugins\admin\support\Languages;
use herbie\plugins\admin\support\ManagedConfigService;
use herbie\plugins\admin\support\MilkdownContext;
use herbie\plugins\admin\support\RedirectsService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\support\UploadLimits;
use herbie\plugins\admin\tools\DashboardController;
use herbie\plugins\admin\tools\DoctorCommand;
use herbie\plugins\admin\tools\ToolsController;
use herbie\plugins\admin\tools\ToolsService;
use herbie\plugins\admin\trash\TrashController;
use herbie\plugins\admin\trash\TrashService;
use herbie\plugins\admin\users\AuthController;
use herbie\plugins\admin\users\CreateUserCommand;
use herbie\plugins\admin\users\ListUsersCommand;
use herbie\plugins\admin\users\PasswordResetController;
use herbie\plugins\admin\users\PasswordResetService;
use herbie\plugins\admin\users\ResetPasswordCommand;
use herbie\plugins\admin\users\RoleService;
use herbie\plugins\admin\users\Session;
use herbie\plugins\admin\users\UserController;
use herbie\plugins\admin\users\UserService;
use herbie\PreviewPayloadStore;
use herbie\PreviewToken;
use herbie\Translator;
use herbie\TwigRenderer;
use herbie\UrlManager;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Twig\TwigFunction;

use function herbie\str_explode_filtered;
use function herbie\str_route_from_url;

#[Plugin('admin', requires: ['phpmailer/phpmailer' => '^7.0'])]
final class AdminPlugin extends AbstractPlugin
{
    private readonly Responder $responder;
    private readonly FrontendBar $frontendBarRenderer;
    private readonly IconRenderer $iconRenderer;
    private readonly UploadLimits $uploadLimits;
    private readonly MediaController $mediaController;
    private readonly PageFieldsController $pageFieldsController;
    private readonly FieldTypesController $fieldTypesController;
    private readonly LayoutsController $layoutsController;
    private readonly PageTypesController $pageTypesController;
    private readonly ContentTypesController $contentTypesController;
    private readonly UserController $userController;
    private readonly AuthController $authController;
    private readonly PasswordResetController $passwordResetController;
    private readonly TrashController $trashController;
    private readonly DataController $dataController;
    private readonly DataschemasController $dataschemasController;
    private readonly PageController $pageController;
    private readonly ToolsController $toolsController;
    private readonly DashboardController $dashboardController;
    private Session $session;
    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;
    private readonly string $defaultRole;
    private readonly PageRepositoryInterface $pageRepository;
    private PageService $pages;
    private TrashService $safety;
    private readonly int $trashRetentionDays;
    private DataService $data;
    private DataSchemaService $dataSchema;
    private MediaService $media;
    private ToolsService $tools;
    private FieldService $fields;
    private LayoutService $layoutService;
    private ManagedConfigService $managedConfig;
    private PageTypeService $pageTypes;
    private ContentTypeService $contentTypes;
    private bool $frontendBar;

    public function __construct(
        private readonly Config $config,
        Alias $alias,
        Cache $cache,
        PageRepositoryInterface $pageRepository,
        PageWriterInterface $pageWriter,
        PagePersistenceInterface $pagePersistence,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly TwigRenderer $twigRenderer,
        private readonly UrlManager $urlManager,
        private readonly ClockInterface $clock,
        private readonly PageFactory $pageFactory,
    ) {
        $this->pageRepository = $pageRepository;
        $defaultLanguage = $config->getAsString('plugins.admin.language')
            ?: $config->getAsString('language', 'de');
        $defaults = RoleService::defaults();
        $configuredRoles = $config->getAsArray('plugins.admin.roles');
        $this->roles = RoleService::withDefaults($configuredRoles);
        $this->defaultRole = RoleService::defaultRole(
            $this->roles,
            $config->getAsString('plugins.admin.defaultRole') ?: $defaults['defaultRole'],
        );
        $messagesPath = $alias->get('@plugin/admin/messages');
        $this->session = new Session(
            $config->getAsArray('plugins.admin.users'),
            $config->getAsInt('plugins.admin.sessionTimeout', 1800),
            $defaultLanguage,
            $this->roles,
            $alias->get('@site/runtime/admin-login-throttle'),
            $config->getAsInt('plugins.admin.loginMaxAttempts', 5),
            $config->getAsInt('plugins.admin.loginLockoutSeconds', 900),
            $config->getAsInt('plugins.admin.loginIpMaxAttempts', 30),
        );
        $this->responder = new Responder($this->session, $this->twigRenderer, $this->responseFactory, $this->urlManager, $config, $messagesPath, $defaultLanguage, $this->roles);
        $this->safety = new TrashService($alias);
        $this->trashRetentionDays = $config->getAsInt('plugins.admin.trashRetentionDays', 30);
        $backupKeep = $config->getAsInt('plugins.admin.backupKeep', 5);
        $this->pages = new PageService(
            $pageRepository,
            $pageWriter,
            $pagePersistence,
            $this->clock,
            $this->safety,
            $alias,
            $backupKeep,
            new RedirectsService($alias),
        );
        $this->data = new DataService(
            $alias,
            $this->safety,
            $config->getAsString('components.dataRepository.adapter') === 'json' ? 'json' : 'yml',
            $backupKeep,
        );
        $this->dataSchema = new DataSchemaService($alias, $this->roles);
        $pluginDefaults = require $alias->get('@plugin/admin/config.php');
        $pluginDefaults = is_array($pluginDefaults) ? $pluginDefaults : [];
        $pluginPageFields = $this->pluginPageFields($config);
        $pluginDefaults['pageFields'] = $this->mergePageFields(
            is_array($pluginDefaults['pageFields'] ?? null) ? $pluginDefaults['pageFields'] : [],
            $pluginPageFields,
        );
        $this->managedConfig = new ManagedConfigService(
            $pluginDefaults,
            [
                'pageFields' => $this->dataSchema->pageFields(),
                'layouts' => $this->dataSchema->layouts(),
                'pageTypes' => $this->dataSchema->pageTypes(),
                'contentTypes' => $this->dataSchema->contentTypes(),
            ],
        );
        $this->layoutService = new LayoutService($alias, $config);
        $this->pageTypes = new PageTypeService();
        $this->contentTypes = new ContentTypeService();
        $this->media = new MediaService(
            $alias,
            $config,
            $this->safety,
            $config->getAsInt('plugins.admin.mediaBackupKeep', 2),
        );
        $this->tools = new ToolsService($cache, $alias, $this->config);
        // "show_raw_data" is the name used by the 2.x admin config.
        $showRawData = $config->getAsBool('plugins.admin.showRawData')
            || $config->get('plugins.admin.show_raw_data') === true;
        // Page type definitions are atomic: a site definition replaces the
        // plugin default wholesale (the managed entries already merge that
        // way), so the `fields` lists are never merged index by index.
        $pageTypeDefinitions = [];
        foreach ($this->managedConfig->entries('pageTypes') as $value => $managed) {
            $pageTypeDefinitions[$value] = $managed['definition'];
        }
        $this->fields = new FieldService(
            $this->mergePageFields($config->getAsArray('plugins.admin.pageFields'), $pluginPageFields),
            $config->getAsArray('plugins.admin.layouts'),
            $config->getAsArray('plugins.admin.dataSchemas'),
            $showRawData,
            $pageTypeDefinitions,
            $config->getAsArray('plugins.admin.contentTypes'),
            $config->getAsString('plugins.admin.defaultPageType'),
            $this->pluginCommonFields($config),
        );
        $this->frontendBar = $config->getAsBool('plugins.admin.frontendBar', true);
        $this->iconRenderer = new IconRenderer();
        $this->uploadLimits = new UploadLimits($config);
        $this->mediaController = new MediaController($this->media, $this->session, $this->iconRenderer, $this->uploadLimits, $this->responder);
        $this->pageFieldsController = new PageFieldsController($this->fields, $this->managedConfig, $this->dataSchema, $this->session, $this->responder);
        $this->fieldTypesController = new FieldTypesController($this->fields, $this->dataSchema, $this->responder);
        $this->layoutsController = new LayoutsController($this->layoutService, $this->managedConfig, $this->dataSchema, $this->session, $this->responder);
        $this->pageTypesController = new PageTypesController($this->pageTypes, $this->fields, $this->managedConfig, $this->dataSchema, $this->session, $this->responder);
        $this->contentTypesController = new ContentTypesController($this->contentTypes, $this->managedConfig, $this->dataSchema, $this->session, $this->responder);
        $this->userController = new UserController($this->dataSchema, $this->session, $this->roles, $this->defaultRole, $this->responder);
        $this->authController = new AuthController($this->session, $this->responder);
        $this->passwordResetController = new PasswordResetController(
            new PasswordResetService(
                $alias,
                $this->dataSchema,
                $config->getAsArray('plugins.admin.mail'),
                $config->getAsInt('plugins.admin.passwordResetTtlSeconds', 3600),
                $config->getAsInt('plugins.admin.passwordResetMaxRequests', 5),
                $config->getAsInt('plugins.admin.passwordResetWindowSeconds', 3600),
                fn(string $key, array $params = []): string => $this->responder->translate($key, $params),
            ),
            $this->session,
            $this->responder,
        );
        $this->trashController = new TrashController($this->safety, $this->session, $this->pages, $this->trashRetentionDays, $this->responder);
        $this->dataController = new DataController($this->data, $this->dataSchema, $this->fields, $this->session, $this->media, $this->responder);
        $this->dataschemasController = new DataschemasController($this->data, $this->dataSchema, $this->session, $this->responder);
        $this->pageController = new PageController($this->pages, $this->fields, $this->media, $this->session, $this->config, $this->urlManager, $this->clock, new PreviewPayloadStore($alias, new PreviewToken($config, $this->clock), $this->clock, $this->pageFactory), new MilkdownContext($this->config, $this->urlManager, $this->pages), $this->uploadLimits, $this->responder);
        $this->toolsController = new ToolsController($this->tools, $this->session, $this->config, $this->responder);
        $this->dashboardController = new DashboardController($this->media, $this->pages, $this->data, $this->session, $this->trashController, $this->toolsController, $this->responder);
        $this->frontendBarRenderer = new FrontendBar($this->frontendBar, $this->session, $this->responder, $this->iconRenderer, $this->urlManager, $this->pageRepository);
    }

    /**
     * Custom field keys declared as common (shown on pages of every type)
     * by enabled plugins in their config under "commonFields".
     *
     * @return list<string>
     */
    private function pluginCommonFields(Config $config): array
    {
        $keys = [];
        foreach (str_explode_filtered($config->getAsString('enabledPlugins'), ',') as $pluginKey) {
            foreach ($config->getAsArray(sprintf('plugins.%s.commonFields', $pluginKey)) as $fieldKey) {
                if (is_scalar($fieldKey) && trim((string)$fieldKey) !== '' && !in_array(trim((string)$fieldKey), $keys, true)) {
                    $keys[] = trim((string)$fieldKey);
                }
            }
        }
        return $keys;
    }

    /**
     * Page fields declared by enabled plugins as "pageFields" in their config.
     * Later plugins override earlier ones; site config in plugins.admin.pageFields
     * still overrides every plugin default.
     *
     * @return array<string, array<string, mixed>>
     */
    private function pluginPageFields(Config $config): array
    {
        $fields = [];
        foreach (str_explode_filtered($config->getAsString('enabledPlugins'), ',') as $pluginKey) {
            // The admin plugin's own pageFields section is the registry
            // itself (merged over the plugin defaults above), not a
            // plugin declaration to merge into those defaults.
            if ($pluginKey === 'admin') {
                continue;
            }
            $declared = $config->getAsArray(sprintf('plugins.%s.pageFields', $pluginKey));
            foreach ($declared as $key => $field) {
                if (is_string($key) && is_array($field)) {
                    $fields[$key] = $field;
                }
            }
        }
        return $fields;
    }

    /**
     * Appends plugin fields without moving configured fields. Existing values
     * win, so site config and admin defaults override plugin declarations.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $pluginFields
     * @return array<string, array<string, mixed>>
     */
    private function mergePageFields(array $fields, array $pluginFields): array
    {
        foreach ($pluginFields as $key => $field) {
            $existing = $fields[$key] ?? null;
            $fields[$key] = is_array($existing)
                ? array_replace_recursive($field, $existing)
                : $field;
        }
        return $fields;
    }

    #[\Override]
    public function consoleCommands(): array
    {
        return [
            CreateUserCommand::class,
            ResetPasswordCommand::class,
            ListUsersCommand::class,
            DoctorCommand::class,
        ];
    }

    #[\Override]
    public function routeMiddlewares(): array
    {
        return [['^admin(/|$)', $this->handle(...)]];
    }

    #[\Override]
    public function eventListeners(): array
    {
        return [[LayoutRenderedEvent::class, $this->frontendBarRenderer->onLayoutRendered(...)]];
    }

    #[\Override]
    public function twigFunctions(): array
    {
        return [
            new TwigFunction('admin_t', $this->translate(...)),
            new TwigFunction('admin_can', $this->session->can(...)),
            new TwigFunction('admin_icon', $this->iconRenderer->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_file_icon', $this->iconRenderer->fileIcon(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_media_url', $this->responder->mediaUrl(...)),
            new TwigFunction('admin_media_thumbnail', $this->media->thumbnailUrl(...)),
        ];
    }

    /** @return array<string, array<string, string>|string> */

    /** @return array<string, string> */

    /** @var array<string, array{0: class-string, 1: string}> Section to [controller class, method]. */
    private const ROUTES = [
        'pages' => [PageController::class, 'handle'],
        'pagefields' => [PageFieldsController::class, 'pageFields'],
        'fieldtypes' => [FieldTypesController::class, 'fieldTypes'],
        'layouts' => [LayoutsController::class, 'layouts'],
        'pagetypes' => [PageTypesController::class, 'pageTypes'],
        'contenttypes' => [ContentTypesController::class, 'contentTypes'],
        'users' => [UserController::class, 'handle'],
        'data' => [DataController::class, 'handle'],
        'dataschemas' => [DataschemasController::class, 'dataschemas'],
        'media' => [MediaController::class, 'handle'],
        'tools' => [ToolsController::class, 'handle'],
        'trash' => [TrashController::class, 'handle'],
    ];

    public function translate(string $key, array $params = []): string
    {
        return $this->responder->translate($key, $params);
    }

    private function applyLanguage(): void
    {
        $this->responder->applyLanguage();
    }

    public function error(string $message, int $status): ResponseInterface
    {
        return $this->responder->error($message, $status);
    }

    /** @param array<string, string|int> $params */
    public function redirect(string $route, array $params = []): ResponseInterface
    {
        return $this->responder->redirect($route, $params);
    }

    public function url(string $route): string
    {
        return $this->responder->url($route);
    }

    public function handle(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface
    {
        $this->session->start();
        $this->applyLanguage();
        $segments = explode('/', trim($this->urlManager->parseRequest()[0], '/'));
        array_shift($segments); // "admin"
        $action = $segments[0] ?? '';

        if ($action === 'language') {
            return $this->authController->changeLanguage($request);
        }
        if ($action === 'login') {
            return $this->authController->login($request);
        }
        if ($action === 'password' && in_array($segments[1] ?? '', ['forgot', 'reset'], true)) {
            return $segments[1] === 'reset'
                ? $this->passwordResetController->reset($request)
                : $this->passwordResetController->forgot($request);
        }
        if (!$this->session->isLoggedIn()) {
            return $request->getMethod() === 'GET'
                ? $this->redirect('login')
                : $this->error($this->translate('unauthorized'), 401);
        }
        if ($action === 'logout') {
            return $this->authController->logout($request);
        }
        // Read-only accounts (demo/onboarding) may open and use every
        // form their role permits; only the writing request (POST) is
        // rejected. Login/logout/language above stay untouched, and
        // every writing controller handler requires POST + CSRF, so no
        // GET form rendering can persist anything.
        if (!$this->session->canWrite($request->getMethod())) {
            return $this->error($this->translate('readOnlyHint'), 403);
        }
        $permission = RoleService::ROUTE_PERMISSIONS[$action][$segments[1] ?? 'index'] ?? null;
        if ($permission !== null && !$this->session->can($permission)) {
            return $this->error($this->translate('accessDenied'), 403);
        }

        $this->responder->setActiveSection($action);

        if ($action === '' || $action === 'index') {
            return $this->dashboardController->index();
        }
        if ($action === 'password') {
            return $this->userController->password($request);
        }
        $route = self::ROUTES[$action] ?? null;
        if ($route === null) {
            return $this->error($this->translate('notFound'), 404);
        }
        [$controllerClass, $method] = $route;
        $subAction = $segments[1] ?? 'index';

        // Concrete calls per arm: a typo in a controller or method name here
        // is caught by PHPStan instead of failing at request time. A route
        // whose [class, method] pair matches no arm falls through to 404.
        return match ([$controllerClass, $method]) {
            [PageController::class, 'handle'] => $this->pageController->handle($request, $subAction),
            [PageFieldsController::class, 'pageFields'] => $this->pageFieldsController->pageFields($request, $subAction),
            [FieldTypesController::class, 'fieldTypes'] => $this->fieldTypesController->fieldTypes($request, $subAction),
            [LayoutsController::class, 'layouts'] => $this->layoutsController->layouts($request, $subAction),
            [PageTypesController::class, 'pageTypes'] => $this->pageTypesController->pageTypes($request, $subAction),
            [ContentTypesController::class, 'contentTypes'] => $this->contentTypesController->contentTypes($request, $subAction),
            [UserController::class, 'handle'] => $this->userController->handle($request, $subAction),
            [DataController::class, 'handle'] => $this->dataController->handle($request, $subAction),
            [DataschemasController::class, 'dataschemas'] => $this->dataschemasController->dataschemas($request, $subAction),
            [MediaController::class, 'handle'] => $this->mediaController->handle($request, $subAction),
            [ToolsController::class, 'handle'] => $this->toolsController->handle($request, $subAction),
            [TrashController::class, 'handle'] => $this->trashController->handle($request, $subAction),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

}
