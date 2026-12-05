<?php

declare(strict_types=1);

namespace Wabsyin\Models;

final class Author
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $username = null,
        public readonly ?string $url = null,
        public readonly ?string $avatar = null
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            name: self::nullableString($data['name'] ?? null),
            username: self::nullableString($data['username'] ?? null),
            url: self::nullableString($data['url'] ?? null),
            avatar: self::nullableString($data['avatar'] ?? null)
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'username' => $this->username,
            'url' => $this->url,
            'avatar' => $this->avatar,
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
