<?php

declare(strict_types=1);

namespace herbie;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Stores unsaved page content for preview requests.
 *
 * A preview token issued by the admin (see PreviewToken) keys a payload
 * file below the site runtime directory. When a preview request carries
 * a valid token, the payload for the requested route replaces the saved
 * page during resolution — the page file itself is never touched.
 */
final readonly class PreviewPayloadStore
{
    public function __construct(
        private Alias $alias,
        private PreviewToken $tokens,
        private ClockInterface $clock,
        private PageFactory $pageFactory,
    ) {}

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    public function store(string $route, array $data, array $segments): string
    {
        $token = $this->tokens->create();
        $directory = $this->directory();
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create preview directory "%s".', $directory));
        }
        $this->prune($directory);
        $payload = [
            'route' => $route,
            'expires' => (int)explode('.', $token)[0],
            'data' => $data,
            'segments' => $segments,
        ];
        if (@file_put_contents($this->path($token, $route), json_encode($payload, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException(sprintf('Unable to write preview payload for route "%s".', $route));
        }
        return $token;
    }

    public function load(ServerRequestInterface $request, string $route): ?Page
    {
        if (!$this->tokens->isPreviewRequest($request)) {
            return null;
        }
        $token = (string)($request->getQueryParams()['preview'] ?? '');
        $path = $this->path($token, $route);
        if (!is_file($path)) {
            return null;
        }
        $payload = json_decode((string)file_get_contents($path), true);
        if (!is_array($payload) || (int)($payload['expires'] ?? 0) < $this->clock->now()->getTimestamp()) {
            if (is_array($payload)) {
                @unlink($path);
            }
            return null;
        }
        if (($payload['route'] ?? null) !== $route || !is_array($payload['data'] ?? null)) {
            return null;
        }
        $data = $payload['data'];
        $data['route'] = $route;
        $segments = is_array($payload['segments'] ?? null) ? $payload['segments'] : [];
        return $this->pageFactory->newPage($data, $segments);
    }

    private function directory(): string
    {
        return $this->alias->get('@site/runtime/preview');
    }

    private function path(string $token, string $route): string
    {
        // Preview tokens carry a random nonce (PreviewToken::create()),
        // so each store() gets its own file; keying by token + route
        // additionally keeps payloads for different routes apart even
        // if a caller reuses one token string for several stores.
        return $this->directory() . '/' . hash('sha256', $token . '|' . $route) . '.json';
    }

    private function prune(string $directory): void
    {
        $now = $this->clock->now()->getTimestamp();
        foreach (glob($directory . '/*.json') ?: [] as $file) {
            $payload = json_decode((string)file_get_contents($file), true);
            if (!is_array($payload) || (int)($payload['expires'] ?? 0) < $now) {
                @unlink($file);
            }
        }
    }
}
