<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use App\Services\Scanner\MediaProbeService;
use App\Services\Streaming\SeekPreviewService;
use App\Services\Streaming\StreamMseService;
use App\Services\Streaming\StreamRemuxService;
use App\Services\Streaming\SubtitleStreamService;
use App\Services\Streaming\WatchHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class StreamController extends Controller
{
    public function __construct(
        protected StreamRemuxService $remuxService,
        protected StreamMseService $mseService,
        protected SubtitleStreamService $subtitleService,
        protected WatchHistoryService $watchHistoryService
    ) {}

    /**
     * Stream movie directly via HTTP 206 Partial Content byte ranges.
     */
    public function streamMovie(MediaItem $mediaItem, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $filePath = $mediaItem->file_path;

        if ($filePath && File::exists($filePath)) {
            return $this->remuxService->streamFileRange($filePath, $request);
        }

        // Missing file (e.g. library drive disconnected): say so instead of playing a sample video.
        abort(404, 'Media file not found on disk.');
    }

    /**
     * Stream episode directly via HTTP 206 Partial Content byte ranges.
     */
    public function streamEpisode(Episode $episode, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $filePath = $episode->file_path;

        if ($filePath && File::exists($filePath)) {
            return $this->remuxService->streamFileRange($filePath, $request);
        }

        abort(404, 'Media file not found on disk.');
    }

    /**
     * Seek bar preview frame for a movie.
     */
    public function previewMovie(MediaItem $mediaItem, Request $request, SeekPreviewService $previews): BinaryFileResponse
    {
        return $this->previewFrame($mediaItem->file_path, $request, $previews);
    }

    /**
     * Seek bar preview frame for an episode.
     */
    public function previewEpisode(Episode $episode, Request $request, SeekPreviewService $previews): BinaryFileResponse
    {
        return $this->previewFrame($episode->file_path, $request, $previews);
    }

    /**
     * Seek sprite sheet JSON manifest for a movie (triggers background build if not cached yet).
     */
    public function previewMovieSpriteManifest(MediaItem $mediaItem, SeekPreviewService $previews): JsonResponse
    {
        return $this->spriteManifestResponse($mediaItem->file_path, $previews);
    }

    /**
     * Seek sprite sheet image for a movie.
     */
    public function previewMovieSpriteImage(MediaItem $mediaItem, SeekPreviewService $previews): BinaryFileResponse
    {
        return $this->spriteImageResponse($mediaItem->file_path, $previews);
    }

    /**
     * Seek sprite sheet JSON manifest for an episode (triggers background build if not cached yet).
     */
    public function previewEpisodeSpriteManifest(Episode $episode, SeekPreviewService $previews): JsonResponse
    {
        return $this->spriteManifestResponse($episode->file_path, $previews);
    }

    /**
     * Seek sprite sheet image for an episode.
     */
    public function previewEpisodeSpriteImage(Episode $episode, SeekPreviewService $previews): BinaryFileResponse
    {
        return $this->spriteImageResponse($episode->file_path, $previews);
    }

    protected function spriteManifestResponse(?string $filePath, SeekPreviewService $previews): JsonResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($filePath && File::exists($filePath), 404, 'Media file not found on disk.');

        $manifest = $previews->spriteManifest($filePath);
        if ($manifest === null) {
            $previews->dispatchBackgroundSpriteBuild($filePath);

            return response()->json(['ready' => false]);
        }

        return response()->json(['ready' => true] + $manifest, 200, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    protected function spriteImageResponse(?string $filePath, SeekPreviewService $previews): BinaryFileResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless(
            $filePath && File::exists($filePath) && $previews->hasSprite($filePath),
            404,
            'Seek sprite image not found.'
        );

        return response()->file($previews->spriteImagePath($filePath), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    protected function previewFrame(?string $filePath, Request $request, SeekPreviewService $previews): BinaryFileResponse
    {
        $validated = $request->validate(['t' => 'required|numeric|min:0']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($filePath && File::exists($filePath), 404, 'Media file not found on disk.');

        $framePath = $previews->frameFor($filePath, (float) $validated['t']);
        abort_unless($framePath !== null, 404, 'No preview frame at this position.');

        return response()->file($framePath, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * Stream clean WebVTT subtitle track.
     */
    public function streamSubtitle(Subtitle $subtitle, Request $request): SymfonyResponse
    {
        @set_time_limit(0);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $this->subtitleService->streamSubtitle($subtitle, $request);
    }

    /**
     * The subtitle as its original ASS/SSA script, for styled rendering in the player.
     */
    public function streamSubtitleAss(Subtitle $subtitle): SymfonyResponse
    {
        @set_time_limit(0);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $this->subtitleService->streamAssSubtitle($subtitle);
    }

    /**
     * Stream movie with real-time FFmpeg remuxing / AAC audio transcode.
     */
    public function streamRemuxMovie(MediaItem $mediaItem, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($mediaItem->file_path && File::exists($mediaItem->file_path), 404, 'Media file not found on disk.');

        $this->ensureCodecInfo($mediaItem);

        return $this->remuxService->streamRemuxFile(
            $mediaItem->file_path,
            $request,
            $mediaItem->video_codec,
            $mediaItem->audio_codec,
            'media',
            $mediaItem->id
        );
    }

    /**
     * Stream episode with real-time FFmpeg remuxing / AAC audio transcode.
     */
    public function streamRemuxEpisode(Episode $episode, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($episode->file_path && File::exists($episode->file_path), 404, 'Media file not found on disk.');

        $this->ensureCodecInfo($episode);

        return $this->remuxService->streamRemuxFile(
            $episode->file_path,
            $request,
            $episode->video_codec,
            $episode->audio_codec,
            'episode',
            $episode->id
        );
    }

    /**
     * Stream movie formatted as an ISO BMFF fMP4 stream tailored for MediaSource Extensions (MSE).
     */
    public function streamMseMovie(MediaItem $mediaItem, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($mediaItem->file_path && File::exists($mediaItem->file_path), 404, 'Media file not found on disk.');

        $this->ensureCodecInfo($mediaItem);

        return $this->mseService->streamMseFile(
            $mediaItem->file_path,
            $request,
            $mediaItem->video_codec,
            $mediaItem->audio_codec,
            'media',
            $mediaItem->id
        );
    }

    /**
     * Stream episode formatted as an ISO BMFF fMP4 stream tailored for MediaSource Extensions (MSE).
     */
    public function streamMseEpisode(Episode $episode, Request $request): SymfonyResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        abort_unless($episode->file_path && File::exists($episode->file_path), 404, 'Media file not found on disk.');

        $this->ensureCodecInfo($episode);

        return $this->mseService->streamMseFile(
            $episode->file_path,
            $request,
            $episode->video_codec,
            $episode->audio_codec,
            'episode',
            $episode->id
        );
    }

    /**
     * Save playback progress.
     */
    public function saveProgress(Request $request): JsonResponse
    {
        return $this->watchHistoryService->saveProgress($request);
    }

    /**
     * Get watch history / continue-watching items.
     */
    public function getWatchHistory(Request $request): JsonResponse
    {
        return $this->watchHistoryService->getWatchHistory($request);
    }

    /**
     * In-player playlist generator.
     */
    public function getPlaylist(Request $request): JsonResponse
    {
        return $this->watchHistoryService->getPlaylist($request);
    }

    /**
     * Delete watch history entry.
     */
    public function deleteWatchHistory(Request $request, string $id): JsonResponse
    {
        return $this->watchHistoryService->deleteWatchHistory($request, $id);
    }

    /**
     * Clear all watch history.
     */
    public function clearWatchHistory(Request $request): JsonResponse
    {
        return $this->watchHistoryService->clearWatchHistory($request);
    }

    /**
     * Watch history Inertia page.
     */
    public function watchHistoryPage(Request $request): Response
    {
        return Inertia::render('WatchHistory/Index');
    }

    /**
     * Seek keyframe alignment endpoint.
     */
    public function getSeekKeyframe(Request $request): JsonResponse
    {
        $type = $request->input('type', 'movie');
        $id = (int) $request->input('id');
        $time = max(0, (float) $request->input('time', 0));

        if ($time <= 2.0) {
            return response()->json(['keyframe' => 0.0, 'requested' => $time]);
        }

        $model = $type === 'episode' ? Episode::find($id) : MediaItem::find($id);
        if (! $model || ! $model->file_path || ! file_exists($model->file_path)) {
            return response()->json(['keyframe' => $time, 'requested' => $time]);
        }

        // Same (cached) resolution the remux/MSE streams use, so a stream requested with
        // `start=keyframe` begins exactly where the player expects it to.
        $keyframe = $this->remuxService->resolveSeek(
            $model->file_path,
            $time,
            true,
            $type === 'episode' ? 'episode' : 'media',
            $id,
        )['start'];

        return response()->json([
            'keyframe' => $keyframe,
            'requested' => $time,
        ]);
    }

    /**
     * Get or probe media duration.
     */
    public function getMediaDuration(Request $request): JsonResponse
    {
        $type = $request->input('type', 'movie');
        $id = (int) $request->input('id');

        $model = $type === 'episode' ? Episode::find($id) : MediaItem::find($id);
        if (! $model) {
            return response()->json(['duration_seconds' => 0, 'runtime_minutes' => 0, 'resolution' => null]);
        }

        if (! empty($model->duration_seconds) && $model->duration_seconds > 0) {
            return response()->json([
                'duration_seconds' => (float) $model->duration_seconds,
                'runtime_minutes' => max(1, (int) round($model->duration_seconds / 60)),
                'resolution' => $model->resolution,
            ]);
        }

        if (! $model->file_path || ! File::exists($model->file_path)) {
            $fallbackMins = $model->runtime_minutes ?: 45;

            return response()->json([
                'duration_seconds' => $fallbackMins * 60,
                'runtime_minutes' => $fallbackMins,
                'resolution' => $model->resolution,
            ]);
        }

        // Shared probe (cached per file) instead of a second ffprobe implementation here.
        $probe = app(MediaProbeService::class)->probe($model->file_path);
        $secs = (float) ($probe['duration'] ?? 0);
        if ($secs > 0) {
            $mins = max(1, (int) round($secs / 60));
            $model->duration_seconds = (int) round($secs);
            $model->runtime_minutes = $mins;

            if ((empty($model->resolution) || $model->resolution === 'Unknown') && ($probe['resolution'] ?? 'Unknown') !== 'Unknown') {
                $model->resolution = $probe['resolution'];
            }

            $model->saveQuietly();

            return response()->json([
                'duration_seconds' => $secs,
                'runtime_minutes' => $mins,
                'resolution' => $model->resolution,
            ]);
        }

        return response()->json([
            'duration_seconds' => ($model->runtime_minutes ?: 45) * 60,
            'runtime_minutes' => $model->runtime_minutes ?: 45,
            'resolution' => $model->resolution,
        ]);
    }

    // Compatibility proxies
    public function findPrecedingKeyframe(string $filePath, float $time): float
    {
        return $this->remuxService->findPrecedingKeyframe($filePath, $time);
    }

    /**
     * @return array<mixed>
     */
    public function buildPlaylistForWatchable(MediaItem|Episode|null $item): array
    {
        return $this->watchHistoryService->buildPlaylistForWatchable($item);
    }

    public function convertToCleanWebVTT(string $content, string $format = 'srt', float $startSeconds = 0.0): string
    {
        return $this->subtitleService->convertToCleanWebVTT($content, $format, $startSeconds);
    }

    public function streamFileRange(string $path, Request $request): SymfonyResponse
    {
        return $this->remuxService->streamFileRange($path, $request);
    }

    public function streamRemuxFile(string $filePath, Request $request, ?string $videoCodec = null, ?string $audioCodec = null, string $modelType = 'media', int $modelId = 0): SymfonyResponse
    {
        return $this->remuxService->streamRemuxFile($filePath, $request, $videoCodec, $audioCodec, $modelType, $modelId);
    }

    /**
     * Probe and store codec details for items indexed without them (e.g. older scans), so the
     * stream can copy the video instead of falling back to a full re-encode.
     */
    protected function ensureCodecInfo(MediaItem|Episode $model): void
    {
        $known = fn (?string $value): bool => $value !== null && $value !== '' && $value !== 'Unknown';
        if ($known($model->video_codec) && $known($model->audio_codec)) {
            return;
        }

        $probe = app(MediaProbeService::class)->probe($model->file_path);
        $updates = array_filter([
            'video_codec' => $known($model->video_codec) ? null : $probe['video_codec'] ?? null,
            'audio_codec' => $known($model->audio_codec) ? null : $probe['audio_codec'] ?? null,
            'video_profile' => $known($model->video_profile) ? null : $probe['video_profile'] ?? null,
        ], $known);

        if ($updates !== []) {
            $model->forceFill($updates)->saveQuietly();
        }
    }
}
