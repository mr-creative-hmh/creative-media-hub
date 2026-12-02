<?php

namespace App\Http\Middleware;

use App\Services\Jobs\BackgroundJobsWorker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a request to a job endpoint (start, status, pause/resume…), make sure the background
 * jobs worker is running if a job needs it. Status endpoints are polled on every page load, so
 * a worker that stopped (reboot, crash, idle exit) is started again as soon as anyone opens the
 * app while there is work.
 */
class EnsureJobsWorker
{
    /** Request paths that belong to background jobs. */
    private const JOB_PATHS = [
        'api/scanner/*',
        'api/organizer/*',
        'api/subtitles/health-check/*',
    ];

    public function __construct(protected BackgroundJobsWorker $worker) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('media.background_worker', true) || ! $request->is(...self::JOB_PATHS)) {
            return;
        }

        $this->worker->ensureRunning();
    }
}
