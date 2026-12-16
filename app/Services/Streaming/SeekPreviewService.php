<?php

declare(strict_types=1);

namespace App\Services\Streaming;

use App\Services\Media\FfmpegLocatorService;
use App\Support\BackgroundArtisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Seek bar preview frames and single-sheet sprites for the player's timeline scrubber.
 * Prefers one JPEG sprite sheet + JSON manifest per video (60fps hover scrubbing, 1 cached
 * asset per title, bounded by an LRU byte cap) with instant single-frame fallback via frameFor().
 */
class SeekPreviewService
{
    public const BUCKET_SECONDS = 10;

    public const WIDTH = 240;

    public const SPRITE_TILE_WIDTH = 160;

    public const SPRITE_TILE_HEIGHT = 90;

    public const SPRITE_COLUMNS = 10;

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
     * Whether every legacy individual frame of this file version was already generated.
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

    public function spriteDirectory(): string
    {
        return storage_path('app/cache/seek-sprites');
    }

    public function spriteKeyFor(string $videoPath): string
    {
        return sha1(str_replace('\\', '/', $videoPath).'|'.(@filemtime($videoPath) ?: 0).'|'.(@filesize($videoPath) ?: 0));
    }

    public function spriteImagePath(string $videoPath): string
    {
        return $this->spriteDirectory().'/'.$this->spriteKeyFor($videoPath).'.jpg';
    }

    public function spriteManifestPath(string $videoPath): string
    {
        return $this->spriteDirectory().'/'.$this->spriteKeyFor($videoPath).'.json';
    }

    public function hasSprite(string $videoPath): bool
    {
        $image = $this->spriteImagePath($videoPath);
        $manifest = $this->spriteManifestPath($videoPath);

        return is_file($image)
            && (@filesize($image) ?: 0) > 0
            && is_file($manifest)
            && (@filesize($manifest) ?: 0) > 0;
    }

    /**
     * Read and return the validated sprite manifest for a video, or null when missing/corrupt.
     *
     * @return array{interval: int, width: int, height: int, columns: int, rows: int, count: int, sprite_width: int, sprite_height: int}|null
     */
    public function spriteManifest(string $videoPath): ?array
    {
        if (! $this->hasSprite($videoPath)) {
            return null;
        }

        $manifestPath = $this->spriteManifestPath($videoPath);
        $raw = @file_get_contents($manifestPath);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || (int) ($decoded['count'] ?? 0) < 1) {
            return null;
        }

        // Refresh mtime at most once per hour so LRU eviction keeps active titles warm without thrashing disk.
        $lastTouch = @filemtime($manifestPath) ?: 0;
        if (time() - $lastTouch > 3600) {
            @touch($manifestPath);
            @touch($this->spriteImagePath($videoPath));
        }

