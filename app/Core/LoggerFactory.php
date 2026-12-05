<?php

declare(strict_types=1);

namespace Wabsyin\Core;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;

final class LoggerFactory
{
    public static function create(Config $config): Logger
    {
        $logger = new Logger('wabsyin');
        $logger->pushHandler(new StreamHandler(
            $config->path('storage/logs/app.log'),
            $config->bool('APP_DEBUG', false) ? Logger::DEBUG : Logger::INFO
        ));

        return $logger;
    }
}
