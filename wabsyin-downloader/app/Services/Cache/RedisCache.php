<?php

declare(strict_types=1);

namespace Wabsyin\Services\Cache;

use Predis\Client;
use Wabsyin\Core\Config;

final class RedisCache implements CacheInterface
{
    private readonly Client $client;

    public function __construct(Config $config)
    {
        $this->client = new Client($config->get('REDIS_URL', 'tcp://redis:6379'));
    }

    public function get(string $key): mixed
    {
        $value = $this->client->get($key);

        if ($value === null) {
            return null;
        }

        return json_decode($value, true);
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->client->setex($key, max(1, $ttlSeconds), json_encode($value, JSON_UNESCAPED_SLASHES));
    }

    public function delete(string $key): void
    {
        $this->client->del([$key]);
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $value = $this->client->incr($key);

        if ($value === 1) {
            $this->client->expire($key, max(1, $ttlSeconds));
        }

        return (int) $value;
    }
}
