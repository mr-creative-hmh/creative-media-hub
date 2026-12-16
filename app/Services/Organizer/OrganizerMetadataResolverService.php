<?php

namespace App\Services\Organizer;

use App\Models\AppSetting;
use App\Models\MediaItem;
use App\Models\Series;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Metadata\OmdbProvider;
use App\Services\Metadata\TmdbProvider;
use Illuminate\Support\Facades\Log;

class OrganizerMetadataResolverService
{
    /**
     * @var array<string, array<string, mixed>>
     */
    protected static array $runtimeCache = [];

    public function __construct(
        protected OfflineCatalogService $offlineCatalog,
        protected TmdbProvider $tmdb,
        protected OmdbProvider $omdb
    ) {}

    public static function resetRuntimeCache(): void
    {
        self::$runtimeCache = [];
    }

    /**
     * Resolve authoritative metadata via 5-Tier Hybrid Waterfall:
     * 1. Owned Library DB / explicit file metadata
     * 2. Compact Indexed Offline Catalog (offline_catalog.sqlite, pinned manual overrides first)
     * 3. Online Waterfall (TMDb -> OMDb/IMDb) with automatic write-through caching
     * 4. Parent folder canonical genre hint
     *
     * @param  array<string, mixed>  $existingFileMeta
     * @return array<string, mixed>
     */
    public function resolve(
        string $type,
        string $title,
        ?int $year,
        string $filePath,
        ?MediaItem $dbMovie = null,
        ?Series $dbSeries = null,
        array $existingFileMeta = [],
        bool $allowOnline = true
    ): array {
        $isSeries = $type === 'series';
        $filenameStem = $filePath !== '' ? pathinfo($filePath, PATHINFO_FILENAME) : null;
        $parentFolderGenre = $this->extractParentFolderGenre($filePath);

        /** @var list<string> $genres */
        $genres = $this->normalizeStringList($existingFileMeta['genres'] ?? []);
        $origLang = $this->nonEmptyString($existingFileMeta['original_language'] ?? null);
        $originCountry = $this->nonEmptyString($existingFileMeta['origin_country'] ?? null);
        $origTitle = $this->nonEmptyString($existingFileMeta['original_title'] ?? null);
        $titleAr = $this->nonEmptyString($existingFileMeta['title_ar'] ?? null);
        $releaseYear = $year;
        $endYear = isset($existingFileMeta['end_year']) && is_numeric($existingFileMeta['end_year'])
            ? (int) $existingFileMeta['end_year']
            : null;
        $tmdbId = isset($existingFileMeta['tmdb_id']) && is_numeric($existingFileMeta['tmdb_id'])
            ? (int) $existingFileMeta['tmdb_id']
            : null;
        $imdbId = $this->nonEmptyString($existingFileMeta['imdb_id'] ?? null);
        $collName = $this->nonEmptyString($existingFileMeta['collection_name'] ?? null);
        $collId = isset($existingFileMeta['collection_id']) && is_numeric($existingFileMeta['collection_id'])
            ? (int) $existingFileMeta['collection_id']
            : null;
        $collPoster = $this->nonEmptyString($existingFileMeta['collection_poster'] ?? null);
        $posterPath = $this->nonEmptyString($existingFileMeta['poster_path'] ?? null);
        $isPinned = false;
        $source = $genres !== [] ? 'explicit' : 'none';

        // -----------------------------------------------------------------
        // Tier 1: Owned Library Database (MediaItem / Series)
        // -----------------------------------------------------------------
        $dbModel = $isSeries ? $dbSeries : $dbMovie;
        if ($dbModel !== null) {
            if ($genres === [] && $dbModel->relationLoaded('genres') && $dbModel->genres->isNotEmpty()) {
                $genres = $this->normalizeStringList($dbModel->genres->pluck('name_en')->all());
                if ($genres !== []) {
                    $source = 'db';
                }
            }
            $origLang ??= $this->nonEmptyString($dbModel->original_language);
            $originCountry ??= $this->nonEmptyString($dbModel->origin_country);
            $origTitle ??= $this->nonEmptyString($dbModel->original_title);
            $titleAr ??= $this->nonEmptyString($dbModel->title_ar);
            $releaseYear ??= $dbModel->release_year;
            $tmdbId ??= is_numeric($dbModel->tmdb_id) ? (int) $dbModel->tmdb_id : null;
            $imdbId ??= $this->nonEmptyString($dbModel->imdb_id);
            $posterPath ??= $this->nonEmptyString($dbModel->poster_path);

            if ($dbModel instanceof MediaItem) {
                $collName ??= $this->nonEmptyString($dbModel->collection_name);
                $collId ??= $dbModel->collection_id;
                $collPoster ??= $this->nonEmptyString($dbModel->collection_poster);
            } elseif ($dbModel instanceof Series) {
                $endYear ??= $dbModel->end_year;
            }
        }

        // -----------------------------------------------------------------
        // Tier 2: Compact Indexed Offline Reference Catalog (offline_catalog.sqlite)
        // Always consulted when pinned override may exist or genres/language are incomplete
        // -----------------------------------------------------------------
        $offlineRow = $isSeries
            ? $this->offlineCatalog->lookupSeries($title, $releaseYear, $tmdbId, $imdbId, $filenameStem)
            : $this->offlineCatalog->lookupMovie($title, $releaseYear, $tmdbId, $imdbId, $filenameStem);

        if (is_array($offlineRow)) {
            $rowPinned = ! empty($offlineRow['is_pinned']);
            $rowGenres = $this->normalizeStringList($offlineRow['genres'] ?? []);

            if ($rowPinned && $rowGenres !== []) {
                // Pinned manual entries win precedence even over default genre lists unless explicitly overridden in request
                if ($source !== 'explicit') {
                    $genres = $rowGenres;
                    $source = 'pinned_manual';
                }
                $isPinned = true;
            } elseif ($genres === [] && $rowGenres !== []) {
                $genres = $rowGenres;
                $source = 'offline_catalog';
            }

            $origLang ??= $this->nonEmptyString($offlineRow['original_language'] ?? null);
            $originCountry ??= $this->nonEmptyString($offlineRow['origin_country'] ?? null);
            $origTitle ??= $this->nonEmptyString($offlineRow['original_title'] ?? null);
            $titleAr ??= $this->nonEmptyString($offlineRow['title_ar'] ?? null);
            $releaseYear ??= isset($offlineRow['release_year']) ? (int) $offlineRow['release_year'] : null;
            $endYear ??= isset($offlineRow['end_year']) ? (int) $offlineRow['end_year'] : null;
            $tmdbId ??= isset($offlineRow['tmdb_id']) ? (int) $offlineRow['tmdb_id'] : null;
            $imdbId ??= $this->nonEmptyString($offlineRow['imdb_id'] ?? null);
            $collName ??= $this->nonEmptyString($offlineRow['collection_name'] ?? null);
            $collId ??= isset($offlineRow['collection_id']) ? (int) $offlineRow['collection_id'] : null;
            $collPoster ??= $this->nonEmptyString($offlineRow['collection_poster'] ?? null);
        }

        // -----------------------------------------------------------------
        // Tier 3: Online Waterfall (TMDb -> OMDb/IMDb) with Write-Through Cache
        // -----------------------------------------------------------------
        $onlineEnabled = AppSetting::get('organizer_online_enrichment', '1') !== '0';
        if ($genres === [] && $allowOnline && $onlineEnabled && trim($title) !== '') {
            $cacheKey = ($isSeries ? 's:' : 'm:').strtolower(trim($title)).':'.($releaseYear ?? '');
            if (! array_key_exists($cacheKey, self::$runtimeCache)) {
                self::$runtimeCache[$cacheKey] = $this->resolveOnlineAndCache(
                    $isSeries,
                    $title,
                    $releaseYear,
                    $tmdbId,
                    $imdbId,
                    $filenameStem
                );
            }

            $online = self::$runtimeCache[$cacheKey];
            if ($online !== []) {
                $onlineGenres = $this->normalizeStringList($online['genres'] ?? []);
                if ($onlineGenres !== []) {
                    $genres = $onlineGenres;
                    $source = (string) ($online['source'] ?? 'tmdb');
                }
                $origLang ??= $this->nonEmptyString($online['original_language'] ?? null);
                $originCountry ??= $this->nonEmptyString($online['origin_country'] ?? null);
                $origTitle ??= $this->nonEmptyString($online['original_title'] ?? null);
                $titleAr ??= $this->nonEmptyString($online['title_ar'] ?? null);
                $releaseYear ??= isset($online['release_year']) ? (int) $online['release_year'] : null;
                $endYear ??= isset($online['end_year']) ? (int) $online['end_year'] : null;
                $tmdbId ??= isset($online['tmdb_id']) && is_numeric($online['tmdb_id']) ? (int) $online['tmdb_id'] : null;
                $imdbId ??= $this->nonEmptyString($online['imdb_id'] ?? null);
                $collName ??= $this->nonEmptyString($online['collection_name'] ?? null);
                $collId ??= isset($online['collection_id']) && is_numeric($online['collection_id']) ? (int) $online['collection_id'] : null;
                $collPoster ??= $this->nonEmptyString($online['collection_poster'] ?? null);
                $posterPath ??= $this->nonEmptyString($online['poster_path'] ?? null);
            }
        }

        // -----------------------------------------------------------------
        // Tier 4: Parent Folder Hint if no authoritative genres found yet
        // -----------------------------------------------------------------
        if ($genres === [] && $parentFolderGenre !== null) {
            $source = 'folder_hint';
        }

        return [
            'genres' => $genres,
            'original_language' => $origLang,
            'origin_country' => $originCountry,
            'original_title' => $origTitle,
            'title_ar' => $titleAr,
            'release_year' => $releaseYear,
            'end_year' => $endYear,
            'tmdb_id' => $tmdbId,
            'imdb_id' => $imdbId,
            'collection_name' => $collName,
            'collection_id' => $collId,
            'collection_poster' => $collPoster,
            'poster_path' => $posterPath,
            'parent_folder_genre' => $parentFolderGenre,
            'metadata_source' => $source,
            'is_pinned' => $isPinned,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveOnlineAndCache(
        bool $isSeries,
        string $title,
        ?int $year,
        ?int $tmdbId,
        ?string $imdbId,
        ?string $filenameStem
    ): array {
        $resolved = [];

        // 3A. TMDb Provider
        if ($this->tmdb->isConfigured()) {
            try {
                $resolvedId = $tmdbId;

                if ($resolvedId === null && $imdbId !== null) {
                    $found = $this->tmdb->findByExternalId($imdbId, $isSeries ? 'series' : 'movie');
                    if (is_array($found) && ! empty($found['id'])) {
                        $resolvedId = (int) $found['id'];
                    }
                }

                if ($resolvedId === null) {
                    $searchResults = $isSeries
                        ? $this->tmdb->searchSeries($title, $year)
                        : $this->tmdb->searchMovie($title, $year);

                    if ($searchResults === [] && $year !== null) {
                        $searchResults = $isSeries
                            ? $this->tmdb->searchSeries($title, null)
                            : $this->tmdb->searchMovie($title, null);
                    }

                    $bestMatch = $this->pickBestSearchCandidate($searchResults, $title, $year);
                    if (is_array($bestMatch) && ! empty($bestMatch['tmdb_id'])) {
                        $resolvedId = (int) $bestMatch['tmdb_id'];
                    }
                }

                if ($resolvedId !== null) {
                    $details = $isSeries
                        ? $this->tmdb->getSeriesDetails($resolvedId)
                        : $this->tmdb->getMovieDetails($resolvedId);

                    if (is_array($details) && ! empty($details['genres'])) {
                        $resolved = array_merge($details, ['source' => 'tmdb']);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("OrganizerMetadataResolver TMDb failed for [{$title}]: ".$e->getMessage());
            }
        }

        // 3B. OMDb / IMDb API Provider Fallback
        if ($resolved === [] && $this->omdb->isConfigured()) {
            try {
                $resolvedImdb = $imdbId;
                if ($resolvedImdb === null) {
                    $omdbSearch = $isSeries
                        ? $this->omdb->searchSeries($title, $year)
                        : $this->omdb->searchMovie($title, $year);
                    if ($omdbSearch === [] && $year !== null) {
                        $omdbSearch = $isSeries
                            ? $this->omdb->searchSeries($title, null)
                            : $this->omdb->searchMovie($title, null);
                    }
                    $bestOmdb = $this->pickBestSearchCandidate($omdbSearch, $title, $year);
                    $resolvedImdb = is_array($bestOmdb) ? ($bestOmdb['imdb_id'] ?? null) : null;
                }

                if (! empty($resolvedImdb)) {
                    $details = $isSeries
                        ? $this->omdb->getSeriesDetails((string) $resolvedImdb)
                        : $this->omdb->getMovieDetails((string) $resolvedImdb);

                    if (is_array($details) && ! empty($details['genres'])) {
                        $resolved = array_merge($details, ['source' => 'omdb']);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("OrganizerMetadataResolver OMDb failed for [{$title}]: ".$e->getMessage());
            }
        }

        // Write-through self-learning update into offline_catalog.sqlite (respects pinned manual entries)
        if ($resolved !== [] && ! empty($resolved['title'])) {
            try {
                $this->offlineCatalog->upsertTitle([
                    'media_type' => $isSeries ? 's' : 'm',
                    'imdb_id' => $resolved['imdb_id'] ?? null,
                    'tmdb_id' => isset($resolved['tmdb_id']) && is_numeric($resolved['tmdb_id']) ? (int) $resolved['tmdb_id'] : null,
                    'title' => (string) $resolved['title'],
                    'original_title' => $resolved['original_title'] ?? null,
                    'title_ar' => $resolved['title_ar'] ?? null,
                    'release_year' => $resolved['release_year'] ?? $year,
                    'end_year' => $resolved['end_year'] ?? null,
                    'original_language' => $resolved['original_language'] ?? null,
                    'origin_country' => $resolved['origin_country'] ?? null,
                    'genres' => $resolved['genres'] ?? [],
                    'collection_name' => $resolved['collection_name'] ?? null,
                    'collection_id' => $resolved['collection_id'] ?? null,
                    'collection_poster' => $resolved['collection_poster'] ?? null,
                    'rating' => $resolved['rating'] ?? null,
                    'popularity' => isset($resolved['vote_count']) ? (float) $resolved['vote_count'] : 10.0,
                    'aliases' => array_filter([$title, $filenameStem]),
                    'source' => (string) ($resolved['source'] ?? 'tmdb'),
                ], true);
            } catch (\Throwable $e) {
                Log::warning('OrganizerMetadataResolver write-through upsert failed: '.$e->getMessage());
            }
        }

        return $resolved;
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return ?array<string, mixed>
     */
    protected function pickBestSearchCandidate(array $candidates, string $queryTitle, ?int $targetYear): ?array
    {
        if ($candidates === []) {
            return null;
        }

        $queryNorm = OfflineCatalogService::normalizeSlug($queryTitle);
        $best = $candidates[0];
        $bestScore = -1000.0;

        foreach ($candidates as $idx => $cand) {
            $score = max(0, 20 - ($idx * 3));
            $candSlug = OfflineCatalogService::normalizeSlug((string) ($cand['title'] ?? ''));
            $candOrigSlug = OfflineCatalogService::normalizeSlug((string) ($cand['original_title'] ?? ''));

            if ($queryNorm !== '' && ($candSlug === $queryNorm || $candOrigSlug === $queryNorm)) {
                $score += 60;
            }

            $candYear = isset($cand['release_year']) ? (int) $cand['release_year'] : null;
            if ($targetYear !== null && $candYear !== null) {
                $diff = abs($targetYear - $candYear);
                if ($diff === 0) {
                    $score += 50;
                } elseif ($diff === 1) {
                    $score += 30;
                } else {
                    $score -= min(40, $diff * 4);
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $cand;
            }
        }

        return $best;
    }

    public function extractParentFolderGenre(string $filePath): ?string
    {
        if ($filePath === '') {
            return null;
        }

        $norm = str_replace('\\', '/', $filePath);
        $dir = dirname($norm);
        if ($dir === '.') {
            return null;
        }

        $segments = array_reverse(array_values(array_filter(explode('/', $dir))));
        $canonicalLookup = [];
        foreach (ZeroKeyGenreClassifierService::GENRES as $genre) {
            $canonicalLookup[strtolower($genre)] = $genre;
        }
        $canonicalLookup['sci-fi'] = 'Science Fiction';
        $canonicalLookup['scifi'] = 'Science Fiction';
        $canonicalLookup['arabic movies'] = 'Arabic';
        $canonicalLookup['arabic series'] = 'Arabic';
        $canonicalLookup['indian movies'] = 'Indian';
        $canonicalLookup['bollywood'] = 'Indian';
        $canonicalLookup['anime'] = 'Animation';

        foreach ($segments as $segment) {
            $key = strtolower(trim($segment));
            if (isset($canonicalLookup[$key])) {
                return $canonicalLookup[$key];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function normalizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $out = [];
        foreach ($items as $item) {
            $val = trim((string) $item);
            if ($val !== '' && strtoupper($val) !== 'N/A' && ! in_array($val, $out, true)) {
                $out[] = $val;
            }
        }

        return $out;
    }

    protected function nonEmptyString(mixed $val): ?string
    {
        if (! is_string($val)) {
            return null;
        }

        $trimmed = trim($val);

        return $trimmed !== '' ? $trimmed : null;
    }
}
