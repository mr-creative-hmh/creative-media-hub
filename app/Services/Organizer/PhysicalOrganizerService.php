<?php

namespace App\Services\Organizer;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\LibraryMasterIndexService;
use App\Services\Metadata\MediaCollectionResolverService;
use App\Services\Metadata\TmdbProvider;
use App\Services\Subtitles\SubtitleLanguageDetectorService;
use App\Support\ByteFormatter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class PhysicalOrganizerService
{
    /**
     * @var array<mixed>
     */
    protected array $claimedDestinations = [];

    protected SceneNameParserService $parser;

    protected MediaCollectionResolverService $collectionResolver;

    /**
     * @var array<mixed>
     */
    protected static ?array $seriesCache = null;

    /**
     * @var array<mixed>
     */
    protected static array $seriesYearCache = [];

    /**
     * @var array<mixed>
     */
    protected static array $episodesBySeries = [];

    /**
     * @var array<mixed>
     */
    protected static array $movieCache = [];

    /**
     * @var array<mixed>
     */
    protected static array $onlineSeriesCache = [];

    /**
     * @var array<mixed>
     */
    protected static array $onlineSeasonCache = [];

    protected const CACHE_KEY = 'organizer_execution_state';

    protected const PLAN_CACHE_KEY = 'organizer_plan_state';

    public function __construct(
        SceneNameParserService $parser,
        ?MediaCollectionResolverService $collectionResolver = null
    ) {
        $this->parser = $parser;
        $this->collectionResolver = $collectionResolver ?: app(MediaCollectionResolverService::class);
    }

    public static function resetStaticCaches(): void
    {
        self::$seriesCache = null;
        self::$seriesYearCache = [];
        self::$episodesBySeries = [];
        self::$movieCache = [];
        self::$onlineSeriesCache = [];
        self::$onlineSeasonCache = [];
        OrganizerMetadataResolverService::resetRuntimeCache();
    }

    /**
     * @param  array<mixed>  $scannedFiles
     * @return array<mixed>
     */
    public function generateDryRun(array $scannedFiles, string $targetRoot, ?string $moviePattern = null, ?string $seriesPattern = null, string $titleLanguage = 'english'): array
    {
        $moviePattern = $moviePattern ?: $this->namingTemplateSetting('movie_naming_template', '{Type}/{Genre}/{Collection}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}');
        $seriesPattern = $seriesPattern ?: $this->namingTemplateSetting('series_naming_template', '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}');

        $targetRoot = rtrim(str_replace('\\', '/', $targetRoot), '/');
        $plan = [];

        foreach ($scannedFiles as $file) {
            $plan[] = $this->generatePlanItem($file, $targetRoot, $moviePattern, $seriesPattern, $scannedFiles, $titleLanguage);
        }

        return $plan;
    }

    public function resolveCachedSeries(string $cleanTitle, string $filePath): ?Series
    {
        if (self::$seriesCache === null) {
            $seriesList = Series::with('genres')->get();
            $map = [];
            foreach ($seriesList as $s) {
                $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $s->title));
                $map[$norm] = $s;
                if ($s->folder_path) {
                    $normFolder = strtolower(rtrim(str_replace('\\', '/', $s->folder_path), '/'));
                    $map[$normFolder] = $s;
                    $folderBase = strtolower(basename($normFolder));
                    $folderBaseClean = strtolower(preg_replace('/[^a-z0-9]/i', '', $folderBase));
                    $map[$folderBaseClean] = $s;
                }
            }
            self::$seriesCache = $map;
        }

        $normTitle = strtolower(preg_replace('/[^a-z0-9]/i', '', $cleanTitle));
        if (isset(self::$seriesCache[$normTitle])) {
            return self::$seriesCache[$normTitle];
        }

        $normPath = strtolower(str_replace('\\', '/', $filePath));
        foreach (self::$seriesCache as $key => $s) {
            if (str_contains($normPath, "/{$key}/") || str_contains($normPath, "/{$key} (") || str_contains($normPath, "/{$key}.")) {
                return $s;
            }
        }

        return Series::where('title', 'like', "%{$cleanTitle}%")->with('genres')->first();
    }

    public function resolveSeriesYearString(Series $series): string
    {
        if (isset(self::$seriesYearCache[$series->id])) {
            return self::$seriesYearCache[$series->id];
        }

        $minY = $series->release_year;
        $maxY = $series->end_year;

        if (! $maxY) {
            $maxAir = Episode::where('series_id', $series->id)->whereNotNull('air_date')->max('air_date');
            if ($maxAir) {
                $mYear = (int) substr($maxAir, 0, 4);
                if ($mYear > $minY) {
                    $maxY = $mYear;
                }
            }
        }

        if ($minY && $maxY && $maxY > $minY) {
            $yearStr = "{$minY} - {$maxY}";
        } elseif ($minY) {
            $yearStr = (string) $minY;
        } else {
            $yearStr = '';
        }

        return self::$seriesYearCache[$series->id] = $yearStr;
    }

    public function resolveCachedEpisode(?int $seriesId, int $seasonNum, int $episodeNum, string $filePath): ?Episode
    {
        if (! $seriesId) {
            return null;
        }

        if (! isset(self::$episodesBySeries[$seriesId])) {
            $eps = Episode::where('series_id', $seriesId)
                ->select('id', 'series_id', 'season_id', 'episode_number', 'title', 'resolution', 'file_path')
                ->with('season:id,season_number')
                ->get();

            $map = [];
            foreach ($eps as $ep) {
                $sNum = $ep->season ? (int) $ep->season->season_number : 1;
                $map["{$sNum}_{$ep->episode_number}"] = $ep;
                if ($ep->file_path) {
                    $map[strtolower(str_replace('\\', '/', $ep->file_path))] = $ep;
                }
            }
            self::$episodesBySeries[$seriesId] = $map;
        }

        $key = "{$seasonNum}_{$episodeNum}";
        if (isset(self::$episodesBySeries[$seriesId][$key])) {
            return self::$episodesBySeries[$seriesId][$key];
        }

        $normPath = strtolower(str_replace('\\', '/', $filePath));
        if (isset(self::$episodesBySeries[$seriesId][$normPath])) {
            return self::$episodesBySeries[$seriesId][$normPath];
        }

        return null;
    }

    public function resolveCachedMovie(string $cleanTitle, string $filePath, ?int $year = null): ?MediaItem
    {
        $norm = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $cleanTitle));
        $cacheKey = $norm.'_'.($year ?? '');
        if (isset(self::$movieCache[$cacheKey])) {
            return self::$movieCache[$cacheKey];
        }

        $normPath = str_replace('\\', '/', $filePath);
        if ($filePath !== '') {
            $byPath = MediaItem::where('file_path', $filePath)
                ->orWhere('file_path', $normPath)
                ->with('genres')
                ->first();
            if ($byPath !== null) {
                return self::$movieCache[$cacheKey] = $byPath;
            }
        }

        $trimmed = trim($cleanTitle);
        if ($trimmed === '') {
            return self::$movieCache[$cacheKey] = null;
        }

        $lower = strtolower($trimmed);
        $exactQuery = MediaItem::query()
            ->where(function ($q) use ($lower): void {
                $q->whereRaw('LOWER(title) = ?', [$lower])
                    ->orWhereRaw('LOWER(original_title) = ?', [$lower]);
            })
            ->with('genres');

        if ($year !== null) {
            $exactQuery->orderByRaw('CASE WHEN release_year = ? THEN 0 WHEN release_year BETWEEN ? AND ? THEN 1 ELSE 2 END', [$year, $year - 1, $year + 1]);
        }

        $movie = $exactQuery->first();

        // Only allow partial LIKE matches for sufficiently long titles (>= 5 chars) whose length stays proportional
        if ($movie === null && strlen($trimmed) >= 5) {
            $candidates = MediaItem::where('title', 'like', "%{$trimmed}%")
                ->orWhere('original_title', 'like', "%{$trimmed}%")
                ->with('genres')
                ->limit(8)
                ->get();

            $targetLen = max(1, strlen($norm));
            foreach ($candidates as $cand) {
                $candNorm = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $cand->title));
                if ($candNorm !== '' && (strlen($candNorm) / $targetLen) <= 1.6) {
                    if ($year === null || $cand->release_year === null || abs($cand->release_year - $year) <= 1) {
                        $movie = $cand;
                        break;
                    }
                }
            }
        }

        return self::$movieCache[$cacheKey] = $movie;
    }

    /**
     * Resolve episode title for a TV series from:
     * 1. Local Database cached episode
     * 2. LibraryMasterIndexService
     * 3. Online Metadata (TMDb bilingual season episodes)
     * If title is generic (e.g. "Episode 1") or unavailable, returns null (fallback "as usual").
     */
    public function resolveSeriesEpisodeTitle(
        string $cleanTitle,
        int $seasonNum,
        int $episodeNum,
        ?string $year = null,
        string $titleLanguage = 'english',
        ?string $arabicTitle = null
    ): ?string {
        // 1. Check local DB series & episode
        $dbSeries = $this->resolveCachedSeries($cleanTitle, '');
        if ($dbSeries) {
            $dbEp = $this->resolveCachedEpisode($dbSeries->id, $seasonNum, $episodeNum, '');
            if ($dbEp) {
                if ($titleLanguage === 'arabic' && ! empty($dbEp->clean_episode_title_ar)) {
                    return $dbEp->clean_episode_title_ar;
                }
                if (! empty($dbEp->clean_episode_title) && ! preg_match('/^(?:Episode|الحلقة|Ep|Part)\s*\d+$/i', $dbEp->clean_episode_title)) {
                    return $dbEp->clean_episode_title;
                }
            }
        }

        // 2. Check Master Index
        try {
            $masterIndex = app(LibraryMasterIndexService::class);
            $masterEp = $masterIndex->lookupEpisode($dbSeries?->tmdb_id ?: $cleanTitle, $seasonNum, $episodeNum);
            if ($masterEp) {
                if ($titleLanguage === 'arabic' && ! empty($masterEp['title_ar'])) {
                    return $masterEp['title_ar'];
                }
                if (! empty($masterEp['title']) && ! preg_match('/^(?:Episode|الحلقة|Ep|Part)\s*\d+$/i', $masterEp['title'])) {
                    return $masterEp['title'];
                }
            }
        } catch (\Throwable $e) {
        }

        // 3. Online TMDb lookup (cached per series & season)
        try {
            $tmdbSeries = $this->resolveOnlineSeriesSummary($cleanTitle, $year, $arabicTitle);
            if (! $tmdbSeries || empty($tmdbSeries['id'])) {
                return null;
            }

            $tmdbSeriesId = (int) $tmdbSeries['id'];
            $cacheKeySeason = "{$tmdbSeriesId}_S{$seasonNum}";
            if (! isset(self::$onlineSeasonCache[$cacheKeySeason])) {
                $tmdb = app(TmdbProvider::class);
                $seasonEps = $tmdb->getSeasonEpisodesBilingual($tmdbSeriesId, $seasonNum);
                if (! empty($seasonEps)) {
                    self::$onlineSeasonCache[$cacheKeySeason] = $seasonEps;
                }
            } else {
                $seasonEps = self::$onlineSeasonCache[$cacheKeySeason];
            }

            if (! empty($seasonEps[$episodeNum])) {
                $ep = $seasonEps[$episodeNum];
                if ($titleLanguage === 'arabic') {
                    if (! empty($ep['title_ar']) && ! preg_match('/^(?:Episode|الحلقة|Ep|Part)\s*\d+$/i', $ep['title_ar'])) {
                        return $ep['title_ar'];
                    }
                    if (! empty($ep['title']) && ! preg_match('/^(?:Episode|الحلقة|Ep|Part)\s*\d+$/i', $ep['title'])) {
                        return $ep['title'];
                    }
                } elseif (! empty($ep['title']) && ! preg_match('/^(?:Episode|الحلقة|Ep|Part)\s*\d+$/i', $ep['title'])) {
                    return $ep['title'];
                }
            }
        } catch (\Throwable $e) {
            // Fallback: "do as usual"
        }

        return null;
    }

    /**
     * Resolve online series summary with caching (ID, title, release_year, original_language)
     *
     * @return array<mixed>
     */
    public function resolveOnlineSeriesSummary(string $cleanTitle, ?string $year = null, ?string $arabicTitle = null): ?array
    {
        try {
            $tmdb = app(TmdbProvider::class);
            if (! $tmdb->isConfigured()) {
                return null;
            }

            $cacheKeySeries = strtolower(preg_replace('/[^a-z0-9]/i', '', $cleanTitle)).'_'.($year ?: '');
            if (! array_key_exists($cacheKeySeries, self::$onlineSeriesCache)) {
                $searchYear = $year ? (int) substr($year, 0, 4) : null;
                $results = $tmdb->searchSeries($cleanTitle, $searchYear);
                if (empty($results) && ! empty($arabicTitle)) {
                    $results = $tmdb->searchSeries($arabicTitle, $searchYear);
                }
                self::$onlineSeriesCache[$cacheKeySeries] = ! empty($results[0]) ? $results[0] : null;
            }

            return self::$onlineSeriesCache[$cacheKeySeries];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Multi-tier collection detection delegated to MediaCollectionResolverService:
     * Tier 1: Local Master Index & Database Sibling Stem Match (<0.1ms)
     * Tier 2: Sibling Batch Co-Occurrence Detection (for flat folders e.g. Downloads/)
     * Tier 3: Multi-Source Online Waterfall (TMDb, Wikipedia, OMDb)
     * Tier 4: Directory / Path Analysis & Known Franchise Dictionary
     *
     * @param  array<mixed>  $parsed
     * @param  array<mixed>  $siblingBatch
     */
    public function resolveCollectionName(
        string $filePath,
        array $parsed,
        ?string $explicitColl = null,
        bool $allowOnline = true,
        array $siblingBatch = []
    ): ?string {
        $data = $this->resolveCollectionData($filePath, $parsed, $explicitColl, $allowOnline, $siblingBatch);

        return $data['collection_name'] ?? null;
    }

    /**
     * @param  array<mixed>  $parsed
     * @param  array<mixed>  $siblingBatch
     * @return array<mixed>
     */
    public function resolveCollectionData(
        string $filePath,
        array $parsed,
        ?string $explicitColl = null,
        bool $allowOnline = true,
        array $siblingBatch = []
    ): ?array {
        return $this->collectionResolver->resolveCollection(
            $filePath,
            $parsed,
            $explicitColl,
            $allowOnline,
            $siblingBatch
        );
    }

    public function formatCollectionName(string $name): string
    {
        return $this->collectionResolver->formatCollectionName($name);
    }

    /**
     * Read a naming template from settings, falling back to the default when it is missing or not a string.
     */
    protected function namingTemplateSetting(string $key, string $default): string
    {
        $template = AppSetting::get($key, $default);

        return is_string($template) ? $template : $default;
    }

    /**
     * @param  array<mixed>  $file
     * @param  array<mixed>  $siblingBatchFiles
     * @return array<mixed>
     */
    public function generatePlanItem(
        array $file,
        string $targetRoot,
        ?string $moviePattern = null,
        ?string $seriesPattern = null,
        array $siblingBatchFiles = [],
        string $titleLanguage = 'original'
    ): array {
        $moviePattern = $moviePattern ?: $this->namingTemplateSetting('movie_naming_template', '{Type}/{Genre}/{Collection}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}');
        $seriesPattern = $seriesPattern ?: $this->namingTemplateSetting('series_naming_template', '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}');
        $targetRoot = rtrim(str_replace('\\', '/', $targetRoot), '/');

        $filePath = $file['path'] ?? ($file['filename'] ?? '');
        $parsed = $file['parsed'] ?? $this->parser->parse($filePath);
        $isSeries = ($parsed['type'] ?? 'movie') === 'series';

        $pattern = $isSeries ? $seriesPattern : $moviePattern;
        $typeDir = $isSeries ? 'TV Shows' : 'Movies';

        $langPref = $file['title_language'] ?? ($file['language_preference'] ?? $titleLanguage);
        if ($isSeries) {
            if ($langPref === 'english' && ! empty($parsed['series_title_en'])) {
                $cleanTitle = $this->sanitizePathSegment($parsed['series_title_en']);
            } elseif ($langPref === 'arabic' && ! empty($parsed['series_title_ar'])) {
                $cleanTitle = $this->sanitizePathSegment($parsed['series_title_ar']);
            } else {
                $cleanTitle = $this->sanitizePathSegment($parsed['clean_title'] ?? ($parsed['title'] ?? ($parsed['series_title'] ?? 'Unknown')));
            }
        } else {
            $cleanTitle = $this->sanitizePathSegment($parsed['clean_title'] ?? ($parsed['title'] ?? 'Unknown'));
        }

        $year = ! empty($parsed['year']) ? (string) $parsed['year'] : '';
        $incomingSeriesYear = ($year !== '' && is_numeric(substr($year, 0, 4))) ? (int) substr($year, 0, 4) : null;
        $seasonNum = isset($parsed['season']) ? (int) $parsed['season'] : 1;
        $episodeNum = isset($parsed['episode']) ? (int) $parsed['episode'] : null;

        if ($isSeries && $episodeNum === null) {
            $fn = pathinfo($filePath, PATHINFO_FILENAME);
            if (preg_match('/[sS]\d{1,2}[eE](\d{1,3})/i', $fn, $epM) ||
                preg_match('/\b\d{1,2}x(\d{1,3})\b/i', $fn, $epM) ||
                preg_match('/\b(?:ep|episode|حلقة|ح)\s*(\d{1,3})\b/ui', $fn, $epM) ||
                preg_match('/[._\-\s](\d{1,3})[._\-\s]/', $fn, $epM)) {
                $episodeNum = (int) $epM[1];
            } else {
                $episodeNum = 1;
            }
        } elseif ($episodeNum === null) {
            $episodeNum = 1;
        }
        $epTitle = ! empty($parsed['episode_title']) ? $this->sanitizePathSegment($parsed['episode_title']) : '';
        if (preg_match('/^(?:episode|ep|part|حلقة|ح)\s*\d*$/ui', $epTitle)) {
            $epTitle = '';
        }
        if (! empty($epTitle)) {
            $seriesNamesToCheck = array_filter([
                $cleanTitle,
                $parsed['series_title_en'] ?? null,
                $parsed['series_title_ar'] ?? null,
                $parsed['clean_title'] ?? null,
                $parsed['title'] ?? null,
            ]);

            $stripArticle = fn ($s) => preg_replace('/^(?:al|el|the)/i', '', $s);

            $normEpAlnum = strtolower(preg_replace('/[^a-z0-9]/i', '', $epTitle));
            $rootEpAlnum = $stripArticle($normEpAlnum);
            $normEpAr = trim(preg_replace('/[^\p{Arabic}\p{N}]/u', '', $epTitle));

            foreach ($seriesNamesToCheck as $sName) {
                $normAlnum = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $sName));
                $rootAlnum = $stripArticle($normAlnum);
                if ($normAlnum !== '' && (
                    preg_match('/^'.preg_quote($normAlnum, '/').'(?:ep|episode|part|e)?\d*$/i', $normEpAlnum) ||
                    ($rootAlnum !== '' && $rootEpAlnum !== '' && ($rootEpAlnum === $rootAlnum || preg_match('/^'.preg_quote($rootAlnum, '/').'(?:ep|episode|part|e)?\d*$/i', $rootEpAlnum)))
                )) {
                    $epTitle = '';
                    break;
                }
                $normAr = trim(preg_replace('/[^\p{Arabic}\p{N}]/u', '', (string) $sName));
                if ($normAr !== '' && preg_match('/^'.preg_quote($normAr, '/').'(?:حلقة|ح|جزء)?\d*$/ui', $normEpAr)) {
                    $epTitle = '';
                    break;
                }
            }
        }

        $dbSeries = null;
        $dbEp = null;
        $dbMovie = null;

        if ($isSeries) {
            $dbSeries = $this->resolveCachedSeries($cleanTitle, $filePath);
            if (! $dbSeries && ! empty($parsed['series_title_ar'])) {
                $dbSeries = $this->resolveCachedSeries($parsed['series_title_ar'], $filePath);
            }
            if (! $dbSeries && ! empty($parsed['clean_title']) && $parsed['clean_title'] !== $cleanTitle) {
                $dbSeries = $this->resolveCachedSeries($parsed['clean_title'], $filePath);
            }

            // Strict Arabic Series Structure Preservation
            $normFilePath = str_replace('\\', '/', $filePath);
            $isArabicSeries = false;
            if (stripos($normFilePath, '/Arabic Series/') !== false || stripos($normFilePath, 'Arabic Series') !== false) {
                $isArabicSeries = true;
            } elseif ($dbSeries) {
                $seriesFolder = str_replace('\\', '/', $dbSeries->folder_path ?? '');
                if (stripos($seriesFolder, 'Arabic Series') !== false || ($dbSeries->original_language ?? '') === 'ar' || in_array($dbSeries->origin_country ?? '', ['EG', 'SY'])) {
                    $isArabicSeries = true;
                } elseif (preg_match('/\p{Arabic}/u', $dbSeries->title ?? '') || preg_match('/\p{Arabic}/u', $cleanTitle) || preg_match('/\p{Arabic}/u', $parsed['series_title_ar'] ?? '')) {
                    $isArabicSeries = true;
                }
            } else {
                if (preg_match('/\p{Arabic}/u', $cleanTitle)
                    || preg_match('/\p{Arabic}/u', $parsed['clean_title'] ?? '')
                    || preg_match('/\p{Arabic}/u', $parsed['series_title_ar'] ?? '')
                    || preg_match('/\p{Arabic}/u', $filePath)
                    || preg_match('/\b(مسلسل|رمضان|دراما)\b/ui', $filePath)
                    || (! empty($parsed['series_title_ar']) && preg_match('/\p{Arabic}/u', $parsed['series_title_ar']))
                ) {
                    $isArabicSeries = true;
                }

                // Check online TMDb metadata to prevent false positives for foreign/English series and populate year
                $onlineSeries = $this->resolveOnlineSeriesSummary($cleanTitle, $year, $parsed['series_title_ar'] ?? null);
                if ($onlineSeries) {
                    if (! empty($onlineSeries['original_language'])) {
                        if ($onlineSeries['original_language'] === 'ar' || in_array('EG', $onlineSeries['origin_country'] ?? []) || in_array('SY', $onlineSeries['origin_country'] ?? [])) {
                            $isArabicSeries = true;
                        } else {
                            $isArabicSeries = false;
                        }
                    }
                    if (empty($year) && ! empty($onlineSeries['release_year'])) {
                        $year = (string) $onlineSeries['release_year'];
                    }
                }
            }
            if ($isArabicSeries) {
                $typeDir = 'TV Shows/Arabic Series';
            }
            if ($dbSeries) {
                // Resolve Year for TV Series: "Title (2009 - 2011)" or "Title (2009)"
                $seriesYear = $this->resolveSeriesYearString($dbSeries);
                if (! empty($seriesYear)) {
                    $year = $seriesYear;
                }

                $dbEp = $this->resolveCachedEpisode($dbSeries->id, $seasonNum, $episodeNum, $filePath);
                if ($dbEp && empty($epTitle)) {
                    if ($langPref === 'arabic' && ! empty($dbEp->clean_episode_title_ar)) {
                        $epTitle = $this->sanitizePathSegment($dbEp->clean_episode_title_ar);
                    } elseif ($dbEp->clean_episode_title) {
                        $epTitle = $this->sanitizePathSegment($dbEp->clean_episode_title);
                    }
                }
            }

            // If episode title is still empty, and fetch_episode_titles is enabled (default true):
            if (empty($epTitle) && ($file['fetch_episode_titles'] ?? true)) {
                $resolvedTitle = $this->resolveSeriesEpisodeTitle(
                    $cleanTitle,
                    $seasonNum,
                    $episodeNum,
                    $year,
                    $langPref,
                    $parsed['series_title_ar'] ?? null
                );
                if (! empty($resolvedTitle)) {
                    $epTitle = $this->sanitizePathSegment($resolvedTitle);
                }
            }
        } else {
            $yearInt = ($year !== '' && is_numeric(substr($year, 0, 4))) ? (int) substr($year, 0, 4) : null;
            $dbMovie = $this->resolveCachedMovie($cleanTitle, $filePath, $yearInt);
            if ($dbMovie && empty($year) && $dbMovie->release_year) {
                $year = (string) $dbMovie->release_year;
            }
        }

        $yearIntForMeta = ($year !== '' && is_numeric(substr($year, 0, 4))) ? (int) substr($year, 0, 4) : null;
        $resolver = app(OrganizerMetadataResolverService::class);
        $resolvedMeta = $resolver->resolve(
            $isSeries ? 'series' : 'movie',
            $cleanTitle,
            $yearIntForMeta,
            $filePath,
            $dbMovie,
            $dbSeries,
            [
                'genres' => $file['genres'] ?? [],
                'original_language' => $parsed['original_language'] ?? ($file['original_language'] ?? null),
                'origin_country' => $parsed['origin_country'] ?? ($file['origin_country'] ?? null),
                'original_title' => $parsed['original_title'] ?? ($file['original_title'] ?? null),
                'tmdb_id' => $file['tmdb_id'] ?? ($parsed['tmdb_id'] ?? null),
                'imdb_id' => $file['imdb_id'] ?? ($parsed['imdb_id'] ?? null),
                'collection_name' => $file['collection_name'] ?? null,
                'collection_id' => $file['collection_id'] ?? null,
                'collection_poster' => $file['collection_poster'] ?? null,
            ],
            true
        );

        if ($year === '' && ! empty($resolvedMeta['release_year'])) {
            $year = (string) $resolvedMeta['release_year'];
        }
        $effectiveMaxSeriesYear = null;
        if ($isSeries) {
            $range = app(SeriesFolderEvolutionService::class)->resolveEffectiveYearRange(
                $dbSeries,
                $incomingSeriesYear,
                isset($resolvedMeta['end_year']) && is_numeric($resolvedMeta['end_year']) ? (int) $resolvedMeta['end_year'] : null
            );
            if ($range['label'] !== '') {
                $year = $range['label'];
            }
            $effectiveMaxSeriesYear = $range['max_year'];
        }
        if (! empty($resolvedMeta['tmdb_id']) && empty($parsed['tmdb_id'])) {
            $parsed['tmdb_id'] = (int) $resolvedMeta['tmdb_id'];
        }
        if (! empty($resolvedMeta['original_language']) && empty($parsed['original_language'])) {
            $parsed['original_language'] = $resolvedMeta['original_language'];
        }
        if (! empty($resolvedMeta['origin_country']) && empty($parsed['origin_country'])) {
            $parsed['origin_country'] = $resolvedMeta['origin_country'];
        }
        if (! empty($resolvedMeta['original_title']) && empty($parsed['original_title'])) {
            $parsed['original_title'] = $resolvedMeta['original_title'];
        }
        if (! empty($resolvedMeta['parent_folder_genre'])) {
            $parsed['parent_folder_genre'] = $resolvedMeta['parent_folder_genre'];
        }
        if (! empty($resolvedMeta['metadata_source'])) {
            $parsed['metadata_source'] = $resolvedMeta['metadata_source'];
        }

        // Fast resolution detection:
        // 1. Filename parser
        // 2. Database episode/movie resolution (instant <0.1ms)
        // 3. Probing fallback if file exists on disk
        $resTag = $parsed['resolution'] ?? null;
        if (empty($resTag)) {
            if ($isSeries && $dbEp && ! empty($dbEp->resolution)) {
                $resTag = $dbEp->resolution;
                $parsed['resolution'] = $dbEp->resolution;
            } elseif (! $isSeries && $dbMovie && ! empty($dbMovie->resolution)) {
                $resTag = $dbMovie->resolution;
                $parsed['resolution'] = $dbMovie->resolution;
            } elseif (file_exists($filePath)) {
                $probed = Cache::remember('organizer_probe_res_'.md5($filePath), 86400, function () use ($filePath) {
                    return app(FilesystemScannerService::class)->probeResolution($filePath);
                });
                if ($probed) {
                    $resTag = $probed;
                    $parsed['resolution'] = $probed;
                }
            }
        }

        // For movies without resolution anywhere, preserve 1080p fallback. For series, leave empty if unknown.
        if (! $isSeries && empty($resTag)) {
            $resTag = '1080p FHD';
        }

        $firstChar = mb_strtoupper(mb_substr($cleanTitle, 0, 1));
        $firstLetter = preg_match('/^[A-Z0-9]$/i', $firstChar) ? $firstChar : '#';

        // Multi-tier Collection Resolution (Movies only) - reuse resolved collection when available
        $collName = ! $isSeries ? ($resolvedMeta['collection_name'] ?? null) : null;
        $collData = null;
        if (! $isSeries) {
            if (! empty($collName)) {
                $collName = $this->formatCollectionName($collName);
                $collData = [
                    'collection_name' => $collName,
                    'collection_id' => $resolvedMeta['collection_id'] ?? null,
                    'collection_poster' => $resolvedMeta['collection_poster'] ?? null,
                ];
            } else {
                $collData = $this->resolveCollectionData($filePath, $parsed, $file['collection_name'] ?? null, true, $siblingBatchFiles);
                $collName = $collData['collection_name'] ?? null;
            }
        }
        if ($collName) {
            $parsed['collection_name'] = $collName;
            $file['collection_name'] = $collName;
            $file['collection_id'] = $collData['collection_id'] ?? null;
            $file['collection_poster'] = $collData['collection_poster'] ?? null;
        }

        // Resolve genres via Hybrid Metadata + Weighted Classifier for {Genre} and {Genres} tokens
        $genresList = ! empty($resolvedMeta['genres']) ? $resolvedMeta['genres'] : ($file['genres'] ?? []);
        if (empty($genresList)) {
            if ($isSeries && $dbSeries && $dbSeries->genres->isNotEmpty()) {
                $genresList = $dbSeries->genres->pluck('name_en')->toArray();
            } elseif (! $isSeries && $dbMovie && $dbMovie->genres->isNotEmpty()) {
                $genresList = $dbMovie->genres->pluck('name_en')->toArray();
            }
        }

        $classifier = app(ZeroKeyGenreClassifierService::class);
        $classification = $classifier->classify($cleanTitle, $collName, $genresList, $parsed);
        $primaryGenre = $this->sanitizePathSegment($classification['primary']);
        $joinedGenres = ! empty($classification['all'])
            ? $this->sanitizePathSegment(implode(' & ', array_slice($classification['all'], 0, 2)))
            : $primaryGenre;
        $cleanRes = $this->cleanResolutionTag($resTag);

        $tokens = [
            '{Type}' => $typeDir,
            '{Title}' => $cleanTitle,
            '{Year}' => $year,
            '{Collection}' => $collName ? $this->sanitizePathSegment($collName) : '',
            '{Genre}' => $primaryGenre,
            '{Genres}' => $joinedGenres,
            '{Resolution}' => $resTag ? $this->sanitizePathSegment($resTag) : '',
            '{CleanResolution}' => $cleanRes,
            '{ResolutionClean}' => $cleanRes,
            '{Codec}' => $this->sanitizePathSegment(($parsed['codec'] ?? '') ?: 'x264'),
            '{Source}' => $this->sanitizePathSegment($parsed['source'] ?? ''),
            '{Edition}' => $this->sanitizePathSegment($parsed['edition'] ?? ''),
            '{Group}' => $this->sanitizePathSegment($parsed['group'] ?? 'MEDIA'),
            '{FirstLetter}' => $firstLetter,
            '{Season}' => (string) $seasonNum,
            '{Episode}' => (! empty($parsed['episode_end']) && (int) $parsed['episode_end'] > $episodeNum) ? "{$episodeNum}-{$parsed['episode_end']}" : (string) $episodeNum,
            '{Season:02}' => sprintf('%02d', $seasonNum),
            '{Episode:02}' => (! empty($parsed['episode_end']) && (int) $parsed['episode_end'] > $episodeNum) ? sprintf('%02d-E%02d', $episodeNum, (int) $parsed['episode_end']) : sprintf('%02d', $episodeNum),
            '{EpisodeTitle}' => $epTitle,
            '{ext}' => strtolower(pathinfo($filePath, PATHINFO_EXTENSION) ?: ($parsed['extension'] ?? 'mkv')),
        ];

        $relPath = $pattern;
        if (empty($epTitle) || ! empty($file['omit_episode_title'])) {
            $relPath = str_replace([' - {EpisodeTitle}', ' - {EpisodeTitle} ', '{EpisodeTitle}'], '', $relPath);
        }
        // If movie has no collection, cleanly unwrap collection directory segment
        if (empty($collName)) {
            $relPath = str_replace(['/Collections/{Collection}', 'Collections/{Collection}/', 'Collections/{Collection}', '/{Collection}', '{Collection}/', '{Collection}'], '', $relPath);
        }
        // If year is empty, cleanly unwrap year segments to prevent empty () or trailing spaces
        if (empty($year)) {
            $relPath = str_replace([' ({Year})', '({Year})', ' [{Year}]', '[{Year}]', '{Year}'], '', $relPath);
        }
        // If clean resolution is empty, cleanly unwrap resolution segments to prevent empty []
        if (empty($cleanRes)) {
            $relPath = str_replace([' [{CleanResolution}]', '[{CleanResolution}]', ' [{ResolutionClean}]', '[{ResolutionClean}]', ' [{Resolution}]', '[{Resolution}]'], '', $relPath);
        }
        $relPath = str_replace(array_keys($tokens), array_values($tokens), $relPath);

        // Clean double slashes, unknown years, or empty brackets/dangling delimiters
        $relPath = preg_replace('#/+#', '/', $relPath);
        $relPath = preg_replace('/\s+-\s*\[/', ' [', $relPath);
        $relPath = preg_replace('/\s+-\s*\./', '.', $relPath);
        $relPath = str_replace(['(Unknown Year)', '[Unknown Year]', 'Unknown Year', '()', '[]', '( )', '[ ]', ' - .', ' .'], ['', '', '', '', '', '', '', '.', '.'], $relPath);
        $relPath = preg_replace('/\s+\//', '/', $relPath);
        $relPath = preg_replace('/\s+/', ' ', $relPath);
        $relPath = trim($relPath, '/');

        // Sanitize each directory level in relPath
        $segments = explode('/', $relPath);
        $cleanSegments = [];
        foreach ($segments as $idx => $segment) {
            if ($idx === count($segments) - 1) {
                $ext = pathinfo($segment, PATHINFO_EXTENSION);
                $base = pathinfo($segment, PATHINFO_FILENAME);
                $cleanSegments[] = $this->sanitizePathSegment($base).($ext ? ".{$ext}" : '');
            } else {
                $cleanSegments[] = $this->sanitizePathSegment($segment);
            }
        }
        $cleanRelPath = implode('/', $cleanSegments);

        $destination = "{$targetRoot}/{$cleanRelPath}";
        $source = str_replace('\\', '/', $filePath);

        // Collision avoidance: ensure no two files in the same plan share identical destination
        $normDest = strtolower(str_replace('\\', '/', $destination));
        if (isset($this->claimedDestinations[$normDest])) {
            $destDir = pathinfo($destination, PATHINFO_DIRNAME);
            $destBase = pathinfo($destination, PATHINFO_FILENAME);
            $destExt = pathinfo($destination, PATHINFO_EXTENSION);
            $counter = 2;
            do {
                $candidate = "{$destDir}/{$destBase} ({$counter})".($destExt ? ".{$destExt}" : '');
                $normCand = strtolower(str_replace('\\', '/', $candidate));
                $counter++;
            } while (isset($this->claimedDestinations[$normCand]));
            $destination = $candidate;
            $normDest = $normCand;
        }
        $this->claimedDestinations[$normDest] = true;

        $exists = File::exists($destination);
        $isIdentical = strtolower(trim($source)) === strtolower(trim($destination));

        $status = 'ready';
        if ($isIdentical) {
            $status = 'identical';
        } elseif ($exists) {
            $status = 'collision_exists';
        }

        $seriesMigration = null;
        if ($isSeries) {
            $evolutionService = app(SeriesFolderEvolutionService::class);
            $targetSeriesRoot = $evolutionService->extractSeriesRootFromDestination($destination);
            if ($targetSeriesRoot !== null) {
                $seriesMigration = $evolutionService->detectMigration($cleanTitle, $targetSeriesRoot, $dbSeries, $effectiveMaxSeriesYear);
            }
        }

        $item = [
            'id' => uniqid('plan_'),
            'source_path' => $source,
            'destination_path' => $destination,
            'filename' => $file['filename'] ?? basename($filePath),
            'clean_title' => $cleanTitle,
            'series_folder_migration' => $seriesMigration,
            'collection_name' => $collName ?: null,
            'collection_id' => $collData['collection_id'] ?? null,
            'collection_poster' => $collData['collection_poster'] ?? null,
            'genre' => $primaryGenre,
            'genres' => $classification['all'],
            'genre_candidates' => $classification['genre_candidates'],
            'classification_source' => $classification['source'],
            'classification_confidence' => $classification['confidence'],
            'needs_review' => $classification['needs_review'],
            'classification_reason' => $classification['reason'],
            'tmdb_id' => $resolvedMeta['tmdb_id'] ?? null,
            'imdb_id' => $resolvedMeta['imdb_id'] ?? null,
            'poster_path' => $resolvedMeta['poster_path'] ?? null,
            'type' => $parsed['type'] ?? ($isSeries ? 'series' : 'movie'),
            'year' => $year ?: ($parsed['year'] ?? null),
            'season' => $isSeries ? $seasonNum : null,
            'episode' => $isSeries ? $episodeNum : null,
            'episode_title' => $epTitle,
            'resolution' => $cleanRes ?: ($parsed['resolution'] ?? null),
            'size_bytes' => $file['size_bytes'] ?? 0,
            'size_formatted' => $file['size_formatted'] ?? '',
            'status' => $status,
            'selected' => $status === 'ready',
            'subtitles' => [],
        ];

        // Subtitle mapping with language preserving and standardization (.ar.srt / .en.srt)
        if (! empty($file['subtitles'])) {
            $destDir = pathinfo($destination, PATHINFO_DIRNAME);
            $destBase = pathinfo($destination, PATHINFO_FILENAME);

            foreach ($file['subtitles'] as $sub) {
                $subPath = $sub['path'] ?? '';
                $subExt = strtolower($sub['extension'] ?? (pathinfo($subPath, PATHINFO_EXTENSION) ?: 'srt'));
                $lang = $sub['language'] ?? 'und';

                // Robust language detection from filename or tags
                $subFilenameLower = strtolower(basename($subPath));
                if ($lang === 'und' || empty($lang)) {
                    if (preg_match('/(\.ar|\barabic\b|\bara\b|_ar\.)/i', $subFilenameLower)) {
                        $lang = 'ar';
                    } elseif (preg_match('/(\.en|\benglish\b|\beng\b|_en\.)/i', $subFilenameLower)) {
                        $lang = 'en';
                    } elseif (! empty($subPath) && File::exists($subPath)) {
                        $det = app(SubtitleLanguageDetectorService::class)->detectLanguage($subPath, basename($subPath));
                        if ($det['language'] !== 'und') {
                            $lang = $det['language'];
                        }
                    }
                }

                $langSuffix = in_array($lang, ['ar', 'en', 'fr', 'es', 'de']) ? ".{$lang}" : '';

                $subDest = "{$destDir}/{$destBase}{$langSuffix}.{$subExt}";
                $subSource = str_replace('\\', '/', $subPath);

                $item['subtitles'][] = [
                    'source' => $subSource,
                    'destination' => $subDest,
                    'language' => $lang,
                    'exists' => File::exists($subDest),
                ];
            }
        }

        return $item;
    }

    /**
     * Initialize Stateful Batch Plan Generation (Zero 30s-timeout risk)
     */
    /**
     * Get real-time status of the background plan generation job.
     *
     * @return array<mixed>
     */
    public function getPlanJobStatus(): array
    {
        return Cache::get(self::PLAN_CACHE_KEY, [
            'status' => 'idle',
            'progress_percent' => 0,
            'total_files' => 0,
            'processed_count' => 0,
            'current_file' => null,
            'current_action' => 'Idle',
            'logs' => [],
            'plan_items' => [],
            'started_at' => null,
            'updated_at' => null,
        ]);
    }

    /**
     * Start background plan generation job (Mirroring Virtual Library Scanner).
     *
     * @param  array<mixed>  $options
     * @return array<mixed>
     */
    public function startPlanJob(
        string $sourcePath,
        string $targetRoot,
        ?string $moviePattern = null,
        ?string $seriesPattern = null,
        string $sourceMode = 'folder',
        bool $recursive = true,
        array $options = []
    ): array {
        $files = $options['files'] ?? null;
        if ($files === null) {
            if ($sourceMode === 'virtual') {
                $movies = MediaItem::with(['subtitles', 'genres:id,name_en'])->get()->map(function ($m) {
                    return [
                        'path' => $m->file_path,
                        'filename' => basename($m->file_path),
                        'size_bytes' => $m->file_size_bytes,
                        'size_formatted' => $m->file_size_bytes ? ByteFormatter::format($m->file_size_bytes) : '1.4 GB',
                        'collection_name' => $m->collection_name,
                        'genres' => $m->genres->pluck('name_en')->values()->all(),
                        'tmdb_id' => $m->tmdb_id,
                        'imdb_id' => $m->imdb_id,
                        'parsed' => [
                            'type' => 'movie',
                            'title' => $m->title,
                            'original_title' => $m->original_title,
                            'original_language' => $m->original_language,
                            'origin_country' => $m->origin_country,
                            'clean_title' => $m->title,
                            'year' => $m->release_year,
                            'resolution' => $m->resolution ?? '1080p',
                            'codec' => $m->video_codec ?? 'HEVC',
                            'collection_name' => $m->collection_name,
                        ],
                        'subtitles' => $m->subtitles->map(fn ($s) => ['path' => $s->file_path, 'language' => $s->language])->toArray(),
                    ];
                });

                $episodes = Episode::with(['season.series.genres:id,name_en', 'subtitles'])->get()->map(function ($ep) {
                    $series = $ep->season?->series;

                    return [
                        'path' => $ep->file_path,
                        'filename' => basename($ep->file_path),
                        'size_bytes' => $ep->file_size_bytes,
                        'size_formatted' => $ep->file_size_bytes ? ByteFormatter::format($ep->file_size_bytes, 1) : '450 MB',
                        'genres' => $series ? $series->genres->pluck('name_en')->values()->all() : [],
                        'tmdb_id' => $series?->tmdb_id,
                        'imdb_id' => $series?->imdb_id,
                        'parsed' => [
                            'type' => 'series',
                            'series_title' => $series->title ?? 'TV Show',
                            'original_title' => $series?->original_title,
                            'original_language' => $series?->original_language,
                            'origin_country' => $series?->origin_country,
                            'season' => $ep->season->season_number ?? 1,
                            'episode' => $ep->episode_number,
                            'resolution' => $ep->resolution ?? '1080p',
                            'codec' => $ep->video_codec ?? 'HEVC',
                        ],
                        'subtitles' => $ep->subtitles->map(fn ($s) => ['path' => $s->file_path, 'language' => $s->language])->toArray(),
                    ];
                });

                $files = $movies->concat($episodes)->values()->filter(fn ($f) => ! empty($f['path']) && file_exists($f['path']))->values()->toArray();
            } else {
                $scanner = app(FilesystemScannerService::class);
                $files = $scanner->scanDirectory($sourcePath, $recursive);
            }
        }

        $total = count($files);

        if ($total === 0) {
            $state = [
                'status' => 'idle',
                'progress_percent' => 0,
                'total_files' => 0,
                'processed_count' => 0,
                'current_file' => null,
                'current_action' => 'No media files found in specified source.',
                'logs' => [
                    [
                        'time' => now()->format('H:i:s'),
                        'level' => 'error',
                        'message' => "No media files found in {$sourcePath}.",
                    ],
                ],
                'plan_items' => [],
                'started_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ];
            Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));

            return [
                'success' => false,
                'message' => 'No media files found in the specified source.',
                'status' => $state,
            ];
        }

        $sourceLabel = $sourceMode === 'virtual' ? 'Virtual Library' : basename($sourcePath);

        $state = [
            'status' => 'generating',
            'progress_percent' => 0,
            'total_files' => $total,
            'processed_count' => 0,
            'current_file' => null,
            'current_action' => "Found {$total} media files. Starting organization analysis...",
            'source_path' => $sourcePath,
            'target_root' => $targetRoot,
            'movie_pattern' => $moviePattern,
            'series_pattern' => $seriesPattern,
            'title_language' => $options['title_language'] ?? 'original',
            'fetch_episode_titles' => $options['fetch_episode_titles'] ?? true,
            'pending_queue' => $files,
            'plan_items' => [],
            'logs' => [
                [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => "Discovered {$total} media files in [{$sourceLabel}]. Background organization job started.",
                ],
            ],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));

        return [
            'success' => true,
            'is_active' => true,
            'status' => $state,
            'total_files' => $total,
        ];
    }

    /**
     * Backward-compatibility alias for initPlanGeneration.
     *
     * @param  array<mixed>  $options
     * @return array<mixed>
     */
    public function initPlanGeneration(string $sourcePath, string $targetRoot, ?string $moviePattern = null, ?string $seriesPattern = null, bool $recursive = true, array $options = []): array
    {
        $res = $this->startPlanJob($sourcePath, $targetRoot, $moviePattern, $seriesPattern, 'folder', $recursive, $options);
        $res['is_active'] = ($res['status']['status'] ?? '') === 'generating';
        $res['total_files'] = $res['total_files'] ?? ($res['status']['total_files'] ?? 0);

        return $res;
    }

    /**
     * Process next batch of the background plan job (Matches Virtual Scanner Worker).
     *
     * @return array<mixed>
     */
    public function processPlanJobBatch(int $batchSize = 15): array
    {
        // One batch at a time: the background worker and an open tab may both ask.
        $lock = Cache::lock(self::PLAN_CACHE_KEY.':batch_lock', 900);
        if (! $lock->get()) {
            $status = $this->getPlanJobStatus();

            return [
                'success' => true,
                'busy' => true,
                'has_more' => true,
                'status' => $status,
                'plan' => [],
                'total_files' => $status['total_files'] ?? 0,
                'processed_count' => $status['processed_count'] ?? 0,
                'progress_percent' => $status['progress_percent'] ?? 0,
                'is_completed' => false,
            ];
        }

        try {
            return $this->runPlanJobBatch($batchSize);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function runPlanJobBatch(int $batchSize): array
    {
        $state = Cache::get(self::PLAN_CACHE_KEY);

        if (! $state) {
            return [
                'success' => true,
                'has_more' => false,
                'status' => $this->getPlanJobStatus(),
                'plan' => [],
                'total_files' => 0,
                'processed_count' => 0,
                'progress_percent' => 0,
                'is_completed' => false,
            ];
        }

        if (($state['status'] ?? '') === 'paused') {
            return [
                'success' => true,
                'has_more' => true,
                'status' => $state,
                'plan' => $state['plan_items'] ?? [],
                'total_files' => (int) ($state['total_files'] ?? 0),
                'processed_count' => (int) ($state['processed_count'] ?? 0),
                'progress_percent' => $state['progress_percent'] ?? 0,
                'is_completed' => false,
            ];
        }

        if (($state['status'] ?? '') === 'cancelled') {
            return [
                'success' => true,
                'has_more' => false,
                'status' => $state,
                'plan' => $state['plan_items'] ?? [],
                'total_files' => (int) ($state['total_files'] ?? 0),
                'processed_count' => (int) ($state['processed_count'] ?? 0),
                'progress_percent' => $state['progress_percent'] ?? 0,
                'is_completed' => false,
            ];
        }

        if (($state['status'] ?? '') !== 'generating' || empty($state['pending_queue'])) {
            if (($state['status'] ?? '') === 'generating') {
                $state['status'] = 'completed';
                $state['progress_percent'] = 100;
                $state['current_action'] = 'Organization plan completed successfully.';
                Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));
            }

            return [
                'success' => true,
                'has_more' => false,
                'status' => $state ?: $this->getPlanJobStatus(),
            ];
        }

        $queue = $state['pending_queue'];
        $batch = array_splice($queue, 0, $batchSize);
        $state['pending_queue'] = $queue;

        $targetRoot = $state['target_root'];
        $moviePattern = $state['movie_pattern'];
        $seriesPattern = $state['series_pattern'];
        $titleLanguage = $state['title_language'] ?? 'original';

        foreach ($batch as $file) {
            $file['fetch_episode_titles'] = $state['fetch_episode_titles'] ?? true;
            $filename = $file['filename'] ?? basename($file['path'] ?? '');
            $state['current_file'] = $filename;
            $state['current_action'] = "Analyzing {$filename}...";

            try {
                $item = $this->generatePlanItem($file, $targetRoot, $moviePattern, $seriesPattern, [], $titleLanguage);
                $state['plan_items'][] = $item;
                $state['processed_count']++;

                $destRel = basename(dirname($item['destination_path'])).'/'.basename($item['destination_path']);
                $state['logs'][] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'success',
                    'message' => "Mapped: {$item['clean_title']} ({$item['year']}) [{$item['resolution']}] -> {$destRel}",
                ];
            } catch (\Throwable $e) {
                $state['processed_count']++;
                $state['logs'][] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'error',
                    'message' => "Error analyzing {$filename}: ".$e->getMessage(),
                ];
            }
        }

        $total = max(1, (int) $state['total_files']);
        $processed = (int) $state['processed_count'];
        $state['progress_percent'] = min(100, (int) round(($processed / $total) * 100));

        if (count($state['logs']) > 150) {
            $state['logs'] = array_slice($state['logs'], -150);
        }

        $isDone = empty($state['pending_queue']) || $processed >= $total;
        if ($isDone) {
            $state['status'] = 'completed';
            $state['progress_percent'] = 100;
            $state['current_action'] = "Plan generated successfully for {$total} media files.";
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'info',
                'message' => "Finished generating organization plan for all {$total} files.",
            ];
        }

        $state['updated_at'] = now()->toDateTimeString();

        $latestInCache = Cache::get(self::PLAN_CACHE_KEY);
        if ($latestInCache && ($latestInCache['status'] === 'paused')) {
            $state['status'] = 'paused';
        } elseif ($latestInCache && ($latestInCache['status'] === 'cancelled')) {
            $state['status'] = 'cancelled';
            $state['pending_queue'] = [];
            $isDone = true;
        }

        Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));

        return [
            'success' => true,
            'has_more' => ! $isDone,
            'status' => $state,
            'plan' => $state['plan_items'] ?? [],
            'total_files' => $total,
            'processed_count' => $processed,
            'progress_percent' => $state['progress_percent'],
            'is_completed' => $isDone,
        ];
    }

    /**
     * Backward-compatibility alias for processPlanBatch.
     *
     * @return array<mixed>
     */
    public function processPlanBatch(int $batchSize = 25): array
    {
        return $this->processPlanJobBatch($batchSize);
    }

    /**
     * @return array<mixed>
     */
    public function getPlanGenerationStatus(): array
    {
        return $this->getPlanJobStatus();
    }

    /**
     * @return array<mixed>
     */
    public function cancelPlanGeneration(): array
    {
        return $this->cancelPlanJob();
    }

    /**
     * @return array<mixed>
     */
    public function pausePlanJob(): array
    {
        $state = Cache::get(self::PLAN_CACHE_KEY);
        if ($state) {
            $state['status'] = 'paused';
            $state['current_action'] = 'Job paused by user.';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'info',
                'message' => 'Organization analysis paused.',
            ];
            Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));
        }

        return ['success' => true, 'status' => $state ?: $this->getPlanJobStatus()];
    }

    /**
     * @return array<mixed>
     */
    public function resumePlanJob(): array
    {
        $state = Cache::get(self::PLAN_CACHE_KEY);
        if ($state) {
            $state['status'] = 'generating';
            $state['current_action'] = 'Resuming organization analysis...';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'info',
                'message' => 'Organization analysis resumed.',
            ];
            Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));
        }

        return ['success' => true, 'status' => $state ?: $this->getPlanJobStatus()];
    }

    /**
     * @return array<mixed>
     */
    public function cancelPlanJob(): array
    {
        $state = Cache::get(self::PLAN_CACHE_KEY);
        if ($state) {
            $state['status'] = 'cancelled';
            $state['current_action'] = 'Job cancelled by user.';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'info',
                'message' => 'Organization analysis cancelled.',
            ];
            Cache::put(self::PLAN_CACHE_KEY, $state, now()->addHours(6));
        }

        return ['success' => true, 'status' => $state ?: $this->getPlanJobStatus(), 'cancelled' => true];
    }

    public function cleanResolutionTag(?string $raw): string
    {
        if (empty($raw)) {
            return '';
        }
        $r = strtolower(trim($raw));
        if (str_contains($r, '4k') || str_contains($r, '2160') || str_contains($r, 'uhd')) {
            return '4K';
        }
        if (str_contains($r, '1440') || str_contains($r, '2k')) {
            return '1440p';
        }
        if (str_contains($r, '1080') || str_contains($r, 'fhd')) {
            return '1080p';
        }
        if (str_contains($r, '720') || str_contains($r, 'hd')) {
            return '720p';
        }
        if (str_contains($r, '576')) {
            return '576p';
        }
        if (str_contains($r, '540')) {
            return '540p';
        }
        if (str_contains($r, '480') || str_contains($r, 'sd')) {
            return '480p';
        }
        if (str_contains($r, '360')) {
            return '360p';
        }
        if (str_contains($r, '240')) {
            return '240p';
        }

        return $raw === '1080p FHD' ? '1080p' : $raw;
    }

    public function sanitizePathSegment(string $name): string
    {
        // Replace colons with hyphen separator
        $name = str_replace(':', ' - ', $name);

        // Strip illegal filesystem characters
        $name = str_replace(['<', '>', '"', '/', '\\', '|', '?', '*'], '', $name);

        // Collapse multiple spaces
        $name = preg_replace('/\s+/', ' ', $name);

        // Windows prohibits trailing dots and spaces in directory and file names
        $name = trim($name, " .\t\n\r\0\x0B");

        return $name ?: 'Unknown';
    }

    /**
     * Initialize Batch Execution (Stateful Queue like MediaScanner)
     *
     * @param  array<mixed>  $plan
     * @return array<mixed>
     */
    public function initExecution(
        array $plan,
        string $mode = 'move',
        bool $cleanupEmptyFolders = true,
        string $conflictStrategy = 'rename'
    ): array {
        $selected = array_values(array_filter($plan, function ($item) {
            return ! empty($item['selected']) && ($item['status'] ?? 'ready') !== 'identical';
        }));

        if (! in_array($conflictStrategy, ['skip', 'rename', 'overwrite', 'keep_higher_quality'], true)) {
            $conflictStrategy = 'rename';
        }

        // Sanitize destination paths and validate against directory traversal
        foreach ($selected as &$item) {
            if (! empty($item['destination_path'])) {
                $cleanDest = str_replace('\\', '/', $item['destination_path']);
                $cleanDest = preg_replace('#/\.{1,2}/#', '/', $cleanDest);
                $cleanDest = preg_replace('#/\.{1,2}$#', '', $cleanDest);
                $item['destination_path'] = $cleanDest;
            }
            if (! empty($item['subtitles']) && is_array($item['subtitles'])) {
                foreach ($item['subtitles'] as &$sub) {
                    if (! empty($sub['destination'])) {
                        $cleanSub = str_replace('\\', '/', $sub['destination']);
                        $cleanSub = preg_replace('#/\.{1,2}/#', '/', $cleanSub);
                        $cleanSub = preg_replace('#/\.{1,2}$#', '', $cleanSub);
                        $sub['destination'] = $cleanSub;
                    }
                }
                unset($sub);
            }
        }
        unset($item);

        $totalBytes = array_sum(array_column($selected, 'size_bytes'));
        $runId = 'run_'.now()->format('Ymd_His').'_'.substr(uniqid(), -6);

        $state = [
            'run_id' => $runId,
            'is_active' => count($selected) > 0,
            'is_completed' => count($selected) === 0,
            'is_cancelled' => false,
            'mode' => $mode,
            'conflict_strategy' => $conflictStrategy,
            'cleanup_empty_folders' => $cleanupEmptyFolders,
            'total_items' => count($selected),
            'total_bytes' => $totalBytes,
            'total_bytes_formatted' => ByteFormatter::format((int) $totalBytes),
            'processed_count' => 0,
            'successful_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
            'cleaned_folders_count' => 0,
            'current_file' => '',
            'current_destination' => '',
            'current_action' => count($selected) > 0 ? "Preparing {$mode} queue..." : 'No items selected.',
            'progress_percent' => 0,
            'started_at' => date('Y-m-d H:i:s'),
            'logs' => [
                [
                    'time' => date('H:i:s'),
                    'type' => 'info',
                    'message' => "Initialized {$mode} queue with ".count($selected).' files ('.ByteFormatter::format((int) $totalBytes).") [conflict={$conflictStrategy}]".($cleanupEmptyFolders ? ' [Auto-Cleanup Enabled]' : ''),
                ],
            ],
            'queue' => $selected,
            'source_dirs_to_clean' => [],
            'migrated_series_folders' => [],
            'recorded_migrations' => [],
            'recorded_items' => [],
            'errors' => [],
            'completed_items' => [],
        ];

        Cache::put(self::CACHE_KEY, $state, now()->addHours(2));

        return $state;
    }

    /**
     * Process next batch of items (Non-blocking SSE / Ajax loop).
     *
     * Only one batch runs at a time: a second tab or the scheduled watcher asking concurrently gets the
     * current status back instead of moving the same files twice.
     *
     * @return array<mixed>
     */
    public function processNextBatch(int $batchSize = 1): array
    {
        $lock = Cache::lock(self::CACHE_KEY.':batch_lock', 900);
        if (! $lock->get()) {
            return [
                'has_more' => true,
                'busy' => true,
                'status' => Cache::get(self::CACHE_KEY) ?: $this->getExecutionStatus(),
            ];
        }

        try {
            return $this->runNextExecutionBatch($batchSize);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function runNextExecutionBatch(int $batchSize): array
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        ignore_user_abort(true);

        $state = Cache::get(self::CACHE_KEY);

        if (! $state || ! empty($state['is_cancelled'])) {
            return [
                'has_more' => false,
                'status' => $state ?: $this->getExecutionStatus(),
            ];
        }

        if (! empty($state['is_paused'])) {
            return [
                'has_more' => true,
                'status' => $state,
            ];
        }

        if (empty($state['is_active']) || empty($state['queue'])) {
            $state['is_active'] = false;
            $state['is_completed'] = true;
            $state['progress_percent'] = 100;
            $state['current_action'] = 'All operations completed!';
            Cache::put(self::CACHE_KEY, $state, now()->addHours(2));

            return [
                'has_more' => false,
                'status' => $state,
            ];
        }

        $queue = $state['queue'];
        $batch = array_splice($queue, 0, $batchSize);
        $mode = $state['mode'] ?? 'move';
        $conflictStrategy = (string) ($state['conflict_strategy'] ?? 'rename');
        $evolutionService = app(SeriesFolderEvolutionService::class);

        foreach ($batch as $item) {
            $source = $item['source_path'];
            $dest = $item['destination_path'];
            $filename = $item['filename'] ?? basename($source);

            $state['current_file'] = $filename;
            $state['current_destination'] = $dest;
            $state['current_action'] = ucfirst($mode)."ing {$filename}...";

            try {
                // Evolve main Series year-range folder atomically before moving new season episodes
                if ($mode === 'move' && ! empty($item['series_folder_migration']) && is_array($item['series_folder_migration'])) {
                    $mig = $item['series_folder_migration'];
                    $oldFolder = (string) ($mig['old_folder'] ?? '');
                    $newFolder = (string) ($mig['new_folder'] ?? '');
                    $migKey = strtolower($oldFolder.'->'.$newFolder);
                    if ($oldFolder !== '' && $newFolder !== '' && ! in_array($migKey, $state['migrated_series_folders'] ?? [], true)) {
                        $migResult = $evolutionService->evolveSeriesFolder(
                            $oldFolder,
                            $newFolder,
                            isset($mig['series_id']) && is_numeric($mig['series_id']) ? (int) $mig['series_id'] : null,
                            isset($mig['new_end_year']) && is_numeric($mig['new_end_year']) ? (int) $mig['new_end_year'] : null
                        );
                        $state['migrated_series_folders'][] = $migKey;
                        $state['recorded_migrations'][] = $migResult;
                        self::resetStaticCaches();
                        $state['logs'][] = [
                            'time' => date('H:i:s'),
                            'type' => 'info',
                            'message' => '[SERIES EVOLUTION] '.basename($oldFolder).' -> '.basename($newFolder)." (relinked {$migResult['episodes_updated']} episodes, {$migResult['subtitles_updated']} subtitles).",
                        ];
                    }
                }

                // If source doesn't exist, check if it was already moved in a previous attempt
                if (! File::exists($source)) {
                    if (File::exists($dest) && File::size($dest) > 0) {
                        $state['successful_count']++;
                        $state['logs'][] = [
                            'time' => date('H:i:s'),
                            'type' => 'info',
                            'message' => "[ALREADY ORGANIZED] {$filename} is already at destination.",
                        ];
                        $state['completed_items'][] = [
                            'source' => $source,
                            'destination' => $dest,
                            'title' => $item['clean_title'] ?? $filename,
                            'size_formatted' => $item['size_formatted'] ?? '',
                        ];
                        $state['processed_count']++;

                        continue;
                    }

                    $state['failed_count']++;
                    $errMsg = "Source not found: {$filename}";
                    $state['errors'][] = $errMsg;
                    $state['logs'][] = [
                        'time' => date('H:i:s'),
                        'type' => 'error',
                        'message' => "[ERROR] {$errMsg}",
                    ];
                    $state['processed_count']++;

                    continue;
                }

                $destDir = pathinfo($dest, PATHINFO_DIRNAME);
                if (! File::isDirectory($destDir)) {
                    File::makeDirectory($destDir, 0755, true, true);
                }

                $sourceDir = pathinfo($source, PATHINFO_DIRNAME);
                if (! $this->isProtectedDirectory($sourceDir) && ! in_array($sourceDir, $state['source_dirs_to_clean'])) {
                    $state['source_dirs_to_clean'][] = $sourceDir;
                }

                // Execute transfer according to selected conflict_strategy
                $transfer = $this->transferWithConflictStrategy($source, $dest, $mode, $conflictStrategy);
                if ($transfer['skipped']) {
                    $state['skipped_count'] = ($state['skipped_count'] ?? 0) + 1;
                    $state['logs'][] = [
                        'time' => date('H:i:s'),
                        'type' => 'info',
                        'message' => "[{$transfer['log_tag']}] {$filename} -> ".$transfer['reason'],
                    ];
                    $state['processed_count']++;

                    continue;
                }

                $dest = $transfer['destination'];
                if ($mode === 'move' || $mode === 'hardlink') {
                    $this->updateDatabasePath($source, $dest, $item['collection_name'] ?? null);
                }

                // Handle Companion Subtitles
                $subsCount = 0;
                $recordedSubs = [];
                if (! empty($item['subtitles'])) {
                    foreach ($item['subtitles'] as $sub) {
                        $subSource = $sub['source'] ?? ($sub['source_path'] ?? '');
                        $subDest = $sub['destination'] ?? ($sub['destination_path'] ?? '');

                        if (! empty($subSource) && ! empty($subDest) && File::exists($subSource)) {
                            $subDestDir = pathinfo($subDest, PATHINFO_DIRNAME);
                            if (! File::isDirectory($subDestDir)) {
                                File::makeDirectory($subDestDir, 0755, true, true);
                            }

                            $subSourceDir = pathinfo($subSource, PATHINFO_DIRNAME);
                            if (! $this->isProtectedDirectory($subSourceDir) && ! in_array($subSourceDir, $state['source_dirs_to_clean'])) {
                                $state['source_dirs_to_clean'][] = $subSourceDir;
                            }

                            $subStrategy = $conflictStrategy === 'keep_higher_quality' ? 'overwrite' : $conflictStrategy;
                            $subTransfer = $this->transferWithConflictStrategy($subSource, $subDest, $mode, $subStrategy);
                            if (! $subTransfer['skipped']) {
                                $finalSubDest = $subTransfer['destination'];
                                if ($mode === 'move' || $mode === 'hardlink') {
                                    try {
                                        Subtitle::where('file_path', $subSource)->update(['file_path' => $finalSubDest]);
                                    } catch (\Throwable $te) {
                                    }
                                }
                                $recordedSubs[] = [
                                    'source' => $subSource,
                                    'destination' => $finalSubDest,
                                ];
                                $subsCount++;
                            }
                        }
                    }
                }

                $state['successful_count']++;
                $state['logs'][] = [
                    'time' => date('H:i:s'),
                    'type' => 'success',
                    'message' => '['.strtoupper($mode)."] {$filename} -> ".basename($dest).($subsCount > 0 ? " (+{$subsCount} subs)" : ''),
                ];
                $state['completed_items'][] = [
                    'source' => $source,
                    'destination' => $dest,
                    'title' => $item['clean_title'] ?? $filename,
                    'size_formatted' => $item['size_formatted'] ?? '',
                ];
                $state['recorded_items'][] = [
                    'source' => $source,
                    'destination' => $dest,
                    'title' => $item['clean_title'] ?? $filename,
                    'subtitles' => $recordedSubs,
                ];
            } catch (\Throwable $e) {
                $state['failed_count']++;
                $err = "Failed {$filename}: ".$e->getMessage();
                $state['errors'][] = $err;
                $state['logs'][] = [
                    'time' => date('H:i:s'),
                    'type' => 'error',
                    'message' => "[ERROR] {$err}",
                ];
                Log::error('PhysicalOrganizerService error: '.$e->getMessage());
            }

            $state['processed_count']++;
        }

        $state['queue'] = $queue;
        $total = max(1, $state['total_items']);
        $state['progress_percent'] = min(100, (int) round(($state['processed_count'] / $total) * 100));

        // When queue is empty, perform automatic cleanup of empty folders left behind!
        if (empty($queue)) {
            if ($mode === 'move' && ! empty($state['cleanup_empty_folders'])) {
                $cleanedCount = $this->cleanEmptyDirectories($state['source_dirs_to_clean'], $state['logs']);
                $state['cleaned_folders_count'] = $cleanedCount;
                if ($cleanedCount > 0) {
                    $state['logs'][] = [
                        'time' => date('H:i:s'),
                        'type' => 'success',
                        'message' => "🧹 Cleaned up {$cleanedCount} empty leftover source folder".($cleanedCount > 1 ? 's' : '').'.',
                    ];
                }
            }

            if (! empty($state['recorded_items']) || ! empty($state['recorded_migrations'])) {
                try {
                    app(OrganizerRunHistoryService::class)->recordRun([
                        'run_id' => $state['run_id'] ?? null,
                        'mode' => $mode,
                        'conflict_strategy' => $conflictStrategy,
                        'items' => $state['recorded_items'] ?? [],
                        'folder_migrations' => $state['recorded_migrations'] ?? [],
                    ]);
                } catch (\Throwable $he) {
                    Log::warning('Could not write Organizer run history: '.$he->getMessage());
                }
            }

            $state['is_active'] = false;
            $state['is_completed'] = true;
            $state['progress_percent'] = 100;
            $state['current_action'] = 'Organizing process complete!';
            $state['logs'][] = [
                'time' => date('H:i:s'),
                'type' => 'info',
                'message' => "Complete: {$state['successful_count']} succeeded, {$state['failed_count']} failed.",
            ];
        }

        Cache::put(self::CACHE_KEY, $state, now()->addHours(2));

        return [
            'has_more' => ! empty($queue),
            'status' => $state,
        ];
    }

    /**
     * Execute move/copy/hardlink respecting conflict_strategy (skip, rename, overwrite, keep_higher_quality).
     *
     * @return array{skipped: bool, destination: string, log_tag: string, reason: string}
     */
    protected function transferWithConflictStrategy(
        string $source,
        string $dest,
        string $mode,
        string $conflictStrategy
    ): array {
        if (realpath($source) === realpath($dest) && realpath($source) !== false) {
            return ['skipped' => true, 'destination' => $dest, 'log_tag' => 'IDENTICAL', 'reason' => 'Source and destination are identical.'];
        }

        if (file_exists($dest)) {
            if ($conflictStrategy === 'skip') {
                return ['skipped' => true, 'destination' => $dest, 'log_tag' => 'SKIPPED', 'reason' => 'Destination already exists (conflict_strategy=skip).'];
            }

            if ($conflictStrategy === 'keep_higher_quality') {
                $srcRank = $this->qualityRankFromPath($source);
                $dstRank = $this->qualityRankFromPath($dest);
                $srcSize = @filesize($source) ?: 0;
                $dstSize = @filesize($dest) ?: 0;

                $sourceIsBetter = ($srcRank > $dstRank) || ($srcRank === $dstRank && $srcSize > $dstSize);
                if (! $sourceIsBetter) {
                    return ['skipped' => true, 'destination' => $dest, 'log_tag' => 'KEPT HIGHER QUALITY', 'reason' => 'Existing destination is equal or higher quality.'];
                }

                $conflictStrategy = 'overwrite';
            }

            if ($conflictStrategy === 'overwrite') {
                $finalDest = $this->overwriteFileSafely($source, $dest, $mode);

                return ['skipped' => false, 'destination' => $finalDest, 'log_tag' => 'OVERWRITE', 'reason' => 'Replaced existing file safely.'];
            }
        }

        $finalDest = $this->moveOrCopyFile($source, $dest, $mode);

        return ['skipped' => false, 'destination' => $finalDest, 'log_tag' => 'OK', 'reason' => 'Transferred successfully.'];
    }

    protected function overwriteFileSafely(string $source, string $dest, string $mode): string
    {
        $destDir = pathinfo($dest, PATHINFO_DIRNAME);
        if (! File::isDirectory($destDir)) {
            File::makeDirectory($destDir, 0755, true, true);
        }

        $tmpDest = "{$dest}.cmh_tmp_".uniqid();
        $transferred = false;

        if ($mode === 'move') {
            $transferred = $this->streamCopy($source, $tmpDest);
            if ($transferred) {
                @unlink($dest);
                if (@rename($tmpDest, $dest)) {
                    @unlink($source);

                    return $dest;
                }
            }
        } else {
            $transferred = $this->streamCopy($source, $tmpDest);
            if ($transferred) {
                @unlink($dest);
                if (@rename($tmpDest, $dest)) {
                    return $dest;
                }
            }
        }

        @unlink($tmpDest);
        throw new \RuntimeException("Failed staged overwrite from [{$source}] to [{$dest}].");
    }

    protected function qualityRankFromPath(string $path): int
    {
        $parsed = $this->parser->parse(basename($path));
        $res = strtolower((string) ($parsed['resolution'] ?? $path));

        if (str_contains($res, '4k') || str_contains($res, '2160')) {
            return 5;
        }
        if (str_contains($res, '1440') || str_contains($res, '2k')) {
            return 4;
        }
        if (str_contains($res, '1080')) {
            return 3;
        }
        if (str_contains($res, '720')) {
            return 2;
        }
        if (str_contains($res, '576') || str_contains($res, '480')) {
            return 1;
        }

        return 0;
    }

    /**
     * Safe cross-drive move or copy with timeout prevention and buffer streaming
     *
     * Returns the final destination path, which differs from $dest when a collision forced a " (n)" rename.
     */
    protected function moveOrCopyFile(string $source, string $dest, string $mode = 'move'): string
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');

        $destDir = pathinfo($dest, PATHINFO_DIRNAME);
        if (! File::isDirectory($destDir)) {
            File::makeDirectory($destDir, 0755, true, true);
        }

        // If source and destination paths are identical, skip
        if (realpath($source) === realpath($dest) && realpath($source) !== false) {
            return $dest;
        }

        // CRITICAL DATA PROTECTION: Never silently overwrite an existing destination file!
        if (file_exists($dest)) {
            $destDir = pathinfo($dest, PATHINFO_DIRNAME);
            $destBase = pathinfo($dest, PATHINFO_FILENAME);
            $destExt = pathinfo($dest, PATHINFO_EXTENSION);
            $counter = 1;
            do {
                $dest = "{$destDir}/{$destBase} ({$counter})".($destExt ? ".{$destExt}" : '');
                $counter++;
            } while (file_exists($dest));
        }

        if ($mode === 'hardlink') {
            if ($this->isSameVolume($source, $dest)) {
                try {
                    if (@link($source, $dest)) {
                        return $dest;
                    }
                } catch (\Throwable $e) {
                }

                if (PHP_OS_FAMILY === 'Windows') {
                    $winDest = escapeshellarg(str_replace('/', '\\', $dest));
                    $winSource = escapeshellarg(str_replace('/', '\\', $source));
                    $cmd = "cmd /c mklink /H {$winDest} {$winSource} 2>NUL";
                    @exec($cmd, $out, $code);
                    if ($code === 0 && file_exists($dest)) {
                        return $dest;
                    }
                }
            }

            // Cross-volume hardlinks are not supported by NTFS filesystem; fallback safely to copy
            $copied = $this->streamCopy($source, $dest);
            if (! $copied) {
                throw new \RuntimeException("Failed to create hardlink or copy file from [{$source}] to [{$dest}].");
            }

            return $dest;
        }

        if ($mode === 'move') {
            // Attempt fast filesystem rename (instantaneous on same partition)
            try {
                if (@rename($source, $dest)) {
                    return $dest;
                }
            } catch (\Throwable $e) {
                // Cross-device link or locked file
            }

            // Cross-drive copy with 8MB chunks, verification, and source unlink
            $copied = $this->streamCopy($source, $dest);
            if ($copied) {
                @unlink($source);

                return $dest;
            }

            throw new \RuntimeException("Failed to move file from [{$source}] to [{$dest}].");
        } else {
            $copied = $this->streamCopy($source, $dest);
            if (! $copied) {
                throw new \RuntimeException("Failed to copy file from [{$source}] to [{$dest}].");
            }

            return $dest;
        }
    }

    /**
     * Determine if two paths reside on the exact same filesystem storage volume.
     */
    public function isSameVolume(string $pathA, string $pathB): bool
    {
        // Drive letters decide it whenever both paths have one, whatever OS the check runs on.
        if (preg_match('/^([A-Za-z]):/', $pathA, $driveA) && preg_match('/^([A-Za-z]):/', $pathB, $driveB)) {
            return strtoupper($driveA[1]) === strtoupper($driveB[1]);
        }

        try {
            $checkA = file_exists($pathA) ? $pathA : dirname($pathA);
            $checkB = file_exists($pathB) ? $pathB : dirname($pathB);
            $statA = @stat($checkA);
            $statB = @stat($checkB);
            if ($statA && $statB) {
                return $statA['dev'] === $statB['dev'];
            }
        } catch (\Throwable $e) {
        }

        return true;
    }

    /**
     * Copy file using buffered streams with per-chunk timeout resets
     */
    /**
     * Determine if a directory is a protected root or system directory that should NEVER be cleaned or recursed.
     */
    public function isProtectedDirectory(string $dir): bool
    {
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        $lower = strtolower($dir);

        // Windows drive letters e.g. C:, D:, C:/, D:/
        if (preg_match('#^[A-Za-z]:/?$#', $dir)) {
            return true;
        }

        // Standard root / system / media directories directly off a drive
        if (preg_match('#^[A-Za-z]:/(downloads|movies|series|entertainment|tv|anime|music|videos|users|program files|windows)$#i', $dir)) {
            return true;
        }

        // Unix system directories
        if (in_array($lower, ['/', '/var', '/usr', '/home', '/etc', '/bin', '/opt', '/tmp'])) {
            return true;
        }

        // Direct user personal folders: C:/Users/{user}/(Downloads|Desktop|Documents|Videos)
        if (preg_match('#^[A-Za-z]:/users/[^/]+/(downloads|desktop|documents|videos|music)$#i', $dir)) {
            return true;
        }

        // Safety: path must have at least 2 directory segments after drive (e.g. D:/Downloads/ReleaseName is OK, but D:/Downloads is NOT)
        $noDrive = preg_replace('#^[A-Za-z]:#', '', $dir);
        $parts = array_filter(explode('/', trim($noDrive, '/')));
        if (count($parts) < 2) {
            return true;
        }

        return false;
    }

    /**
     * Copy file using buffered streams with per-chunk timeout resets
     */
    protected function streamCopy(string $source, string $dest): bool
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        ignore_user_abort(true);

        $srcStream = @fopen($source, 'rb');
        if (! $srcStream) {
            return false;
        }

        $destStream = @fopen($dest, 'wb');
        if (! $destStream) {
            fclose($srcStream);

            return false;
        }

        // Stream in 16MB chunks while keeping timeout refreshed
        $bufferSize = 16 * 1024 * 1024;
        while (! feof($srcStream)) {
            @set_time_limit(180);
            $chunk = fread($srcStream, $bufferSize);
            if ($chunk === false) {
                break;
            }
            fwrite($destStream, $chunk);
        }

        fflush($destStream);
        fclose($srcStream);
        fclose($destStream);

        clearstatcache(true, $source);
        clearstatcache(true, $dest);

        return File::exists($dest) && File::size($dest) === File::size($source);
    }

    /**
     * @param  array<mixed>  $logs
     * @param  array<mixed>  $sourceDirs
     */
    protected function cleanEmptyDirectories(array $sourceDirs, array &$logs): int
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        ignore_user_abort(true);

        $videoExtensions = ['mp4', 'mkv', 'avi', 'mov', 'm4v', 'webm', 'ts', 'wmv', 'flv', 'iso'];
        $disposableJunk = [
            'thumbs.db', 'desktop.ini', '.ds_store', 'ehthumbs.db',
            'www.yts.mx.txt', 'www.yts.lt.txt', 'www.yts.bz.txt', 'www.yify-torrents.com.txt',
            'yify.txt', 'torrent-downloaded-from.txt',
        ];
        $disposableExtensions = ['txt', 'nfo', 'url', 'website', 'lnk', 'ini', 'db', 'torrent', 'sample', 'log'];

        $cleanedCount = 0;
        $allDirs = [];

        // 1. Gather all subdirectories recursively inside every source directory
        foreach ($sourceDirs as $sourceDir) {
            $sourceDir = rtrim(str_replace('\\', '/', $sourceDir), '/');
            if ($this->isProtectedDirectory($sourceDir) || ! File::isDirectory($sourceDir)) {
                continue;
            }

            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );

                foreach ($iterator as $item) {
                    if ($item->isDir()) {
                        $sub = str_replace('\\', '/', $item->getPathname());
                        if (! $this->isProtectedDirectory($sub)) {
                            $allDirs[] = $sub;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }

            $allDirs[] = $sourceDir;
        }

        $allDirs = array_unique($allDirs);
        // Sort by length descending so child subfolders are evaluated and deleted before parents
        usort($allDirs, fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($allDirs as $dir) {
            if ($this->isProtectedDirectory($dir) || ! File::isDirectory($dir)) {
                continue;
            }

            $items = @scandir($dir);
            if ($items === false) {
                continue;
            }

            $entries = array_diff($items, ['.', '..']);
            $hasEssentialFiles = false;

            foreach ($entries as $entry) {
                $fullPath = "{$dir}/{$entry}";
                if (File::isDirectory($fullPath)) {
                    $hasEssentialFiles = true;
                    break;
                }

                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                $nameLower = strtolower($entry);

                if (in_array($ext, $videoExtensions) || in_array($ext, ['srt', 'vtt', 'ass', 'sub'])) {
                    $hasEssentialFiles = true;
                    break;
                }

                $isJunk = in_array($nameLower, $disposableJunk)
                    || in_array($ext, $disposableExtensions)
                    || (in_array($ext, ['jpg', 'jpeg', 'png', 'webp']) && (str_contains($nameLower, 'yts') || str_contains($nameLower, 'poster') || str_contains($nameLower, 'cover') || str_contains($nameLower, 'banner') || @filesize($fullPath) < 500000));

                if (! $isJunk) {
                    $hasEssentialFiles = true;
                    break;
                }
            }

            if (! $hasEssentialFiles) {
                foreach ($entries as $entry) {
                    $fullPath = "{$dir}/{$entry}";
                    if (File::isFile($fullPath)) {
                        @unlink($fullPath);
                    }
                }

                if (@rmdir($dir) || ! is_dir($dir)) {
                    $cleanedCount++;
                    $logs[] = [
                        'time' => date('H:i:s'),
                        'type' => 'info',
                        'message' => '[CLEANUP] 🧹 Removed empty leftover folder: '.basename($dir),
                    ];
                }
            }
        }

        return $cleanedCount;
    }

    /**
     * @return array<mixed>
     */
    public function getExecutionStatus(): array
    {
        $state = Cache::get(self::CACHE_KEY);

        if (! $state) {
            return [
                'is_active' => false,
                'is_completed' => false,
                'is_cancelled' => false,
                'total_items' => 0,
                'processed_count' => 0,
                'successful_count' => 0,
                'skipped_count' => 0,
                'failed_count' => 0,
                'cleaned_folders_count' => 0,
                'progress_percent' => 0,
                'current_action' => 'Idle',
                'current_file' => '',
                'logs' => [],
                'errors' => [],
                'completed_items' => [],
            ];
        }

        return $state;
    }

    /**
     * Cancel ongoing operation
     */
    /**
     * Pause ongoing execution
     *
     * @return array<mixed>
     */
    public function pauseExecution(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['is_paused'] = true;
            $state['current_action'] = 'Execution paused by user.';
            $state['logs'][] = [
                'time' => date('H:i:s'),
                'type' => 'warning',
                'message' => 'Execution paused by user.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(2));
        }

        return $this->getExecutionStatus();
    }

    /**
     * Resume ongoing execution
     *
     * @return array<mixed>
     */
    public function resumeExecution(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['is_paused'] = false;
            $state['current_action'] = 'Resuming execution...';
            $state['logs'][] = [
                'time' => date('H:i:s'),
                'type' => 'info',
                'message' => 'Execution resumed.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(2));
        }

        return $this->getExecutionStatus();
    }

    /**
     * @return array<mixed>
     */
    public function cancelExecution(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['is_active'] = false;
            $state['is_cancelled'] = true;
            $state['queue'] = [];
            $state['current_action'] = 'Operation cancelled by user.';
            $state['logs'][] = [
                'time' => date('H:i:s'),
                'type' => 'warning',
                'message' => 'Operation was cancelled by user.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(2));
        }

        return $this->getExecutionStatus();
    }

    /**
     * Legacy synchronous execution (for CLI / tests)
     *
     * @param  array<mixed>  $plan
     * @return array<mixed>
     */
    public function execute(array $plan, string $mode = 'move', bool $cleanup = true, string $conflictStrategy = 'rename'): array
    {
        $this->initExecution($plan, $mode, $cleanup, $conflictStrategy);
        while (true) {
            $res = $this->processNextBatch(5);
            if (! $res['has_more']) {
                break;
            }
        }
        $status = $this->getExecutionStatus();

        return [
            'success' => $status['failed_count'] === 0,
            'run_id' => $status['run_id'] ?? null,
            'processed' => $status['processed_count'],
            'skipped' => $status['skipped_count'] ?? 0,
            'failed' => $status['failed_count'],
            'cleaned_folders' => $status['cleaned_folders_count'] ?? 0,
            'errors' => $status['errors'],
        ];
    }

    public function restoreDatabasePath(string $currentPath, string $originalPath, ?string $collectionName = null): void
    {
        $this->updateDatabasePath($currentPath, $originalPath, $collectionName);
    }

    protected function updateDatabasePath(string $oldPath, string $newPath, ?string $collectionName = null): void
    {
        try {
            $normOld = str_replace('\\', '/', $oldPath);
            $normNew = str_replace('\\', '/', $newPath);
            $newFolder = pathinfo($normNew, PATHINFO_DIRNAME);

            $updateData = [
                'file_path' => $normNew,
                'folder_path' => $newFolder,
            ];
            if ($collectionName !== null) {
                $updateData['collection_name'] = $collectionName ?: null;
            }

            MediaItem::where('file_path', $oldPath)
                ->orWhere('file_path', $normOld)
                ->update($updateData);

            Episode::where('file_path', $oldPath)
                ->orWhere('file_path', $normOld)
                ->update([
                    'file_path' => $normNew,
                ]);

            $episode = Episode::where('file_path', $normNew)->first();

            if ($episode && $episode->series_id) {
                // Also update parent Series folder_path if moved
                $series = Series::find($episode->series_id);
                if ($series) {
                    $epDir = dirname($normNew);
                    $epDirBase = strtolower(basename($epDir));
                    $seriesFolder = preg_match('/^(season\s*\d+|s\d+|specials?)$/i', $epDirBase) ? dirname($epDir) : $epDir;
                    if ($series->folder_path !== $seriesFolder) {
                        $series->update(['folder_path' => $seriesFolder]);
                    }
                }
            }

            // Synchronize any embedded subtitles attached to this video file to its new location
            $embeddedSubs = Subtitle::where('file_path', 'LIKE', "embedded:%:{$normOld}")
                ->orWhere('file_path', 'LIKE', "embedded:%:{$oldPath}")
                ->get();

            foreach ($embeddedSubs as $es) {
                if (preg_match('/^embedded:(\d+):/i', $es->file_path, $m)) {
                    $streamIdx = $m[1];
                    $es->update(['file_path' => "embedded:{$streamIdx}:{$normNew}"]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Could not update DB paths for {$oldPath}: ".$e->getMessage());
        }
    }
}
