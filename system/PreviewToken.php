<?php

declare(strict_types=1);

namespace herbie;

use DateTimeInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

use function bin2hex;
use function random_bytes;

final readonly class PreviewToken
{
    private const int DEFAULT_TTL = 60 * 60;

    /** Length of the truncated HMAC tag in hex characters (64 bit). */
    private const int TAG_LENGTH = 16;

    /** Length of the per-token random nonce in hex characters. */
    private const int NONCE_LENGTH = 16;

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
        // A random nonce per token keeps tokens (and the preview payload
        // files keyed by them) unique even for several previews created
        // within the same expiry second.
        $payload = $expires . '.' . bin2hex(random_bytes(intdiv(self::NONCE_LENGTH, 2)));
        return $payload . '.' . substr(hash_hmac('sha256', $payload, $secret), 0, self::TAG_LENGTH);
    }

    public function isValid(string $token, ?DateTimeInterface $now = null): bool
    {
        $secret = $this->secret();
        // Current format: expires.nonce.tag. The nonce-less legacy format
        // (expires.tag) stays accepted until its tokens expire, so preview
        // links issued before an upgrade keep working for their TTL.
        $tagLength = self::TAG_LENGTH;
        $nonceLength = self::NONCE_LENGTH;
        if ($secret === '' || preg_match('/^(\d{1,12})(?:\.([a-f0-9]{' . $nonceLength . '}))?\.([a-f0-9]{' . $tagLength . '})$/', $token, $matches) !== 1) {
            return false;
        }

        $payload = $matches[2] !== '' ? $matches[1] . '.' . $matches[2] : $matches[1];
        $expected = substr(hash_hmac('sha256', $payload, $secret), 0, self::TAG_LENGTH);
        if (!hash_equals($expected, $matches[3])) {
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
