<?php

namespace App\Console\Commands;

use App\Models\Season;
use App\Services\Media\IntroCreditsDetectionService;
use App\Services\Media\SegmentDetectionProgress;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class DetectIntroCreditsCommand extends Command
{
    protected $signature = 'media:detect-segments
                            {--series= : Series ID (every season)}
                            {--season= : Season ID}
                            {--all : Every season not checked yet (whole library)}
                            {--force : Re-detect episodes that already have automatic segments (manual ones are kept)}';

    protected $description = 'Find each episode\'s intro and end credits by comparing the audio of episodes in the same season';

    public function handle(IntroCreditsDetectionService $detector, SegmentDetectionProgress $progress): int
    {
        $query = Season::query()->orderBy('series_id')->orderBy('season_number');

        if ($this->option('season')) {
            $query->whereKey((int) $this->option('season'));
        } elseif ($this->option('series')) {
            $query->where('series_id', (int) $this->option('series'));
        } elseif ($this->option('all')) {
            return $this->detectAll($detector, $progress, $query);
        } else {
            $this->error('Pass --series, --season or --all.');

            return self::INVALID;
        }

        foreach ($query->get() as $season) {
            $this->detect($detector, $season);
        }

        return self::SUCCESS;
    }

    /**
     * @param  Builder<Season>  $query
     */
    private function detectAll(IntroCreditsDetectionService $detector, SegmentDetectionProgress $progress, $query): int
    {
        $lock = Cache::lock(SegmentDetectionProgress::LOCK, 12 * 3600);
        if (! $lock->get()) {
            $this->info('Already running.');

            return self::SUCCESS;
        }

        try {
            if (! $this->option('force')) {
                $query->whereNull('segments_checked_at');
            }

            $seasonIds = $query->pluck('id');
            $progress->start($seasonIds->count());
            $outcome = 'completed';

            // One season at a time, so a long run picks up seasons that a scan adds meanwhile.
            // Each season is saved as it finishes; a paused run resumes from the season it was on,
            // and the episodes that season already got are skipped.
            foreach ($seasonIds as $done => $seasonId) {
                $season = Season::query()->with('series')->whereKey($seasonId)->first();
                if ($season === null) {
                    continue;
                }

                $progress->season($season, $done);
                try {
                    $result = $this->detect($detector, $season, function (int $episode, int $episodes) use ($progress): bool {
                        $progress->episode($episode, $episodes);

                        return ! $progress->stopRequested();
                    });
                } catch (\Throwable $e) {
                    // One unreadable season must not end the whole run; it stays unchecked.
                    $progress->log('error', "{$season->series?->title} S{$season->season_number}: {$e->getMessage()}");

                    continue;
                }
                $progress->seasonDone($season, $result);

                if ($result['stopped'] || $progress->stopRequested()) {
                    $this->info('Paused.');
                    $outcome = 'paused';
                    break;
                }
            }

            $progress->finish($outcome);

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  (\Closure(int, int): bool)|null  $afterEpisode
     * @return array{episodes: int, intros: int, credits: int, stopped: bool}
     */
    private function detect(IntroCreditsDetectionService $detector, Season $season, ?\Closure $afterEpisode = null): array
    {
        $result = $detector->detectSeason($season, (bool) $this->option('force'), $afterEpisode);
        $this->info("Season {$season->season_number} (#{$season->id}): {$result['intros']} intros, {$result['credits']} credits across {$result['episodes']} episodes.");

        return $result;
    }
}
