<?php

namespace Tests\Fakes;

use App\Services\Downloader\Aria2Service;

/**
 * Aria2Service that behaves as if the daemon is not running and can never be started.
 *
 * The real service launches aria2c (which inherits and holds the test runner's output pipe,
 * making the run appear hung) and can `taskkill` every aria2c process — including the
 * developer's real downloads — so tests must never reach the OS.
 */
class OfflineAria2Service extends Aria2Service
{
    /**
     * @return array<int, int>
     */
    public function getRunningProcessPids(): array
    {
        return [];
    }

    public function isProcessRunning(): bool
    {
        return false;
    }

    public function killDuplicateProcesses(?int $keepPid = null): void {}

    public function killPid(int $pid): void {}

    public function ping(): bool
    {
        return false;
    }

    public function ensureDaemon(): bool
    {
        return false;
    }

    public function stopDaemon(): bool
    {
        return true;
    }
}
