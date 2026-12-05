<?php

declare(strict_types=1);

namespace Wabsyin\Services;

use GuzzleHttp\Client;
use Wabsyin\Core\Config;

final class HttpClientFactory
{
    public static function create(Config $config): Client
    {
        return new Client([
            'timeout' => $config->int('HTTP_TIMEOUT_SECONDS', 12),
            'connect_timeout' => $config->int('HTTP_CONNECT_TIMEOUT_SECONDS', 5),
            'http_errors' => false,
            'allow_redirects' => [
                'max' => 4,
                'strict' => true,
                'referer' => false,
                'protocols' => ['http', 'https'],
            ],
            'headers' => [
                'User-Agent' => 'WABSYINDownloader/1.0 public-media-api',
                'Accept' => 'application/json,text/html;q=0.9,*/*;q=0.8',
            ],
        ]);
    }
}
