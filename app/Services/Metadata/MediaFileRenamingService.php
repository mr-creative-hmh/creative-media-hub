<?php

namespace App\Services\Metadata;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Series;
use Symfony\Component\Finder\Finder;

/**
 * Renames and relocates the physical files behind library records (metadata studio),
 * keeping the movie / episode / subtitle paths in the database in sync with the disk.
 */
class MediaFileRenamingService
{
    /**
     * Subtitle extensions renamed alongside a video that shares their basename.
     *
     * @var list<string>
     */
    private const SIDECAR_SUBTITLE_EXTENSIONS = ['srt', 'vtt', 'sub', 'ass'];

    /**
     * Rename a movie file to "Title (Year).ext" and, when it lives in its own folder, the folder too.
     *
     * @return array{success: true, message: string, old_path: string, new_path: string, media: MediaItem}
     *
     * @throws MediaFileOperationException
     */
    public function renameMovie(int $id): array
    {
        $item = MediaItem::find($id);
        if (! $item) {
            throw new MediaFileOperationException('Movie not found.', 404);
        }

        $oldPath = str_replace('\\', '/', $item->file_path);
        if (! file_exists($oldPath)) {
            throw new MediaFileOperationException("Physical file does not exist on disk: {$oldPath}", 404);
        }

        $dir = dirname($oldPath);
        $ext = pathinfo($oldPath, PATHINFO_EXTENSION);

        $cleanTitle = $this->sanitizeName($item->title);

        $newFilename = $cleanTitle;
        if ($item->release_year) {
            $newFilename .= " ({$item->release_year})";
        }
        $newFilename .= ".{$ext}";
        $newFilePath = str_replace('\\', '/', $dir.'/'.$newFilename);

        // 1. Rename the movie file if needed
        if ($oldPath !== $newFilePath) {
            if (file_exists($newFilePath)) {
                throw new MediaFileOperationException("Target file already exists: {$newFilename}", 400);
            }

            if (! @rename($oldPath, $newFilePath)) {
                throw new MediaFileOperationException('Failed to rename physical file on disk. Check filesystem permissions.', 500);
            }

            // Also rename associated subtitle files with matching basename
            $oldBase = pathinfo($oldPath, PATHINFO_FILENAME);
            $newBase = pathinfo($newFilePath, PATHINFO_FILENAME);
            $this->renameSidecarSubtitles($dir, $oldBase, $newBase);

            $item->update([
                'file_path' => $newFilePath,
                'folder_path' => $dir,
            ]);

            // Update subtitle database records
            foreach ($item->subtitles as $sub) {
                if (! $sub->file_path) {
                    continue;
                }

                $subPath = str_replace('\\', '/', $sub->file_path);
                $subName = basename($subPath);
                if (! str_starts_with($subName, $oldBase.'.')) {
                    continue;
                }

                $updatedSubPath = dirname($subPath).'/'.$newBase.substr($subName, strlen($oldBase));
                if (file_exists($subPath) && ! file_exists($updatedSubPath)) {
                    @rename($subPath, $updatedSubPath);
                }
                if (file_exists($updatedSubPath)) {
                    $sub->update(['file_path' => $updatedSubPath]);
                }
            }
        }

        // 2. Check if movie is inside a dedicated movie folder (not monitored root and not containing other media)
        $currentFolder = str_replace('\\', '/', dirname($item->file_path));
        $folderRenamed = false;
        if ($this->isDedicatedMovieFolder($currentFolder, $item->id)) {
            $parentDir = dirname($currentFolder);
            $cleanFolderTarget = $cleanTitle;
            if ($item->release_year) {
                $cleanFolderTarget .= " ({$item->release_year})";
            }
            $newFolder = str_replace('\\', '/', $parentDir.'/'.$cleanFolderTarget);

            if ($currentFolder !== $newFolder && ! file_exists($newFolder)) {
                if (@rename($currentFolder, $newFolder)) {
                    $folderRenamed = true;
                    $newFilePathInRenamedFolder = str_replace($currentFolder, $newFolder, $item->file_path);
                    $item->update([
                        'folder_path' => $newFolder,
                        'file_path' => $newFilePathInRenamedFolder,
                    ]);

                    foreach ($item->subtitles as $sub) {
                        if ($sub->file_path && str_contains($sub->file_path, $currentFolder)) {
                            $sub->update([
                                'file_path' => str_replace($currentFolder, $newFolder, $sub->file_path),
                            ]);
                        }
                    }
                }
            }
        }

        $item->refresh();
        $item->load(['genres', 'subtitles']);

        return [
            'success' => true,
            'message' => $folderRenamed
                ? 'Movie file and folder successfully renamed!'
                : "Physical file successfully renamed to '{$newFilename}'!",
            'old_path' => $oldPath,
            'new_path' => $item->file_path,
            'media' => $item,
        ];
    }

