<?php

namespace Tests\Fakes;

/**
 * An aria2 daemon that accepts every task and reports steady progress, without touching the OS.
 */
class OnlineAria2Service extends OfflineAria2Service
{
    public const GID = 'gid-online-1';

    public function isAvailable(): bool
    {
        return true;
    }

    public function findGidByInfoHash(string $infoHash): ?string
    {
        return null;
    }

    /**
     * @param  array<int, int|string>  $selectFiles
     * @param  array<string, string>  $options
     */
    public function addUri(string $uri, string $destFolder, array $selectFiles = [], array $options = []): ?string
    {
        return self::GID;
    }

    /**
     * @return array<string, mixed>
     */
    public function tellStatus(string $gid): ?array
    {
        return [
            'gid' => $gid,
            'status' => 'downloading',
            'downloaded_bytes' => 1500000,
            'total_bytes' => 6000000,
            'speed_bytes_sec' => 250000,
            'upload_speed_bytes_sec' => 0,
            'num_seeders' => 4,
            'connections' => 6,
            'files' => [],
        ];
    }

    public function pause(string $gid): bool
    {
        return true;
    }

    public function stopDaemonIfIdle(): bool
    {
        return true;
    }
}
