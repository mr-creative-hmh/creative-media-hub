<?php

namespace App\Console\Commands;

use App\Models\MediaItem;
use App\Models\Series;
use App\Services\Metadata\TmdbProvider;
use Illuminate\Console\Command;

class FetchTrailersCommand extends Command
{
    protected $signature = 'media:fetch-trailers
                            {--force : Also refresh titles that already have a trailer}';

    protected $description = 'Fill in YouTube trailer links from TMDb for movies and series that have a TMDb id';

    public function handle(TmdbProvider $tmdb): int
    {
        if (! $tmdb->isConfigured()) {
            $this->error('TMDb is not configured.');

            return self::FAILURE;
        }

        $found = 0;
        foreach ([MediaItem::class, Series::class] as $model) {
            $query = $model::query()->whereNotNull('tmdb_id')->where('tmdb_id', '!=', '');
            if (! $this->option('force')) {
                $query->whereNull('trailer_url');
            }

            $query->select(['id', 'tmdb_id', 'trailer_url'])->chunkById(100, function ($titles) use ($tmdb, $model, &$found): void {
                foreach ($titles as $title) {
                    $details = $model === MediaItem::class
                        ? $tmdb->getMovieDetails((string) $title->tmdb_id)
                        : $tmdb->getSeriesDetails((string) $title->tmdb_id);

                    $trailer = $details['trailer_url'] ?? null;
                    if (is_string($trailer) && $trailer !== '') {
                        $title->update(['trailer_url' => $trailer]);
                        $found++;
                    }
                }
            });
        }

        $this->info("Saved {$found} trailers.");

        return self::SUCCESS;
    }
}
