<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchAcquireSubtitlesRequest;
use App\Http\Requests\DownloadSubtitleRequest;
use App\Http\Requests\GenerateArabicSubtitleRequest;
use App\Http\Requests\ShiftSubtitleTimingRequest;
use App\Http\Requests\SubtitleHealthCheckRequest;
use App\Http\Requests\UpdateSubtitleRequest;
use App\Http\Requests\UploadSubtitleRequest;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\MediaSubtitleSyncService;
use App\Services\Subtitles\OpenSubtitlesService;
use App\Services\Subtitles\SubDlService;
use App\Services\Subtitles\SubSenseService;
use App\Services\Subtitles\SubtitleBatchAcquireService;
use App\Services\Subtitles\SubtitleHealthCheckService;
use App\Services\Subtitles\SubtitleLanguageDetectorService;
use App\Services\Subtitles\SubtitleLanguageRegistry;
use App\Services\Subtitles\SubtitleManagerService;
use App\Services\Subtitles\SubtitleSearchService;
use App\Services\Subtitles\SubtitleTranslatorService;
use App\Services\Subtitles\SubtitleValidatorService;
use App\Services\Subtitles\YtsSubsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

class SubtitleController extends Controller
{
    public function __construct(
        protected SubtitleManagerService $manager,
        protected OpenSubtitlesService $openSubtitles,
        protected SubDlService $subDl,
        protected SubSenseService $subSense,
        protected YtsSubsService $ytsSubs,
        protected SubtitleSearchService $searchService,
        protected MediaSubtitleSyncService $syncService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Subtitles/Index', [
            'missingSubtitles' => Inertia::defer(fn (): array => $this->manager->findMissingSubtitles()),
            'initialStats' => Inertia::defer(fn (): array => $this->computeLibraryStats()),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        return response()->json($this->searchService->search([
            'query' => $request->input('query', $request->input('q', '')),
            'imdb_id' => $request->input('imdb_id'),
            'language' => (string) $request->input('language', $request->input('languages', 'ar,en')),
            'media_id' => $request->input('media_id', $request->input('id')),
            'media_type' => $request->input('media_type', $request->input('type', 'movie')),
            'season_number' => $request->input('season_number'),
            'episode_number' => $request->input('episode_number'),
            'year' => $request->input('year'),
        ]));
    }

    public function verifyEngine(Request $request): JsonResponse
    {
        $lang = $request->input('language', 'ar');
        $mediaType = $request->input('media_type', 'movie');

        $context = $this->searchService->resolveMediaContext(
            $request->input('media_id'),
            $mediaType,
            $request->input('query', ''),
            null,
            $request->input('season_number'),
            $request->input('episode_number'),
            $request->input('year'),
        );
        $query = $context['query'];
        $imdbId = $context['imdb_id'];
        $season = $context['season'];
        $episode = $context['episode'];
        $year = $context['year'];

        $allResults = [];

        // 1. SubSense
        if ($imdbId) {
            $subSenseResults = $this->subSense->searchSubtitles([
                'imdb_id' => $imdbId,
                'type' => $mediaType,
                'season_number' => $season,
                'episode_number' => $episode,
                'language' => $lang,
            ]);
            $allResults = array_merge($allResults, $subSenseResults);
        }

        // 2. YTS
        if ($mediaType === 'movie' && ($imdbId || $query)) {
            $ytsResults = $this->ytsSubs->searchSubtitles([
                'imdb_id' => $imdbId,
                'query' => $query,
                'language' => $lang,
            ]);
            $allResults = array_merge($allResults, $ytsResults);
        }

        // 3. OpenSubtitles
        $searchParams = [
            'query' => $query,
            'imdb_id' => $imdbId,
            'language' => $lang,
            'type' => $mediaType,
            'season_number' => $season,
            'episode_number' => $episode,
            'year' => $year,
        ];
        $openSubs = $this->openSubtitles->searchSubtitles($searchParams);
        $allResults = array_merge($allResults, $openSubs);

        // 4. SubDL
        $subDl = $this->subDl->searchSubtitles(
            $query,
            $year ? (int) $year : null,
            array_map('strtoupper', explode(',', $lang)),
            $mediaType,
            $season ? (int) $season : null,
            $episode ? (int) $episode : null
        );
        $allResults = array_merge($allResults, $subDl);

        $hasApiKey = ! empty($this->openSubtitles->getApiKey());

        return response()->json([
            'success' => true,
            'query' => $query,
            'language' => $lang,
            'imdb_id' => $imdbId,
            'api_key_configured' => $hasApiKey,
            'engine_status' => [
                'subsense' => 'Online (Stremio Multi-Provider Aggregator — Free, No Key)',
                'yts_subs' => 'Online (YTS-Subs Direct Engine — Free, No Key)',
                'opensubtitles_rest' => $hasApiKey ? 'Online (REST API — Full Arabic Coverage)' : 'Offline (No API Key — Optional)',
                'opensubtitles_v3' => 'Online (Stremio v3 Legacy Fallback)',
                'subdl' => 'Online (SubDL API v1 Engine)',
                'hash_matcher' => 'Ready (64-bit Audio Sync Checksum)',
            ],
            'results' => $allResults,
        ]);
    }