    /**
     * Rename a series folder to "Title (Year)" and its episodes to "Title - SxxEyy - Episode.ext".
     *
     * @return array{success: true, message: string, old_path: string, new_path: string|null, renamed_episodes_count: int, series: Series}
     *
     * @throws MediaFileOperationException
     */
    public function renameSeries(int $id): array
    {
        $series = Series::with('seasons.episodes.subtitles')->find($id);
        if (! $series) {
            throw new MediaFileOperationException('Series not found.', 404);
        }

        $seriesFolder = $this->resolveSeriesFolder($series);
        if (! $seriesFolder || ! is_dir($seriesFolder)) {
            throw new MediaFileOperationException('Series folder could not be resolved or does not exist on disk.', 404);
        }

        $seriesFolderNorm = str_replace('\\', '/', $seriesFolder);
        $parentDir = dirname($seriesFolderNorm);

        $cleanSeriesTitle = $this->sanitizeName($series->title);

        $newFolderName = $cleanSeriesTitle;
        if ($series->release_year) {
            $newFolderName .= " ({$series->release_year})";
        }
        $newFolder = str_replace('\\', '/', $parentDir.'/'.$newFolderName);

        // 1. Rename series folder if name changed
        if ($seriesFolderNorm !== $newFolder) {
            if (file_exists($newFolder)) {
                throw new MediaFileOperationException("Target series folder already exists: {$newFolderName}", 400);
            }

            if (! @rename($seriesFolderNorm, $newFolder)) {
                throw new MediaFileOperationException('Failed to rename series folder. Check permissions.', 500);
            }

            $series->update(['folder_path' => $newFolder]);

            // Update all episodes file_path in DB before renaming files
            foreach ($series->seasons as $season) {
                foreach ($season->episodes as $episode) {
                    if ($episode->file_path) {
                        $updatedEpPath = str_replace($seriesFolderNorm, $newFolder, str_replace('\\', '/', $episode->file_path));
                        $episode->update(['file_path' => $updatedEpPath]);
                        foreach ($episode->subtitles as $sub) {
                            if ($sub->file_path) {
                                $sub->update([
                                    'file_path' => str_replace($seriesFolderNorm, $newFolder, str_replace('\\', '/', $sub->file_path)),
                                ]);
                            }
                        }
                    }
                }
            }
        }

        // 2. Rename physical episode files & subtitles across all seasons
        $renamedEpisodesCount = 0;
        foreach ($series->seasons as $season) {
            $sNum = str_pad((string) ($season->season_number ?? 1), 2, '0', STR_PAD_LEFT);

            foreach ($season->episodes as $episode) {
                if (! $episode->file_path) {
                    continue;
                }

                $currentEpPath = str_replace('\\', '/', $episode->file_path);
                if (! file_exists($currentEpPath)) {
                    continue;
                }

                $epDir = dirname($currentEpPath);
                $ext = pathinfo($currentEpPath, PATHINFO_EXTENSION);
                $eNum = str_pad((string) ($episode->episode_number ?? 1), 2, '0', STR_PAD_LEFT);

                $epName = "{$cleanSeriesTitle} - S{$sNum}E{$eNum}";
                if (! empty($episode->title) && ! preg_match('/^Episode \d+$/i', $episode->title)) {
                    $cleanEpTitle = $this->sanitizeName($episode->title);
                    if ($cleanEpTitle) {
                        $epName .= " - {$cleanEpTitle}";
                    }
                }
                $newEpFilename = "{$epName}.{$ext}";
                $newEpPath = str_replace('\\', '/', "{$epDir}/{$newEpFilename}");

                if ($currentEpPath === $newEpPath || file_exists($newEpPath) || ! @rename($currentEpPath, $newEpPath)) {
                    continue;
                }

                $renamedEpisodesCount++;

                // Rename associated subtitles
                $oldEpBase = pathinfo($currentEpPath, PATHINFO_FILENAME);
                $newEpBase = pathinfo($newEpPath, PATHINFO_FILENAME);
                $this->renameSidecarSubtitles($epDir, $oldEpBase, $newEpBase);

                $episode->update(['file_path' => $newEpPath]);

                foreach ($episode->subtitles as $sub) {
                    if ($sub->file_path && str_contains($sub->file_path, $oldEpBase)) {
                        $sub->update([
                            'file_path' => str_replace($oldEpBase, $newEpBase, $sub->file_path),
                        ]);
                    }
                }
            }
        }

        $series->refresh();
        $series->load(['genres', 'seasons.episodes']);

        return [
            'success' => true,
            'message' => "Series folder and {$renamedEpisodesCount} episode files successfully renamed!",
            'old_path' => $seriesFolderNorm,
            'new_path' => $series->folder_path,
            'renamed_episodes_count' => $renamedEpisodesCount,
            'series' => $series,
        ];
    }

