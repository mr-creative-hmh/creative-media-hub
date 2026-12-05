<?php

namespace App\Services\System;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Services\Database\DatabaseBackupService;
use App\Services\Jobs\BackgroundJobsWorker;
use App\Services\Media\SegmentDetectionProgress;
use App\Support\ByteFormatter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-glance server health for admins: free disk space, library files that are gone,
 * failed queue jobs, how old the newest backup is, and whether the jobs worker is alive.
 */
class SystemHealthService
{
    /** Disk usage at or above this percent is a warning; 95 % is critical. */
    private const DISK_WARNING_PERCENT = 85;

    /** A backup older than this many days is a warning. */
    private const BACKUP_STALE_DAYS = 7;

    public function __construct(
        protected DatabaseBackupService $backups,
        protected BackgroundJobsWorker $worker,
        protected SegmentDetectionProgress $segmentDetection,
    ) {}

    /**
     * @return array{
     *     disks: list<array{drive: string, free: string, total: string, used_percent: float, status: string}>,
     *     missing_files: array{count: int, examples: list<string>, status: string},
     *     failed_jobs: array{count: int, status: string},
     *     backup: array{latest_at: ?string, age_days: ?int, status: string},
     *     intro_detection: array<string, mixed>,
     *     worker: array{running: bool, active_jobs: list<string>, status: string}
     * }
     */
    public function report(): array
    {
        $activeJobs = $this->worker->activeJobs();
        $workerRunning = $this->worker->isRunning();

        return [
            'disks' => $this->disks(),
            'missing_files' => Cache::remember('system_health.missing_files', 900, fn (): array => $this->missingFiles()),
            'failed_jobs' => $this->failedJobs(),
            'backup' => $this->backup(),
            'intro_detection' => $this->introDetection(),
            'worker' => [
                'running' => $workerRunning,
                'active_jobs' => $activeJobs,
                // Idle and stopped is normal; only work waiting with no worker is a problem.
                'status' => $activeJobs !== [] && ! $workerRunning ? 'warning' : 'ok',
            ],
        ];
    }

    /**
     * @return list<array{drive: string, free: string, total: string, used_percent: float, status: string}>
     */
    private function disks(): array
    {
        $roots = MediaItem::query()->whereNotNull('file_path')->pluck('file_path')
            ->merge(Episode::query()->whereNotNull('file_path')->pluck('file_path'))
            ->map(fn (string $path): ?string => preg_match('/^([A-Za-z]:)/', $path, $m) ? strtoupper($m[1]).'\\' : null)
            ->filter()
            ->unique()
            ->values()
            ->all();
        $roots[] = base_path();

        $disks = [];
        foreach ($roots as $root) {
            $total = @disk_total_space($root);
            $free = @disk_free_space($root);
            if (! $total || $free === false) {
                continue;
            }

            $usedPercent = round((1 - $free / $total) * 100, 1);
            $disks[] = [
                'drive' => $root === base_path() ? 'App' : rtrim($root, '\\'),
                'free' => ByteFormatter::format((int) $free),
                'total' => ByteFormatter::format((int) $total),
                'used_percent' => $usedPercent,
                'status' => $usedPercent >= 95 ? 'critical' : ($usedPercent >= self::DISK_WARNING_PERCENT ? 'warning' : 'ok'),
            ];
        }

        return $disks;
    }

    /**
     * @return array{count: int, examples: list<string>, status: string}
     */
    private function missingFiles(): array
    {
        $missing = MediaItem::query()->withoutGlobalScopes()->whereNotNull('file_path')->pluck('file_path')
            ->merge(Episode::query()->whereNotNull('file_path')->pluck('file_path'))
            ->reject(fn (string $path): bool => is_file($path))
            ->values();

        return [
            'count' => $missing->count(),
            'examples' => array_values(array_map(strval(...), $missing->take(5)->all())),
            'status' => $missing->isEmpty() ? 'ok' : 'warning',
        ];
    }

    /**
     * How far the library-wide intro / credits detection has got, and what it is doing now.
     *
     * @return array{checked_seasons: int, total_seasons: int, running: bool, status: string, run: array<string, mixed>}
     */
    public function introDetection(): array
    {
        $total = Season::query()->count();
        $checked = Season::query()->whereNotNull('segments_checked_at')->count();
        $run = $this->segmentDetection->status();
        $running = in_array($run['state'], ['running', 'stopping'], true);

        return [
            'checked_seasons' => $checked,
            'total_seasons' => $total,
            'running' => $running,
            'status' => $run['state'] === 'stalled' || ($checked < $total && ! $running) ? 'warning' : 'ok',
            'run' => $run,
        ];
    }

    /**
     * @return array{count: int, status: string}
     */
    private function failedJobs(): array
    {
        $count = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        return ['count' => $count, 'status' => $count > 0 ? 'warning' : 'ok'];
    }

    /**
     * @return array{latest_at: ?string, age_days: ?int, status: string}
     */
    private function backup(): array
    {
        $latest = $this->backups->listLocalBackups()[0]['created_timestamp'] ?? null;

        if (! is_numeric($latest)) {
            return ['latest_at' => null, 'age_days' => null, 'status' => 'warning'];
        }

        $ageDays = (int) floor((now()->getTimestamp() - (int) $latest) / 86400);

        return [
            'latest_at' => now()->setTimestamp((int) $latest)->toIso8601String(),
            'age_days' => $ageDays,
            'status' => $ageDays > self::BACKUP_STALE_DAYS ? 'warning' : 'ok',
        ];
    }
}
