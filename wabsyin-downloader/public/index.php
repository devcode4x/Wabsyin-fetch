<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Slim\Factory\AppFactory;
use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;
use Wabsyin\Core\JsonResponse;
use Wabsyin\Core\LoggerFactory;
use Wabsyin\Middleware\ApiKeyMiddleware;
use Wabsyin\Middleware\CorsMiddleware;
use Wabsyin\Middleware\RateLimitMiddleware;
use Wabsyin\Services\Cache\FileCache;
use Wabsyin\Services\Cache\NullCache;
use Wabsyin\Services\Cache\RedisCache;
use Wabsyin\Services\HttpClientFactory;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);

if (file_exists($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$config = new Config($_ENV, $root);
$logger = LoggerFactory::create($config);

$app = AppFactory::create();
$app->setBasePath('');

$httpClient = HttpClientFactory::create($config);

$cacheDriver = $config->get('CACHE_DRIVER', 'file');
$cache = match ($cacheDriver) {
    'redis' => new RedisCache($config),
    'none', 'null' => new NullCache(),
    default => new FileCache($config),
};

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

$app->add(new CorsMiddleware($config));

if ($config->bool('RATE_LIMIT_ENABLED', true)) {
    $app->add(new RateLimitMiddleware($config, $cache));
}

if ($config->bool('API_KEY_ENABLED', false)) {
    $app->add(new ApiKeyMiddleware($config));
}

$errorMiddleware = $app->addErrorMiddleware(
    $config->bool('APP_DEBUG', false),
    false,
    false,
    $logger
);

$errorMiddleware->setDefaultErrorHandler(
    function (
        Psr\Http\Message\ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails
    ) use ($app, $logger): Psr\Http\Message\ResponseInterface {
        $statusCode = 500;
        $code = 'internal_error';
        $message = 'Internal server error';

        if ($exception instanceof ApiException) {
            $statusCode = $exception->getStatusCode();
            $code = $exception->getApiCode();
            $message = $exception->getMessage();
        } else {
            $logger->error($exception->getMessage(), [
                'exception' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }

        $payload = [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];

        if ($displayErrorDetails && !$exception instanceof ApiException) {
            $payload['error']['details'] = [
                'exception' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        }

        return JsonResponse::create($app->getResponseFactory()->createResponse($statusCode), $payload, $statusCode);
    }
);

require $root . '/app/routes.php';

$app->run();
