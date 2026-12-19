<?php

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\UrlManager;
use InvalidArgumentException;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;

final class UrlManagerTest extends Unit
{
    private function makeRequest(string $path): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequest())->withUri(new Uri('http://example.com' . $path));
    }

    public function testParseRequestReturnsRouteAndParams(): void
    {
        $request = $this->makeRequest('/foo/bar');
        $um = new UrlManager($request, ['niceUrls' => false, 'baseUrl' => '', 'scriptUrl' => '']);
        [$route, $params] = $um->parseRequest();
        $this->assertSame('foo/bar', $route);
        $this->assertSame([], $params);
    }

    public function testParseRequestIsCached(): void
    {
        $request = $this->makeRequest('/hello');
        $um = new UrlManager($request, ['niceUrls' => false]);
        $first = $um->parseRequest();
        $second = $um->parseRequest();
        $this->assertSame($first, $second);
    }

    public function testParseRequestRuleMatchCachesResult(): void
    {
        $request = $this->makeRequest('/user/42');
        $um = new UrlManager($request, [
            'niceUrls' => true,
            'baseUrl' => '',
            'scriptUrl' => '',
            'rules' => [
                ['user/{id}', 'user/show', ['id' => '[0-9]+']],
            ],
        ]);
        [$route, $params] = $um->parseRequest();
        $this->assertSame('user/show', $route);
        $this->assertSame(['id' => '42'], $params);

        // second call must return cached (same) result, not re-parse
        [$route2, $params2] = $um->parseRequest();
        $this->assertSame($route, $route2);
        $this->assertSame($params, $params2);
    }

    public function testCleanPathStripsScriptUrl(): void
    {
        $request = $this->makeRequest('/index.php/foo');
        $um = new UrlManager($request, ['scriptUrl' => '/index.php', 'niceUrls' => false]);
        [$route, $params] = $um->parseRequest();
        $this->assertSame('foo', $route);
    }

    public function testCreateUrlNiceUrls(): void
    {
        $request = $this->makeRequest('/');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '/base', 'scriptUrl' => '']);
        $this->assertSame('/base/foo', $um->createUrl('foo'));
    }

    public function testCreateUrlNonNiceUrls(): void
    {
        $request = $this->makeRequest('/');
        $um = new UrlManager($request, ['niceUrls' => false, 'baseUrl' => '', 'scriptUrl' => '/index.php']);
        $this->assertSame('/index.php/foo', $um->createUrl('foo'));
    }

    public function testCreateUrlResolvesARouteRelativeToTheSiteRoot(): void
    {
        $request = $this->makeRequest('/doc/contents/images');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        // "images" is not resolved relative to the current page
        $this->assertSame('/images', $um->createUrl('images'));
    }

    public function testCreateUrlIgnoresALeadingSlash(): void
    {
        $request = $this->makeRequest('/');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        $this->assertSame($um->createUrl('news/entry-one'), $um->createUrl('/news/entry-one'));
    }

    public function testCreateWebUrlAddsTheBaseUrl(): void
    {
        $um = new UrlManager($this->makeRequest('/'), ['niceUrls' => true, 'baseUrl' => '/base', 'scriptUrl' => '']);

        $this->assertSame('/base/logo.png', $um->createWebUrl('logo.png'));
        $this->assertSame('/base/logo.png', $um->createWebUrl('/logo.png'));
    }

    public function testCreateWebUrlNeverContainsTheScriptName(): void
    {
        $um = new UrlManager(
            $this->makeRequest('/'),
            ['niceUrls' => false, 'baseUrl' => '/base', 'scriptUrl' => '/base/index.php'],
        );

        $this->assertSame('/base/logo.png', $um->createWebUrl('logo.png'));
    }

    public function testCreateWebUrlInTheWebRoot(): void
    {
        $um = new UrlManager($this->makeRequest('/'), ['niceUrls' => true, 'baseUrl' => '']);

        $this->assertSame('/logo.png', $um->createWebUrl('logo.png'));
    }

    public function testEmptyRouteYieldsTheSiteRoot(): void
    {
        $request = $this->makeRequest('/doc/contents');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        // an empty route is not resolved to the current route
        $this->assertSame('/', $um->createUrl(''));
    }

    public function testCreateAbsoluteUrlUsesTheRequestHost(): void
    {
        $request = $this->makeRequest('/');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        $this->assertSame('http://example.com/news/entry-one', $um->createAbsoluteUrl('/news/entry-one'));
    }

    public function testCreateAbsoluteUrlDropsTheCurrentQueryAndFragment(): void
    {
        $request = $this->makeRequest('/search?q=twig#results');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        $this->assertSame('http://example.com/search', $um->createAbsoluteUrl('/search'));
    }

    public function testCreateAbsoluteUrlForTheEmptyRoute(): void
    {
        $request = $this->makeRequest('/');
        $um = new UrlManager($request, ['niceUrls' => true, 'baseUrl' => '']);

        $this->assertSame('http://example.com/', $um->createAbsoluteUrl(''));
    }

    public function testCreateAbsoluteUrlWithoutHostOrOriginIsRejected(): void
    {
        $request = (new ServerRequest())->withUri(new Uri('/'));
        $um = new UrlManager($request, ['niceUrls' => true]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to create an absolute URL without request host');

        $um->createAbsoluteUrl('news');
    }

    public function testCreateAbsoluteWebUrlUsesTheRequestHost(): void
    {
        $um = new UrlManager($this->makeRequest('/'), ['niceUrls' => true, 'baseUrl' => '/base']);

        $this->assertSame('http://example.com/base/logo.png', $um->createAbsoluteWebUrl('logo.png'));
    }

    public function testCreateAbsoluteWebUrlNeverContainsTheScriptName(): void
    {
        $um = new UrlManager(
            $this->makeRequest('/'),
            ['niceUrls' => false, 'baseUrl' => '/base', 'scriptUrl' => '/base/index.php'],
        );

        $this->assertSame('http://example.com/base/logo.png', $um->createAbsoluteWebUrl('logo.png'));
    }

    public function testCreateAbsoluteUrlUsesTheConfiguredOrigin(): void
    {
        $um = new UrlManager($this->makeRequest('/'), [
            'niceUrls' => true,
            'baseUrl' => '',
            'absoluteBaseUrl' => 'https://canonical.example/',
        ]);

        $this->assertSame('https://canonical.example/news/entry-one', $um->createAbsoluteUrl('/news/entry-one'));
    }

    public function testCreateAbsoluteWebUrlUsesTheConfiguredOrigin(): void
    {
        $um = new UrlManager($this->makeRequest('/'), [
            'niceUrls' => true,
            'baseUrl' => '/base',
            'absoluteBaseUrl' => 'https://canonical.example',
        ]);

        $this->assertSame('https://canonical.example/base/logo.png', $um->createAbsoluteWebUrl('logo.png'));
    }

    public function testConfiguredOriginMayContainAPort(): void
    {
        $um = new UrlManager($this->makeRequest('/'), [
            'niceUrls' => true,
            'absoluteBaseUrl' => 'HTTPS://Canonical.Example:8443/',
        ]);

        $this->assertSame('https://canonical.example:8443/news', $um->createAbsoluteUrl('news'));
    }

    /**
     * @dataProvider invalidOriginProvider
     */
    public function testInvalidConfiguredOriginIsRejected(string $origin): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('urls.origin must be a scheme and host');

        new UrlManager($this->makeRequest('/'), ['absoluteBaseUrl' => $origin]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidOriginProvider(): array
    {
        return [
            'no scheme' => ['example.com'],
            'protocol relative' => ['//example.com'],
            'with path' => ['https://example.com/path'],
            'with query' => ['https://example.com/?x=1'],
            'with fragment' => ['https://example.com/#section'],
            'with userinfo' => ['https://user@example.com'],
        ];
    }
}
