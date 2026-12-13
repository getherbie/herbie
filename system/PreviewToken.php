<?php

declare(strict_types=1);

namespace herbie;

use DateTimeInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final readonly class PreviewToken
{
    private const int DEFAULT_TTL = 60 * 60;

    /** Length of the truncated HMAC tag in hex characters (64 bit). */
    private const int TAG_LENGTH = 16;

    public function __construct(private Config $config, private ClockInterface $clock) {}

    public function isConfigured(): bool
    {
        return $this->secret() !== '';
    }

    public function create(?int $ttlSeconds = null, ?DateTimeInterface $now = null): string
    {
        $secret = $this->secret();
        if ($secret === '') {
            throw new RuntimeException(
                'Preview is not configured. Set pages.preview.secret.',
            );
        }

        $ttl = $ttlSeconds ?? $this->config->getAsInt('pages.preview.ttl', self::DEFAULT_TTL);
        if ($ttl < 1) {
            throw new InvalidArgumentException('The preview TTL must be at least one second.');
        }

        $expires = ($now ?? $this->clock->now())->getTimestamp() + $ttl;
        return $expires . '.' . substr(hash_hmac('sha256', (string)$expires, $secret), 0, self::TAG_LENGTH);
    }

    public function isValid(string $token, ?DateTimeInterface $now = null): bool
    {
        $secret = $this->secret();
        if ($secret === '' || preg_match('/^(\d{1,12})\.([a-f0-9]{' . self::TAG_LENGTH . '})$/', $token, $matches) !== 1) {
            return false;
        }

        $expected = substr(hash_hmac('sha256', $matches[1], $secret), 0, self::TAG_LENGTH);
        if (!hash_equals($expected, $matches[2])) {
            return false;
        }

        return (int)$matches[1] >= ($now ?? $this->clock->now())->getTimestamp();
    }

    public function isPreviewRequest(ServerRequestInterface $request): bool
    {
        $token = $request->getQueryParams()['preview'] ?? null;
        return is_string($token) && $token !== '' && $this->isValid($token);
    }

    private function secret(): string
    {
        return trim($this->config->getAsString('pages.preview.secret', ''));
    }
}
