<?php

declare(strict_types=1);

namespace Wabsyin\Controllers;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Wabsyin\Core\Config;
use Wabsyin\Core\JsonResponse;

final class HomeController
{
    public function __construct(private readonly Config $config)
    {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::create($response, [
            'success' => true,
            'name' => $this->config->get('APP_NAME', 'WABSYIN DOWNLOADER'),
            'version' => '1.0.0',
            'type' => 'Universal Media Downloader REST API',
            'language' => 'PHP 8.3+',
            'architecture' => 'Modular REST API',
            'policy' => [
                'public_and_authorized_media_only' => true,
                'no_cookies' => true,
                'no_browser_login' => true,
                'no_cookie_files' => true,
                'no_private_account_bypass' => true,
                'no_drm_circumvention' => true,
            ],
            'endpoints' => [
                'GET /' => 'API information',
                'GET /api/platforms' => 'Supported platforms',
                'GET /api/health' => 'API health status',
                'GET /api/info?url=' => 'Extract media metadata',
                'GET /api/download?url=' => 'Get authorized download information',
                'GET /api/thumbnail?url=' => 'Get thumbnail information',
            ],
        ]);
    }
}
