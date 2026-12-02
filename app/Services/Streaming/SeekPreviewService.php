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

    /** Written once generateAll() has filled the folder. */
    private const COMPLETE_MARKER = 'complete';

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

        return is_file($framePath) && File::size($framePath) > 0 ? $framePath : null;
    }

    /**
     * Whether every frame of this file version was already generated in the background.
     */
    public function hasAllFrames(string $videoPath): bool
    {
        return File::exists($this->cacheDirectoryFor($videoPath).'/'.self::COMPLETE_MARKER);
    }

    /**
     * Extract every bucket's frame in one ffmpeg pass (keyframes only, so it is quick), so the
     * first seek never waits on ffmpeg. Returns the number of frames written.
     */
    public function generateAll(string $videoPath): int
    {
        if (! is_file($videoPath)) {
            return 0;
        }

        $directory = $this->cacheDirectoryFor($videoPath);
        $workDirectory = "{$directory}/.work";
        File::ensureDirectoryExists($workDirectory);

        Process::timeout(1800)->run([
            FfmpegLocatorService::getFfmpegPath() ?? 'ffmpeg',
            '-nostdin',
            '-loglevel', 'error',
            '-skip_frame', 'nokey',
            '-i', $videoPath,
            '-an', '-sn',
            '-vf', 'fps=1/'.self::BUCKET_SECONDS.',scale='.self::WIDTH.':-2',
            '-q:v', '7',
            '-y', "{$workDirectory}/%d.jpg",
        ]);

        // ffmpeg numbers frames from 1; frame n covers the bucket starting at (n - 1) * BUCKET_SECONDS.
        $written = 0;
        foreach (File::files($workDirectory) as $file) {
            $index = (int) $file->getBasename('.jpg');
            if ($index < 1 || $file->getSize() === 0) {
                continue;
            }

            File::move($file->getPathname(), $directory.'/'.(($index - 1) * self::BUCKET_SECONDS).'.jpg');
            $written++;
        }
        File::deleteDirectory($workDirectory);

        if ($written > 0) {
            File::put($directory.'/'.self::COMPLETE_MARKER, (string) $written);
        }

        return $written;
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
