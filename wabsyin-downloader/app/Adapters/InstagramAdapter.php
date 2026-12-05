<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class InstagramAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'instagram';
    }

    public function supports(string $url): bool
    {
        return str_contains($this->host($url), 'instagram.com');
    }

    public function detectContentType(string $url): string
    {
        $path = $this->path($url);

        if (str_contains($path, '/reel/')) {
            return 'reel';
        }

        if (str_contains($path, '/p/')) {
            return 'post';
        }

        if (str_contains($path, '/tv/')) {
            return 'video';
        }

        return 'media';
    }

    public function extract(string $url): MediaInfo
    {
        $contentType = $this->detectContentType($url);

        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), $contentType);

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        $data = $this->oEmbed('https://graph.facebook.com/v18.0/instagram_oembed', $url);

        if ($data !== null) {
            return new MediaInfo(
                success: true,
                platform: $this->platform(),
                contentType: $contentType,
                url: $url,
                title: $this->nullableString($data['title'] ?? 'Instagram media'),
                thumbnail: $this->nullableString($data['thumbnail_url'] ?? null),
                error: 'Direct Instagram download URL is unavailable unless ENABLE_YTDLP=true and the media is public/authorized.'
            );
        }

        return MediaInfo::unsupported(
            $this->platform(),
            $contentType,
            'Instagram public metadata/download extraction is unavailable for this URL without login, cookies, or an authorized API token.',
            $url
        );
    }
}
