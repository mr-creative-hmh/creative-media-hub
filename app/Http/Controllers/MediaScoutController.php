<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScoutDownloadRequest;
use App\Http\Requests\ScoutSeriesDetailsRequest;
use App\Http\Requests\ScoutTorrentSearchRequest;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Series;
use App\Services\Downloader\DownloadManagerService;
use App\Services\Metadata\TmdbProvider;
use App\Services\Organizer\SceneNameParserService;
use App\Services\Scout\LibraryAcquisitionService;
use App\Services\Scout\LibraryGapService;
use App\Services\Scout\QualityUpgradeAuditService;
use App\Services\Scout\SeriesDiscoveryService;
use App\Services\Scout\TorrentDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

class MediaScoutController extends Controller
{
    public function __construct(
        protected LibraryGapService $gapService,
        protected TorrentDiscoveryService $torrentService,
        protected LibraryAcquisitionService $acquisitionService,
        protected DownloadManagerService $downloadManager,
        protected SceneNameParserService $parserService,
        protected TmdbProvider $tmdb,
        protected QualityUpgradeAuditService $qualityService
    ) {}

    /**
     * Display the Media Scout Hub dashboard.
     */
    public function index(): Response
    {
        return Inertia::render('Scout/Index', [
            'initialMetrics' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getMetrics(false);
            }, 'gaps'),
            'initialSeriesGaps' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getGroupedSeriesGaps(false);
            }, 'gaps'),
            'initialCollectionGaps' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getGroupedCollectionGaps(false);
            }, 'gaps'),
            'initialEpisodes' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getMissingEpisodesSummary(false);
            }, 'gaps'),
            'initialSeasons' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getMissingSeasonsSummary(false);
            }, 'gaps'),
            'initialMovies' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->gapService->getMissingCollectionMoviesSummary(false);
            }, 'gaps'),
            'initialUpgradeMetrics' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->qualityService->getUpgradeMetrics(false);
            }, 'upgrades'),
            'initialLowRes' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->qualityService->getLowResolutionMedia(false);
            }, 'upgrades'),
            'initialPoorQuality' => Inertia::defer(function (): array {
                $this->ensureAuditExecutionBudget();

                return $this->qualityService->getPoorQualityMedia(false);
            }, 'upgrades'),
            'initialTrending' => Inertia::defer(
                fn (): array => $this->enrichWithLibraryStatus($this->tmdb->getTrendingMedia('all', 'week')),
                'discover'
            ),
        ]);
    }

    /**
     * Allow cold Scout gap and quality audits more than PHP's 30s default execution window.
     */
    protected function ensureAuditExecutionBudget(int $seconds = 120): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }

    /**
     * API: Get categorized gap list with filtering, search, pagination, and grouped data.
     */
    public function getGaps(Request $request): JsonResponse
    {
        $this->ensureAuditExecutionBudget();
        $type = $request->query('type', 'all');
        $query = strtolower(trim($request->query('query', '')));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 24)));

        $seriesGaps = $this->gapService->getGroupedSeriesGaps();
        $collectionGaps = $this->gapService->getGroupedCollectionGaps();
        $episodes = $this->gapService->getMissingEpisodesSummary();
        $seasons = $this->gapService->getMissingSeasonsSummary();
        $collections = $this->gapService->getMissingCollectionMoviesSummary();

        $items = [];
        if ($type === 'episodes') {
            $items = $episodes;
        } elseif ($type === 'seasons') {
            $items = $seasons;
        } elseif ($type === 'collections') {
            $items = $collections;
        } else {
            $items = array_merge($episodes, $seasons, $collections);
        }

        // Apply search filter if provided
        if (! empty($query)) {
            $items = array_values(array_filter($items, function ($item) use ($query) {
                $searchable = strtolower(
                    ($item['series_title'] ?? '').' '.
                    ($item['series_title_ar'] ?? '').' '.
                    ($item['episode_title'] ?? '').' '.
                    ($item['episode_code'] ?? '').' '.
                    ($item['collection_name'] ?? '').' '.
                    ($item['movie_title'] ?? '')
                );

                return str_contains($searchable, $query);
            }));

            $seriesGaps = array_values(array_filter($seriesGaps, function ($s) use ($query) {
                $searchable = strtolower(($s['series_title'] ?? '').' '.($s['series_title_ar'] ?? ''));
                foreach ($s['missing_episodes'] as $ep) {
                    $searchable .= ' '.strtolower(($ep['episode_title'] ?? '').' '.($ep['episode_code'] ?? ''));
                }

                return str_contains($searchable, $query);
            }));

            $collectionGaps = array_values(array_filter($collectionGaps, function ($c) use ($query) {
                $searchable = strtolower($c['collection_name'] ?? '');
                foreach ($c['parts'] as $part) {
                    $searchable .= ' '.strtolower(($part['movie_title'] ?? '').' '.($part['original_title'] ?? ''));
                }

                return str_contains($searchable, $query);
            }));

            $collections = array_values(array_filter($collections, function ($item) use ($query) {
                $searchable = strtolower(
                    ($item['collection_name'] ?? '').' '.
                    ($item['movie_title'] ?? '').' '.
                    ($item['original_title'] ?? '')
                );

                return str_contains($searchable, $query);
            }));

            $episodes = array_values(array_filter($episodes, function ($item) use ($query) {
                $searchable = strtolower(
                    ($item['series_title'] ?? '').' '.
                    ($item['series_title_ar'] ?? '').' '.
                    ($item['episode_title'] ?? '').' '.
                    ($item['episode_code'] ?? '')
                );

                return str_contains($searchable, $query);
            }));

            $seasons = array_values(array_filter($seasons, function ($item) use ($query) {
                $searchable = strtolower(
                    ($item['series_title'] ?? '').' '.
                    ($item['series_title_ar'] ?? '').' '.
                    ($item['season_title'] ?? '')
                );

                return str_contains($searchable, $query);
            }));
        }

        $total = count($items);
        $offset = ($page - 1) * $perPage;
        $sliced = array_slice($items, $offset, $perPage);

        return response()->json([
            'data' => $sliced,
            'total' => $total,
            'current_page' => $page,
            'last_page' => (int) ceil($total / max(1, $perPage)),
            'per_page' => $perPage,
            'metrics' => $this->gapService->getMetrics(),
            'series_gaps' => $seriesGaps,
            'collection_gaps' => $collectionGaps,
            'episodes' => $episodes,
            'seasons' => $seasons,
            'collections' => $collections,
        ]);
    }

    /**
     * API: Force refresh library gap analysis cache.
     */
    public function refresh(): JsonResponse
    {
        $this->ensureAuditExecutionBudget();
        $this->gapService->clearCache();
        $this->qualityService->clearCache();
        CollectionController::clearCache();

        $metrics = $this->gapService->getMetrics(true);
        $seriesGaps = $this->gapService->getGroupedSeriesGaps(true);
        $collectionGaps = $this->gapService->getGroupedCollectionGaps(true);
        $lowRes = $this->qualityService->getLowResolutionMedia(true);
        $poorQuality = $this->qualityService->getPoorQualityMedia(true);
        $upgradeMetrics = $this->qualityService->getUpgradeMetrics(true);

        return response()->json([
            'success' => true,
            'metrics' => $metrics,
            'series_gaps' => $seriesGaps,
            'collection_gaps' => $collectionGaps,
            'episodes' => $this->gapService->getMissingEpisodesSummary(true),
            'seasons' => $this->gapService->getMissingSeasonsSummary(true),
            'collections' => $this->gapService->getMissingCollectionMoviesSummary(true),
            'low_res' => $lowRes,
            'low_resolution' => $lowRes,
            'poor_quality' => $poorQuality,
            'upgrade_metrics' => $upgradeMetrics,
        ]);
    }

    /**
     * API: Get categorized upgrade candidates (below 720p or poor quality/CAM/HC).
     */
    public function getUpgrades(Request $request): JsonResponse
    {
        $this->ensureAuditExecutionBudget();
        $tab = $request->query('tab', 'low_resolution');
        $mediaType = $request->query('media_type', 'all');
        $resolution = $request->query('resolution', 'all');
        $category = $request->query('category', 'all');
        $query = strtolower(trim($request->query('query', '')));
        $forceRefresh = $request->boolean('refresh') || $request->query('refresh') === '1';

        if ($forceRefresh) {
            $this->qualityService->clearCache();
        }

        $lowRes = $this->qualityService->getLowResolutionMedia($forceRefresh);
        $poorQuality = $this->qualityService->getPoorQualityMedia($forceRefresh);
        $metrics = $this->qualityService->getUpgradeMetrics($forceRefresh);

        $items = [];
        if ($tab === 'low_resolution') {
            $movies = $lowRes['movies'];
            $episodes = $lowRes['episodes'];

            if ($mediaType === 'movie') {
                $items = $movies;
            } elseif ($mediaType === 'episode') {
                $items = $episodes;
            } else {
                $items = array_merge($movies, $episodes);
            }

            if ($resolution !== 'all') {
                $items = array_values(array_filter($items, function ($it) use ($resolution) {
                    $res = strtolower((string) ($it['current_resolution'] ?? ''));
                    if ($resolution === '480p') {
                        return str_contains($res, '480p');
                    }
                    if ($resolution === '360p') {
                        return str_contains($res, '360p');
                    }

                    return ! str_contains($res, '480p') && ! str_contains($res, '360p');
                }));
            }
        } else {
            $items = $poorQuality['items'];

            if ($mediaType === 'movie') {
                $items = array_values(array_filter($items, fn ($it) => ($it['type'] ?? '') === 'movie'));
            } elseif ($mediaType === 'episode') {
                $items = array_values(array_filter($items, fn ($it) => ($it['type'] ?? '') === 'episode'));
            }

            if ($category !== 'all') {
                $items = array_values(array_filter($items, fn ($it) => ($it['flag_category'] ?? '') === $category));
            }
        }

        if (! empty($query)) {
            $items = array_values(array_filter($items, function ($it) use ($query) {
                $searchable = strtolower(
                    ($it['title'] ?? '').' '.
                    ($it['title_ar'] ?? '').' '.
                    ($it['original_title'] ?? '').' '.
                    ($it['series_title'] ?? '').' '.
                    ($it['episode_title'] ?? '').' '.
                    ($it['badge_en'] ?? '').' '.
                    ($it['badge_ar'] ?? '')
                );

                return str_contains($searchable, $query);
            }));
        }

        return response()->json([
            'data' => $items,
            'total' => count($items),
            'metrics' => $metrics,
            'upgrade_metrics' => $metrics,
            'low_res' => $lowRes,
            'low_resolution' => $lowRes,
            'poor_quality' => $poorQuality,
        ]);
    }

    /**
     * API: Search torrent suggestions for a specific gap or new media item.
     */
    public function getTorrents(ScoutTorrentSearchRequest $request): JsonResponse
    {
        $title = $request->input('title');
        $originalTitle = $request->originalTitle();
        $type = $request->searchType();
        $year = $request->year();
        $imdbId = $request->input('imdb_id');
        $tmdbId = $request->filled('tmdb_id') ? (int) $request->input('tmdb_id') : null;
        $season = $request->filled('season') ? (int) $request->input('season') : 1;
        $episode = $request->filled('episode') ? (int) $request->input('episode') : 1;
        $isAnimated = $request->boolean('is_animated', false);
        $cleanOnly = $request->boolean('clean_only', false);

        $torrents = [];

        if ($type === 'episode') {
            $torrents = $this->torrentService->searchEpisodeTorrents($title, $season, $episode, $imdbId, $tmdbId, $year, $isAnimated, $cleanOnly, $originalTitle);
        } elseif ($type === 'season' || $type === 'season_pack') {
            $torrents = $this->torrentService->searchSeasonTorrents($title, $season, $imdbId, $tmdbId, $year, $isAnimated, $cleanOnly, $originalTitle);
        } elseif ($type === 'series') {
            if ($request->filled('episode')) {
                $torrents = $this->torrentService->searchEpisodeTorrents($title, $season, $episode, $imdbId, $tmdbId, $year, $isAnimated, $cleanOnly, $originalTitle);
            } else {
                $torrents = $this->torrentService->searchSeasonTorrents($title, $season, $imdbId, $tmdbId, $year, $isAnimated, $cleanOnly, $originalTitle);
            }
        } else {
            $torrents = $this->torrentService->searchMovieTorrents($title, $year, $imdbId, $tmdbId, $isAnimated, $cleanOnly, $originalTitle);
        }

        return response()->json([
            'torrents' => $torrents,
            'count' => count($torrents),
        ]);
    }

    /**
     * API: Discover & live search new media across TMDb with library status badges.
     */
    public function discoverSearch(Request $request): JsonResponse
    {
        $query = trim($request->input('query', ''));
        $type = $request->input('type', 'all'); // 'all', 'movie', 'tv'

        if (empty($query)) {
            $trending = $this->tmdb->getTrendingMedia($type === 'tv' ? 'tv' : ($type === 'movie' ? 'movie' : 'all'), 'week');

            return response()->json([
                'results' => $this->enrichWithLibraryStatus($trending),
            ]);
        }

        $results = [];
        if ($type === 'movie' || $type === 'all') {
            $movieResults = $this->tmdb->searchMovie($query);
            $results = array_merge($results, $movieResults);
        }

        if ($type === 'tv' || $type === 'all') {
            $seriesResults = $this->tmdb->searchSeries($query);
            $results = array_merge($results, $seriesResults);
        }

        return response()->json([
            'results' => $this->enrichWithLibraryStatus($results),
        ]);
    }

    /**
     * API: Get detailed series seasons & episodes breakdown for discover inspector.
     */
    public function discoverSeriesDetails(ScoutSeriesDetailsRequest $request, SeriesDiscoveryService $discovery): JsonResponse
    {
        $details = $discovery->seriesDetails((int) $request->validated('tmdb_id'));

        if ($details === null) {
            return response()->json(['error' => 'Series not found on TMDb'], 404);
        }

        return response()->json($details);
    }

    /**
     * Cross-reference TMDb media items with the local library to mark owned status.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function enrichWithLibraryStatus(array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $libraryMovies = MediaItem::query()
            ->select(['id', 'tmdb_id', 'imdb_id', 'title', 'original_title', 'title_ar', 'release_year'])
            ->get();

        $librarySeries = Series::query()
            ->select(['id', 'tmdb_id', 'imdb_id', 'title', 'original_title', 'title_ar', 'release_year'])
            ->get();

        $moviesByTmdb = $libraryMovies->whereNotNull('tmdb_id')->keyBy(fn ($m) => (string) $m->tmdb_id);
        $moviesByImdb = $libraryMovies->whereNotNull('imdb_id')->keyBy(fn ($m) => (string) $m->imdb_id);
        $seriesByTmdb = $librarySeries->whereNotNull('tmdb_id')->keyBy(fn ($s) => (string) $s->tmdb_id);
        $seriesByImdb = $librarySeries->whereNotNull('imdb_id')->keyBy(fn ($s) => (string) $s->imdb_id);

        $allSeriesIds = $librarySeries->pluck('id')->all();
        $episodeCounts = ! empty($allSeriesIds)
            ? Episode::whereIn('series_id', $allSeriesIds)
                ->whereNotNull('file_path')
                ->selectRaw('series_id, count(*) as count')
                ->groupBy('series_id')
                ->pluck('count', 'series_id')
                ->all()
            : [];

        return array_map(function ($item) use ($moviesByTmdb, $moviesByImdb, $seriesByTmdb, $seriesByImdb, $libraryMovies, $librarySeries, $episodeCounts) {
            $mediaType = $item['media_type'] ?? (isset($item['first_air_date']) ? 'series' : 'movie');

            // Normalize release_year and year for uniform access across views
            $year = $item['release_year'] ?? ($item['year'] ?? null);
            $item['release_year'] = $year;
            $item['year'] = $year;

            $tmdbId = ! empty($item['tmdb_id']) ? (string) $item['tmdb_id'] : (! empty($item['id']) ? (string) $item['id'] : null);
            $imdbId = ! empty($item['imdb_id']) ? (string) $item['imdb_id'] : null;

            if ($mediaType === 'movie') {
                $match = ($tmdbId ? $moviesByTmdb->get($tmdbId) : null)
                    ?? ($imdbId ? $moviesByImdb->get($imdbId) : null)
                    ?? $this->findMatchingMovieInCollection($item, $libraryMovies);

                $item['in_library'] = (bool) $match;
                $item['local_id'] = $match?->id;
                $item['media_type'] = 'movie';
            } else {
                $match = ($tmdbId ? $seriesByTmdb->get($tmdbId) : null)
                    ?? ($imdbId ? $seriesByImdb->get($imdbId) : null)
                    ?? $this->findMatchingSeriesInCollection($item, $librarySeries);

                $item['in_library'] = (bool) $match;
                $item['local_id'] = $match?->id;
                $item['media_type'] = 'series';
                $item['owned_episodes_count'] = $match ? (int) ($episodeCounts[$match->id] ?? 0) : 0;
            }

            return $item;
        }, $items);
    }

    /**
     * In-memory movie matcher against preloaded library movies (zero SQL queries per item).
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<int, MediaItem>  $libraryMovies
     */
    protected function findMatchingMovieInCollection(array $item, $libraryMovies): ?MediaItem
    {
        $title = trim((string) ($item['title'] ?? ''));
        $originalTitle = trim((string) ($item['original_title'] ?? ''));
        $year = ! empty($item['release_year']) ? (int) $item['release_year'] : (! empty($item['year']) ? (int) $item['year'] : null);

        if ($title === '' && $originalTitle === '') {
            return null;
        }

        $titleLower = mb_strtolower($title);
        $origLower = mb_strtolower($originalTitle);

        $candidates = $libraryMovies->filter(function (MediaItem $m) use ($titleLower, $origLower): bool {
            $mTitle = mb_strtolower(trim((string) $m->title));
            $mOrig = mb_strtolower(trim((string) ($m->original_title ?? '')));
            $mAr = mb_strtolower(trim((string) ($m->title_ar ?? '')));

            if ($titleLower !== '' && ($mTitle === $titleLower || $mOrig === $titleLower || $mAr === $titleLower)) {
                return true;
            }

            if ($origLower !== '' && $origLower !== $titleLower && ($mTitle === $origLower || $mOrig === $origLower)) {
                return true;
            }

            return false;
        });

        if ($candidates->isNotEmpty()) {
            if ($year) {
                $yearMatch = $candidates->first(fn (MediaItem $c) => $c->release_year && abs((int) $c->release_year - $year) <= 1);
                if ($yearMatch) {
                    return $yearMatch;
                }
            } elseif ($candidates->count() === 1) {
                return $candidates->first();
            }
        }

        $cleanTitle = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($title)) ?? '';
        if (strlen($cleanTitle) >= 3) {
            foreach ($libraryMovies as $m) {
                if ($year && (! $m->release_year || abs((int) $m->release_year - $year) > 1)) {
                    continue;
                }
                $mClean = preg_replace('/[^a-zA-Z0-9]/', '', strtolower((string) $m->title)) ?? '';
                $mCleanOrig = preg_replace('/[^a-zA-Z0-9]/', '', strtolower((string) ($m->original_title ?? ''))) ?? '';
                if ($mClean === $cleanTitle || ($mCleanOrig !== '' && $mCleanOrig === $cleanTitle)) {
                    return $m;
                }
            }
        }

        return null;
    }

    /**
     * In-memory series matcher against preloaded library series (zero SQL queries per item).
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<int, Series>  $librarySeries
     */
    protected function findMatchingSeriesInCollection(array $item, $librarySeries): ?Series
    {
        $title = trim((string) ($item['title'] ?? ''));
        $originalTitle = trim((string) ($item['original_title'] ?? ''));
        $year = ! empty($item['release_year']) ? (int) $item['release_year'] : (! empty($item['year']) ? (int) $item['year'] : null);

        if ($title === '' && $originalTitle === '') {
            return null;
        }

        $titleLower = mb_strtolower($title);
        $origLower = mb_strtolower($originalTitle);

        $candidates = $librarySeries->filter(function (Series $s) use ($titleLower, $origLower): bool {
            $sTitle = mb_strtolower(trim((string) $s->title));
            $sOrig = mb_strtolower(trim((string) ($s->original_title ?? '')));
            $sAr = mb_strtolower(trim((string) ($s->title_ar ?? '')));

            if ($titleLower !== '' && ($sTitle === $titleLower || $sOrig === $titleLower || $sAr === $titleLower)) {
                return true;
            }

            if ($origLower !== '' && $origLower !== $titleLower && ($sTitle === $origLower || $sOrig === $origLower)) {
                return true;
            }

            return false;
        });

        if ($candidates->isNotEmpty()) {
            if ($year) {
                $yearMatch = $candidates->first(fn (Series $c) => $c->release_year && abs((int) $c->release_year - $year) <= 1);
                if ($yearMatch) {
                    return $yearMatch;
                }
            } elseif ($candidates->count() === 1) {
                return $candidates->first();
            }
        }

        $cleanTitle = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($title)) ?? '';
        if (strlen($cleanTitle) >= 3) {
            foreach ($librarySeries as $s) {
                if ($year && (! $s->release_year || abs((int) $s->release_year - $year) > 1)) {
                    continue;
                }
                $sClean = preg_replace('/[^a-zA-Z0-9]/', '', strtolower((string) $s->title)) ?? '';
                $sCleanOrig = preg_replace('/[^a-zA-Z0-9]/', '', strtolower((string) ($s->original_title ?? ''))) ?? '';
                if ($sClean === $cleanTitle || ($sCleanOrig !== '' && $sCleanOrig === $cleanTitle)) {
                    return $s;
                }
            }
        }

        return null;
    }

    /**
     * API: 1-Click Download via Aria2 with auto-organize flag.
     */
    public function download(ScoutDownloadRequest $request): JsonResponse
    {
        $title = $request->input('title');
        $magnetUrl = $request->input('magnet_url');
        $mediaType = $request->input('media_type');
        $autoOrganize = $request->boolean('auto_organize', true);
        $metadata = $request->input('metadata', []);
        $infoHash = $request->input('info_hash');

        $metadata['auto_organize'] = $autoOrganize;

        // Create download item in DownloadManager
        $downloadItem = $this->downloadManager->createDownload(
            $title,
            $mediaType,
            $magnetUrl,
            null,
            'torrent',
            null,
            $metadata,
            null,
            $infoHash
        );

        return response()->json([
            'success' => true,
            'download_id' => $downloadItem->id,
            'title' => $downloadItem->title,
            'message' => 'Download queued successfully in Media Hub',
        ]);
    }

    /**
     * API: Fast "Organize and Add to Library (Scan)" action for downloaded files.
     */
    public function organizeAndScan(Request $request): JsonResponse
    {
        $filePath = $request->input('file_path');
        $mediaType = $request->input('media_type', 'movie');
        $metadata = $request->input('metadata', []);

        if (! empty($filePath)) {
            $parsed = $this->parserService->parse($filePath);
            $detectedType = $request->input('media_type') ?: ($parsed['type'] === 'series' ? 'series' : 'movie');
            $res = $this->acquisitionService->organizeAndScanFile($filePath, $detectedType, $metadata);
            $this->qualityService->clearCache();
            $this->gapService->clearCache();

            return response()->json($res);
        }

        // Batch organize all unorganized downloads in download directory
        $downloadSettings = $this->downloadManager->getSettings();
        $foldersToCheck = array_unique([
            $downloadSettings['movies_download_path'] ?? null,
            $downloadSettings['series_download_path'] ?? null,
            $downloadSettings['default_download_path'] ?? null,
        ]);

        $processed = [];
        foreach ($foldersToCheck as $folder) {
            if (! $folder || ! File::isDirectory($folder)) {
                continue;
            }

            $files = File::files($folder);
            foreach ($files as $file) {
                $ext = strtolower($file->getExtension());
                if (in_array($ext, ['mp4', 'mkv', 'avi', 'mov', 'webm'])) {
                    $parsed = $this->parserService->parse($file->getPathname());
                    $detectedType = ($parsed['type'] === 'series') ? 'series' : 'movie';
                    $res = $this->acquisitionService->organizeAndScanFile($file->getPathname(), $detectedType, $metadata);
                    if ($res['success']) {
                        $processed[] = $res;
                    }
                }
            }
        }

        $this->qualityService->clearCache();
        $this->gapService->clearCache();

        return response()->json([
            'success' => true,
            'processed_count' => count($processed),
            'items' => $processed,
        ]);
    }
}
