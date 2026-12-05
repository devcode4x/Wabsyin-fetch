<?php

declare(strict_types=1);

namespace Wabsyin\Core;

use Psr\Http\Message\ResponseInterface;

final class JsonResponse
{
    public static function create(ResponseInterface $response, array $payload, int $status = 200): ResponseInterface
    {
        $response = $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff');

        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        ));

        return $response;
    }
}
