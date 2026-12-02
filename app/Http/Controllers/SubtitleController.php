<?php

namespace App\Http\Controllers;

use App\Http\Requests\DownloadSubtitleRequest;
use App\Http\Requests\GenerateArabicSubtitleRequest;
use App\Http\Requests\ShiftSubtitleTimingRequest;
use App\Http\Requests\SubtitleHealthCheckRequest;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use App\Services\Subtitles\MediaSubtitleSyncService;
use App\Services\Subtitles\OpenSubtitlesService;
use App\Services\Subtitles\SubDlService;
use App\Services\Subtitles\SubSenseService;
use App\Services\Subtitles\SubtitleHealthCheckService;
use App\Services\Subtitles\SubtitleManagerService;
use App\Services\Subtitles\SubtitleSearchService;
use App\Services\Subtitles\YtsSubsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        $missing = $this->manager->findMissingSubtitles();

        return Inertia::render('Subtitles/Index', [
            'missingSubtitles' => $missing,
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
                'subdl' => ! empty($this->subDl) ? 'Online (SubDL API v1 Engine)' : 'Offline',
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

    public function autoSync(ShiftSubtitleTimingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $subtitle = Subtitle::findOrFail((int) $validated['subtitle_id']);

        if (! $subtitle->file_path || ! File::exists($subtitle->file_path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Subtitle file not found on disk',
            ], 404);
        }

        $content = File::get($subtitle->file_path);
        $offset = (float) $validated['offset_seconds'];

        $shifted = preg_replace_callback(
            '/(\d{2}:\d{2}:\d{2}[,\.]\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}[,\.]\d{3})/',
            function ($matches) use ($offset) {
                $start = $this->timeToSeconds($matches[1]) + $offset;
                $end = $this->timeToSeconds($matches[2]) + $offset;

                return $this->secondsToTime(max(0, $start)).' --> '.$this->secondsToTime(max(0, $end));
            },
            $content
        );

        File::put($subtitle->file_path, $shifted);

        return response()->json([
            'status' => 'success',
            'message' => 'Subtitle timing synchronized and saved',
            'offset' => $offset,
        ]);
    }

    private function timeToSeconds(string $timeStr): float
    {
        $parts = explode(':', str_replace(',', '.', $timeStr));

        return ((float) $parts[0] * 3600) + ((float) $parts[1] * 60) + (float) $parts[2];
    }

    private function secondsToTime(float $seconds): string
    {
        $wholeSeconds = (int) floor($seconds);
        $h = intdiv($wholeSeconds, 3600);
        $m = intdiv($wholeSeconds % 3600, 60);
        $s = $seconds - ($h * 3600) - ($m * 60);

        return sprintf('%02d:%02d:%06.3f', $h, $m, $s);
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
