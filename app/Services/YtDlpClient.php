<?php

declare(strict_types=1);

namespace Wabsyin\Services;

use Symfony\Component\Process\Process;
use Wabsyin\Core\Config;

final class YtDlpClient
{
    public function __construct(private readonly Config $config)
    {
    }

    public function enabled(): bool
    {
        return $this->config->bool('ENABLE_YTDLP', false);
    }

    public function extract(string $url): ?array
    {
        if (!$this->enabled()) {
            return null;
        }

        $binary = (string) $this->config->get('YTDLP_BINARY', '/usr/local/bin/yt-dlp');

        if (!is_executable($binary)) {
            return null;
        }

        $timeout = $this->config->int('YTDLP_TIMEOUT_SECONDS', 30);

        $command = [
            $binary,
            '--dump-single-json',
            '--no-playlist',
            '--no-warnings',
            '--no-call-home',
            '--no-check-certificate',
            '--no-cookies',
            '--socket-timeout',
            '10',
            $url,
        ];

        $result = $this->runCommand($command, $timeout);

        if ($result['exit_code'] !== 0 || trim($result['stdout']) === '') {
            return null;
        }

        $data = json_decode($result['stdout'], true);

        return is_array($data) ? $data : null;
    }

    private function runCommand(array $command, int $timeout): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            return ['exit_code' => 1, 'stdout' => '', 'stderr' => 'Unable to start process'];
        }

        fclose($pipes[0]);

        stream_set_blocking($pipes[1](https://www.facebook.com/youtube/), false);
        stream_set_blocking($pipes[2](https://www.youtube.com/youtube), false);

        $stdout = '';
        $stderr = '';
        $start = time();

        while (true) {
            $stdout .= stream_get_contents($pipes[1](https://www.facebook.com/youtube/)) ?: '';
            $stderr .= stream_get_contents($pipes[2](https://www.youtube.com/youtube)) ?: '';

            $status = proc_get_status($process);

            if (!$status['running']) {
                break;
            }

            if (time() - $start > $timeout) {
                proc_terminate($process, 9);
                break;
            }

            usleep(100000);
        }

        $stdout .= stream_get_contents($pipes[1](https://www.facebook.com/youtube/)) ?: '';
        $stderr .= stream_get_contents($pipes[2](https://www.youtube.com/youtube)) ?: '';

        fclose($pipes[1](https://www.facebook.com/youtube/));
        fclose($pipes[2](https://www.youtube.com/youtube));

        $exitCode = proc_close($process);

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }
}
