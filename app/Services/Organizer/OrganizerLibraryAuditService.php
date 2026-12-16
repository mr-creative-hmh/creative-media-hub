<?php

namespace App\Services\Organizer;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Series;
use App\Support\ByteFormatter;
use Illuminate\Support\Facades\File;

class OrganizerLibraryAuditService
{
    public function __construct(
        protected OrganizerMetadataResolverService $resolver,
        protected ZeroKeyGenreClassifierService $classifier,
        protected SeriesFolderEvolutionService $evolution,
        protected PhysicalOrganizerService $organizer
    ) {}

    /**
     * Audit the existing library for misclassified movie genre folders and split TV series year-range folders.
     *
     * @return array{
     *     library_root: string,
     *     misclassified_movies: list<array<string, mixed>>,
     *     misclassified_plan_items: list<array<string, mixed>>,
     *     split_series_folders: list<array<string, mixed>>,
     *     summary: array{movies_scanned: int, misclassified_movies_count: int, split_series_count: int}
     * }
     */
    public function audit(string $libraryRoot, bool $includeOnline = false): array
    {
        $root = rtrim(str_replace('\\', '/', $libraryRoot), '/');

        $moviesScanned = 0;
        /** @var list<array<string, mixed>> $misclassifiedMovies */
        $misclassifiedMovies = [];
        /** @var list<array<string, mixed>> $misclassifiedPlanItems */
        $misclassifiedPlanItems = [];

        $movies = MediaItem::withoutGlobalScopes()
            ->with(['genres:id,name_en', 'subtitles:id,subtitlable_type,subtitlable_id,language,file_path'])
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->get();

        foreach ($movies as $movie) {
            /** @var MediaItem $movie */
            if (! File::exists($movie->file_path)) {
                continue;
            }

            $moviesScanned++;
            $currentGenre = $this->extractMovieFolderGenre($movie->file_path);
            if ($currentGenre === null) {
                continue;
            }

            $resolvedMeta = $this->resolver->resolve(
                'movie',
                $movie->title,
                $movie->release_year,
                $movie->file_path,
                $movie,
                null,
                [],
                $includeOnline
            );

            $genres = $resolvedMeta['genres'];
            if ($genres === []) {
                continue;
            }

            $classification = $this->classifier->classify(
                $movie->title,
                $resolvedMeta['collection_name'] ?? $movie->collection_name,
                $genres,
                [
                    'original_language' => $resolvedMeta['original_language'] ?? $movie->original_language,
                    'origin_country' => $resolvedMeta['origin_country'] ?? $movie->origin_country,
                    'original_title' => $resolvedMeta['original_title'] ?? $movie->original_title,
                    'metadata_source' => $resolvedMeta['metadata_source'],
                ]
            );

            if ($classification['needs_review'] || $classification['source'] === 'folder_hint') {
                continue;
            }

            $recommended = $classification['primary'];
            if (strcasecmp($recommended, $currentGenre) === 0) {
                continue;
            }

            $planItem = $this->organizer->generatePlanItem([
                'path' => $movie->file_path,
                'filename' => basename($movie->file_path),
                'size_bytes' => $movie->file_size_bytes,
                'size_formatted' => $movie->file_size_bytes ? ByteFormatter::format($movie->file_size_bytes) : '1.4 GB',
                'collection_name' => $movie->collection_name,
                'genres' => $genres,
                'original_language' => $resolvedMeta['original_language'] ?? $movie->original_language,
                'origin_country' => $resolvedMeta['origin_country'] ?? $movie->origin_country,
                'original_title' => $resolvedMeta['original_title'] ?? $movie->original_title,
                'tmdb_id' => $movie->tmdb_id,
                'imdb_id' => $movie->imdb_id,
                'parsed' => [
                    'type' => 'movie',
                    'title' => $movie->title,
                    'clean_title' => $movie->title,
                    'original_title' => $movie->original_title,
                    'original_language' => $movie->original_language,
                    'origin_country' => $movie->origin_country,
                    'year' => $movie->release_year,
                    'resolution' => $movie->resolution ?? '1080p',
                    'codec' => $movie->video_codec ?? 'HEVC',
                    'collection_name' => $movie->collection_name,
                ],
                'subtitles' => $movie->subtitles->map(fn ($s): array => [
                    'path' => $s->file_path,
                    'language' => $s->language,
                ])->toArray(),
            ], $root);

            $misclassifiedMovies[] = [
                'media_item_id' => $movie->id,
                'title' => $movie->title,
                'year' => $movie->release_year,
                'file_path' => str_replace('\\', '/', $movie->file_path),
                'current_folder_genre' => $currentGenre,
                'recommended_genre' => $recommended,
                'all_genres' => $classification['all'],
                'source' => $classification['source'],
                'confidence' => $classification['confidence'],
                'destination_path' => $planItem['destination_path'],
            ];
            $misclassifiedPlanItems[] = $planItem;
        }

        $splitSeries = $this->detectSplitSeriesFolders($root);

        return [
            'library_root' => $root,
            'misclassified_movies' => $misclassifiedMovies,
            'misclassified_plan_items' => $misclassifiedPlanItems,
            'split_series_folders' => $splitSeries,
            'summary' => [
                'movies_scanned' => $moviesScanned,
                'misclassified_movies_count' => count($misclassifiedMovies),
                'split_series_count' => count($splitSeries),
            ],
        ];
    }

