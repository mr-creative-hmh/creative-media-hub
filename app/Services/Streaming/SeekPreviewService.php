<?php

namespace App\Services\Streaming;

use App\Services\Media\FfmpegLocatorService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Small still frames for the player's seek bar preview. One frame per bucket of seconds is
 * extracted once with ffmpeg and kept on disk, so hovering the same spot again is free.
 */
class SeekPreviewService
{
    public const BUCKET_SECONDS = 10;

    public const WIDTH = 240;

    /**
     * Absolute path of the cached JPEG for the bucket containing $seconds, or null when no frame
     * could be extracted (e.g. past the end of the file or ffmpeg missing).
     */
    public function frameFor(string $videoPath, float $seconds): ?string
    {
        $bucket = (int) (floor(max(0.0, $seconds) / self::BUCKET_SECONDS) * self::BUCKET_SECONDS);
        $directory = $this->cacheDirectoryFor($videoPath);
        $framePath = "{$directory}/{$bucket}.jpg";

        if (File::exists($framePath)) {
            return $framePath;
        }

        File::ensureDirectoryExists($directory);

        Process::timeout(20)->run([
            FfmpegLocatorService::getFfmpegPath() ?? 'ffmpeg',
            '-nostdin',
            '-loglevel', 'error',
            '-ss', (string) $bucket,
            '-i', $videoPath,
            '-frames:v', '1',
            '-vf', 'scale='.self::WIDTH.':-2',
            '-q:v', '7',
            '-y', $framePath,
        ]);

        return File::exists($framePath) && File::size($framePath) > 0 ? $framePath : null;
    }

    /**
     * One folder per file version: replacing or re-encoding the video starts a fresh cache.
     */
    protected function cacheDirectoryFor(string $videoPath): string
    {
        $version = sha1(str_replace('\\', '/', $videoPath).'|'.(@filemtime($videoPath) ?: 0).'|'.(@filesize($videoPath) ?: 0));

        return storage_path('app/seek-previews/'.$version);
    }
}
