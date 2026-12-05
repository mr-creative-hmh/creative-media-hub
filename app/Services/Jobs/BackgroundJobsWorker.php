<?php

namespace App\Services\Jobs;

use App\Services\Organizer\OrganizerWatcherService;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use App\Services\Subtitles\SubtitleHealthCheckService;
use App\Support\BackgroundArtisan;
use Illuminate\Support\Facades\Cache;

/**
 * Drives the long library jobs (library scan, organizer plan + file moves, subtitle health check)
 * from one background process, so they keep going with no browser tab open. Each job's batch
 * method takes its own lock, so an open tab driving the same job at the same time is harmless:
 * whoever does not get the lock just waits.
 */
class BackgroundJobsWorker
{
    public const HEARTBEAT_KEY = 'jobs_worker.heartbeat';

    /** The worker counts as alive while its heartbeat is younger than this. */
    public const ALIVE_SECONDS = 20;

    public function __construct(
        protected VirtualLibraryScannerService $scanner,
        protected PhysicalOrganizerService $organizer,
        protected SubtitleHealthCheckService $subtitleHealth,
        protected OrganizerWatcherService $watcher,
        protected BackgroundArtisan $background,
    ) {}

    /**
     * Start the worker (detached) when there is work for it and it is not already running.
     * Cheap enough to call from status endpoints: a cache read in the common case.
     */
    public function ensureRunning(): bool
    {
        if ($this->isRunning() || ! $this->hasWork()) {
            return false;
        }

        // Several requests may notice at once; only one of them starts the process.
        if (! Cache::add('jobs_worker.starting', true, 15)) {
            return false;
        }

        return $this->background->run('jobs:work');
    }

    public function isRunning(): bool
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);

        return is_numeric($beat) && (time() - (int) $beat) < self::ALIVE_SECONDS;
    }

    public function heartbeat(): void
    {
        Cache::put(self::HEARTBEAT_KEY, time(), self::ALIVE_SECONDS * 3);
    }

    public function stopped(): void
    {
        Cache::forget(self::HEARTBEAT_KEY);
    }

    /**
     * Whether a job is waiting to be driven, or the organizer watcher needs the scheduler.
     */
    public function hasWork(): bool
    {
        return $this->activeJobs() !== [] || $this->watcher->isEnabled();
    }

    /**
     * Jobs that are running and not paused.
     *
     * @return list<'scan'|'plan'|'move'|'subtitles'>
     */
    public function activeJobs(): array
    {
        $jobs = [];

        if (($this->scanner->getScanStatus()['status'] ?? null) === 'scanning') {
            $jobs[] = 'scan';
        }

        if (($this->organizer->getPlanJobStatus()['status'] ?? null) === 'generating') {
            $jobs[] = 'plan';
        }

        $move = $this->organizer->getExecutionStatus();
        if (! empty($move['is_active']) && empty($move['is_paused']) && empty($move['is_completed']) && empty($move['is_cancelled'])) {
            $jobs[] = 'move';
        }

        if (($this->subtitleHealth->getHealthJobStatus()['status'] ?? null) === 'running') {
            $jobs[] = 'subtitles';
        }

        return $jobs;
    }

    /**
     * Run one batch of every active job.
     *
     * @return list<string> the jobs that were advanced
     */
    public function tick(): array
    {
        $advanced = [];

        foreach ($this->activeJobs() as $job) {
            $result = match ($job) {
                'scan' => $this->scanner->processNextBatch(10),
                'plan' => $this->organizer->processPlanJobBatch(15),
                'move' => $this->organizer->processNextBatch(1),
                'subtitles' => $this->subtitleHealth->processHealthBatch(25),
            };

            // A tab holding the lock for this batch did the work instead; that is fine.
            if (empty($result['busy'])) {
                $advanced[] = $job;
            }
        }

        return $advanced;
    }
}
