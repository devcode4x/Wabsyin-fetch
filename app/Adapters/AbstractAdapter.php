<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use GuzzleHttp\Client;
use Wabsyin\Core\Config;
use Wabsyin\Models\Author;
use Wabsyin\Models\MediaFormat;
use Wabsyin\Models\MediaInfo;
use Wabsyin\Services\YtDlpClient;

abstract class AbstractAdapter implements AdapterInterface
{
    public function __construct(
        protected readonly Config $config,
        protected readonly Client $http,
        protected readonly ?YtDlpClient $ytDlp = null
    ) {
    }

    protected function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    protected function path(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }

    protected function tryYtDlp(string $url, string $platform, string $contentType): ?MediaInfo
    {
        if ($this->ytDlp === null || !$this->ytDlp->enabled()) {
            return null;
        }

        $data = $this->ytDlp->extract($url);

        if ($data === null) {
            return null;
        }

        return $this->fromYtDlp($data, $platform, $contentType, $url);
    }

    protected function fromYtDlp(array $data, string $platform, string $contentType, string $url): MediaInfo
    {
        $formats = [];

        foreach (($data['formats'] ?? []) as $format) {
            if (!is_array($format)) {
                continue;
            }

            if (empty($format['url'])) {
                continue;
            }

            $formats[] = MediaFormat::fromArray($format);
        }

        $images = [];

        if (isset($data['entries']) && is_array($data['entries'])) {
            foreach ($data['entries'] as $entry) {
                if (is_array($entry) && isset($entry['url']) && is_string($entry['url'])) {
                    $images[] = $entry['url'];
                }
            }
        }

        if (isset($data['thumbnails']) && is_array($data['thumbnails'])) {
            foreach ($data['thumbnails'] as $thumb) {
                if (is_array($thumb) && !empty($thumb['url']) && is_string($thumb['url'])) {
                    $images[] = $thumb['url'];
                }
            }
        }

        $author = new Author(
            name: $this->nullableString($data['uploader'] ?? $data['channel'] ?? null),
            username: $this->nullableString($data['uploader_id'] ?? $data['channel_id'] ?? null),
            url: $this->nullableString($data['uploader_url'] ?? $data['channel_url'] ?? null),
            avatar: null
        );

        $downloadUrl = null;
        $fileSize = null;

        foreach ($formats as $format) {
            if ($format->url !== null && $format->hasVideo && $format->hasAudio) {
                $downloadUrl = $format->url;
                $fileSize = $format->fileSize;
                break;
            }
        }

        if ($downloadUrl === null && isset($data['url']) && is_string($data['url'])) {
            $downloadUrl = $data['url'];
        }

        return new MediaInfo(
            success: true,
            platform: $platform,
            contentType: $contentType,
            url: $url,
            title: $this->nullableString($data['title'] ?? null),
            description: $this->nullableString($data['description'] ?? null),
            author: $author,
            thumbnail: $this->nullableString($data['thumbnail'] ?? null),
            duration: is_numeric($data['duration'] ?? null) ? (int) $data['duration'] : null,
            formats: $formats,
            images: array_values(array_unique($images)),
            downloadUrl: $downloadUrl,
            fileSize: $fileSize,
            raw: []
        );
    }

    protected function oEmbed(string $endpoint, string $url): ?array
    {
        $response = $this->http->get($endpoint, [
            'query' => ['url' => $url, 'format' => 'json'],
        ]);

        if ($response->getStatusCode() >= 400) {
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : null;
    }

    protected function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
