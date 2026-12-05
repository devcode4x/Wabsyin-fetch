<?php

declare(strict_types=1);

namespace Wabsyin\Adapters;

use Wabsyin\Models\MediaInfo;

final class TwitterXAdapter extends AbstractAdapter
{
    public function platform(): string
    {
        return 'twitter_x';
    }

    public function supports(string $url): bool
    {
        $host = $this->host($url);

        return str_contains($host, 'twitter.com') || str_contains($host, 'x.com');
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
            'Twitter/X extraction requires official API authorization or ENABLE_YTDLP=true for public media.',
            $url
        );
    }
}
