<?php

namespace App\Services\Metadata;

use App\Services\Metadata\Contracts\MetadataProviderInterface;

class LocalNfoProvider implements MetadataProviderInterface
{
    public function getName(): string
    {
        return 'Local NFO & Regex Parser (Offline Fallback)';
    }

    /**
     * @return array<mixed>
     */
    public function searchMovie(string $title, ?int $year = null, string $lang = 'en'): array
    {
        return [
            [
                'provider' => 'Local Parser',
                'id' => 'local-'.md5($title.$year),
                'title' => $title,
                'release_year' => $year,
                'overview' => "Locally organized media: {$title} (".($year ?? 'Unknown').')',
            ],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function searchSeries(string $title, ?int $year = null, string $lang = 'en'): array
    {
        return [
            [
                'provider' => 'Local Parser',
                'id' => 'local-'.md5($title.$year),
                'title' => $title,
                'release_year' => $year,
                'overview' => "Locally organized series: {$title} (".($year ?? 'Unknown').')',
            ],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function getMovieDetails(string|int $id, string $lang = 'en'): ?array
    {
        return null;
    }

    /**
     * @return array<mixed>
     */
    public function getSeriesDetails(string|int $id, string $lang = 'en'): ?array
    {
        return null;
    }

    /**
     * @return array<mixed>
     */
    public function getSeasonEpisodes(string|int $seriesId, int $seasonNumber, string $lang = 'en'): array
    {
        return [];
    }
}
