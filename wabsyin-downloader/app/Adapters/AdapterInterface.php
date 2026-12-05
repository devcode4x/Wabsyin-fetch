<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

interface AdapterInterface
{
    public function platform(): string;

    public function supports(string $url): bool;

    public function detectContentType(string $url): string;

    public function extract(string $url): MediaInfo;
}