    /**
     * Merge detected split series folders into their target year-range directory and relink DB paths.
     *
     * @param  list<array<string, mixed>>  $splitGroups
     * @return list<array<string, mixed>>
     */
    public function mergeSplitSeriesFolders(array $splitGroups): array
    {
        $results = [];

        foreach ($splitGroups as $group) {
            $targetFolder = (string) ($group['target_folder'] ?? '');
            $seriesId = isset($group['series_id']) && is_numeric($group['series_id']) ? (int) $group['series_id'] : null;
            $newEndYear = isset($group['target_end_year']) && is_numeric($group['target_end_year']) ? (int) $group['target_end_year'] : null;
            $legacyFolders = is_array($group['legacy_folders'] ?? null) ? $group['legacy_folders'] : [];

            if ($targetFolder === '' || $legacyFolders === []) {
                continue;
            }

            foreach ($legacyFolders as $legacy) {
                $oldFolder = (string) ($legacy['path'] ?? '');
                if ($oldFolder === '' || strtolower($oldFolder) === strtolower($targetFolder)) {
                    continue;
                }

                $results[] = $this->evolution->evolveSeriesFolder($oldFolder, $targetFolder, $seriesId, $newEndYear);
            }
        }

        return $results;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function detectSplitSeriesFolders(string $root): array
    {
        $roots = array_values(array_unique(["{$root}/TV Shows", "{$root}/TV Shows/Arabic Series"]));
        $seriesList = Series::withoutGlobalScopes()->get(['id', 'title', 'original_title', 'release_year', 'end_year', 'folder_path']);

        /** @var array<string, Series> $seriesByKey */
        $seriesByKey = [];
        foreach ($seriesList as $s) {
            $key = $this->evolution->normalizeTitleKey($s->title);
            if ($key !== '') {
                $seriesByKey[$key] = $s;
            }
        }

        /** @var list<array<string, mixed>> $split */
        $split = [];

        foreach ($roots as $seriesRoot) {
            if (! File::isDirectory($seriesRoot)) {
                continue;
            }

            $entries = @scandir($seriesRoot);
            if ($entries === false) {
                continue;
            }

            /** @var array<string, list<array<string, mixed>>> $groups */
            $groups = [];

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                if (strcasecmp($entry, 'Arabic Series') === 0) {
                    continue;
                }

                $fullPath = "{$seriesRoot}/{$entry}";
                if (! File::isDirectory($fullPath)) {
                    continue;
                }

                $key = $this->evolution->normalizeTitleKey($entry);
                if ($key === '') {
                    continue;
                }

                $hasRange = (bool) preg_match('/\(\s*(\d{4})\s*-\s*(\d{4})\s*\)/', $entry, $rm);
                $hasYear = $hasRange || (bool) preg_match('/\(\s*(\d{4})\s*\)/', $entry, $ym);
                $endYear = $hasRange ? (int) $rm[2] : ($hasYear && isset($ym[1]) ? (int) $ym[1] : 0);

                $groups[$key][] = [
                    'path' => $fullPath,
                    'label' => $entry,
                    'has_range' => $hasRange,
                    'end_year' => $endYear,
                ];
            }

            foreach ($groups as $key => $folders) {
                if (count($folders) < 2) {
                    continue;
                }

                // Target folder: prefer widest range (YYYY - YYYY), then highest end_year
                usort($folders, static function (array $a, array $b): int {
                    if ($a['has_range'] !== $b['has_range']) {
                        return $a['has_range'] ? -1 : 1;
                    }
                    if ($a['end_year'] !== $b['end_year']) {
                        return $b['end_year'] <=> $a['end_year'];
                    }

                    return strlen((string) $b['label']) <=> strlen((string) $a['label']);
                });

                $target = $folders[0];
                $matchedSeries = $seriesByKey[$key] ?? null;

                $legacy = [];
                foreach (array_slice($folders, 1) as $old) {
                    $oldPath = (string) $old['path'];
                    $epCount = Episode::where('file_path', 'LIKE', "{$oldPath}/%")->count();
                    $legacy[] = [
                        'path' => $oldPath,
                        'label' => $old['label'],
                        'episodes_count' => $epCount,
                    ];
                }

                $split[] = [
                    'base_title' => $this->evolution->stripYearSuffix((string) $target['label']),
                    'parent_dir' => $seriesRoot,
                    'target_folder' => $target['path'],
                    'target_label' => $target['label'],
                    'target_end_year' => $target['end_year'] > 1880 ? $target['end_year'] : null,
                    'series_id' => $matchedSeries?->id,
                    'legacy_folders' => $legacy,
                ];
            }
        }

        return $split;
    }

    protected function extractMovieFolderGenre(string $filePath): ?string
    {
        $norm = str_replace('\\', '/', $filePath);
        if (! preg_match('#/Movies/([^/]+)/#i', $norm, $m)) {
            return null;
        }

        $folderSegment = trim($m[1]);
        if (strcasecmp($folderSegment, 'Collections') === 0 || preg_match('/\(\d{4}\)$/', $folderSegment)) {
            return null;
        }

        $canon = $this->classifier->normalizeToCanonicalNullable($folderSegment);

        return $canon;
    }
}
