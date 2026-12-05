<?php

declare(strict_types=1);

namespace Wabsyin\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;

final class ApiKeyMiddleware
{
    public function __construct(private readonly Config $config)
    {
    }

    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $validKeys = $this->config->list('API_KEYS');

        if ($validKeys === []) {
            throw new ApiException('API key authentication is enabled but no API keys are configured', 500, 'api_keys_not_configured');
        }

        $provided = $request->getHeaderLine('X-API-Key');

        if ($provided === '') {
            $auth = $request->getHeaderLine('Authorization');

            if (str_starts_with($auth, 'Bearer ')) {
                $provided = substr($auth, 7);
            }
        }

        if ($provided === '' || !in_array($provided, $validKeys, true)) {
            throw new ApiException('Invalid or missing API key', 401, 'unauthorized');
        }

        return $handler->handle($request);
    }
}
