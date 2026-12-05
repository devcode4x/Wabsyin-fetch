<?php

declare(strict_types=1);

namespace Wabsyin\Controllers;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;
use Wabsyin\Core\JsonResponse;
use Wabsyin\Models\MediaInfo;
use Wabsyin\Services\Cache\CacheInterface;
use Wabsyin\Services\DownloadSelector;
use Wabsyin\Services\PlatformDetector;
use Wabsyin\Services\SecurityValidator;

final class ApiController
{
    public function __construct(
        private readonly Config $config,
        private readonly SecurityValidator $security,
        private readonly PlatformDetector $detector,
        private readonly CacheInterface $cache,
        private readonly DownloadSelector $downloadSelector
    ) {
    }

    public function health(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::create($response, [
            'success' => true,
            'status' => 'ok',
            'service' => $this->config->get('APP_NAME', 'WABSYIN DOWNLOADER'),
            'version' => '1.0.0',
            'time' => gmdate('c'),
            'checks' => [
                'php' => PHP_VERSION,
                'cache_driver' => $this->config->get('CACHE_DRIVER', 'file'),
                'yt_dlp_enabled' => $this->config->bool('ENABLE_YTDLP', false),
            ],
        ]);
    }

    public function platforms(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::create($response, [
            'success' => true,
            'platforms' => $this->detector->platforms(),
        ]);
    }

    public function info(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $url = $this->security->validateUrl($request->getQueryParams()['url'] ?? null);
        $info = $this->getInfo($url);

        return JsonResponse::create($response, $info->toArray(false));
    }

    public function download(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $params = $request->getQueryParams();
        $url = $this->security->validateUrl($params['url'] ?? null);

        $quality = isset($params['quality']) ? trim((string) $params['quality']) : null;
        $formatId = isset($params['format_id']) ? trim((string) $params['format_id']) : null;

        $info = $this->getInfo($url);

        if (!$info->success) {
            throw new ApiException($info->error ?? 'Media extraction failed', 422, 'extraction_failed');
        }

        $selected = $this->downloadSelector->select($info, $quality, $formatId);

        if ($selected === null || $selected->url === null) {
            if ($info->downloadUrl !== null) {
                return JsonResponse::create($response, [
                    'success' => true,
                    'platform' => $info->platform,
                    'content_type' => $info->contentType,
                    'title' => $info->title,
                    'download_url' => $info->downloadUrl,
                    'file_size' => $info->fileSize,
                    'note' => 'Direct URL is provided only for public/authorized media. It may expire.',
                ]);
            }

            throw new ApiException(
                $info->error ?? 'No authorized direct download URL is available for this media.',
                422,
                'download_unavailable'
            );
        }

        $max = $this->config->int('MAX_MEDIA_FILE_SIZE_BYTES', 524288000);

        if ($selected->fileSize !== null && $selected->fileSize > $max) {
            throw new ApiException('Selected media exceeds configured file size limit', 413, 'file_too_large');
        }

        return JsonResponse::create($response, [
            'success' => true,
            'platform' => $info->platform,
            'content_type' => $info->contentType,
            'title' => $info->title,
            'thumbnail' => $info->thumbnail,
            'format' => $selected->toArray(false),
            'download_url' => $selected->url,
            'file_size' => $selected->fileSize,
            'expires' => 'Provider-controlled; direct media URLs may expire.',
            'note' => 'Use only for media you own, control, or are authorized to download.',
        ]);
    }

    public function thumbnail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $url = $this->security->validateUrl($request->getQueryParams()['url'] ?? null);
        $info = $this->getInfo($url);

        if ($info->thumbnail === null) {
            throw new ApiException('Thumbnail is unavailable for this URL', 422, 'thumbnail_unavailable');
        }

        return JsonResponse::create($response, [
            'success' => true,
            'platform' => $info->platform,
            'content_type' => $info->contentType,
            'title' => $info->title,
            'thumbnail' => $info->thumbnail,
        ]);
    }

    private function getInfo(string $url): MediaInfo
    {
        $cacheKey = 'info:' . hash('sha256', $url);
        $cached = $this->cache->get($cacheKey);

        if (is_array($cached)) {
            return $this->mediaInfoFromArray($cached);
        }

        $adapter = $this->detector->detect($url);
        $info = $adapter->extract($url);

        $this->cache->set(
            $cacheKey,
            $info->toArray(true),
            $this->config->int('CACHE_TTL_SECONDS', 900)
        );

        return $info;
    }

    private function mediaInfoFromArray(array $data): MediaInfo
    {
        $formats = [];

        foreach (($data['formats'] ?? []) as $format) {
            if (is_array($format)) {
                $formats[] = \Wabsyin\Models\MediaFormat::fromArray([
                    'format_id' => $format['format_id'] ?? null,
                    'ext' => $format['ext'] ?? null,
                    'mime_type' => $format['mime_type'] ?? null,
                    'quality' => $format['quality'] ?? null,
                    'width' => $format['width'] ?? null,
                    'height' => $format['height'] ?? null,
                    'fps' => $format['fps'] ?? null,
                    'tbr' => $format['tbr'] ?? null,
                    'abr' => $format['abr'] ?? null,
                    'fileSize' => $format['file_size'] ?? null,
                    'url' => $format['url'] ?? null,
                    'vcodec' => ($format['has_video'] ?? false) ? 'video' : 'none',
                    'acodec' => ($format['has_audio'] ?? false) ? 'audio' : 'none',
                ]);
            }
        }

        return new MediaInfo(
            success: (bool) ($data['success'] ?? false),
            platform: (string) ($data['platform'] ?? 'unknown'),
            contentType: (string) ($data['content_type'] ?? 'media'),
            url: isset($data['url']) && is_string($data['url']) ? $data['url'] : null,
            title: isset($data['title']) && is_string($data['title']) ? $data['title'] : null,
            description: isset($data['description']) && is_string($data['description']) ? $data['description'] : null,
            author: is_array($data['author'] ?? null) ? \Wabsyin\Models\Author::fromArray($data['author']) : null,
            thumbnail: isset($data['thumbnail']) && is_string($data['thumbnail']) ? $data['thumbnail'] : null,
            duration: is_numeric($data['duration'] ?? null) ? (int) $data['duration'] : null,
            formats: $formats,
            images: is_array($data['images'] ?? null) ? $data['images'] : [],
            downloadUrl: isset($data['download_url']) && is_string($data['download_url']) ? $data['download_url'] : null,
            fileSize: is_numeric($data['file_size'] ?? null) ? (int) $data['file_size'] : null,
            error: isset($data['error']) && is_string($data['error']) ? $data['error'] : null
        );
    }
}
