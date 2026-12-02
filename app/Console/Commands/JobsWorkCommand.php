<?php

namespace App\Console\Commands;

use App\Services\Jobs\BackgroundJobsWorker;
use App\Services\Organizer\OrganizerWatcherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class JobsWorkCommand extends Command
{
    protected $signature = 'jobs:work
                            {--idle-exit=300 : Seconds without work before exiting (ignored while the organizer watcher is on)}
                            {--max-seconds=0 : Stop after this many seconds (0 = no limit)}';

    protected $description = 'Background worker: drives library scans, organizer runs and subtitle checks without an open browser tab, and runs the scheduler.';

    public function handle(BackgroundJobsWorker $worker, OrganizerWatcherService $watcher): int
    {
        if ($worker->isRunning()) {
            $this->info('A jobs worker is already running.');

            return self::SUCCESS;
        }

        $idleExit = max(10, (int) $this->option('idle-exit'));
        $maxSeconds = max(0, (int) $this->option('max-seconds'));
        $startedAt = time();
        $idleSince = time();
        $lastScheduleRun = 0;

        $worker->heartbeat();
        $this->info('Jobs worker started.');

        try {
            while (true) {
                $worker->heartbeat();

                if ($worker->tick() !== []) {
                    $idleSince = time();
                } else {
                    sleep(2);
                }

                // The scheduler (e.g. organizer:watch every five minutes) needs a minute tick.
                if (time() - $lastScheduleRun >= 60) {
                    $lastScheduleRun = time();
                    Artisan::call('schedule:run');
                }

                if ($maxSeconds > 0 && time() - $startedAt >= $maxSeconds) {
                    break;
                }

                $idle = $worker->activeJobs() === [] && time() - $idleSince >= $idleExit;
                if ($idle && ! $watcher->isEnabled()) {
                    break;
                }
            }
        } finally {
            $worker->stopped();
        }

        $this->info('Jobs worker stopped.');

        return self::SUCCESS;
    }
}
