<?php

namespace App\Console\Commands;

use App\Models\Season;
use App\Services\Media\IntroCreditsDetectionService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class DetectIntroCreditsCommand extends Command
{
    /** Held while a library-wide run is going, so a second start does nothing. */
    public const ALL_LOCK = 'segments.detect_all';

    protected $signature = 'media:detect-segments
                            {--series= : Series ID (every season)}
                            {--season= : Season ID}
                            {--all : Every season not checked yet (whole library)}
                            {--force : Re-detect episodes that already have automatic segments (manual ones are kept)}';

    protected $description = 'Find each episode\'s intro and end credits by comparing the audio of episodes in the same season';

    public function handle(IntroCreditsDetectionService $detector): int
    {
        $query = Season::query()->orderBy('series_id')->orderBy('season_number');

        if ($this->option('season')) {
            $query->whereKey((int) $this->option('season'));
        } elseif ($this->option('series')) {
            $query->where('series_id', (int) $this->option('series'));
        } elseif ($this->option('all')) {
            return $this->detectAll($detector, $query);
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
    private function detectAll(IntroCreditsDetectionService $detector, $query): int
    {
        $lock = Cache::lock(self::ALL_LOCK, 12 * 3600);
        if (! $lock->get()) {
            $this->info('Already running.');

            return self::SUCCESS;
        }

        try {
            if (! $this->option('force')) {
                $query->whereNull('segments_checked_at');
            }

            // One season at a time, so a long run picks up seasons that a scan adds meanwhile.
            foreach ($query->pluck('id') as $seasonId) {
                $season = Season::query()->whereKey($seasonId)->first();
                if ($season !== null) {
                    $this->detect($detector, $season);
                }
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function detect(IntroCreditsDetectionService $detector, Season $season): void
    {
        $result = $detector->detectSeason($season, (bool) $this->option('force'));
        $this->info("Season {$season->season_number} (#{$season->id}): {$result['intros']} intros, {$result['credits']} credits across {$result['episodes']} episodes.");
    }
}
