<?php

declare(strict_types=1);

namespace herbie;

use Ausi\SlugGenerator\SlugGenerator;
use Composer\InstalledVersions;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use RuntimeException;
use Throwable;

use function gettype;

/**
 * Prepends a leading slash.
 *
 * @since 2.0.0
 */
function str_leading_slash(string $string): string
{
    return '/' . str_unleading_slash($string);
}

/**
 * Appends a trailing slash.
 *
 * @since 2.0.0
 */
function str_trailing_slash(string $string): string
{
    return str_untrailing_slash($string) . '/';
}

/**
 * Removes leading forward slashes and backslashes if they exist.
 *
 * @since 2.0.0
 */
function str_unleading_slash(string $string): string
{
    return ltrim($string, '/\\');
}

/**
 * Removes trailing forward slashes and backslashes if they exist.
 *
 * @since 2.0.0
 */
function str_untrailing_slash(string $string): string
{
    return rtrim($string, '/\\');
}

/**
 * Returns the site-relative route for a configured URL below the web URL.
 */
function str_route_from_url(string $url, string $webUrl): string
{
    $webUrl = str_untrailing_slash($webUrl);
    if ($webUrl !== '' && str_starts_with($url, $webUrl . '/')) {
        $url = substr($url, strlen($webUrl));
    }
    return str_unleading_slash($url);
}

/**
 * @param Throwable $exception
 */
