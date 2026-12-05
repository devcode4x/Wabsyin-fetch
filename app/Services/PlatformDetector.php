<?php

declare(strict_types=1);

namespace Wabsyin\Services;

use GuzzleHttp\Client;
use Wabsyin\Adapters\AdapterInterface;
use Wabsyin\Adapters\FacebookAdapter;
use Wabsyin\Adapters\InstagramAdapter;
use Wabsyin\Adapters\PinterestAdapter;
use Wabsyin\Adapters\RedditAdapter;
use Wabsyin\Adapters\ThreadsAdapter;
use Wabsyin\Adapters\TikTokAdapter;
use Wabsyin\Adapters\TwitterXAdapter;
use Wabsyin\Adapters\YouTubeAdapter;
use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;

final class PlatformDetector
{
    /** @var AdapterInterface[] */
    private array $adapters;

    public function __construct(
        Config $config,
        Client $http,
        YtDlpClient $ytDlp
    ) {
        $this->adapters = [
            new YouTubeAdapter($config, $http, $ytDlp),
            new InstagramAdapter($config, $http, $ytDlp),
            new FacebookAdapter($config, $http, $ytDlp),
            new TikTokAdapter($config, $http, $ytDlp),
            new PinterestAdapter($config, $http, $ytDlp),
            new TwitterXAdapter($config, $http, $ytDlp),
            new RedditAdapter($config, $http, $ytDlp),
            new ThreadsAdapter($config, $http, $ytDlp),
        ];
    }

    public function detect(string $url): AdapterInterface
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->supports($url)) {
                return $adapter;
            }
        }

        throw new ApiException('Unsupported platform', 422, 'unsupported_platform');
    }

    public function platforms(): array
    {
        return [
            [
                'platform' => 'youtube',
                'names' => ['YouTube', 'YouTube Shorts', 'YouTube Community Posts'],
                'domains' => ['youtube.com', 'youtu.be'],
                'direct_download' => 'optional_ytdlp_public_only',
            ],
            [
                'platform' => 'instagram',
                'names' => ['Instagram', 'Instagram Reels', 'Instagram Posts'],
                'domains' => ['instagram.com'],
                'direct_download' => 'optional_ytdlp_public_only',
            ],
            [
                'platform' => 'facebook',
                'names' => ['Facebook', 'Facebook Reels'],
                'domains' => ['facebook.com', 'fb.watch'],
                'direct_download' => 'optional_ytdlp_public_only',
            ],
            [
                'platform' => 'tiktok',
                'names' => ['TikTok'],
                'domains' => ['tiktok.com'],
                'direct_download' => 'optional_ytdlp_public_only',
            ],
            [
                'platform' => 'pinterest',
                'names' => ['Pinterest'],
                'domains' => ['pinterest.com', 'pin.it'],
                'direct_download' => 'optional_api_or_ytdlp_public_only',
            ],
            [
                'platform' => 'twitter_x',
                'names' => ['Twitter/X'],
                'domains' => ['twitter.com', 'x.com'],
                'direct_download' => 'optional_api_or_ytdlp_public_only',
            ],
            [
                'platform' => 'reddit',
                'names' => ['Reddit'],
                'domains' => ['reddit.com', 'redd.it'],
                'direct_download' => 'public_json_media_when_available',
            ],
            [
                'platform' => 'threads',
                'names' => ['Threads'],
                'domains' => ['threads.net'],
                'direct_download' => 'optional_api_or_ytdlp_public_only',
            ],
        ];
    }
}
