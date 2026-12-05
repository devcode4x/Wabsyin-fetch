<?php

declare(strict_types=1);

namespace Wabsyin\Services\Cache;

use Wabsyin\Core\Config;

final class FileCache implements CacheInterface
{
    private readonly string $path;

    public function __construct(Config $config)
    {
        $this->path = $config->path('storage/cache');

        if (!is_dir($this->path)) {
            mkdir($this->path, 0775, true);
        }
    }

    public function get(string $key): mixed
    {
        $file = $this->fileName($key);

        if (!is_file($file)) {
            return null;
        }

        $payload = json_decode((string) file_get_contents($file), true);

        if (!is_array($payload) || !isset($payload['expires_at'])) {
            @unlink($file);
            return null;
        }

        if ((int) $payload['expires_at'] < time()) {
            @unlink($file);
            return null;
        }

        return $payload['value'] ?? null;
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $payload = [
            'expires_at' => time() + max(1, $ttlSeconds),
            'value' => $value,
        ];

        file_put_contents($this->fileName($key), json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    public function delete(string $key): void
    {
        $file = $this->fileName($key);

        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $value = (int) ($this->get($key) ?? 0);
        $value++;
        $this->set($key, $value, $ttlSeconds);

        return $value;
    }

    private function fileName(string $key): string
    {
        return $this->path . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
