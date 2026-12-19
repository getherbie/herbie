<?php

declare(strict_types=1);

namespace herbie;

use Composer\InstalledVersions;
use herbie\events\ResponseEmittedEvent;
use herbie\events\ResponseGeneratedEvent;
use herbie\events\TranslatorInitializedEvent;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Twig\Error\LoaderError;

final class Application
{
    public const int VERSION_API = 2;
    /** @var array<int, mixed> */
    private array $applicationMiddlewares;
    private ?string $baseUrl;
    /** @var string[] */
    private array $consoleCommands;
    private ContainerInterface $container;
    /** @var array<int, array{string, callable, int}> */
    private array $eventListeners;
    /** @var array<int, array{string, mixed}> */
    private array $routeMiddlewares;
    private ?string $scriptFile;
    private ?string $scriptUrl;
    /** @var array<int, array{string, mixed, array<string, mixed>}> */
    private array $twigFilters;
    /** @var array<int, array{string, mixed}> */
    private array $twigGlobals;
    /** @var array<int, array{string, mixed, array<string, mixed>}> */
    private array $twigFunctions;
    /** @var array<int, array{string, mixed, array<string, mixed>}> */
    private array $twigTests;

    /**
     * Application constructor
     * @throws SystemException
     */
    public function __construct(
        private readonly ApplicationPaths $applicationPaths,
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null,
        ?ClockInterface $clock = null,
        ?ServerRequestInterface $serverRequest = null,
        ?ResponseFactoryInterface $responseFactory = null,
        ?ServerRequestFactoryInterface $serverRequestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        #register_shutdown_function(new FatalErrorHandler());
        set_exception_handler(new UncaughtExceptionHandler());

        $this->applicationMiddlewares = [];
        $this->baseUrl = null;
        $this->consoleCommands = [];
        $this->eventListeners = [];
        $this->routeMiddlewares = [];
        $this->scriptFile = null;
        $this->scriptUrl = null;
        $this->twigFilters = [];
        $this->twigGlobals = [];
        $this->twigFunctions = [];
        $this->twigTests = [];

        $this->init($cache, $logger, $clock, $serverRequest, $responseFactory, $serverRequestFactory, $streamFactory);
    }

