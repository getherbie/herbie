<?php

declare(strict_types=1);

namespace herbie\tests\integration;

use Codeception\Test\Unit;
use Psr\Http\Message\ResponseInterface;
use UnitTester;

final class PublishingTest extends Unit
{
    protected UnitTester $tester;

    public function testDraftPageReturns404(): void
    {
        $response = $this->dispatch('/index.php/draft');
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testScheduledPageReturns404BeforePublishAt(): void
    {
        $response = $this->dispatch('/index.php/scheduled');
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testCustomClockMakesScheduledPagePublic(): void
    {
        $clock = new class (new \DateTimeImmutable('2099-01-02T12:00:00+00:00')) implements \Psr\Clock\ClockInterface {
            public function __construct(private \DateTimeImmutable $now) {}

            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };

        $response = $this->dispatch('/index.php/scheduled', [], $clock);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testCustomServerRequestIsUsedAsIs(): void
    {
        $request = (new \Laminas\Diactoros\ServerRequestFactory())->createServerRequest(
            'GET',
            new \Laminas\Diactoros\Uri('http://localhost/index.php/scheduled'),
        );
        $app = new \herbie\Application(
            new \herbie\ApplicationPaths(
                dirname(__DIR__, 2),
                __DIR__ . '/Fixtures/publishing-site/site',
                null,
                dirname(__DIR__) . '/_data/web',
            ),
            serverRequest: $request,
        );

        $this->assertSame($request, $app->getServerRequest());
    }

    public function testCustomFactoriesAreUsedAsIs(): void
    {
        $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
        $app = new \herbie\Application(
            new \herbie\ApplicationPaths(
                dirname(__DIR__, 2),
                __DIR__ . '/Fixtures/publishing-site/site',
                null,
                dirname(__DIR__) . '/_data/web',
            ),
            responseFactory: $factory,
            serverRequestFactory: $factory,
            streamFactory: $factory,
        );

        $this->assertSame($factory, $app->getResponseFactory());

        $ref = new \ReflectionProperty($app, 'container');
        $ref->setAccessible(true);
        $container = $ref->getValue($app);
        $this->assertSame($factory, $container->get(\Psr\Http\Message\ServerRequestFactoryInterface::class));
        $this->assertSame($factory, $container->get(\Psr\Http\Message\StreamFactoryInterface::class));
    }

    public function testPublishedPageIsRendered(): void
    {
        $response = $this->dispatch('/index.php/');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Home', (string)$response->getBody());
    }

    public function testPreviewShowsDraftWithNoStoreHeaders(): void
    {
        $token = $this->createPreviewToken();
        $response = $this->dispatch('/index.php/draft', ['preview' => $token]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Draft', (string)$response->getBody());
        $this->assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
        $this->assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
    }

    public function testInvalidPreviewTokenKeepsDraftAs404(): void
    {
        $response = $this->dispatch('/index.php/draft', ['preview' => '9999999999.deadbeef']);

        $this->assertSame(404, $response->getStatusCode());
    }

    private function dispatch(string $uri, array $query = [], ?\Psr\Clock\ClockInterface $clock = null): ResponseInterface
    {
        $queryString = http_build_query($query);
        $server = $_SERVER;
        $get = $_GET;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri . ($queryString !== '' ? '?' . $queryString : '');
        $_SERVER['QUERY_STRING'] = $queryString;
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['SERVER_PORT'] = '80';
        $_GET = $query;

        try {
            $app = new \herbie\Application(
                new \herbie\ApplicationPaths(
                    dirname(__DIR__, 2),
                    __DIR__ . '/Fixtures/publishing-site/site',
                    null,
                    dirname(__DIR__) . '/_data/web',
                ),
                clock: $clock,
            );
            $app->setScriptFile('index.php');
            $app->setScriptUrl('/index.php');
            $app->setBaseUrl('');
            $app->getPluginManager()->init();
            $app->getTwigRenderer()->init();
            $app->getTranslator()->init();
            $request = $app->getServerRequest();
            if ($query !== []) {
                $request = $request->withQueryParams($query)->withUri($request->getUri()->withQuery($queryString));
            }
            return $app->getMiddlewareDispatcher()->dispatch($request);
        } finally {
            $_SERVER = $server;
            $_GET = $get;
        }
    }

    private function createPreviewToken(): string
    {
        $server = $_SERVER;
        $get = $_GET;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/index.php/';
        $_SERVER['QUERY_STRING'] = '';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_GET = [];

        try {
            $app = new \herbie\Application(new \herbie\ApplicationPaths(
                dirname(__DIR__, 2),
                __DIR__ . '/Fixtures/publishing-site/site',
                null,
                dirname(__DIR__) . '/_data/web',
            ));
            $app->setScriptFile('index.php');
            $app->setScriptUrl('/index.php');
            $app->setBaseUrl('');
            $app->getPluginManager()->init();
            $ref = new \ReflectionProperty($app, 'container');
            $ref->setAccessible(true);
            $container = $ref->getValue($app);
            return $container->get(\herbie\PreviewToken::class)->create(3600);
        } finally {
            $_SERVER = $server;
            $_GET = $get;
        }
    }
}
