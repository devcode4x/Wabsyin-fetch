<?php

declare(strict_types=1);

namespace Wabsyin\Services;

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

        $binary = (string) $this->config->get(
            'YTDLP_BINARY',
            '/usr/local/bin/yt-dlp'
        );

        if (!is_file($binary) || !is_executable($binary)) {
            return null;
        }

        $timeout = max(
            5,
            $this->config->int('YTDLP_TIMEOUT_SECONDS', 30)
        );

        $command = [
            $binary,
            '--dump-single-json',
            '--no-playlist',
            '--no-warnings',
            '--no-cookies',
            '--socket-timeout',
            '10',
            '--',
            $url,
        ];

        $result = $this->runCommand($command, $timeout);

        if (
            $result['exit_code'] !== 0 ||
            trim($result['stdout']) === ''
        ) {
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

        $pipes = [];

        $process = proc_open(
            $command,
            $descriptors,
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );

        if (!is_resource($process)) {
            return [
                'exit_code' => 1,
                'stdout' => '',
                'stderr' => 'Unable to start yt-dlp.',
            ];
        }

        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $exitCode = null;
        $startedAt = microtime(true);

        while (true) {
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';

            $status = proc_get_status($process);

            if (!$status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }

            if ((microtime(true) - $startedAt) >= $timeout) {
                proc_terminate($process, 9);
                $exitCode = 124;
                $stderr .= "\nyt-dlp timed out.";
                break;
            }

            usleep(100000);
        }

        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';

        fclose($pipes[1]);
        fclose($pipes[2]);

        $closeCode = proc_close($process);

        if ($exitCode === null || $exitCode === -1) {
            $exitCode = $closeCode;
        }

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }
}