        return [
            'interval' => (int) ($decoded['interval'] ?? self::BUCKET_SECONDS),
            'width' => (int) ($decoded['width'] ?? self::SPRITE_TILE_WIDTH),
            'height' => (int) ($decoded['height'] ?? self::SPRITE_TILE_HEIGHT),
            'columns' => (int) ($decoded['columns'] ?? self::SPRITE_COLUMNS),
            'rows' => (int) ($decoded['rows'] ?? 1),
            'count' => (int) $decoded['count'],
            'sprite_width' => (int) ($decoded['sprite_width'] ?? self::SPRITE_TILE_WIDTH),
            'sprite_height' => (int) ($decoded['sprite_height'] ?? self::SPRITE_TILE_HEIGHT),
        ];
    }

    /**
     * Build one JPEG sprite sheet and JSON manifest for $videoPath in a single FFmpeg pass.
     *
     * @return array{interval: int, width: int, height: int, columns: int, rows: int, count: int, sprite_width: int, sprite_height: int}|null
     */
    public function generateSprite(string $videoPath): ?array
    {
        if (! is_file($videoPath)) {
            return null;
        }

        if ($existing = $this->spriteManifest($videoPath)) {
            return $existing;
        }

        $key = $this->spriteKeyFor($videoPath);
        $lock = Cache::lock("seek_sprite.build.{$key}", 600);
        if (! $lock->get()) {
            return $this->spriteManifest($videoPath);
        }

        try {
            if ($existing = $this->spriteManifest($videoPath)) {
                return $existing;
            }

            $duration = $this->probeDuration($videoPath);
            $expectedFrames = max(1, (int) ceil(($duration > 0 ? $duration : self::BUCKET_SECONDS) / self::BUCKET_SECONDS));
            $columns = self::SPRITE_COLUMNS;
            $rows = max(1, (int) ceil(($expectedFrames + 4) / $columns));

            $directory = $this->spriteDirectory();
            File::ensureDirectoryExists($directory);

            $targetImage = $this->spriteImagePath($videoPath);
            $targetManifest = $this->spriteManifestPath($videoPath);
            $tmpImage = "{$targetImage}.tmp.".getmypid().'.jpg';
            $tmpManifest = "{$targetManifest}.tmp.".getmypid().'.json';

            $tileW = self::SPRITE_TILE_WIDTH;
            $tileH = self::SPRITE_TILE_HEIGHT;
            $filter = sprintf(
                'fps=1/%d,scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2,tile=%dx%d',
                self::BUCKET_SECONDS,
                $tileW,
                $tileH,
                $tileW,
                $tileH,
                $columns,
                $rows,
            );

            Process::timeout(900)->run([
                FfmpegLocatorService::getFfmpegPath() ?? 'ffmpeg',
                '-nostdin',
                '-loglevel', 'error',
                '-skip_frame', 'nokey',
                '-i', $videoPath,
                '-an', '-sn', '-dn',
                '-frames:v', '1',
                '-vf', $filter,
                '-q:v', '7',
                '-y', $tmpImage,
            ]);

            if (! is_file($tmpImage) || (@filesize($tmpImage) ?: 0) === 0) {
                @unlink($tmpImage);

                return null;
            }

            $dimensions = @getimagesize($tmpImage);
            $spriteWidth = is_array($dimensions) && $dimensions[0] >= $tileW ? $dimensions[0] : ($columns * $tileW);
            $spriteHeight = is_array($dimensions) && $dimensions[1] >= $tileH ? $dimensions[1] : ($rows * $tileH);
            $actualColumns = max(1, intdiv($spriteWidth, $tileW));
            $actualRows = max(1, intdiv($spriteHeight, $tileH));
            $count = min($expectedFrames, $actualColumns * $actualRows);

            $manifest = [
                'interval' => self::BUCKET_SECONDS,
                'width' => $tileW,
                'height' => $tileH,
                'columns' => $actualColumns,
                'rows' => $actualRows,
                'count' => max(1, $count),
                'sprite_width' => $spriteWidth,
                'sprite_height' => $spriteHeight,
            ];

            $encoded = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            File::put($tmpManifest, $encoded);

            @rename($tmpImage, $targetImage);
            @rename($tmpManifest, $targetManifest);

            $this->pruneSprites();

            return $manifest;
        } catch (\Throwable) {
            return null;
        } finally {
            $lock->release();
        }
    }

    /**
     * Queue a single low-priority background sprite generation for the video currently being watched.
     */
    public function dispatchBackgroundSpriteBuild(string $videoPath): bool
    {
        if (! is_file($videoPath) || ! config('media.background_worker', true) || $this->hasSprite($videoPath)) {
            return false;
        }

        $key = $this->spriteKeyFor($videoPath);
        if (! Cache::add("seek_sprite.dispatch.{$key}", true, 120)) {
            return false;
        }

        return app(BackgroundArtisan::class)->runLowPriority(
            'media:generate-seek-sprite',
            ['--path' => $videoPath],
        );
    }

    /**
     * Enforce the LRU disk cap (default 500 MB) across generated seek sprite pairs.
     *
     * @return array{deleted_sprites: int, freed_bytes: int, remaining_bytes: int}
     */
    public function pruneSprites(?int $maxMb = null): array
    {
        $directory = $this->spriteDirectory();
        if (! is_dir($directory)) {
            return [
                'deleted_sprites' => 0,
                'freed_bytes' => 0,
                'remaining_bytes' => 0,
            ];
        }

        $limitBytes = max(1, $maxMb ?? (int) config('media.seek_sprites_max_mb', 500)) * 1024 * 1024;
        $entries = [];
        $totalBytes = 0;

        foreach (File::files($directory) as $file) {
            $ext = strtolower($file->getExtension());
            if ($ext !== 'jpg' && $ext !== 'json') {
                continue;
            }

            $key = $file->getFilenameWithoutExtension();
            $path = $file->getPathname();
            $size = (int) $file->getSize();
            $mtime = (int) $file->getMTime();

            if (! isset($entries[$key])) {
                $entries[$key] = ['key' => $key, 'mtime' => $mtime, 'size' => 0, 'files' => []];
            }

            $entries[$key]['mtime'] = max($entries[$key]['mtime'], $mtime);
            $entries[$key]['size'] += $size;
            $entries[$key]['files'][] = $path;
            $totalBytes += $size;
        }

        $deletedSprites = 0;
        $freedBytes = 0;

        if ($totalBytes > $limitBytes) {
            uasort($entries, fn (array $a, array $b): int => $a['mtime'] <=> $b['mtime']);

            foreach ($entries as $entry) {
                if ($totalBytes <= $limitBytes) {
                    break;
                }

                foreach ($entry['files'] as $filePath) {
                    @unlink($filePath);
                }

                $deletedSprites++;
                $freedBytes += $entry['size'];
                $totalBytes -= $entry['size'];
            }
        }

        return [
            'deleted_sprites' => $deletedSprites,
            'freed_bytes' => $freedBytes,
            'remaining_bytes' => max(0, $totalBytes),
        ];
    }

    protected function probeDuration(string $videoPath): float
    {
        $result = Process::timeout(15)->run([
            FfmpegLocatorService::getFfprobePath() ?? 'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $videoPath,
        ]);

        if (! $result->successful()) {
            return 0.0;
        }

        return max(0.0, (float) trim($result->output()));
    }

    /**
     * One folder per file version: replacing or re-encoding the video starts a fresh cache.
     */
    protected function cacheDirectoryFor(string $videoPath): string
    {
        return storage_path('app/seek-previews/'.$this->spriteKeyFor($videoPath));
    }
}
