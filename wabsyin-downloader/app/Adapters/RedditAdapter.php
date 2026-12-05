<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\Author;
use Wabsyin\Models\MediaFormat;
use Wabsyin\Models\MediaInfo;

final class RedditAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'reddit';
    }

    public function supports(string $url): bool
    {
        $host = $this->host($url);

        return str_contains($host, 'reddit.com') || str_contains($host, 'redd.it');
    }

    public function detectContentType(string $url): string
    {
        return 'post';
    }

    public function extract(string $url): MediaInfo
    {
        $ytDlpInfo = $this->tryYtDlp($url, $this->platform(), 'post');

        if ($ytDlpInfo !== null) {
            return $ytDlpInfo;
        }

        $jsonUrl = rtrim($url, '/') . '.json';

        $response = $this->http->get($jsonUrl, [
            'headers' => [
                'User-Agent' => (string) $this->config->get('REDDIT_USER_AGENT', 'WABSYINDownloader/1.0'),
            ],
        ]);

        if ($response->getStatusCode() >= 400) {
            return MediaInfo::unsupported(
                $this->platform(),
                'post',
                'Reddit post metadata is unavailable for this URL.',
                $url
            );
        }

        $data = json_decode((string) $response->getBody(), true);

        $post = $data[0]['data']['children'][0]['data'] ?? null;

        if (!is_array($post)) {
            return MediaInfo::unsupported($this->platform(), 'post', 'Unable to parse Reddit post metadata.', $url);
        }

        $thumbnail = isset($post['thumbnail']) && filter_var($post['thumbnail'], FILTER_VALIDATE_URL)
            ? $post['thumbnail']
            : null;

        $downloadUrl = null;
        $formats = [];

        if (!empty($post['url_overridden_by_dest']) && is_string($post['url_overridden_by_dest'])) {
            $candidate = $post['url_overridden_by_dest'];

            if (preg_match('~\.(jpg|jpeg|png|gif|webp|mp4)(\?.*)?$~i', $candidate)) {
                $downloadUrl = $candidate;
                $formats[] = new MediaFormat(
                    formatId: 'source',
                    ext: pathinfo(parse_url($candidate, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION) ?: null,
                    quality: 'source',
                    url: $candidate,
                    hasAudio: false,
                    hasVideo: str_ends_with(strtolower($candidate), '.mp4'),
                    isDirect: true
                );
            }
        }

        return new MediaInfo(
            success: true,
            platform: $this->platform(),
            contentType: 'post',
            url: $url,
            title: $this->nullableString($post['title'] ?? null),
            description: $this->nullableString($post['selftext'] ?? null),
            author: new Author(username: $this->nullableString($post['author'] ?? null)),
            thumbnail: $thumbnail,
            formats: $formats,
            downloadUrl: $downloadUrl,
            error: $downloadUrl === null ? 'No direct media URL found in this public Reddit post.' : null
        );
    }
}
