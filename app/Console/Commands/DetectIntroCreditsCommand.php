<?php

namespace App\Console\Commands;

use App\Models\Season;
use App\Services\Media\IntroCreditsDetectionService;
use Illuminate\Console\Command;

class DetectIntroCreditsCommand extends Command
{
    protected $signature = 'media:detect-segments
                            {--series= : Series ID (every season)}
                            {--season= : Season ID}
                            {--force : Re-detect episodes that already have automatic segments (manual ones are kept)}';

    protected $description = 'Find each episode\'s intro and end credits by comparing the audio of episodes in the same season';

    public function handle(IntroCreditsDetectionService $detector): int
    {
        $query = Season::query()->orderBy('series_id')->orderBy('season_number');

        if ($this->option('season')) {
            $query->whereKey((int) $this->option('season'));
        } elseif ($this->option('series')) {
            $query->where('series_id', (int) $this->option('series'));
        } else {
            $this->error('Pass --series or --season.');

            return self::INVALID;
        }

        foreach ($query->get() as $season) {
            $result = $detector->detectSeason($season, (bool) $this->option('force'));
            $this->info("Season {$season->season_number} (#{$season->id}): {$result['intros']} intros, {$result['credits']} credits across {$result['episodes']} episodes.");
        }

        return self::SUCCESS;
    }
}
