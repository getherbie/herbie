<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Ausi\SlugGenerator\SlugGenerator;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use herbie\Alias;
use herbie\Config;
use herbie\PageFactory;
use herbie\PreviewPayloadStore;
use herbie\PreviewToken;
use Laminas\Diactoros\ServerRequest;
use Psr\Clock\ClockInterface;

/**
 * @coversNothing
 */
final class PreviewPayloadStoreTest extends Unit
{
    private string $directory;
    private PreviewPayloadStore $store;

    protected function _before(): void
    {
        $this->directory = sys_get_temp_dir() . '/herbie-preview-' . uniqid();
        mkdir($this->directory, 0775, true);
        $clock = new class (new DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
        $config = new Config(['pages' => ['preview' => ['secret' => 'secret', 'ttl' => 3600]]]);
        $this->store = new PreviewPayloadStore(
            new Alias(['@site' => $this->directory]),
            new PreviewToken($config, $clock),
            $clock,
            new PageFactory(new SlugGenerator(), new DateTimeZone('Europe/Zurich')),
        );
    }

    protected function _after(): void
    {
        foreach (glob($this->directory . '/runtime/preview/*.json') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory . '/runtime/preview');
        @rmdir($this->directory . '/runtime');
        @rmdir($this->directory);
    }

    public function testStoreAndLoadRoundtrip(): void
    {
        $token = $this->store->store('testpage', ['title' => 'Draft title'], ['default' => 'Hello preview']);

        $page = $this->store->load($this->request($token), 'testpage');

        $this->assertNotNull($page);
        $this->assertSame('testpage', $page->getRoute());
        $this->assertSame('Hello preview', $page->getSegment('default'));
    }

    public function testLoadedPageUsesPageFactory(): void
    {
        $token = $this->store->store('testpage', ['tags' => ['Foo Bar']], ['default' => 'x']);

        $page = $this->store->load($this->request($token), 'testpage');

        $this->assertNotNull($page);
        $this->assertTrue($page->hasTag('Foo Bar'));
    }

    public function testConcurrentPreviewsOfDifferentPagesDoNotOverwriteEachOther(): void
    {
        $tokenA = $this->store->store('pagea', [], ['default' => 'A']);
        $tokenB = $this->store->store('pageb', [], ['default' => 'B']);

        $this->assertSame('A', $this->store->load($this->request($tokenA), 'pagea')?->getSegment('default'));
        $this->assertSame('B', $this->store->load($this->request($tokenB), 'pageb')?->getSegment('default'));
    }

    public function testConcurrentPreviewsOfSameRouteDoNotOverwriteEachOther(): void
    {
        // Regression test: preview tokens used to be deterministic per
        // expiry second, so two previews of the same route within one
        // second shared one payload file and the first preview URL showed
        // the second payload. Tokens now carry a random nonce.
        $tokenA = $this->store->store('samepage', [], ['default' => 'A']);
        $tokenB = $this->store->store('samepage', [], ['default' => 'B']);

        $this->assertNotSame($tokenA, $tokenB);
        $this->assertSame('A', $this->store->load($this->request($tokenA), 'samepage')?->getSegment('default'));
        $this->assertSame('B', $this->store->load($this->request($tokenB), 'samepage')?->getSegment('default'));
    }

    public function testLoadReturnsNullForOtherRoute(): void
    {
        $token = $this->store->store('testpage', [], ['default' => 'x']);

        $this->assertNull($this->store->load($this->request($token), 'otherpage'));
    }

    public function testLoadReturnsNullWithoutValidToken(): void
    {
        $this->store->store('testpage', [], ['default' => 'x']);

        $this->assertNull($this->store->load(new ServerRequest(), 'testpage'));
        $this->assertNull($this->store->load($this->request('1999999999.0000000000000000'), 'testpage'));
    }

    public function testLoadReturnsNullAfterExpiry(): void
    {
        $token = $this->store->store('testpage', [], ['default' => 'x']);
        $file = $this->directory . '/runtime/preview/' . hash('sha256', $token . '|testpage') . '.json';
        $payload = json_decode((string)file_get_contents($file), true);
        $payload['expires'] = 1;
        file_put_contents($file, json_encode($payload));

        $this->assertNull($this->store->load($this->request($token), 'testpage'));
    }

    private function request(string $token): ServerRequest
    {
        return (new ServerRequest())->withQueryParams(['preview' => $token]);
    }
}
