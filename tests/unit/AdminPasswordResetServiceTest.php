<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\trash\TrashService;
use herbie\plugins\admin\users\PasswordResetService;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\users\PasswordResetService
 */
final class AdminPasswordResetServiceTest extends Unit
{
    private string $root;

    /** @var array<int, array{to: string, subject: string, body: string}> */
    private array $sentMails = [];

    protected function _before(): void
    {
        $this->sentMails = [];
        $this->root = sys_get_temp_dir() . '/herbie-admin-reset-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/config', 0755, true);
        $hash = password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]);
        $config = <<<'PHP'
<?php

return [
    'plugins' => [
        'admin' => [
            'users' => [
                'admin' => ['password' => '%HASH%', 'email' => 'admin@example.com', 'role' => 'admin'],
                'editor' => ['password' => '%HASH%', 'role' => 'editor'],
                'demo' => ['password' => '%HASH%', 'email' => 'demo@example.com', 'role' => 'editor', 'readOnly' => true],
            ],
        ],
    ],
];
PHP;
        file_put_contents($this->root . '/config/main.php', str_replace('%HASH%', $hash, $config));
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    private function dataSchemaService(Alias $alias): DataSchemaService
    {
        return new DataSchemaService($alias, [], new TrashService($alias));
    }

    private function service(int $maxRequests = 5, array $mail = []): PasswordResetService
    {
        $alias = new Alias(['@site' => $this->root]);

        return new PasswordResetService(
            $alias,
            $this->dataSchemaService($alias),
            $mail,
            3600,
            $maxRequests,
            3600,
            static fn(string $key, array $params = []): string => $params['url'] ?? $key,
            function (string $to, string $subject, string $body): bool {
                $this->sentMails[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
                return true;
            },
        );
    }

    /**
     * @covers ::request
     * @covers ::tokenIsValid
     * @covers ::consume
     */
    public function testRequestByUsernameSendsTokenAndResetChangesPassword(): void
    {
        $service = $this->service();
        $service->request('admin', '203.0.113.1', 'https://example.org/admin/password/reset');

        Assert::assertCount(1, $this->sentMails);
        Assert::assertSame('admin@example.com', $this->sentMails[0]['to']);
        $token = $this->extractToken($this->sentMails[0]['body']);
        Assert::assertNotSame('', $token);
        Assert::assertTrue($service->tokenIsValid($token));

        Assert::assertSame('admin', $service->consume($token, 'new-secret'));

        $users = ($this->dataSchemaService(new Alias(['@site' => $this->root])))->users();
        Assert::assertTrue(password_verify('new-secret', $users['admin']['password']));
        Assert::assertFalse(password_verify('secret', $users['admin']['password']));

        // Single use: the consumed token is gone.
        Assert::assertFalse($service->tokenIsValid($token));
        Assert::assertNull($service->consume($token, 'another-secret'));
    }

    /**
     * @covers ::request
     */
    public function testRequestByEmailAddressFindsUserCaseInsensitively(): void
    {
        $this->service()->request('Admin@Example.com', '203.0.113.2', 'https://example.org/admin/password/reset');

        Assert::assertCount(1, $this->sentMails);
        Assert::assertSame('admin@example.com', $this->sentMails[0]['to']);
    }

    /**
     * @covers ::request
     * @covers ::consume
     */
    public function testUnknownAndEmaillessUsersSendNoMail(): void
    {
        $service = $this->service();
        $service->request('missing', '203.0.113.3', 'https://example.org/admin/password/reset');
        $service->request('editor', '203.0.113.3', 'https://example.org/admin/password/reset');
        $service->request('editor@example.com', '203.0.113.3', 'https://example.org/admin/password/reset');

        Assert::assertCount(0, $this->sentMails);
        Assert::assertNull($service->consume(str_repeat('a', 64), 'new-secret'));
        Assert::assertNull($service->consume('not-a-token', 'new-secret'));
        Assert::assertNull($service->consume(str_repeat('a', 64), ''));
    }

    /**
     * @covers ::request
     */
    public function testReadOnlyUserGetsNoResetMail(): void
    {
        $service = $this->service();
        $service->request('demo', '203.0.113.9', 'https://example.org/admin/password/reset');
        $service->request('demo@example.com', '203.0.113.9', 'https://example.org/admin/password/reset');

        Assert::assertCount(0, $this->sentMails);
    }

    /**
     * @covers ::consume
     */
    public function testReadOnlyConsumeInvalidatesToken(): void
    {
        $service = $this->service();
        $service->request('admin', '203.0.113.10', 'https://example.org/admin/password/reset');
        Assert::assertCount(1, $this->sentMails);
        $token = $this->extractToken($this->sentMails[0]['body']);

        // The account becomes read-only after the token was issued: the
        // token must be consumed (invalidated), not left usable.
        $schema = $this->dataSchemaService(new Alias(['@site' => $this->root]));
        $user = $schema->users()['admin'];
        $user['readOnly'] = true;
        $schema->updateUser('admin', $user);

        Assert::assertNull($service->consume($token, 'new-secret'));
        Assert::assertFalse($service->tokenIsValid($token));
        $users = ($this->dataSchemaService(new Alias(['@site' => $this->root])))->users();
        Assert::assertTrue(password_verify('secret', $users['admin']['password']));
    }

    /**
     * @covers ::consume
     */
    public function testFailedPasswordSaveRestoresTokenForRetry(): void
    {
        $service = $this->service();
        $service->request('admin', '203.0.113.11', 'https://example.org/admin/password/reset');
        $token = $this->extractToken($this->sentMails[0]['body']);

        // Make saving the new password fail deterministically - even
        // when the test suite runs as root, where chmod would not block
        // writes: move the site config directory away while consuming.
        $configDir = $this->root . '/config';
        $hiddenDir = $this->root . '/config-hidden';
        rename($configDir, $hiddenDir);
        try {
            try {
                $service->consume($token, 'new-secret');
                $this->fail('Consume unexpectedly succeeded without a site config.');
            } catch (\RuntimeException $e) {
                Assert::assertNotSame('', $e->getMessage());
            }
            // The claimed token was restored for a retry with the same link.
            Assert::assertTrue($service->tokenIsValid($token));
        } finally {
            rename($hiddenDir, $configDir);
        }

        Assert::assertSame('admin', $service->consume($token, 'new-secret'));
        $users = ($this->dataSchemaService(new Alias(['@site' => $this->root])))->users();
        Assert::assertTrue(password_verify('new-secret', $users['admin']['password']));
    }

    /**
     * @covers ::request
     * @covers ::tokenIsValid
     */
    public function testExpiredTokenIsRejectedAndReplacedByNewRequest(): void
    {
        $service = $this->service();
        $service->request('admin', '203.0.113.4', 'https://example.org/admin/password/reset');
        $firstToken = $this->extractToken($this->sentMails[0]['body']);

        $service->request('admin', '203.0.113.4', 'https://example.org/admin/password/reset');
        Assert::assertCount(2, $this->sentMails);
        $secondToken = $this->extractToken($this->sentMails[1]['body']);
        Assert::assertNotSame($firstToken, $secondToken);
        Assert::assertFalse($service->tokenIsValid($firstToken));
        Assert::assertTrue($service->tokenIsValid($secondToken));

        $statePath = $this->root . '/runtime/admin-password-reset/tokens.json';
        $state = json_decode((string)file_get_contents($statePath), true);
        $state['tokens']['admin']['expires'] = time() - 1;
        file_put_contents($statePath, json_encode($state));

        Assert::assertFalse($service->tokenIsValid($secondToken));
        Assert::assertNull($service->consume($secondToken, 'new-secret'));
    }

    /**
     * @covers ::request
     */
    public function testRequestsAreThrottledPerIdentifierAndIp(): void
    {
        $service = $this->service(maxRequests: 2);

        $service->request('admin', '203.0.113.5', 'https://example.org/admin/password/reset');
        $service->request('admin', '203.0.113.5', 'https://example.org/admin/password/reset');
        $service->request('admin', '203.0.113.5', 'https://example.org/admin/password/reset');

        Assert::assertCount(2, $this->sentMails);

        // A different IP has its own budget.
        $service->request('admin', '203.0.113.6', 'https://example.org/admin/password/reset');
        Assert::assertCount(3, $this->sentMails);
    }

    /**
     * @covers ::request
     */
    public function testDefaultMailerWritesMessageToConfiguredFile(): void
    {
        $alias = new Alias(['@site' => $this->root]);
        $mailFile = $this->root . '/reset-mail.eml';
        $service = new PasswordResetService(
            $alias,
            $this->dataSchemaService($alias),
            ['from' => 'reset@example.com', 'file' => $mailFile],
            3600,
            5,
            3600,
            static fn(string $key, array $params = []): string => $params['url'] ?? $key,
        );

        $service->request('admin', '203.0.113.7', 'https://example.org/admin/password/reset');

        Assert::assertFileExists($mailFile);
        Assert::assertStringContainsString('admin@example.com', (string)file_get_contents($mailFile));
        Assert::assertNotSame('', $this->extractToken((string)file_get_contents($mailFile)));
    }

    private function extractToken(string $body): string
    {
        return preg_match('/token=([a-f0-9]{64})/', $body, $matches) === 1 ? $matches[1] : '';
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
