<?php

declare(strict_types=1);

namespace Wabsyin\Services;

use Wabsyin\Models\MediaFormat;
use Wabsyin\Models\MediaInfo;

final class DownloadSelector
{
    public function select(MediaInfo $info, ?string $quality = null, ?string $formatId = null): ?MediaFormat
    {
        if ($info->formats === []) {
            return null;
        }

        if ($formatId !== null && $formatId !== '') {
            foreach ($info->formats as $format) {
                if ($format->formatId === $formatId) {
                    return $format;
                }
            }
        }

        $formats = array_filter(
            $info->formats,
            static fn (MediaFormat $format): bool => $format->url !== null
        );

        if ($formats === []) {
            return null;
        }

        if ($quality !== null && $quality !== '') {
            $needle = strtolower($quality);

            foreach ($formats as $format) {
                $haystack = strtolower(trim(($format->quality ?? '') . ' ' . ($format->height ?? '') . 'p'));

                if (str_contains($haystack, $needle)) {
                    return $format;
                }
            }
        }

        usort($formats, static function (MediaFormat $a, MediaFormat $b): int {
            $scoreA = (($a->height ?? 0) * 100000) + ($a->tbr ?? 0);
            $scoreB = (($b->height ?? 0) * 100000) + ($b->tbr ?? 0);

            return $scoreB <=> $scoreA;
        });

        return $formats[0] ?? null;
    }
}
