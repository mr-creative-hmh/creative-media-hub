<?php

namespace App\Services\Scout;

use App\Models\Series;
use App\Services\Metadata\TmdbProvider;

/**
 * Builds the Media Scout "discover" inspector for a TMDb series: its seasons, marked with
 * which ones the local library already owns.
 */
class SeriesDiscoveryService
{
    public function __construct(protected TmdbProvider $tmdb) {}

    /**
     * @return array{series: array{tmdb_id: int, title: string, overview: string, poster_path: ?string, backdrop_path: ?string, first_air_date: ?string, in_library: bool, local_id: ?int}, seasons: array<int, array{season_number: int, name: string, episode_count: int, air_date: ?string, poster_path: ?string, in_library: bool}>}|null
     */
    public function seriesDetails(int $tmdbId): ?array
    {
        $details = $this->tmdb->getSeriesDetails($tmdbId);
        if (empty($details)) {
            return null;
        }

        $localSeries = Series::with(['seasons'])->where('tmdb_id', $tmdbId)->first();
        $ownedSeasonNumbers = $localSeries
            ? $localSeries->seasons->pluck('season_number')->map(fn ($n) => (int) $n)->all()
            : [];

        $seasons = [];
        foreach ($details['seasons'] ?? [] as $season) {
            $seasonNumber = (int) ($season['season_number'] ?? 0);
            if ($seasonNumber <= 0) {
                continue;
            }

            $seasons[] = [
                'season_number' => $seasonNumber,
                'name' => $season['name'] ?? $season['title'] ?? "Season {$seasonNumber}",
                'episode_count' => (int) ($season['episode_count'] ?? 0),
                'air_date' => $season['air_date'] ?? null,
                'poster_path' => $this->imageUrl($season['poster_path'] ?? null, 'w500'),
                'in_library' => in_array($seasonNumber, $ownedSeasonNumbers, true),
            ];
        }

        return [
            'series' => [
                'tmdb_id' => $tmdbId,
                'title' => $details['name'] ?? ($details['title'] ?? ''),
                'overview' => $details['overview'] ?? '',
                'poster_path' => $this->imageUrl($details['poster_path'] ?? null, 'w500'),
                'backdrop_path' => $this->imageUrl($details['backdrop_path'] ?? null, 'w1280'),
                'first_air_date' => $details['first_air_date'] ?? null,
                'in_library' => (bool) $localSeries,
                'local_id' => $localSeries?->id,
            ],
            'seasons' => $seasons,
        ];
    }

    /**
     * TMDb paths ("/abc.jpg") become CDN URLs; values that are already absolute URLs are kept as-is.
     */
    protected function imageUrl(?string $path, string $size): ?string
    {
        if (empty($path)) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : "https://image.tmdb.org/t/p/{$size}{$path}";
    }
}
