<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Metadata\OmdbProvider;
use App\Services\Metadata\TmdbProvider;
use App\Services\Organizer\FilesystemScannerService;
use App\Services\Organizer\OrganizerLibraryAuditService;
use App\Services\Organizer\OrganizerRunHistoryService;
use App\Services\Organizer\OrganizerWatcherService;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Organizer\ZeroKeyGenreClassifierService;
use App\Services\Scanner\OrganizedFilesScanService;
use App\Services\Scanner\VirtualLibraryScannerService;
use App\Support\ByteFormatter;
use App\Support\LibraryPaths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DiskOrganizerController extends Controller
{
    protected FilesystemScannerService $scanner;

    protected PhysicalOrganizerService $organizer;

    protected OrganizerWatcherService $watcher;

    public function __construct(
        FilesystemScannerService $scanner,
        PhysicalOrganizerService $organizer,
        OrganizerWatcherService $watcher
    ) {
        $this->scanner = $scanner;
        $this->organizer = $organizer;
        $this->watcher = $watcher;
    }

    /**
     * Index the files written by the last organizer run (incremental scan of their folders).
     * The response matches the scanner's scan-folder response so the scanner UI can drive it.
     */
    public function scanOrganized(OrganizedFilesScanService $organizedScan, VirtualLibraryScannerService $libraryScanner): JsonResponse
    {
        if ($organizedScan->scannerIsBusy()) {
            return response()->json([
                'success' => false,
                'message' => 'A library scan is already running. Try again when it finishes.',
            ], 409);
        }

        $targets = $organizedScan->resolveTargets();

        if ($targets['folders'] === []) {
            return response()->json([
                'success' => false,
                'message' => 'There are no organized files inside your library folders to scan.',
                'skipped_outside_library' => $targets['skipped_outside_library'],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'init' => $organizedScan->start($targets['folders']),
            'status' => $libraryScanner->getScanStatus(),
            'folders' => array_column($targets['folders'], 'path'),
            'skipped_outside_library' => $targets['skipped_outside_library'],
            'copy_duplicates' => $targets['copy_duplicates'],
        ]);
    }

    public function index(): Response
    {
        $defaultDir = str_replace('\\', '/', base_path('storage/app/media'));
        if (! file_exists($defaultDir)) {
            @mkdir($defaultDir, 0755, true);
        }

        return Inertia::render('Organizer/Index', [
            'defaultMovieTemplate' => AppSetting::get('movie_naming_template', '{Type}/{Genre}/{Collection}/{Title} ({Year})/{Title} ({Year}) [{CleanResolution}].{ext}'),
            'defaultSeriesTemplate' => AppSetting::get('series_naming_template', '{Type}/{Title} ({Year})/Season {Season:02}/{Title} - S{Season:02}E{Episode:02} - {EpisodeTitle} [{CleanResolution}].{ext}'),
            'defaultWorkingDir' => LibraryPaths::root(),
            'watcherStatus' => $this->watcher->getStatus(),
        ]);
    }

    /**
     * List the library's movie and episode files that still exist on disk, in organizer-file shape.
     * Rows are streamed in chunks with only the needed columns so large libraries stay memory-bounded.
     */
    public function loadFromVirtualLibrary(): JsonResponse
    {
        $files = [];

        $movies = MediaItem::query()
            ->select([
                'id', 'title', 'original_title', 'original_language', 'origin_country',
                'tmdb_id', 'imdb_id', 'release_year', 'resolution', 'video_codec',
                'file_path', 'file_size_bytes', 'collection_name',
            ])
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->with([
                'subtitles:id,subtitlable_type,subtitlable_id,language,file_path',
                'genres:id,name_en',
            ])
            ->lazy(500);

        foreach ($movies as $m) {
            if (! file_exists($m->file_path)) {
                continue;
            }

            $files[] = [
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
        }

        $episodes = Episode::query()
            ->select(['id', 'season_id', 'episode_number', 'resolution', 'video_codec', 'file_path', 'file_size_bytes'])
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->with([
                'season:id,series_id,season_number',
                'season.series:id,title,original_title,original_language,origin_country,tmdb_id,imdb_id',
                'season.series.genres:id,name_en',
                'subtitles:id,subtitlable_type,subtitlable_id,language,file_path',
            ])
            ->lazy(500);

        foreach ($episodes as $ep) {
            if (! file_exists($ep->file_path)) {
                continue;
            }

            $series = $ep->season?->series;

            $files[] = [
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
        }

        return response()->json([
            'count' => count($files),
            'files' => $files,
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_path' => 'required|string',
            'recursive' => 'boolean',
        ]);

        $files = $this->scanner->scanDirectory($validated['source_path'], $validated['recursive'] ?? true);

        return response()->json([
            'count' => count($files),
            'files' => $files,
        ]);
    }

    public function dryRun(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'files' => 'required|array',
            'target_root' => 'required|string',
            'movie_template' => 'nullable|string',
            'series_template' => 'nullable|string',
            'title_language' => 'nullable|string|in:english,arabic,original',
            'fetch_episode_titles' => 'nullable|boolean',
        ]);

        $fetchEpisodeTitles = $validated['fetch_episode_titles'] ?? true;
        $files = array_map(function ($f) use ($fetchEpisodeTitles) {
            $f['fetch_episode_titles'] = $fetchEpisodeTitles;

            return $f;
        }, $validated['files']);

        $plan = $this->organizer->generateDryRun(
            $files,
            $validated['target_root'],
            $validated['movie_template'] ?? null,
            $validated['series_template'] ?? null,
            $validated['title_language'] ?? 'original'
        );

        return response()->json([
            'plan' => $plan,
            'total_items' => count($plan),
            'ready_count' => count(array_filter($plan, fn ($i) => ($i['status'] ?? '') === 'ready')),
        ]);
    }

    public function initExecution(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan' => 'required|array',
            'mode' => 'required|in:move,copy',
            'cleanup_empty_folders' => 'nullable|boolean',
            'conflict_strategy' => 'nullable|string|in:skip,rename,overwrite,keep_higher_quality',
        ]);

        $state = $this->organizer->initExecution(
            $validated['plan'],
            $validated['mode'],
            $validated['cleanup_empty_folders'] ?? true,
            $validated['conflict_strategy'] ?? 'rename'
        );

        return response()->json([
            'success' => true,
            'status' => $state,
        ]);
    }

    public function processBatch(Request $request): JsonResponse
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        ignore_user_abort(true);

        $batchSize = (int) $request->input('batch_size', 1);
        $result = $this->organizer->processNextBatch($batchSize);

        return response()->json([
            'success' => true,
            'has_more' => $result['has_more'],
            'status' => $result['status'],
        ]);
    }

    public function getExecutionStatus(): JsonResponse
    {
        return response()->json($this->organizer->getExecutionStatus());
    }

    public function pauseExecution(): JsonResponse
    {
        return response()->json($this->organizer->pauseExecution());
    }

    public function resumeExecution(): JsonResponse
    {
        return response()->json($this->organizer->resumeExecution());
    }

    public function cancelExecution(): JsonResponse
    {
        return response()->json($this->organizer->cancelExecution());
    }

    public function execute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan' => 'required|array',
            'mode' => 'required|in:move,copy',
            'conflict_strategy' => 'nullable|string|in:skip,rename,overwrite,keep_higher_quality',
        ]);

        $result = $this->organizer->execute(
            $validated['plan'],
            $validated['mode'],
            true,
            $validated['conflict_strategy'] ?? 'rename'
        );

        return response()->json($result);
    }

    public function getWatcherStatus(): JsonResponse
    {
        return response()->json($this->watcher->getStatus());
    }

    public function toggleWatcher(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $this->watcher->setEnabled($validated['enabled']);

        return response()->json($this->watcher->getStatus());
    }

    public function updateWatchedFolders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|in:add,remove',
            'path' => 'required|string',
        ]);

        if ($validated['action'] === 'add') {
            $folders = $this->watcher->addFolder($validated['path']);
        } else {
            $folders = $this->watcher->removeFolder($validated['path']);
        }

        return response()->json([
            'success' => true,
            'folders' => $folders,
            'status' => $this->watcher->getStatus(),
        ]);
    }

    public function runWatcherNow(Request $request): JsonResponse
    {
        $dryRunOnly = (bool) $request->input('dry_run', true);
        $result = $this->watcher->checkAndOrganize($dryRunOnly);

        return response()->json($result);
    }

    public function browseDirectory(Request $request): JsonResponse
    {
        $path = $request->query('path');
        $result = $this->scanner->browseDirectory($path ? (string) $path : null);

        return response()->json($result);
    }

    public function startPlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_path' => 'nullable|string',
            'target_root' => 'required|string',
            'movie_template' => 'nullable|string',
            'series_template' => 'nullable|string',
            'source_mode' => 'nullable|string|in:virtual,folder',
            'recursive' => 'nullable|boolean',
            'files' => 'nullable|array',
            'title_language' => 'nullable|string|in:english,arabic,original',
            'fetch_episode_titles' => 'nullable|boolean',
        ]);

        $result = $this->organizer->startPlanJob(
            $validated['source_path'] ?? '',
            $validated['target_root'],
            $validated['movie_template'] ?? null,
            $validated['series_template'] ?? null,
            $validated['source_mode'] ?? 'folder',
            $validated['recursive'] ?? true,
            [
                'files' => $validated['files'] ?? null,
                'title_language' => $validated['title_language'] ?? 'original',
                'fetch_episode_titles' => $validated['fetch_episode_titles'] ?? true,
            ]
        );

        return response()->json($result, ($result['success'] ?? true) ? 200 : 422);
    }

    public function initPlan(Request $request): JsonResponse
    {
        return $this->startPlan($request);
    }

    public function processPlanBatch(Request $request): JsonResponse
    {
        $batchSize = (int) $request->input('batch_size', 15);
        $result = $this->organizer->processPlanJobBatch($batchSize);

        return response()->json($result);
    }

    public function getPlanStatus(): JsonResponse
    {
        return response()->json($this->organizer->getPlanJobStatus());
    }

    public function pausePlan(): JsonResponse
    {
        return response()->json($this->organizer->pausePlanJob());
    }

    public function resumePlan(): JsonResponse
    {
        return response()->json($this->organizer->resumePlanJob());
    }

    public function cancelPlan(): JsonResponse
    {
        return response()->json($this->organizer->cancelPlanJob());
    }

    public function getOfflineCatalogStatus(
        OfflineCatalogService $catalog,
        TmdbProvider $tmdb,
        OmdbProvider $omdb
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'stats' => $catalog->getStats(),
            'providers' => [
                'tmdb_configured' => $tmdb->isConfigured(),
                'omdb_configured' => $omdb->isConfigured(),
            ],
        ]);
    }

    public function syncOfflineCatalog(
        Request $request,
        OfflineCatalogService $catalog,
        TmdbProvider $tmdb,
        OmdbProvider $omdb
    ): JsonResponse {
        $validated = $request->validate([
            'source' => 'nullable|string|in:all,imdb,tmdb,omdb,local',
            'min_votes' => 'nullable|integer|min:0|max:50000',
            'tmdb_pages' => 'nullable|integer|min:1|max:50',
            'omdb_limit' => 'nullable|integer|min:1|max:100',
            'backfill_db' => 'nullable|boolean',
        ]);

        $source = $validated['source'] ?? 'local';
        $minVotes = (int) ($validated['min_votes'] ?? 200);
        $tmdbPages = (int) ($validated['tmdb_pages'] ?? 5);
        $omdbLimit = (int) ($validated['omdb_limit'] ?? 30);
        $backfillDb = (bool) ($validated['backfill_db'] ?? false);

        /** @var array<string, mixed> $results */
        $results = [];

        if ($source === 'local' || $source === 'all') {
            $results['local'] = $catalog->syncLocalLibrary(false);
        }

        if ($source === 'imdb' || $source === 'all') {
            try {
                $results['imdb'] = $catalog->syncImdbFromRemote($minVotes);
            } catch (\Throwable $e) {
                $results['imdb'] = ['error' => $e->getMessage()];
                if ($source === 'imdb') {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                        'results' => $results,
                        'stats' => $catalog->getStats(),
                    ], 502);
                }
            }
        }

        if ($source === 'tmdb' || $source === 'all') {
            $results['tmdb'] = $catalog->syncTmdbPack($tmdb, $tmdbPages);
        }

        if ($source === 'omdb' || $source === 'all') {
            $results['omdb'] = $catalog->enrichMissingWithOmdb($omdb, $omdbLimit);
        }

        if ($backfillDb) {
            $results['backfill'] = $catalog->syncLocalLibrary(true);
        }

        return response()->json([
            'success' => true,
            'source' => $source,
            'results' => $results,
            'stats' => $catalog->getStats(),
            'providers' => [
                'tmdb_configured' => $tmdb->isConfigured(),
                'omdb_configured' => $omdb->isConfigured(),
            ],
        ]);
    }

    public function getExecutionHistory(OrganizerRunHistoryService $history): JsonResponse
    {
        return response()->json([
            'success' => true,
            'runs' => $history->listRuns(),
        ]);
    }

    public function undoExecutionRun(string $runId, OrganizerRunHistoryService $history): JsonResponse
    {
        $result = $history->undoRun($runId);
        if (! empty($result['not_found'])) {
            return response()->json($result, 404);
        }
        if (! empty($result['already_undone'])) {
            return response()->json($result, 422);
        }

        return response()->json($result, $result['success'] ? 200 : 207);
    }

    public function auditLibrary(Request $request, OrganizerLibraryAuditService $auditService): JsonResponse
    {
        $validated = $request->validate([
            'library_root' => 'nullable|string',
            'include_online' => 'nullable|boolean',
        ]);

        $root = ! empty($validated['library_root'])
            ? (string) $validated['library_root']
            : LibraryPaths::root();

        if ($root === '') {
            return response()->json([
                'success' => false,
                'message' => 'Library root directory is not configured.',
            ], 422);
        }

        return response()->json(array_merge(
            ['success' => true],
            $auditService->audit($root, (bool) ($validated['include_online'] ?? false))
        ));
    }

    public function mergeSplitSeries(Request $request, OrganizerLibraryAuditService $auditService): JsonResponse
    {
        $validated = $request->validate([
            'library_root' => 'nullable|string',
            'groups' => 'nullable|array',
        ]);

        $groups = $validated['groups'] ?? null;
        if (! is_array($groups)) {
            $root = ! empty($validated['library_root'])
                ? (string) $validated['library_root']
                : LibraryPaths::root();
            $audit = $auditService->audit($root, false);
            $groups = $audit['split_series_folders'];
        }

        $merged = $auditService->mergeSplitSeriesFolders(array_values($groups));

        return response()->json([
            'success' => true,
            'merged_count' => count($merged),
            'results' => $merged,
        ]);
    }

    public function identifyMedia(
        Request $request,
        TmdbProvider $tmdb,
        OmdbProvider $omdb,
        ZeroKeyGenreClassifierService $classifier
    ): JsonResponse {
        $validated = $request->validate([
            'query' => 'required|string|min:1|max:200',
            'type' => 'nullable|string|in:movie,series',
            'year' => 'nullable|integer|min:1880|max:2100',
        ]);

        $query = trim((string) $validated['query']);
        $type = $validated['type'] ?? 'movie';
        $year = isset($validated['year']) ? (int) $validated['year'] : null;

        /** @var list<array<string, mixed>> $results */
        $results = [];

        if ($tmdb->isConfigured()) {
            $hits = $type === 'series'
                ? $tmdb->searchSeries($query, $year)
                : $tmdb->searchMovie($query, $year);

            if ($hits === [] && $year !== null) {
                $hits = $type === 'series'
                    ? $tmdb->searchSeries($query, null)
                    : $tmdb->searchMovie($query, null);
            }

            foreach (array_slice($hits, 0, 5) as $hit) {
                $tmdbId = $hit['tmdb_id'] ?? ($hit['id'] ?? null);
                $details = $tmdbId ? ($type === 'series' ? $tmdb->getSeriesDetails($tmdbId) : $tmdb->getMovieDetails($tmdbId)) : null;
                $merged = is_array($details) ? $details : $hit;
                $genres = is_array($merged['genres'] ?? null) ? $merged['genres'] : [];
                $classification = $classifier->classify(
                    (string) ($merged['title'] ?? $query),
                    $merged['collection_name'] ?? null,
                    $genres,
                    [
                        'original_language' => $merged['original_language'] ?? null,
                        'origin_country' => $merged['origin_country'] ?? null,
                        'original_title' => $merged['original_title'] ?? null,
                        'metadata_source' => 'tmdb',
                    ]
                );

                $results[] = [
                    'provider' => 'TMDb',
                    'media_type' => $type,
                    'tmdb_id' => isset($merged['tmdb_id']) ? (int) $merged['tmdb_id'] : null,
                    'imdb_id' => $merged['imdb_id'] ?? null,
                    'title' => (string) ($merged['title'] ?? ''),
                    'original_title' => $merged['original_title'] ?? null,
                    'release_year' => $merged['release_year'] ?? null,
                    'end_year' => $merged['end_year'] ?? null,
                    'original_language' => $merged['original_language'] ?? null,
                    'origin_country' => $merged['origin_country'] ?? null,
                    'collection_name' => $merged['collection_name'] ?? null,
                    'poster_path' => $merged['poster_path'] ?? null,
                    'genres' => $genres,
                    'recommended_genre' => $classification['primary'],
                    'rating' => $merged['rating'] ?? null,
                ];
            }
        }

        if ($results === [] && $omdb->isConfigured()) {
            $hits = $type === 'series'
                ? $omdb->searchSeries($query, $year)
                : $omdb->searchMovie($query, $year);

            foreach (array_slice($hits, 0, 5) as $hit) {
                $imdbId = $hit['imdb_id'] ?? null;
                $details = $imdbId ? $omdb->getMovieDetails((string) $imdbId) : null;
                $merged = is_array($details) ? $details : $hit;
                $genres = is_array($merged['genres'] ?? null) ? $merged['genres'] : [];
                $classification = $classifier->classify(
                    (string) ($merged['title'] ?? $query),
                    null,
                    $genres,
                    [
                        'original_language' => $merged['original_language'] ?? null,
                        'origin_country' => $merged['origin_country'] ?? null,
                        'metadata_source' => 'omdb',
                    ]
                );

                $results[] = [
                    'provider' => 'OMDb',
                    'media_type' => $type,
                    'tmdb_id' => null,
                    'imdb_id' => $imdbId,
                    'title' => (string) ($merged['title'] ?? ''),
                    'original_title' => null,
                    'release_year' => $merged['release_year'] ?? null,
                    'end_year' => $merged['end_year'] ?? null,
                    'original_language' => $merged['original_language'] ?? null,
                    'origin_country' => $merged['origin_country'] ?? null,
                    'collection_name' => null,
                    'poster_path' => $merged['poster_path'] ?? null,
                    'genres' => $genres,
                    'recommended_genre' => $classification['primary'],
                    'rating' => $merged['rating'] ?? null,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'results' => $results,
        ]);
    }

    public function pinCatalogMatch(Request $request, OfflineCatalogService $catalog): JsonResponse
    {
        $validated = $request->validate([
            'media_type' => 'required|string|in:movie,series',
            'title' => 'required|string|max:255',
            'original_title' => 'nullable|string|max:255',
            'release_year' => 'nullable|integer|min:1880|max:2100',
            'end_year' => 'nullable|integer|min:1880|max:2100',
            'primary_genre' => 'nullable|string|max:80',
            'genres' => 'nullable|array',
            'original_language' => 'nullable|string|max:10',
            'origin_country' => 'nullable|string|max:10',
            'tmdb_id' => 'nullable|integer|min:1',
            'imdb_id' => 'nullable|string|max:32',
            'collection_name' => 'nullable|string|max:255',
            'filename_stem' => 'nullable|string|max:255',
        ]);

        /** @var list<string> $genres */
        $genres = [];
        if (! empty($validated['primary_genre'])) {
            $genres[] = trim((string) $validated['primary_genre']);
        }
        foreach ($validated['genres'] ?? [] as $g) {
            $gClean = trim((string) $g);
            if ($gClean !== '' && ! in_array($gClean, $genres, true)) {
                $genres[] = $gClean;
            }
        }

        $aliases = [];
        if (! empty($validated['filename_stem'])) {
            $aliases[] = trim((string) $validated['filename_stem']);
        }

        $catalogId = $catalog->pinManualMatch([
            'media_type' => $validated['media_type'] === 'series' ? 's' : 'm',
            'title' => trim((string) $validated['title']),
            'original_title' => $validated['original_title'] ?? null,
            'release_year' => $validated['release_year'] ?? null,
            'end_year' => $validated['end_year'] ?? null,
            'original_language' => $validated['original_language'] ?? null,
            'origin_country' => $validated['origin_country'] ?? null,
            'tmdb_id' => $validated['tmdb_id'] ?? null,
            'imdb_id' => $validated['imdb_id'] ?? null,
            'collection_name' => $validated['collection_name'] ?? null,
            'genres' => $genres,
            'aliases' => $aliases,
            'popularity' => 1000.0,
        ]);

        return response()->json([
            'success' => true,
            'catalog_id' => $catalogId,
            'stats' => $catalog->getStats(),
        ]);
    }

    public function getClassificationPreferences(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'preferences' => $this->readClassificationPreferences(),
        ]);
    }

    public function updateClassificationPreferences(Request $request): JsonResponse
    {
        $allowedFallbacks = array_merge(ZeroKeyGenreClassifierService::GENRES, [ZeroKeyGenreClassifierService::FALLBACK_GENRE]);

        $validated = $request->validate([
            'default_fallback_genre' => 'nullable|string|in:'.implode(',', $allowedFallbacks),
            'priority_arabic' => 'nullable|boolean',
            'priority_indian' => 'nullable|boolean',
            'priority_animation' => 'nullable|boolean',
            'online_enrichment' => 'nullable|boolean',
        ]);

        if (isset($validated['default_fallback_genre'])) {
            AppSetting::set('organizer_default_fallback_genre', $validated['default_fallback_genre']);
        }
        if (array_key_exists('priority_arabic', $validated)) {
            AppSetting::set('organizer_priority_arabic', $validated['priority_arabic'] ? '1' : '0');
        }
        if (array_key_exists('priority_indian', $validated)) {
            AppSetting::set('organizer_priority_indian', $validated['priority_indian'] ? '1' : '0');
        }
        if (array_key_exists('priority_animation', $validated)) {
            AppSetting::set('organizer_priority_animation', $validated['priority_animation'] ? '1' : '0');
        }
        if (array_key_exists('online_enrichment', $validated)) {
            AppSetting::set('organizer_online_enrichment', $validated['online_enrichment'] ? '1' : '0');
        }

        return response()->json([
            'success' => true,
            'preferences' => $this->readClassificationPreferences(),
        ]);
    }

    /**
     * @return array{
     *     default_fallback_genre: string,
     *     priority_arabic: bool,
     *     priority_indian: bool,
     *     priority_animation: bool,
     *     online_enrichment: bool
     * }
     */
    protected function readClassificationPreferences(): array
    {
        $toBool = static fn (mixed $v): bool => ! in_array($v, ['0', 0, false, 'false', 'off'], true);

        return [
            'default_fallback_genre' => (string) AppSetting::get('organizer_default_fallback_genre', ZeroKeyGenreClassifierService::FALLBACK_GENRE),
            'priority_arabic' => $toBool(AppSetting::get('organizer_priority_arabic', '1')),
            'priority_indian' => $toBool(AppSetting::get('organizer_priority_indian', '1')),
            'priority_animation' => $toBool(AppSetting::get('organizer_priority_animation', '1')),
            'online_enrichment' => $toBool(AppSetting::get('organizer_online_enrichment', '1')),
        ];
    }
}