    /**
     * Initialize the application.
     * @throws SystemException
     */
    private function init(?CacheInterface $cache = null, ?LoggerInterface $logger = null, ?ClockInterface $clock = null, ?ServerRequestInterface $serverRequest = null, ?ResponseFactoryInterface $responseFactory = null, ?ServerRequestFactoryInterface $serverRequestFactory = null, ?StreamFactoryInterface $streamFactory = null): void
    {
        $logDir = $this->applicationPaths->getSite('/runtime/log');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        error_reporting(self::isDebug() ? E_ALL : E_ERROR);
        ini_set('display_errors', self::isDebug() ? '1' : '0');
        ini_set('display_startup_errors', self::isDebug() ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', sprintf('%s/%s-error.log', $logDir, date_format('Y-m')));

        $this->container = (new ContainerBuilder($this, $cache, $logger, $clock, $serverRequest, $responseFactory, $serverRequestFactory, $streamFactory))->build();

        if (!is_dir($logDir)) {
            $this->getLogger()->error(sprintf('Directory "%s" does not exist', $logDir));
        }

        if (!is_writable($logDir)) {
            $this->getLogger()->error(sprintf('Directory "%s" is not writable', $logDir));
        }

        $config = $this->getConfig();

        setlocale(LC_ALL, $config->getAsString('locale'));

        // SlugGenerator is now injected via PageFactory.
    }

    public static function isDebug(): bool
    {
        // Read on every call to avoid stale values in tests/workers.
        $value = getenv('HERBIE_DEBUG');
        return $value !== false && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function getLogger(): LoggerInterface
    {
        return $this->container->get(LoggerInterface::class);
    }

    public function getConfig(): Config
    {
        return $this->container->get(Config::class);
    }

    public static function getHerbiePath(string $append): string
    {
        // No static cache to avoid stale values in tests/workers.
        return dirname(__DIR__) . $append;
    }

    public static function version(): ?string
    {
        $version = InstalledVersions::getPrettyVersion('getherbie/herbie');
        return $version === null ? null
            : (str_starts_with($version, 'v') ? substr($version, 1) : $version);
    }

    public function runCli(): void
    {
        $this->getPluginManager()->init();

        $application = new \Symfony\Component\Console\Application();
        $application->setName("-------------------\nHERBIE CLI-Tool\n-------------------");

        /** @var class-string<PluginInterface> $command */
        foreach ($this->getPluginManager()->getConsoleCommands() as $command) {
            $params = di_constructor_params_from_container($command, $this->container, di_class_whitelist());
            /** @var Command $commandInstance */
            $commandInstance = new $command(...$params);
            $application->add($commandInstance);
        }

        $application->run();
    }

    public function getPluginManager(): PluginManager
    {
        return $this->container->get(PluginManager::class);
    }

    /** @return string[] */
    public function getConsoleCommands(): array
    {
        return $this->consoleCommands;
    }

    /**
     * @throws SystemException
     * @throws LoaderError
     */
    public function run(): void
    {
        $eventManager = $this->getEventManager();

        // init components
        $this->getPluginManager()->init();
        $this->getTwigRenderer()->init();
        $translator = $this->getTranslator();
        $translator->init();
        $eventManager->dispatch(new TranslatorInitializedEvent($translator));

        // dispatch middlewares
        $dispatcher = $this->getMiddlewareDispatcher();
        $request = $this->getServerRequest();
        $response = $dispatcher->dispatch($request);

        /** @var ResponseGeneratedEvent $responseGeneratedEvent */
        $responseGeneratedEvent = $this->getEventManager()->dispatch(new ResponseGeneratedEvent($response));
        $response = $responseGeneratedEvent->getResponse();

        $this->emitResponse($response);

        $this->getEventManager()->dispatch(new ResponseEmittedEvent($this));
    }

    public function getEventManager(): EventManager
    {
        return $this->container->get(EventManager::class);
    }

    public function getResponseFactory(): ResponseFactoryInterface
    {
        return $this->container->get(ResponseFactoryInterface::class);
    }

    public function getTwigRenderer(): TwigRenderer
    {
        return $this->container->get(TwigRenderer::class);
    }

    public function getTranslator(): Translator
    {
        return $this->container->get(Translator::class);
    }

    public function getMiddlewareDispatcher(): MiddlewareDispatcher
    {
        return $this->container->get(MiddlewareDispatcher::class);
    }

    public function getServerRequest(): ServerRequestInterface
    {
        return $this->container->get(ServerRequestInterface::class);
    }

    private function emitResponse(ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();
        http_response_code($statusCode);
        foreach ($response->getHeaders() as $k => $values) {
            foreach ($values as $v) {
                header(sprintf('%s: %s', $k, $v), false);
            }
        }
        header_remove('X-Powered-By'); // don't expose php

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            $chunk = $body->read(1048576);
            if ($chunk === '') {
                break;
            }
            echo $chunk;
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
    }

    public function getBaseUrl(): string
    {
        $this->baseUrl ??= rtrim(dirname($this->getScriptUrl()), '\\/');

        return $this->baseUrl;
    }

    public function setBaseUrl(string $baseUrl): void
    {
        $this->baseUrl = $baseUrl;
    }

    public function getScriptUrl(): string
    {
        if ($this->scriptUrl === null) {
            $scriptFile = $this->getScriptFile();
            $scriptName = basename($scriptFile);
            $phpSelf = $_SERVER['PHP_SELF'] ?? null;
            if (isset($_SERVER['SCRIPT_NAME']) && basename($_SERVER['SCRIPT_NAME']) === $scriptName) {
                $this->scriptUrl = $_SERVER['SCRIPT_NAME'];
            } elseif (isset($phpSelf) && basename($phpSelf) === $scriptName) {
                $this->scriptUrl = $phpSelf;
            } elseif (isset($_SERVER['ORIG_SCRIPT_NAME']) && basename($_SERVER['ORIG_SCRIPT_NAME']) === $scriptName) {
                $this->scriptUrl = $_SERVER['ORIG_SCRIPT_NAME'];
            } elseif (isset($phpSelf) && ($pos = strpos($phpSelf, '/' . $scriptName)) !== false) {
                $this->scriptUrl = substr($_SERVER['SCRIPT_NAME'], 0, $pos) . '/' . $scriptName;
            } elseif (php_sapi_name() === 'cli-server' && !str_starts_with($scriptFile, '/') && !preg_match('#^[A-Za-z]:[/\\\\]#', $scriptFile)) {
                $this->scriptUrl = '/' . ltrim($scriptFile, '\\/');
            } elseif (!empty($_SERVER['DOCUMENT_ROOT']) && str_starts_with($scriptFile, $_SERVER['DOCUMENT_ROOT'])) {
                $this->scriptUrl = str_replace([$_SERVER['DOCUMENT_ROOT'], '\\'], ['', '/'], $scriptFile);
            } else {
                throw new RuntimeException('Unable to determine the entry script URL.');
            }
        }

        return $this->scriptUrl;
    }

    public function setScriptUrl(string $scriptUrl): void
    {
        $this->scriptUrl = $scriptUrl;
    }

    public function getScriptFile(): string
    {
        if (isset($this->scriptFile)) {
            return $this->scriptFile;
        }

        if (isset($_SERVER['SCRIPT_FILENAME'])) {
            return $_SERVER['SCRIPT_FILENAME'];
        }

        throw new RuntimeException('Unable to determine the entry script file path.');
    }

    public function setScriptFile(string $scriptFile): void
    {
        $this->scriptFile = $scriptFile;
    }

    public function getApplicationPath(): string
    {
        return $this->applicationPaths->getApp();
    }

    public function getSitePath(): string
    {
        return $this->applicationPaths->getSite();
    }

    public function getVendorPath(): string
    {
        return $this->applicationPaths->getVendor();
    }

    public function getWebPath(): string
    {
        return $this->applicationPaths->getWeb();
    }

    /** @return array<int, mixed> */
    public function getApplicationMiddlewares(): array
    {
        return $this->applicationMiddlewares;
    }

    /** @return array<int, array{string, mixed}> */
    public function getRouteMiddlewares(): array
    {
        return $this->routeMiddlewares;
    }

    public function addConsoleCommand(string $command): Application
    {
        $this->consoleCommands[] = $command;
        return $this;
    }

    /**
     * @param MiddlewareInterface|string $middleware
     */
    public function addApplicationMiddleware($middleware): Application
    {
        $this->applicationMiddlewares[] = $middleware;
        return $this;
    }

    /**
     * @param MiddlewareInterface|string $middleware
     */
    public function addRouteMiddleware(string $routeRegex, $middleware): Application
    {
        $this->routeMiddlewares[] = [$routeRegex, $middleware];
        return $this;
    }

    /**
     * @param callable $callable
     * @param array<string, mixed> $options
     */
    public function addTwigFilter(string $name, mixed $callable = null, array $options = []): Application
    {
        $this->twigFilters[] = [$name, $callable, $options];
        return $this;
    }

    /** @return array<int, array{string, mixed, array<string, mixed>}> */
    public function getTwigFilters(): array
    {
        return $this->twigFilters;
    }

    /**
     * @param mixed $mixed
     */
    public function addTwigGlobal(string $name, $mixed): Application
    {
        $this->twigGlobals[] = [$name, $mixed];
        return $this;
    }

    /** @return array<int, array{string, mixed}> */
    public function getTwigGlobals(): array
    {
        return $this->twigGlobals;
    }

    /**
     * @param callable $callable
     */
    /** @param array<string, mixed> $options */
    public function addTwigFunction(string $name, mixed $callable = null, array $options = []): Application
    {
        $this->twigFunctions[] = [$name, $callable, $options];
        return $this;
    }

    /** @return array<int, array{string, mixed, array<string, mixed>}> */
    public function getTwigFunctions(): array
    {
        return $this->twigFunctions;
    }

    /**
     * @param callable $callable
     */
    /** @param array<string, mixed> $options */
    public function addTwigTest(string $name, mixed $callable = null, array $options = []): Application
    {
        $this->twigTests[] = [$name, $callable, $options];
        return $this;
    }

    /** @return array<int, array{string, mixed, array<string, mixed>}> */
    public function getTwigTests(): array
    {
        return $this->twigTests;
    }

    public function addEventListener(string $eventName, callable $listener, int $priority = 1): Application
    {
        $this->eventListeners[] = [$eventName, $listener, $priority];
        return $this;
    }

    /** @return array<int, array{string, callable, int}> */
    public function getEventListeners(): array
    {
        return $this->eventListeners;
    }

    public function getCache(): Cache
    {
        return $this->container->get(Cache::class);
    }
}
