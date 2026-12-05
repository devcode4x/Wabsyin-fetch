<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class FacebookAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'facebook';
    }

    public function supports(string $url): bool
    {
        $host = $this->host($url);

        return str_contains($host, 'facebook.com') || str_contains($host, 'fb.watch');
    }

    public function detectContentType(string $url): string
    {
        $path = $this->path($url);

        if (str_contains($path, '/reel/') || str_contains($path, '/reels/')) {
            return 'reel';
        }

        if (str_contains($path, '/videos/')) {
            return 'video';
        }

        return 'post';
    }

    public function extract(string $url): MediaInfo
    {
        $contentType = $this->detectContentType($url);

        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), $contentType);

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        return MediaInfo::unsupported(
            $this->platform(),
            $contentType,
            'Facebook direct media extraction is unavailable without authorized API access or ENABLE_YTDLP=true for public media.',
            $url
        );
    }
}
