<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class ThreadsAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'threads';
    }

    public function supports(string $url): bool
    {
        return str_contains($this->host($url), 'threads.net');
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

        return MediaInfo::unsupported(
            $this->platform(),
            'post',
            'Threads media extraction is unavailable without official API authorization or ENABLE_YTDLP=true for public media.',
            $url
        );
    }
}
