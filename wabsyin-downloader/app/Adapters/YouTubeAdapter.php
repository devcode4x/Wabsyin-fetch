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

        return $host === 'youtu.be'
            || $host === 'www.youtu.be'
            || $host === 'youtube.com'
            || $host === 'www.youtube.com'
            || $host === 'm.youtube.com'
            || $host === 'music.youtube.com';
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

        $ytDlpInfo = $this->tryYtDlp(
            $url,
            $this->platform(),
            $contentType
        );

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        $data = $this->oEmbed(
            'https://www.youtube.com/oembed',
            $url
        );

        if ($data === null) {
            return MediaInfo::unsupported(
                $this->platform(),
                $contentType,
                'YouTube metadata is unavailable for this public URL.',
                $url
            );
        }

        return new MediaInfo(
            success: true,
            platform: $this->platform(),
            contentType: $contentType,
            url: $url,
            title: $this->nullableString(
                $data['title'] ?? null
            ),
            author: new Author(
                name: $this->nullableString(
                    $data['author_name'] ?? null
                ),
                url: $this->nullableString(
                    $data['author_url'] ?? null
                )
            ),
            thumbnail: $this->thumbnailFromUrl($url),
            error: $this->downloadNotice()
        );
    }

    private function downloadNotice(): ?string
    {
        if ($this->ytDlp !== null && $this->ytDlp->enabled()) {
            return null;
        }

        return 'Direct download extraction is disabled. '
            . 'Set ENABLE_YTDLP=true for public and authorized media.';
    }

    private function thumbnailFromUrl(string $url): ?string
    {
        $videoId = $this->videoId($url);

        if ($videoId === null) {
            return null;
        }

        return 'https://i.ytimg.com/vi/'
            . rawurlencode($videoId)
            . '/hqdefault.jpg';
    }

    private function videoId(string $url): ?string
    {
        $host = $this->host($url);
        $path = $this->path($url);

        if ($host === 'youtu.be' || $host === 'www.youtu.be') {
            $videoId = trim($path, '/');

            return $this->validVideoId($videoId)
                ? $videoId
                : null;
        }

        parse_str(
            (string) parse_url($url, PHP_URL_QUERY),
            $query
        );

        if (
            isset($query['v'])
            && is_string($query['v'])
            && $this->validVideoId($query['v'])
        ) {
            return $query['v'];
        }

        $matched = preg_match(
            '~/(?:shorts|embed|live)/([^/?#]+)~',
            $path,
            $matches
        );

        if (
            $matched === 1
            && isset($matches[1])
            && $this->validVideoId($matches[1])
        ) {
            return $matches[1];
        }

        return null;
    }

    private function validVideoId(string $videoId): bool
    {
        return preg_match(
            '/^[A-Za-z0-9_-]{6,20}$/',
            $videoId
        ) === 1;
    }
}
