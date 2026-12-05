<?php

declare(strict_types=1);

use Slim\App;
use Wabsyin\Controllers\ApiController;
use Wabsyin\Controllers\HomeController;
use Wabsyin\Services\DownloadSelector;
use Wabsyin\Services\PlatformDetector;
use Wabsyin\Services\SecurityValidator;
use Wabsyin\Services\YtDlpClient;

/** @var App $app */
/** @var Wabsyin\Core\Config $config */
/** @var GuzzleHttp\Client $httpClient */
/** @var Wabsyin\Services\Cache\CacheInterface $cache */

$security = new SecurityValidator($config);
$ytDlp = new YtDlpClient($config);
$detector = new PlatformDetector($config, $httpClient, $ytDlp);
$downloadSelector = new DownloadSelector();

$homeController = new HomeController($config);
$apiController = new ApiController(
    $config,
    $security,
    $detector,
    $cache,
    $downloadSelector
);

$app->get('/', [$homeController, 'index']);
$app->get('/api/health', [$apiController, 'health']);
$app->get('/api/platforms', [$apiController, 'platforms']);
$app->get('/api/info', [$apiController, 'info']);
$app->get('/api/download', [$apiController, 'download']);
$app->get('/api/thumbnail', [$apiController, 'thumbnail']);
