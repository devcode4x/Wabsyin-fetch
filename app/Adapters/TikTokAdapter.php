<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class TikTokAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'tiktok';
    }

    public function supports(string $url): bool
    {
        return str_contains($this->host($url), 'tiktok.com');
    }

    public function detectContentType(string $url): string
    {
        return 'video';
    }

    public function extract(string $url): MediaInfo
    {
        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), $this->detectContentType($url));

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        return MediaInfo::unsupported(
            $this->platform(),
            'video',
            'TikTok direct extraction is unavailable without authorized public extraction support. Enable ENABLE_YTDLP=true for public/authorized URLs.',
            $url
        );
    }
}
