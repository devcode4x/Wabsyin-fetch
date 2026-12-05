<?php

declare(strict_types=1);

namespace Wabsyin\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;
use Wabsyin\Services\Cache\CacheInterface;

final class RateLimitMiddleware
{
    public function __construct(
        private readonly Config $config,
        private readonly CacheInterface $cache
    ) {
    }

    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $limit = $this->config->int('RATE_LIMIT_REQUESTS', 60);
        $window = $this->config->int('RATE_LIMIT_WINDOW_SECONDS', 60);

        $ip = $this->clientIp($request);
        $bucket = floor(time() / max(1, $window));
        $key = 'rate:' . hash('sha256', $ip . ':' . $bucket);

        $count = $this->cache->increment($key, $window + 5);

        if ($count > $limit) {
            throw new ApiException('Rate limit exceeded', 429, 'rate_limited');
        }

        $response = $handler->handle($request);

        return $response
            ->withHeader('X-RateLimit-Limit', (string) $limit)
            ->withHeader('X-RateLimit-Remaining', (string) max(0, $limit - $count))
            ->withHeader('X-RateLimit-Reset', (string) (($bucket + 1) * $window));
    }

    private function clientIp(ServerRequestInterface $request): string
    {
        $serverParams = $request->getServerParams();

        return (string) ($serverParams['REMOTE_ADDR'] ?? 'unknown');
    }
}