    /**
     * Point a movie record at a file that was moved on disk.
     *
     * @return array{success: true, message: string, item: MediaItem}
     *
     * @throws MediaFileOperationException
     */
    public function relocateMovie(int $id, string $newPath): array
    {
        if (! file_exists($newPath) || is_dir($newPath)) {
            throw new MediaFileOperationException('Specified file does not exist on disk.', 404);
        }

        $item = MediaItem::find($id);
        if (! $item) {
            throw new MediaFileOperationException('Movie not found.', 404);
        }

        $item->update([
            'file_path' => $newPath,
            'folder_path' => dirname($newPath),
            'file_size_bytes' => filesize($newPath),
        ]);

        return [
            'success' => true,
            'message' => 'Movie file path updated successfully!',
            'item' => $item,
        ];
    }

    /**
     * Point a series at a moved folder and relink missing episode files found inside it by filename.
     *
     * @return array{success: true, message: string, series: Series}
     *
     * @throws MediaFileOperationException
     */
    public function relocateSeries(int $id, string $newPath): array
    {
        if (! is_dir($newPath)) {
            throw new MediaFileOperationException('Specified series folder does not exist on disk.', 404);
        }

        $series = Series::with(['seasons.episodes'])->find($id);
        if (! $series) {
            throw new MediaFileOperationException('Series not found.', 404);
        }

        $series->update(['folder_path' => $newPath]);

        $relinkedCount = 0;
        foreach ($series->seasons as $season) {
            foreach ($season->episodes as $ep) {
                if (! $ep->file_path || file_exists($ep->file_path)) {
                    continue;
                }

                $epFilename = basename($ep->file_path);
                try {
                    $finder = (new Finder)->files()->in($newPath)->name($epFilename);
                    foreach ($finder as $file) {
                        $ep->update(['file_path' => str_replace('\\', '/', $file->getRealPath())]);
                        $relinkedCount++;
                        break;
                    }
                } catch (\Throwable) {
                }
            }
        }

        return [
            'success' => true,
            'message' => "Series folder updated successfully! (Relinked {$relinkedCount} episodes)",
            'series' => $series,
        ];
    }

    /**
     * Strip characters that are illegal in Windows file names and collapse whitespace.
     */
    private function sanitizeName(string $name): string
    {
        return preg_replace('/\s+/', ' ', trim(preg_replace('~[\\/:*?"<>|]~', ' ', $name)));
    }

    private function renameSidecarSubtitles(string $dir, string $oldBase, string $newBase): void
    {
        foreach (self::SIDECAR_SUBTITLE_EXTENSIONS as $subExt) {
            $oldSub = "{$dir}/{$oldBase}.{$subExt}";
            $newSub = "{$dir}/{$newBase}.{$subExt}";
            if (file_exists($oldSub) && ! file_exists($newSub)) {
                @rename($oldSub, $newSub);
            }
        }
    }

    /**
     * A folder is "dedicated" to a movie when it is not a monitored library root and holds no other media.
     */
    public function isDedicatedMovieFolder(string $dir, int $movieId): bool
    {
        $dirNorm = str_replace('\\', '/', realpath($dir) ?: $dir);

        // Monitored library root directories should never be renamed
        $monitoredJson = AppSetting::where('key', 'scanner_monitored_directories')->first()?->value;
        $monitored = $monitoredJson ? json_decode($monitoredJson, true) : [];
        if (is_array($monitored)) {
            foreach ($monitored as $mDir) {
                $mPath = is_array($mDir) ? ($mDir['path'] ?? null) : $mDir;
                if (! is_string($mPath) || $mPath === '') {
                    continue;
                }
                $mNorm = str_replace('\\', '/', realpath($mPath) ?: $mPath);
                if (strcasecmp($dirNorm, $mNorm) === 0) {
                    return false;
                }
            }
        }

        // Check if other MediaItems have files inside this directory
        $otherMediaExists = MediaItem::where('id', '!=', $movieId)
            ->where(function ($q) use ($dirNorm) {
                $q->where('folder_path', $dirNorm)
                    ->orWhere('file_path', 'like', $dirNorm.'/%');
            })->exists();

        if ($otherMediaExists) {
            return false;
        }

        // Check if directory contains series episodes
        return ! Episode::where('file_path', 'like', $dirNorm.'/%')->exists();
    }

    /**
     * The series' folder on disk: its stored folder_path, or the folder above its first episode's season folder.
     */
    private function resolveSeriesFolder(Series $series): ?string
    {
        if (! empty($series->folder_path) && is_dir($series->folder_path)) {
            return str_replace('\\', '/', $series->folder_path);
        }

        $firstEp = Episode::where('series_id', $series->id)->whereNotNull('file_path')->first();
        if (! $firstEp || ! file_exists($firstEp->file_path)) {
            return null;
        }

        $epPath = str_replace('\\', '/', $firstEp->file_path);
        $epDir = dirname($epPath);
        $epDirBase = strtolower(basename($epDir));

        $candidate = preg_match('/^(season\s*\d+|s\d+|specials?)$/i', $epDirBase) ? dirname($epDir) : $epDir;

        if (is_dir($candidate)) {
            $series->folder_path = $candidate;
            $series->save();

            return $candidate;
        }

        return null;
    }
}
