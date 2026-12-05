<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\Author;
use Wabsyin\Models\MediaInfo;

final class YouTubeAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'youtube';
    }

    public function supports(string $url): bool
    {
        $host = $this->host($url);

        return str_contains($host, 'youtube.com')
            || str_contains($host, 'youtu.be');
    }

    public function detectContentType(string $url): string
    {
        $path = $this->path($url);

        if (str_contains($path, '/shorts/')) {
            return 'short';
        }

        if (str_contains($path, '/post/')) {
            return 'community_post';
        }

        return 'video';
    }

    public function extract(string $url): MediaInfo
    {
        $contentType = $this->detectContentType($url);

        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), $contentType);

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        $data = $this->oEmbed('https://www.youtube.com/oembed', $url);

        if ($data === null) {
            return MediaInfo::unsupported(
                $this->platform(),
                $contentType,
                'YouTube metadata is unavailable for this URL without login, cookies, or an API key.',
                $url
            );
        }

        return new MediaInfo(
            success: true,
            platform: $this->platform(),
            contentType: $contentType,
            url: $url,
            title: $this->nullableString($data['title'] ?? null),
            author: new Author(
                name: $this->nullableString($data['author_name'] ?? null),
                url: $this->nullableString($data['author_url'] ?? null)
            ),
            thumbnail: $this->thumbnailFromUrl($url),
            error: 'Direct YouTube download URL is unavailable unless ENABLE_YTDLP=true and the media is public/authorized.'
        );
    }

    private function thumbnailFromUrl(string $url): ?string
    {
        $id = $this->videoId($url);

        return $id === null ? null : 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
    }

    private function videoId(string $url): ?string
    {
        $host = $this->host($url);

        if (str_contains($host, 'youtu.be')) {
            $id = trim($this->path($url), '/');
            return $id !== '' ? $id : null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        if (isset($query['v']) && is_string($query['v'])) {
            return $query['v'];
        }

        if (preg_match('~/shorts/([^/?#]+)~', $url, $matches)) {
            return $matches[1](https://www.facebook.com/youtube/);
        }

        return null;
    }
}