function render_exception(Throwable $exception): string
{
    if (Application::isDebug()) {
        $format = "%s [%s] in %s on line %s\n\n%s\n\nStack trace:\n%s";
        $message = sprintf(
            $format,
            $exception::class,
            $exception->getCode(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getMessage(),
            strip_tags($exception->getTraceAsString()),
        );

        // remove path
        $path = realpath(__DIR__ . '/../../');
        if (is_string($path)) {
            $message = str_replace($path, '', $message);
        }
        return sprintf('<pre class="error error--exception error--debug">%s</pre>', htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    }

    $format = '%s';
    $message = sprintf($format, $exception->getMessage());
    return sprintf('<pre class="error error--exception">%s</pre>', htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
}

/**
 * Split a string by a delimiter.
 *
 * Unlike the original PHP explode function, an empty array is returned, if string is empty.
 * Additionally, the returned array items are trimmed and empty items are filtered.
 *
 * @return string[]
 */
function str_explode_filtered(string $list, string $delim, int $limit = PHP_INT_MAX): array
{
    $list = trim($list);
    $delim = trim($delim);
    if ($list === '' || $delim === '') {
        return [];
    }
    $values = explode($delim, $list, $limit);
    return array_filter(array_map(trim(...), $values));
}

/**
 * @return array<string, mixed>
 */
function load_php_config(string $path, ?callable $processor = null): array
{
    $data = include $path;
    if ($processor) {
        $data = $processor($data);
    }
    return $data;
}

/**
 * @param string|string[] $find
 * @param string|string[] $replace
 * @param array|scalar $array
 * @return array|scalar
 */
function recursive_array_replace($find, $replace, $array)
{
    if (is_string($array)) {
        return str_replace($find, $replace, $array);
    }

    if (!is_array($array)) {
        return $array;
    }

    $newArray = [];

    foreach ($array as $key => $value) {
        $newArray[$key] = recursive_array_replace($find, $replace, $value);
    }

    return $newArray;
}

function handle_internal_webserver_assets(string $file): void
{
    if (php_sapi_name() !== 'cli-server') {
        return;
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    if (($pos = strpos($requestUri, '?')) !== false) {
        $requestUri = substr($requestUri, 0, $pos);
    }

    $mimeTypes = [
        'css' => 'text/css',
        'gif' => 'image/gif',
        'ico' => 'image/vnd.microsoft.icon',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'js' => 'text/javascript',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
    ];

    $extensions = implode('|', array_keys($mimeTypes));
    $regex = '/\.(?:' . $extensions . ')$/';

    if (preg_match($regex, $requestUri)) {
        $baseDir = realpath(dirname($file));
        $requestedAbsoluteFile = $baseDir !== false ? realpath($baseDir . $requestUri) : false;
        // Prevent directory traversal outside of the base directory. Let the application
        // handle files that are not below the web root, e.g. the public media URL.
        if (
            $requestedAbsoluteFile === false || $baseDir === false
            || !str_starts_with($requestedAbsoluteFile, $baseDir . DIRECTORY_SEPARATOR)
        ) {
            return;
        }
        if (!is_readable($requestedAbsoluteFile)) {
            return;
        }
        $extension = pathinfo($requestedAbsoluteFile, PATHINFO_EXTENSION);
        header('Content-Type: ' . ($mimeTypes[$extension] ?? 'text/plain'));
        readfile($requestedAbsoluteFile);
        exit;
    }
}

/**
 * @param class-string<PluginInterface> $pluginClassName
 * @param string[] $whitelist
 * @return array<int, mixed>
 * @throws ContainerExceptionInterface
 * @throws NotFoundExceptionInterface
 * @throws ReflectionException
 */
function di_constructor_params_from_container(
    string $pluginClassName,
    ContainerInterface $container,
    array $whitelist = [],
): array {
    $reflectedClass = new ReflectionClass($pluginClassName);
    $constructor = $reflectedClass->getConstructor();
    if (!$constructor) {
        return [];
    }

    $constructorParams = [];
    foreach ($constructor->getParameters() as $param) {
        $placeholder = $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null;
        $type = $param->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            $constructorParams[] = $placeholder;
            continue;
        }
        $classNameToInject = $type->getName();
        if (empty($whitelist) || in_array($classNameToInject, $whitelist)) {
            $constructorParams[] = $container->get($classNameToInject);
        } else {
            $constructorParams[] = $placeholder;
        }
    }
    return $constructorParams;
}

function di_class_whitelist(): array
{
    return [
        Application::class,
        Alias::class,
        Assets::class,
        Cache::class,
        // @deprecated Inject Cache::class in new plugins.
        CacheInterface::class,
        ClockInterface::class,
        Config::class,
        DataRepositoryInterface::class,
        EventManager::class,
        LoggerInterface::class,
        MiddlewareDispatcher::class,
        PageFactory::class,
        PagePersistenceInterface::class,
        PageRepositoryInterface::class,
        PageWriterInterface::class,
        PageVisibility::class,
        PluginManager::class,
        PreviewToken::class,
        ResponseFactoryInterface::class,
        ServerRequestFactoryInterface::class,
        ServerRequestInterface::class,
        Site::class,
        SlugGenerator::class,
        StreamFactoryInterface::class,
        Translator::class,
        TwigRenderer::class,
        UrlManager::class,
    ];
}

function file_mtime(string $path): int
{
    $timestamp = filemtime($path);
    if ($timestamp === false) {
        return 0;
    }
    return $timestamp;
}


function file_read(string $path): string
{
    // see Symfony/Component/Finder/SplFileInfo.php
    $error = '';
    set_error_handler(function (int $type, string $msg) use (&$error): bool {
        $error = $msg;
        return true;
    });

    try {
        $content = file_get_contents($path);
    } finally {
        restore_error_handler();
    }

    if (false === $content) {
        throw new RuntimeException($error);
    }

    return $content;
}

function file_size(string $path): int
{
    $size = filesize($path);
    if ($size === false) {
        return 0;
    }
    return $size;
}

function time_from_string(string $datetime): int
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return 0;
    }
    return $timestamp;
}

/**
 * Format a timestamp using PHP's date() format syntax.
 */
function date_format(string $format, ?int $timestamp = null): string
{
    $timestamp ??= time();
    return date($format, $timestamp);
}

/**
 * @param int|string $value
 */
function is_digit($value): bool
{
    if (is_int($value)) {
        return true;
    }
    if (!is_string($value)) {
        return false;
    }
    return $value === (string)(int)$value;
}

/**
 * @param int|string $value
 */
function is_natural($value, bool $includingZero = false): bool
{
    $compare = 0;
    if ($includingZero === true) {
        $compare = -1;
    }
    if (is_digit($value) && (int)$value > $compare) {
        return true;
    }
    return false;
}

function array_is_assoc(array $array): bool
{
    $keys = array_keys($array);
    return array_keys($keys) !== $keys;
}

function get_type(mixed $value): string
{
    $type = gettype($value);
    // for historical reasons "double" is returned in case of a float, and not simply "float"
    // see https://www.php.net/manual/en/function.gettype
    if ($type === 'double') {
        $type = 'float';
    }
    return $type;
}

function composer_package_installed(string $name, bool $reset = false): bool
{
    static $packages;
    if ($reset || $packages === null) {
        $packages = InstalledVersions::getInstalledPackages();
    }
    return in_array($name, $packages);
}
