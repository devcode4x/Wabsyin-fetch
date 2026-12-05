<?php

declare(strict_types=1);

namespace Wabsyin\Models;

final class MediaFormat
{
    public function __construct(
        public readonly ?string $formatId = null,
        public readonly ?string $ext = null,
        public readonly ?string $mimeType = null,
        public readonly ?string $quality = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $fps = null,
        public readonly ?int $tbr = null,
        public readonly ?int $abr = null,
        public readonly ?int $fileSize = null,
        public readonly ?string $url = null,
        public readonly bool $hasAudio = false,
        public readonly bool $hasVideo = false,
        public readonly bool $isDirect = false
    ) {
    }

    public static function fromArray(array $format): self
    {
        $vcodec = (string) ($format['vcodec'] ?? 'none');
        $acodec = (string) ($format['acodec'] ?? 'none');

        return new self(
            formatId: self::nullableString($format['format_id'] ?? $format['formatId'] ?? null),
            ext: self::nullableString($format['ext'] ?? null),
            mimeType: self::nullableString($format['mime_type'] ?? $format['mimeType'] ?? null),
            quality: self::nullableString($format['format_note'] ?? $format['quality'] ?? $format['resolution'] ?? null),
            width: self::nullableInt($format['width'] ?? null),
            height: self::nullableInt($format['height'] ?? null),
            fps: self::nullableInt($format['fps'] ?? null),
            tbr: self::nullableInt($format['tbr'] ?? null),
            abr: self::nullableInt($format['abr'] ?? null),
            fileSize: self::nullableInt($format['filesize'] ?? $format['filesize_approx'] ?? $format['fileSize'] ?? null),
            url: self::nullableString($format['url'] ?? null),
            hasAudio: $acodec !== 'none',
            hasVideo: $vcodec !== 'none',
            isDirect: isset($format['url'])
        );
    }

    public function toArray(bool $includeUrl = false): array
    {
        $data = [
            'format_id' => $this->formatId,
            'ext' => $this->ext,
            'mime_type' => $this->mimeType,
            'quality' => $this->quality,
            'width' => $this->width,
            'height' => $this->height,
            'fps' => $this->fps,
            'tbr' => $this->tbr,
            'abr' => $this->abr,
            'file_size' => $this->fileSize,
            'has_audio' => $this->hasAudio,
            'has_video' => $this->hasVideo,
            'is_direct' => $this->isDirect,
        ];

        if ($includeUrl) {
            $data['url'] = $this->url;
        }

        return $data;
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
