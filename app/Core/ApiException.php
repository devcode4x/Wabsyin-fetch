<?php

declare(strict_types=1);

namespace Wabsyin\Core;

use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 400,
        private readonly string $apiCode = 'bad_request'
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getApiCode(): string
    {
        return $this->apiCode;
    }
}