    public function downloadForMedia(DownloadSubtitleRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $model = $validated['media_type'] === 'movie'
            ? MediaItem::findOrFail((int) $validated['media_id'])
            : Episode::findOrFail((int) $validated['media_id']);

        $subtitle = $this->manager->downloadAndAttachRealSubtitle(
            $model,
            $validated['language'],
            $request->input('download_url'),
            $request->input('release') ?? $request->input('file_name'),
            $request->input('source'),
            $request->input('file_id')
        );

        if (! $subtitle) {
            return response()->json([
                'status' => 'error',
                'message' => 'No genuine subtitle could be downloaded for this item and language.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'subtitle' => $subtitle,
        ]);
    }

    public function generateArabic(GenerateArabicSubtitleRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $model = $validated['media_type'] === 'movie'
            ? MediaItem::findOrFail((int) $validated['media_id'])
            : Episode::findOrFail((int) $validated['media_id']);

        $subtitle = $this->manager->generateArabicSubtitle($model, $validated['subtitle_id'] ?? null);

        if (! $subtitle) {
            return response()->json([
                'status' => 'error',
                'message' => 'No English subtitle was found or could be downloaded/translated to Arabic for this item.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Arabic subtitle successfully translated from English and attached.',
            'subtitle' => $subtitle,
        ]);
    }

    public function forMedia(Request $request): JsonResponse
    {
        $id = (int) $request->input('id');

        $model = $request->input('type', 'movie') === 'episode'
            ? Episode::find((int) $id)
            : MediaItem::find((int) $id);

        if (! $model) {
            return response()->json(['subtitles' => []]);
        }

        return response()->json(['subtitles' => $this->syncService->subtitlesFor($model)]);
    }

    public function stats(): JsonResponse
    {
        return response()->json($this->computeLibraryStats());
    }

    public function library(Request $request): JsonResponse
    {
        $type = in_array($request->input('type', 'all'), ['all', 'movie', 'series'], true)
            ? (string) $request->input('type', 'all')
            : 'all';
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $language = strtolower(trim((string) $request->input('language', '')));
        $perPage = max(5, min(100, (int) $request->input('per_page', 24)));
        $page = max(1, (int) $request->input('page', 1));

        $rows = [];

        if ($type === 'all' || $type === 'movie') {
            $movieQuery = MediaItem::query()
                ->select(['id', 'title', 'title_ar', 'release_year', 'poster_path', 'file_path'])
                ->with(['subtitles:id,subtitlable_type,subtitlable_id,language,language_name,format,file_path,is_embedded,is_default'])
                ->orderBy('title');

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $movieQuery->where(function ($q) use ($needle): void {
                    $q->whereRaw('LOWER(title) LIKE ?', ["%{$needle}%"])
                        ->orWhereRaw('LOWER(COALESCE(title_ar, "")) LIKE ?', ["%{$needle}%"]);
                });
            }

            foreach ($movieQuery->get() as $movie) {
                $subs = $movie->subtitles;
                $formattedSubs = $subs->map(fn (Subtitle $s): array => $this->formatSubtitleRow($s))->values()->all();
                $hasAr = $subs->contains(fn (Subtitle $s): bool => strtolower((string) $s->language) === 'ar');
                $hasEn = $subs->contains(fn (Subtitle $s): bool => strtolower((string) $s->language) === 'en');
                $issueCount = collect($formattedSubs)->where('has_issue', true)->count();

                $item = [
                    'kind' => 'movie',
                    'id' => $movie->id,
                    'title' => $movie->title,
                    'title_ar' => $movie->title_ar,
                    'year' => $movie->release_year,
                    'poster_path' => $movie->poster_path,
                    'file_path' => $movie->file_path,
                    'has_arabic' => $hasAr,
                    'has_english' => $hasEn,
                    'track_count' => count($formattedSubs),
                    'issue_count' => $issueCount,
                    'episodes_count' => null,
                    'ar_covered' => $hasAr ? 1 : 0,
                    'en_covered' => $hasEn ? 1 : 0,
                    'subtitles' => $formattedSubs,
                ];

                if ($this->matchesLibraryFilter($item, $status, $language)) {
                    $rows[] = $item;
                }
            }
        }

        if ($type === 'all' || $type === 'series') {
            $seriesQuery = Series::query()
                ->select(['id', 'title', 'title_ar', 'release_year', 'poster_path', 'folder_path'])
                ->withCount(['seasons', 'episodes'])
                ->orderBy('title');

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $seriesQuery->where(function ($q) use ($needle): void {
                    $q->whereRaw('LOWER(title) LIKE ?', ["%{$needle}%"])
                        ->orWhereRaw('LOWER(COALESCE(title_ar, "")) LIKE ?', ["%{$needle}%"]);
                });
            }

            $seriesList = $seriesQuery->get();
            $seriesIds = $seriesList->pluck('id')->all();

            // Preload episode-to-series map and episode subtitles in 2 indexed queries
            $episodes = Episode::query()
                ->whereIn('series_id', $seriesIds)
                ->select(['id', 'series_id'])
                ->get();
            $episodeSeriesMap = [];
            foreach ($episodes as $ep) {
                $episodeSeriesMap[$ep->id] = $ep->series_id;
            }

            $seriesAgg = [];
            Subtitle::query()
                ->where('subtitlable_type', Episode::class)
                ->whereIn('subtitlable_id', array_keys($episodeSeriesMap))
                ->select(['id', 'subtitlable_id', 'language', 'language_name', 'file_path', 'is_embedded'])
                ->chunkById(1000, function ($chunk) use (&$seriesAgg, $episodeSeriesMap): void {
                    foreach ($chunk as $sub) {
                        $sid = $episodeSeriesMap[$sub->subtitlable_id] ?? null;
                        if ($sid === null) {
                            continue;
                        }
                        if (! isset($seriesAgg[$sid])) {
                            $seriesAgg[$sid] = [
                                'tracks' => 0,
                                'ar_episodes' => [],
                                'en_episodes' => [],
                                'langs' => [],
                                'issues' => 0,
                            ];
                        }
                        $seriesAgg[$sid]['tracks']++;
                        $code = strtolower((string) $sub->language);
                        $seriesAgg[$sid]['langs'][$code] = true;
                        if ($code === 'ar') {
                            $seriesAgg[$sid]['ar_episodes'][$sub->subtitlable_id] = true;
                        } elseif ($code === 'en') {
                            $seriesAgg[$sid]['en_episodes'][$sub->subtitlable_id] = true;
                        }
                        if ($this->subtitleRowHasIssue($sub)) {
                            $seriesAgg[$sid]['issues']++;
                        }
                    }
                });

            foreach ($seriesList as $series) {
                $agg = $seriesAgg[$series->id] ?? [
                    'tracks' => 0,
                    'ar_episodes' => [],
                    'en_episodes' => [],
                    'langs' => [],
                    'issues' => 0,
                ];
                $epCount = (int) $series->episodes_count;
                $arCovered = count($agg['ar_episodes']);
                $enCovered = count($agg['en_episodes']);

                $item = [
                    'kind' => 'series',
                    'id' => $series->id,
                    'title' => $series->title,
                    'title_ar' => $series->title_ar,
                    'year' => $series->release_year,
                    'poster_path' => $series->poster_path,
                    'file_path' => $series->folder_path,
                    'has_arabic' => $epCount > 0 && $arCovered >= $epCount,
                    'has_english' => $epCount > 0 && $enCovered >= $epCount,
                    'track_count' => $agg['tracks'],
                    'issue_count' => $agg['issues'],
                    'seasons_count' => (int) $series->seasons_count,
                    'episodes_count' => $epCount,
                    'ar_covered' => $arCovered,
                    'en_covered' => $enCovered,
                    'languages' => array_keys($agg['langs']),
                    'subtitles' => [],
                ];

                if ($this->matchesLibraryFilter($item, $status, $language)) {
                    $rows[] = $item;
                }
            }
        }

        usort($rows, fn (array $a, array $b): int => strcasecmp((string) $a['title'], (string) $b['title']));

        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($page, $lastPage);
        $paged = array_slice($rows, ($currentPage - 1) * $perPage, $perPage);

        return response()->json([
            'data' => $paged,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    public function seriesDetails(Series $series): JsonResponse
    {
        $seasons = $series->seasons()
            ->with(['episodes' => function ($q): void {
                $q->orderBy('episode_number')
                    ->with(['subtitles' => fn ($sq) => $sq->orderByDesc('is_default')->orderBy('language')]);
            }])
            ->orderBy('season_number')
            ->get();

        $formattedSeasons = $seasons->map(function ($season) use ($series): array {
            $arCount = 0;
            $enCount = 0;

            $episodes = $season->episodes->map(function (Episode $ep) use ($series, &$arCount, &$enCount): array {
                $subs = $ep->subtitles->map(fn (Subtitle $s): array => $this->formatSubtitleRow($s))->values()->all();
                $hasAr = $ep->subtitles->contains(fn (Subtitle $s): bool => strtolower((string) $s->language) === 'ar');
                $hasEn = $ep->subtitles->contains(fn (Subtitle $s): bool => strtolower((string) $s->language) === 'en');
                if ($hasAr) {
                    $arCount++;
                }
                if ($hasEn) {
                    $enCount++;
                }

                return [
                    'id' => $ep->id,
                    'kind' => 'episode',
                    'series_title' => $series->title,
                    'season_number' => $ep->season_number,
                    'episode_number' => $ep->episode_number,
                    'title' => $ep->title,
                    'file_path' => $ep->file_path,
                    'has_arabic' => $hasAr,
                    'has_english' => $hasEn,
                    'issue_count' => collect($subs)->where('has_issue', true)->count(),
                    'subtitles' => $subs,
                ];
            })->values()->all();

            return [
                'id' => $season->id,
                'season_number' => $season->season_number,
                'title' => $season->title,
                'episodes_count' => count($episodes),
                'ar_covered' => $arCount,
                'en_covered' => $enCount,
                'episodes' => $episodes,
            ];
        })->values()->all();

        return response()->json([
            'series' => [
                'id' => $series->id,
                'title' => $series->title,
                'title_ar' => $series->title_ar,
                'year' => $series->release_year,
                'poster_path' => $series->poster_path,
            ],
            'seasons' => $formattedSeasons,
        ]);
    }

    public function preview(
        Subtitle $subtitle,
        SubtitleValidatorService $validator,
        SubtitleLanguageDetectorService $languageDetector,
        EmbeddedSubtitleDetectorService $embeddedDetector,
    ): JsonResponse {
        @set_time_limit(0);

        $rawContent = null;
        $format = strtolower((string) ($subtitle->format ?: 'srt'));

        if ($subtitle->is_embedded) {
            if (EmbeddedSubtitleDetectorService::isBitmapCodec((string) $subtitle->format)) {
                return response()->json(['message' => 'Image-based bitmap subtitles (PGS/DVD) cannot be previewed as text without OCR.'], 422);
            }
            $parent = $subtitle->subtitlable;
            $videoPath = ($parent instanceof MediaItem || $parent instanceof Episode) ? (string) ($parent->file_path ?? '') : '';
            $resolvedVideo = $this->resolveExistingPath($videoPath);
            if ($resolvedVideo === null) {
                return response()->json(['message' => 'Parent video file not found on disk.'], 404);
            }
            $streamIndex = $this->parseEmbeddedIndex((string) ($subtitle->file_path ?? ''));
            if ($streamIndex === null) {
                return response()->json(['message' => 'Invalid embedded stream reference.'], 422);
            }
            $rawContent = $embeddedDetector->extractToWebVtt($resolvedVideo, $streamIndex);
            $format = 'vtt';
            if (trim($rawContent) === '') {
                return response()->json(['message' => 'Unable to extract embedded subtitle preview.'], 422);
            }
        } else {
            $resolvedSub = $this->resolveExistingPath((string) ($subtitle->file_path ?? ''));
            if ($resolvedSub === null) {
                return response()->json(['message' => 'Subtitle file not found on disk.'], 404);
            }
            $rawBytes = @file_get_contents($resolvedSub, false, null, 0, 65536);
            if ($rawBytes === false) {
                return response()->json(['message' => 'Unable to read subtitle file.'], 500);
            }
            $isUtf8 = mb_check_encoding($rawBytes, 'UTF-8');
            $rawContent = $isUtf8 ? $rawBytes : $languageDetector->sanitizeToUtf8($rawBytes);
        }

        $validation = $subtitle->is_embedded
            ? $validator->validate($rawContent, 'preview.'.$format)
            : $validator->validate($resolvedSub);

        $cues = $this->parsePreviewCues($rawContent, 40);
        $lines = array_slice(preg_split('/\R/', $rawContent) ?: [], 0, 80);

        return response()->json([
            'subtitle' => $this->formatSubtitleRow($subtitle),
            'format' => $format,
            'validation' => $validation,
            'cues' => $cues,
            'raw_excerpt' => implode("\n", $lines),
        ]);
    }

    public function update(UpdateSubtitleRequest $request, Subtitle $subtitle): JsonResponse
    {
        $validated = $request->validated();
        $updates = [];

        if (array_key_exists('language', $validated)) {
            $normalized = SubtitleLanguageRegistry::normalize((string) $validated['language']);
            $normCode = $normalized !== 'und'
                ? $normalized
                : strtolower(trim((string) $validated['language']));
            $updates['language'] = $normCode;
            $updates['language_name'] = ! empty($validated['language_name'])
                ? (string) $validated['language_name']
                : SubtitleLanguageRegistry::nameEn($normCode);
        } elseif (! empty($validated['language_name'])) {
            $updates['language_name'] = (string) $validated['language_name'];
        }

        if (array_key_exists('is_default', $validated)) {
            $isDefault = (bool) $validated['is_default'];
            if ($isDefault) {
                Subtitle::query()
                    ->where('subtitlable_type', $subtitle->subtitlable_type)
                    ->where('subtitlable_id', $subtitle->subtitlable_id)
                    ->where('id', '!=', $subtitle->id)
                    ->update(['is_default' => false]);
            }
            $updates['is_default'] = $isDefault;
        }

        if (! empty($updates)) {
            $subtitle->update($updates);
        }

        return response()->json([
            'status' => 'success',
            'subtitle' => $this->formatSubtitleRow($subtitle->fresh() ?? $subtitle),
        ]);
    }

    public function destroy(Request $request, Subtitle $subtitle): JsonResponse
    {
        $deleteFile = $request->boolean('delete_file', true);
        if (! $subtitle->is_embedded && $deleteFile && $subtitle->file_path) {
            $resolved = $this->resolveExistingPath($subtitle->file_path);
            if ($resolved !== null) {
                File::delete($resolved);
            }
        }

        $subtitle->delete();

        return response()->json([
            'status' => 'success',
            'deleted_id' => $subtitle->id,
        ]);
    }

    public function upload(
        UploadSubtitleRequest $request,
        SubtitleValidatorService $validator,
        SubtitleLanguageDetectorService $languageDetector,
    ): JsonResponse {
        $validated = $request->validated();
        $model = $validated['type'] === 'movie'
            ? MediaItem::findOrFail((int) $validated['id'])
            : Episode::findOrFail((int) $validated['id']);

        $uploadedFile = $request->file('file');
        if (! $uploadedFile instanceof UploadedFile) {
            return response()->json(['message' => 'No subtitle file uploaded.'], 422);
        }
        $originalName = $uploadedFile->getClientOriginalName();
        $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION));
        if (! in_array($ext, ['srt', 'vtt', 'ass', 'ssa', 'sub'], true)) {
            return response()->json([
                'message' => 'Unsupported subtitle extension. Allowed: srt, vtt, ass, ssa, sub.',
            ], 422);
        }

        $rawBytes = File::get($uploadedFile->getRealPath());
        $sanitized = $languageDetector->sanitizeToUtf8($rawBytes);

        $validation = $validator->validate($sanitized, $originalName);
        if (! $validation['is_valid']) {
            return response()->json([
                'message' => 'Uploaded subtitle failed integrity validation.',
                'issues' => $validation['issues'],
            ], 422);
        }

        $langCode = 'und';
        if (! empty($validated['language'])) {
            $norm = SubtitleLanguageRegistry::normalize((string) $validated['language']);
            $langCode = $norm !== 'und' ? $norm : strtolower((string) $validated['language']);
        } else {
            $langCode = $languageDetector->detectLanguage($sanitized, $originalName)['language'];
        }
        $langName = SubtitleLanguageRegistry::nameEn($langCode);

        $destDir = $model->file_path ? pathinfo($model->file_path, PATHINFO_DIRNAME) : storage_path('app/subtitles');
        $baseName = $model->file_path ? pathinfo($model->file_path, PATHINFO_FILENAME) : "{$validated['type']}_{$model->id}";

        if (! File::isDirectory($destDir)) {
            File::makeDirectory($destDir, 0755, true);
        }

        $targetPath = str_replace('\\', '/', "{$destDir}/{$baseName}.{$langCode}.{$ext}");
        File::put($targetPath, $sanitized);

        $isDefault = (bool) ($validated['is_default'] ?? ($langCode === 'ar'));
        if ($isDefault) {
            Subtitle::query()
                ->where('subtitlable_type', get_class($model))
                ->where('subtitlable_id', $model->id)
                ->update(['is_default' => false]);
        }

        $subtitle = Subtitle::updateOrCreate(
            [
                'subtitlable_type' => get_class($model),
                'subtitlable_id' => $model->id,
                'file_path' => $targetPath,
            ],
            [
                'language' => $langCode,
                'language_name' => $langName,
                'format' => $ext,
                'is_embedded' => false,
                'is_default' => $isDefault,
            ]
        );

        return response()->json([
            'status' => 'success',
            'subtitle' => $this->formatSubtitleRow($subtitle),
        ], 201);
    }

    public function extractEmbedded(
        Subtitle $subtitle,
        EmbeddedSubtitleDetectorService $embeddedDetector,
        SubtitleTranslatorService $translator,
    ): JsonResponse {
        @set_time_limit(0);

        if (! $subtitle->is_embedded) {
            return response()->json([
                'message' => 'Only embedded subtitle tracks can be extracted.',
            ], 422);
        }

        if (EmbeddedSubtitleDetectorService::isBitmapCodec((string) $subtitle->format)) {
            return response()->json([
                'message' => 'Image-based bitmap subtitles (PGS/DVD) cannot be extracted as text without OCR.',
            ], 422);
        }

        $parent = $subtitle->subtitlable;
        $videoPath = ($parent instanceof MediaItem || $parent instanceof Episode) ? (string) ($parent->file_path ?? '') : '';
        $resolvedVideo = $this->resolveExistingPath($videoPath);
        if ($resolvedVideo === null) {
            return response()->json(['message' => 'Parent video file not found on disk.'], 404);
        }

        $streamIndex = $this->parseEmbeddedIndex((string) ($subtitle->file_path ?? ''));
        if ($streamIndex === null) {
            return response()->json(['message' => 'Invalid embedded stream index.'], 422);
        }

        $langCode = SubtitleLanguageRegistry::normalize((string) $subtitle->language);
        $langName = SubtitleLanguageRegistry::nameEn($langCode);
        $sourceFormat = strtolower((string) $subtitle->format);
        $outExt = 'srt';
        $outputContent = '';

        if (in_array($sourceFormat, ['ass', 'ssa'], true)) {
            $ass = $embeddedDetector->extractToAss($resolvedVideo, $streamIndex);
            if ($ass !== null && trim($ass) !== '') {
                $outExt = 'ass';
                $outputContent = $ass;
            }
        }

        if ($outputContent === '') {
            $vtt = $embeddedDetector->extractToWebVtt($resolvedVideo, $streamIndex);
            if (trim($vtt) === '') {
                return response()->json(['message' => 'FFmpeg could not extract this subtitle stream.'], 422);
            }
            $outputContent = $translator->convertVttToSrt($vtt);
            $outExt = 'srt';
        }

        $destDir = pathinfo($resolvedVideo, PATHINFO_DIRNAME);
        $baseName = pathinfo($resolvedVideo, PATHINFO_FILENAME);
        $targetPath = str_replace('\\', '/', "{$destDir}/{$baseName}.{$langCode}.{$outExt}");
        File::put($targetPath, $outputContent);

        $extracted = Subtitle::updateOrCreate(
            [
                'subtitlable_type' => $subtitle->subtitlable_type,
                'subtitlable_id' => $subtitle->subtitlable_id,
                'file_path' => $targetPath,
            ],
            [
                'language' => $langCode,
                'language_name' => $langName,
                'format' => $outExt,
                'is_embedded' => false,
                'is_default' => $subtitle->is_default,
            ]
        );

        return response()->json([
            'status' => 'success',
            'subtitle' => $this->formatSubtitleRow($extracted),
        ], 201);
    }

    public function reprobeEmbedded(
        Request $request,
        SubtitleHealthCheckService $healthService,
        EmbeddedSubtitleDetectorService $embeddedDetector,
    ): JsonResponse {
        $type = $request->input('type');
        $id = $request->input('id');

        if ($type && $id) {
            $parent = $type === 'episode'
                ? Episode::findOrFail((int) $id)
                : MediaItem::findOrFail((int) $id);

            $resolvedVideo = $this->resolveExistingPath((string) ($parent->file_path ?? ''));
            if ($resolvedVideo === null) {
                return response()->json(['message' => 'Video file not found on disk.'], 404);
            }

            $tracks = $embeddedDetector->detectEmbeddedSubtitles($resolvedVideo);
            if (! empty($tracks)) {
                $existingRows = Subtitle::query()
                    ->where('subtitlable_type', get_class($parent))
                    ->where('subtitlable_id', $parent->id)
                    ->where('is_embedded', true)
                    ->get();

                $matchedIds = [];
                foreach ($tracks as $track) {
                    $idx = (int) ($track['stream_index'] ?? $track['index'] ?? 0);
                    $codec = (string) ($track['codec'] ?? $track['format'] ?? 'srt');
                    $expectedPath = "embedded:{$idx}:{$resolvedVideo}";

                    $row = $existingRows->first(
                        fn (Subtitle $r): bool => $this->parseEmbeddedIndex((string) ($r->file_path ?? '')) === $idx
                    );
                    if ($row !== null) {
                        $matchedIds[] = $row->id;
                        $row->update([
                            'language' => $track['language'],
                            'language_name' => $track['language_name'],
                            'format' => $codec,
                            'file_path' => $expectedPath,
                        ]);
                    } else {
                        $created = Subtitle::create([
                            'subtitlable_type' => get_class($parent),
                            'subtitlable_id' => $parent->id,
                            'language' => $track['language'],
                            'language_name' => $track['language_name'],
                            'format' => $codec,
                            'file_path' => $expectedPath,
                            'is_embedded' => true,
                            'is_default' => (bool) ($track['is_default'] ?? false),
                        ]);
                        $matchedIds[] = $created->id;
                    }
                }

                foreach ($existingRows as $row) {
                    if (! in_array($row->id, $matchedIds, true)) {
                        $row->delete();
                    }
                }
            }

            $freshSubs = $parent->subtitles()->orderByDesc('is_default')->orderBy('language')->get()
                ->map(fn (Subtitle $s): array => $this->formatSubtitleRow($s))
                ->values()
                ->all();

            return response()->json([
                'status' => 'success',
                'detected_count' => count($tracks),
                'subtitles' => $freshSubs,
            ]);
        }

        $report = $healthService->repairLibrarySubtitles([
            'dry_run' => $request->boolean('dry_run', false),
            'prune_orphans' => $request->boolean('prune_orphans', true),
            'normalize_db_codes' => true,
            'repair_embedded' => true,
            'reprobe_all' => $request->boolean('reprobe_all', false),
            'series_filter' => $request->input('series') ? (string) $request->input('series') : null,
        ]);

        return response()->json([
            'status' => 'success',
            'report' => $report,
        ]);
    }

    public function batchAcquireStart(BatchAcquireSubtitlesRequest $request, SubtitleBatchAcquireService $batchService): JsonResponse
    {
        $state = $batchService->startBatch($request->validated());

        return response()->json([
            'success' => true,
            'status' => $state,
        ]);
    }

    public function batchAcquireProcess(Request $request, SubtitleBatchAcquireService $batchService): JsonResponse
    {
        $batchSize = max(1, min(10, (int) $request->input('batch_size', 3)));

        return response()->json($batchService->processBatch($batchSize));
    }

    public function batchAcquireStatus(SubtitleBatchAcquireService $batchService): JsonResponse
    {
        return response()->json($batchService->getStatus());
    }

    public function batchAcquireCancel(SubtitleBatchAcquireService $batchService): JsonResponse
    {
        return response()->json($batchService->cancel());
    }

    public function autoSync(ShiftSubtitleTimingRequest $request, ?Subtitle $subtitle = null): JsonResponse
    {
        $validated = $request->validated();

        $targetSubtitle = $subtitle ?? Subtitle::findOrFail((int) $validated['subtitle_id']);

        if ($targetSubtitle->is_embedded) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot shift timing directly on an embedded subtitle track. Extract it to SRT first.',
            ], 422);
        }

        $resolvedPath = $this->resolveExistingPath((string) ($targetSubtitle->file_path ?? ''));
        if ($resolvedPath === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Subtitle file not found on disk',
            ], 404);
        }

        $content = File::get($resolvedPath);
        $offset = (float) $validated['offset_seconds'];
        $ext = strtolower(pathinfo($resolvedPath, PATHINFO_EXTENSION));
        $msSeparator = $ext === 'vtt' ? '.' : ',';

        $shifted = (string) preg_replace_callback(
            '/(\d{2}:\d{2}:\d{2}[,\.]\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}[,\.]\d{3})/',
            function ($matches) use ($offset, $msSeparator) {
                $start = $this->timeToSeconds($matches[1]) + $offset;
                $end = $this->timeToSeconds($matches[2]) + $offset;

                return $this->secondsToTime(max(0.0, $start), $msSeparator).' --> '.$this->secondsToTime(max(0.0, $end), $msSeparator);
            },
            $content
        );

        File::put($resolvedPath, $shifted);

        return response()->json([
            'status' => 'success',
            'message' => 'Subtitle timing synchronized and saved',
            'offset' => $offset,
            'subtitle' => $this->formatSubtitleRow($targetSubtitle),
        ]);
    }

    private function timeToSeconds(string $timeStr): float
    {
        $parts = explode(':', str_replace(',', '.', $timeStr));

        return ((float) $parts[0] * 3600) + ((float) $parts[1] * 60) + (float) $parts[2];
    }

    private function secondsToTime(float $seconds, string $msSeparator = ','): string
    {
        $totalMs = (int) round(max(0.0, $seconds) * 1000);
        $h = intdiv($totalMs, 3_600_000);
        $rem = $totalMs % 3_600_000;
        $m = intdiv($rem, 60_000);
        $rem = $rem % 60_000;
        $s = intdiv($rem, 1000);
        $ms = $rem % 1000;

        return sprintf('%02d:%02d:%02d%s%03d', $h, $m, $s, $msSeparator, $ms);
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeLibraryStats(): array
    {
        $moviesTotal = MediaItem::count();
        $episodesTotal = Episode::count();

        $moviesWithAr = MediaItem::whereHas('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['ar']))->count();
        $moviesWithEn = MediaItem::whereHas('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['en']))->count();
        $moviesMissingAny = MediaItem::whereDoesntHave('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['ar']))->count();

        $episodesWithAr = Episode::whereHas('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['ar']))->count();
        $episodesWithEn = Episode::whereHas('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['en']))->count();
        $episodesMissingAny = Episode::whereDoesntHave('subtitles', fn ($q) => $q->whereRaw('LOWER(language) = ?', ['ar']))->count();

        $externalCount = 0;
        $embeddedCount = 0;
        $undeterminedCount = 0;
        $unnormalizedCount = 0;
        $missingOnDiskCount = 0;
        $langCounts = [];

        Subtitle::query()
            ->select(['id', 'language', 'language_name', 'file_path', 'is_embedded'])
            ->chunkById(1000, function ($rows) use (
                &$externalCount,
                &$embeddedCount,
                &$undeterminedCount,
                &$unnormalizedCount,
                &$missingOnDiskCount,
                &$langCounts
            ): void {
                foreach ($rows as $row) {
                    if ($row->is_embedded) {
                        $embeddedCount++;
                    } else {
                        $externalCount++;
                        if ($this->resolveExistingPath((string) ($row->file_path ?? '')) === null) {
                            $missingOnDiskCount++;
                        }
                    }

                    $code = strtolower(trim((string) $row->language));
                    $name = trim((string) $row->language_name);
                    if ($code === '' || $code === 'und' || strcasecmp($name, 'Undetermined') === 0) {
                        $undeterminedCount++;
                    } elseif (strlen($code) !== 2) {
                        $unnormalizedCount++;
                    }

                    if (! isset($langCounts[$code])) {
                        $langCounts[$code] = [
                            'code' => $code,
                            'name_en' => SubtitleLanguageRegistry::nameEn($code ?: 'und'),
                            'flag' => SubtitleLanguageRegistry::flag($code ?: 'und'),
                            'count' => 0,
                        ];
                    }
                    $langCounts[$code]['count']++;
                }
            });

        uasort($langCounts, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'total_subtitles' => $externalCount + $embeddedCount,
            'external_count' => $externalCount,
            'embedded_count' => $embeddedCount,
            'movies_total' => $moviesTotal,
            'movies_with_arabic' => $moviesWithAr,
            'movies_with_english' => $moviesWithEn,
            'movies_missing_arabic' => $moviesMissingAny,
            'episodes_total' => $episodesTotal,
            'episodes_with_arabic' => $episodesWithAr,
            'episodes_with_english' => $episodesWithEn,
            'episodes_missing_arabic' => $episodesMissingAny,
            'health_issues' => [
                'undetermined_count' => $undeterminedCount,
                'missing_on_disk_count' => $missingOnDiskCount,
                'unnormalized_count' => $unnormalizedCount,
                'total' => $undeterminedCount + $missingOnDiskCount + $unnormalizedCount,
            ],
            'top_languages' => array_slice(array_values($langCounts), 0, 12),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function matchesLibraryFilter(array $item, string $status, string $language): bool
    {
        if ($language !== '') {
            if ($item['kind'] === 'movie') {
                $hasLang = false;
                foreach ($item['subtitles'] as $subItem) {
                    if (is_array($subItem) && strtolower((string) ($subItem['language'] ?? '')) === $language) {
                        $hasLang = true;
                        break;
                    }
                }
                if (! $hasLang) {
                    return false;
                }
            } elseif (! in_array($language, $item['languages'] ?? [], true)) {
                return false;
            }
        }

        return match ($status) {
            'missing_ar' => ! $item['has_arabic'],
            'has_issues' => ($item['issue_count'] ?? 0) > 0,
            'complete' => (bool) $item['has_arabic'],
            default => true,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatSubtitleRow(Subtitle $sub): array
    {
        $code = strtolower(trim((string) $sub->language));
        $existsOnDisk = $sub->is_embedded
            ? true
            : ($this->resolveExistingPath((string) ($sub->file_path ?? '')) !== null);
        $hasIssue = $this->subtitleRowHasIssue($sub, $existsOnDisk);

        $embeddedIdx = $sub->is_embedded ? $this->parseEmbeddedIndex((string) ($sub->file_path ?? '')) : null;

        return [
            'id' => $sub->id,
            'subtitlable_type' => $sub->subtitlable_type,
            'subtitlable_id' => $sub->subtitlable_id,
            'language' => $code,
            'language_name' => $sub->language_name,
            'flag' => SubtitleLanguageRegistry::flag($code ?: 'und'),
            'format' => $sub->format,
            'file_path' => $sub->file_path,
            'file_name' => $sub->is_embedded
                ? ($embeddedIdx !== null ? "Track #{$embeddedIdx}" : 'Embedded Track')
                : basename((string) ($sub->file_path ?? '')),
            'is_embedded' => (bool) $sub->is_embedded,
            'is_default' => (bool) $sub->is_default,
            'exists_on_disk' => $existsOnDisk,
            'has_issue' => $hasIssue,
        ];
    }

    protected function subtitleRowHasIssue(Subtitle $sub, ?bool $existsOnDisk = null): bool
    {
        $code = strtolower(trim((string) $sub->language));
        if ($code === '' || $code === 'und' || strlen($code) !== 2 || strcasecmp((string) $sub->language_name, 'Undetermined') === 0) {
            return true;
        }
        if (! $sub->is_embedded) {
            $exists = $existsOnDisk ?? ($this->resolveExistingPath((string) ($sub->file_path ?? '')) !== null);

            return ! $exists;
        }

        return false;
    }

    protected function resolveExistingPath(string $path): ?string
    {
        if ($path === '') {
            return null;
        }
        $norm = str_replace('\\', '/', $path);
        if (is_file($norm)) {
            return $norm;
        }
        $alt = str_replace('/', '\\', $norm);

        return is_file($alt) ? $alt : null;
    }

    protected function parseEmbeddedIndex(string $filePath): ?int
    {
        $trimmed = trim($filePath);
        if (preg_match('/^embedded:(\d+):/i', $trimmed, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^(\d+)(?::[a-z0-9_]+)?$/i', $trimmed, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Parse up to $limit subtitle cues from SRT/VTT/ASS text for previewing.
     *
     * @return array<int, array{index: int, start: string, end: string, text: string}>
     */
    protected function parsePreviewCues(string $content, int $limit = 40): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $blocks = preg_split('/\n{2,}/', trim($normalized)) ?: [];
        $cues = [];
        $counter = 1;

        foreach ($blocks as $block) {
            if (count($cues) >= $limit) {
                break;
            }
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $l): bool => $l !== ''));
            if (empty($lines)) {
                continue;
            }

            $timeIdx = null;
            foreach ($lines as $idx => $line) {
                if (preg_match('/(\d{1,2}:\d{2}:\d{2}[,\.]\d{3}|\d{2}:\d{2}[,\.]\d{3})\s*-->\s*(\d{1,2}:\d{2}:\d{2}[,\.]\d{3}|\d{2}:\d{2}[,\.]\d{3})/', $line, $tm)) {
                    $timeIdx = $idx;
                    $start = $tm[1];
                    $end = $tm[2];
                    $textLines = array_slice($lines, $idx + 1);
                    if (! empty($textLines)) {
                        $cues[] = [
                            'index' => $counter++,
                            'start' => $start,
                            'end' => $end,
                            'text' => implode("\n", $textLines),
                        ];
                    }
                    break;
                }
            }

            if ($timeIdx === null && preg_match('/^Dialogue:\s*[^,]*,([^,]+),([^,]+),(?:[^,]*,){6}(.*)$/i', $block, $am)) {
                $cues[] = [
                    'index' => $counter++,
                    'start' => trim($am[1]),
                    'end' => trim($am[2]),
                    'text' => trim((string) preg_replace('/\{[^}]*\}/', '', str_replace(['\\N', '\\n'], "\n", $am[3]))),
                ];
            }
        }

        return $cues;
    }

    /**
     * Scan library directories, validate subtitle integrity, prune corrupt files, and standardize language extensions.
     */
    public function checkHealth(SubtitleHealthCheckRequest $request, SubtitleHealthCheckService $healthService): JsonResponse
    {
        $validated = $request->validated();

        $results = $healthService->checkAndNormalize([
            'dry_run' => $validated['dry_run'] ?? false,
            'delete_invalid' => $validated['delete_invalid'] ?? true,
            'auto_rename' => $validated['auto_rename'] ?? true,
            'deduplicate' => $validated['deduplicate'] ?? true,
            'prune_orphans' => $validated['prune_orphans'] ?? false,
            'repair_embedded' => $validated['repair_embedded'] ?? false,
            'target_path' => $validated['target_path'] ?? null,
        ]);

        return response()->json($results);
    }

    public function startHealthJob(SubtitleHealthCheckRequest $request, SubtitleHealthCheckService $healthService): JsonResponse
    {
        $state = $healthService->startHealthJob($request->validated());

        return response()->json([
            'success' => true,
            'status' => $state,
        ]);
    }

    public function processHealthBatch(Request $request, SubtitleHealthCheckService $healthService): JsonResponse
    {
        $batchSize = (int) $request->input('batch_size', 25);
        $result = $healthService->processHealthBatch($batchSize);

        return response()->json($result);
    }

    public function getHealthJobStatus(SubtitleHealthCheckService $healthService): JsonResponse
    {
        return response()->json($healthService->getHealthJobStatus());
    }

    public function pauseHealthJob(SubtitleHealthCheckService $healthService): JsonResponse
    {
        return response()->json($healthService->pauseHealthJob());
    }

    public function resumeHealthJob(SubtitleHealthCheckService $healthService): JsonResponse
    {
        return response()->json($healthService->resumeHealthJob());
    }

    public function cancelHealthJob(SubtitleHealthCheckService $healthService): JsonResponse
    {
        return response()->json($healthService->cancelHealthJob());
    }
}
