<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class PinterestAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'pinterest';
    }

    public function supports(string $url): bool
    {
        $host = $this->host($url);

        return str_contains($host, 'pinterest.') || str_contains($host, 'pin.it');
    }

    public function detectContentType(string $url): string
    {
        return 'pin';
    }

    public function extract(string $url): MediaInfo
    {
        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), 'pin');

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        return MediaInfo::unsupported(
            $this->platform(),
            'pin',
            'Pinterest extraction requires official API authorization or ENABLE_YTDLP=true for public media.',
            $url
        );
    }
}
