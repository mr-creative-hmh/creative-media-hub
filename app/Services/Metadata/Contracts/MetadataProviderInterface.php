<?php

namespace App\Services\Metadata\Contracts;

interface MetadataProviderInterface
{
    public function getName(): string;

    /**
     * @return array<mixed>
     */
    public function searchMovie(string $title, ?int $year = null, string $lang = 'en'): array;

    /**
     * @return array<mixed>
     */
    public function searchSeries(string $title, ?int $year = null, string $lang = 'en'): array;

    /**
     * @return array<mixed>
     */
    public function getMovieDetails(string|int $id, string $lang = 'en'): ?array;

    /**
     * @return array<mixed>
     */
    public function getSeriesDetails(string|int $id, string $lang = 'en'): ?array;

    /**
     * @return array<mixed>
     */
    public function getSeasonEpisodes(string|int $seriesId, int $seasonNumber, string $lang = 'en'): array;
}
