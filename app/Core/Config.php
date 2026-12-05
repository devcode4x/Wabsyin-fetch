<?php

declare(strict_types=1);

namespace Wabsyin\Core;

final class Config
{
    public function __construct(
        private readonly array $env,
        private readonly string $rootPath
    ) {
    }

    public function rootPath(): string
    {
        return $this->rootPath;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->env)) {
            return $this->env[$key];
        }

        $value = getenv($key);

        return $value === false ? $default : $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function list(string $key, array $default = []): array
    {
        $value = $this->get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        if (is_array($value)) {
            return $value;
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
    }

    public function path(string $relative): string
    {
        return rtrim($this->rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($relative, DIRECTORY_SEPARATOR);
    }
}
