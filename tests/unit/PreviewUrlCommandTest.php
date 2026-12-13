<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use DateTimeImmutable;
use herbie\commands\PreviewUrlCommand;
use herbie\Config;
use herbie\PreviewToken;
use herbie\UrlManager;
use Laminas\Diactoros\ServerRequest;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversDefaultClass \herbie\commands\PreviewUrlCommand
 */
final class PreviewUrlCommandTest extends Unit
{
    private const int NOW = 1700000000;

    private ClockInterface $clock;

    #[\Override]
    protected function _before(): void
    {
        $this->clock = new class implements ClockInterface {
            #[\Override]
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('@1700000000');
            }
        };
    }

    private function tester(string $secret = 'test-secret'): CommandTester
    {
        $config = new Config([
            'pages' => [
                'preview' => ['secret' => $secret],
            ],
        ]);
        $urlManager = new UrlManager(
            new ServerRequest(),
            [
                'niceUrls' => true,
                'baseUrl' => '',
                'absoluteBaseUrl' => 'https://example.com',
            ],
        );

        return new CommandTester(new PreviewUrlCommand(new PreviewToken($config, $this->clock), $urlManager));
    }

    /**
     * @covers ::execute
     */
    public function testOutputsRelativeUrlWithValidToken(): void
    {
        $tester = $this->tester();

        $status = $tester->execute(['route' => 'draft-page']);

        $this->assertSame(0, $status);
        $display = trim($tester->getDisplay());
        $this->assertMatchesRegularExpression('#^/draft-page\?preview=(\d+)\.([a-f0-9]{16})\.([a-f0-9]{16})$#', $display);
        $this->assertSame(1, preg_match('#^/draft-page\?preview=(\d+\.[a-f0-9]{16}\.[a-f0-9]{16})$#', $display, $matches));
        $token = $matches[1] ?? '';
        $this->assertSame(self::NOW + 3600, (int)explode('.', $token)[0]);
        $previewToken = new PreviewToken(
            new Config(['pages' => ['preview' => ['secret' => 'test-secret']]]),
            $this->clock,
        );
        $this->assertTrue($previewToken->isValid($token));
    }

    /**
     * @covers ::execute
     */
    public function testTtlOptionControlsExpiry(): void
    {
        $tester = $this->tester();

        $status = $tester->execute(['route' => 'draft-page', '--ttl' => '60']);

        $this->assertSame(0, $status);
        $display = trim($tester->getDisplay());
        $this->assertStringContainsString('preview=' . (self::NOW + 60) . '.', $display);
    }

    /**
     * @covers ::execute
     */
    public function testAbsoluteOptionOutputsAbsoluteUrl(): void
    {
        $tester = $this->tester();

        $status = $tester->execute(['route' => 'draft-page', '--absolute' => true]);

        $this->assertSame(0, $status);
        $this->assertStringStartsWith('https://example.com/draft-page?preview=', trim($tester->getDisplay()));
    }

    /**
     * @covers ::execute
     */
    public function testRejectsTtlBelowOneSecond(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The --ttl option must be at least one second.');
        $this->tester()->execute(['route' => 'draft-page', '--ttl' => '0']);
    }

    /**
     * @covers ::execute
     */
    public function testFailsWithoutPreviewSecret(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Preview is not configured. Set pages.preview.secret.');
        $this->tester('')->execute(['route' => 'draft-page']);
    }
}
