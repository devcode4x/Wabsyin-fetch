<?php

declare(strict_types=1);

namespace Wabsyin\Core;

final class ResponseFactory
{
    public static function success(array $data = []): array
    {
        return array_merge(['success' => true], $data);
    }

    public static function error(string $code, string $message, array $extra = []): array
    {
        return [
            'success' => false,
            'error' => array_merge([
                'code' => $code,
                'message' => $message,
            ], $extra),
        ];
    }
}
