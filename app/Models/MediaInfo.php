<?php

declare(strict_types=1);

namespace Wabsyin\Models;

final class MediaInfo
{
    /**
     * @param MediaFormat[] $formats
     * @param string[] $images
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $platform,
        public readonly string $contentType,
        public readonly ?string $url = null,
        public readonly ?string $title = null,
        public readonly ?string $description = null,
        public readonly ?Author $author = null,
        public readonly ?string $thumbnail = null,
        public readonly ?int $duration = null,
        public readonly array $formats = [],
        public readonly array $images = [],
        public readonly ?string $downloadUrl = null,
        public readonly ?int $fileSize = null,
        public readonly ?string $error = null,
        public readonly array $raw = []
    ) {
    }

    public function toArray(bool $includeFormatUrls = false): array
    {
        return [
            'success' => $this->success,
            'platform' => $this->platform,
            'content_type' => $this->contentType,
            'url' => $this->url,
            'title' => $this->title,
            'author' => $this->author?->toArray(),
            'thumbnail' => $this->thumbnail,
            'duration' => $this->duration,
            'description' => $this->description,
            'formats' => array_map(
                static fn (MediaFormat $format): array => $format->toArray($includeFormatUrls),
                $this->formats
            ),
            'images' => $this->images,
            'download_url' => $this->downloadUrl,
            'file_size' => $this->fileSize,
            'error' => $this->error,
        ];
    }

    public static function unsupported(string $platform, string $contentType, string $message, ?string $url = null): self
    {
        return new self(
            success: false,
            platform: $platform,
            contentType: $contentType,
            url: $url,
            error: $message
        );
    }
}
