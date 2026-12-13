<?php

declare(strict_types=1);

namespace herbie;

use herbie\middlewares\CallableMiddleware;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class MiddlewareDispatcher implements RequestHandlerInterface
{
    /** @var MiddlewareInterface[]|string[] */
    private array $composedMiddlewares;
    private readonly array $middlewares;

    /**
     * Dispatcher constructor.
     */
    public function __construct(
        array $prependMiddlewares,
        array $appMiddlewares,
        array $routeMiddlewares,
        array $appendMiddlewares,
        string $route,
    ) {
        $this->middlewares = array_merge($prependMiddlewares, $appMiddlewares, $routeMiddlewares, $appendMiddlewares);
        $this->composedMiddlewares = $this->composeMiddlewares(
            $prependMiddlewares,
            $appMiddlewares,
            $routeMiddlewares,
            $appendMiddlewares,
            $route,
        );
    }

    private function composeMiddlewares(
        array $prependMiddlewares,
        array $appMiddlewares,
        array $routeMiddlewares,
        array $appendMiddlewares,
        string $route,
    ): array {
        if (empty($routeMiddlewares)) {
            return array_merge($prependMiddlewares, $appMiddlewares, $appendMiddlewares);
        }
        // append route middlewares to app middlewares depending on the matched route
        foreach ($routeMiddlewares as $routeMiddleware) {
            [$regex, $middleware] = $routeMiddleware;
            if (preg_match('#' . $regex . '#', $route)) {
                $appMiddlewares[] = $middleware;
            }
        }
        return array_merge($prependMiddlewares, $appMiddlewares, $appendMiddlewares);
    }

    /** @deprecated Since 3.5.0, remove in 4.0: use handle() from RequestHandlerInterface. */
    public function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        return $this->handle($request);
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $current = $this->getMiddleware();
        next($this->composedMiddlewares);
        return $current->process($request, $this);
    }

    private function getMiddleware(): MiddlewareInterface
    {
        $current = current($this->composedMiddlewares);

        if ($current === false) {
            throw new LogicException(
                'The middleware chain is exhausted. The last middleware must create the response '
                . 'and must not call the handler again.',
            );
        }

        if (is_string($current)) {
            $current = new $current();
        }

        if (is_callable($current)) {
            $current = new CallableMiddleware($current);
        }

        /** @var MiddlewareInterface */
        return $current;
    }

    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }
}
