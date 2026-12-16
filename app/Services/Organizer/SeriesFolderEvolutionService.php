<?php

namespace App\Services\Organizer;

use App\Models\Episode;
use App\Models\Series;
use App\Models\Subtitle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class SeriesFolderEvolutionService
{
    /**
     * Resolve the effective min..max year range string for a TV series.
     *
     * @return array{min_year: ?int, max_year: ?int, label: string}
     */
    public function resolveEffectiveYearRange(?Series $dbSeries, ?int $incomingYear = null, ?int $onlineEndYear = null): array
    {
        $minYear = ($dbSeries !== null && $dbSeries->release_year !== null && $dbSeries->release_year > 1880)
            ? (int) $dbSeries->release_year
            : (($incomingYear !== null && $incomingYear > 1880) ? $incomingYear : null);

        $candidates = [];
        if ($dbSeries !== null && $dbSeries->end_year !== null && $dbSeries->end_year > 1880) {
            $candidates[] = (int) $dbSeries->end_year;
        }
        if ($onlineEndYear !== null && $onlineEndYear > 1880) {
            $candidates[] = $onlineEndYear;
        }
        if ($incomingYear !== null && $incomingYear > 1880) {
            $candidates[] = $incomingYear;
        }

        if ($dbSeries !== null) {
            $maxAir = Episode::where('series_id', $dbSeries->id)->whereNotNull('air_date')->max('air_date');
            if ($maxAir !== null && preg_match('/^(\d{4})/', (string) $maxAir, $m)) {
                $airYear = (int) $m[1];
                if ($airYear > 1880) {
                    $candidates[] = $airYear;
                }
            }
        }

        $maxYear = $candidates !== [] ? max($candidates) : $minYear;
        if ($minYear !== null && $maxYear !== null && $maxYear < $minYear) {
            $minYear = $maxYear;
        }

        if ($minYear !== null && $maxYear !== null && $maxYear > $minYear) {
            $label = "{$minYear} - {$maxYear}";
        } elseif ($minYear !== null) {
            $label = (string) $minYear;
        } else {
            $label = '';
        }

        return [
            'min_year' => $minYear,
            'max_year' => $maxYear,
            'label' => $label,
        ];
    }

    /**
     * Extract the main series directory from an episode destination path.
     */
    public function extractSeriesRootFromDestination(string $destinationPath): ?string
    {
        $norm = rtrim(str_replace('\\', '/', $destinationPath), '/');
        if ($norm === '') {
            return null;
        }

        $dir = dirname($norm);
        if ($dir === '.') {
            return null;
        }

        $dirBase = strtolower(basename($dir));
        if (preg_match('/^(season\s*\d+|s\d+|specials?)$/i', $dirBase)) {
            $parent = dirname($dir);

            return $parent !== '.' ? $parent : $dir;
        }

        return $dir;
    }

    /**
     * Strip optional trailing year / year-range suffix from a series folder name.
     */
    public function stripYearSuffix(string $folderName): string
    {
        $stripped = preg_replace('/\s*\(\s*\d{4}(?:\s*-\s*\d{4})?\s*\)\s*$/u', '', trim($folderName));

        return trim((string) $stripped);
    }

    public function normalizeTitleKey(string $value): string
    {
        $base = $this->stripYearSuffix($value);
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($base));

        return (string) $clean;
    }

    /**
     * Detect if an existing series root folder on disk should be renamed/merged into the new year-range folder.
     *
     * @return ?array{
     *     series_id: ?int,
     *     series_title: string,
     *     old_folder: string,
     *     new_folder: string,
     *     old_label: string,
     *     new_label: string,
     *     new_end_year: ?int,
     *     affected_episodes_count: int,
     *     affected_subtitles_count: int,
     *     action: 'rename_and_sync'|'merge_and_sync'
     * }
     */
    public function detectMigration(
        string $seriesTitle,
        string $targetSeriesFolder,
        ?Series $dbSeries = null,
        ?int $newEndYear = null
    ): ?array {
        $targetNorm = rtrim(str_replace('\\', '/', $targetSeriesFolder), '/');
        if ($targetNorm === '') {
            return null;
        }

        $parentDir = rtrim(str_replace('\\', '/', dirname($targetNorm)), '/');
        $targetKey = $this->normalizeTitleKey($seriesTitle);
        if ($targetKey === '') {
            $targetKey = $this->normalizeTitleKey(basename($targetNorm));
        }

        $existingFolder = null;

        // 1. Check DB-recorded folder_path when it still exists under the same series root
        if ($dbSeries !== null && ! empty($dbSeries->folder_path)) {
            $dbFolderNorm = rtrim(str_replace('\\', '/', $dbSeries->folder_path), '/');
            $dbParentNorm = rtrim(str_replace('\\', '/', dirname($dbFolderNorm)), '/');
            if (strtolower($dbFolderNorm) !== strtolower($targetNorm)
                && strtolower($dbParentNorm) === strtolower($parentDir)
                && File::isDirectory($dbFolderNorm)) {
                $existingFolder = $dbFolderNorm;
            }
        }

        // 2. Otherwise scan sibling folders under the target parent directory for matching title with older year
        if ($existingFolder === null && File::isDirectory($parentDir)) {
            $dirs = @scandir($parentDir);
            if ($dirs !== false) {
                foreach ($dirs as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $candidate = "{$parentDir}/{$entry}";
                    if (! File::isDirectory($candidate)) {
                        continue;
                    }
                    if (strtolower($candidate) === strtolower($targetNorm)) {
                        continue;
                    }
                    if ($this->normalizeTitleKey($entry) === $targetKey) {
                        $existingFolder = $candidate;
                        break;
                    }
                }
            }
        }

        if ($existingFolder === null) {
            return null;
        }

        $affectedEpisodes = 0;
        $affectedSubtitles = 0;

        if ($dbSeries !== null) {
            $affectedEpisodes = Episode::where('series_id', $dbSeries->id)->count();
            $affectedSubtitles = Subtitle::query()
                ->where(function ($q) use ($existingFolder): void {
                    $q->where('file_path', 'LIKE', "{$existingFolder}/%")
                        ->orWhere('file_path', 'LIKE', "embedded:%:{$existingFolder}/%");
                })
                ->count();
        }

        if ($affectedEpisodes === 0) {
            $affectedEpisodes = $this->countVideoFilesInDir($existingFolder);
        }

        return [
            'series_id' => $dbSeries?->id,
            'series_title' => $seriesTitle,
            'old_folder' => $existingFolder,
            'new_folder' => $targetNorm,
            'old_label' => basename($existingFolder),
            'new_label' => basename($targetNorm),
            'new_end_year' => $newEndYear,
            'affected_episodes_count' => $affectedEpisodes,
            'affected_subtitles_count' => $affectedSubtitles,
            'action' => File::isDirectory($targetNorm) ? 'merge_and_sync' : 'rename_and_sync',
        ];
    }

    /**
     * Atomically rename or merge an existing main series folder to the updated year-range folder
     * and relink all existing seasons, episodes, subtitles, and Series DB records in one transaction.
     *
     * @return array{
     *     success: bool,
     *     old_folder: string,
     *     new_folder: string,
     *     series_id: ?int,
     *     episodes_updated: int,
     *     subtitles_updated: int,
     *     action: string
     * }
     */
    public function evolveSeriesFolder(
        string $oldFolder,
        string $newFolder,
        ?int $seriesId = null,
        ?int $newEndYear = null
    ): array {
        $oldNorm = rtrim(str_replace('\\', '/', $oldFolder), '/');
        $newNorm = rtrim(str_replace('\\', '/', $newFolder), '/');
        $action = 'noop';

        if ($oldNorm !== '' && $newNorm !== '' && strtolower($oldNorm) !== strtolower($newNorm) && File::isDirectory($oldNorm)) {
            $parentDir = dirname($newNorm);
            if (! File::isDirectory($parentDir)) {
                File::makeDirectory($parentDir, 0755, true, true);
            }

            if (! File::isDirectory($newNorm)) {
                if (@rename($oldNorm, $newNorm)) {
                    $action = 'renamed';
                } else {
                    $this->mergeDirectoryContents($oldNorm, $newNorm);
                    $this->removeDirectoryIfEmpty($oldNorm);
                    $action = 'merged';
                }
            } else {
                $this->mergeDirectoryContents($oldNorm, $newNorm);
                $this->removeDirectoryIfEmpty($oldNorm);
                $action = 'merged';
            }
        }

        $relink = $this->relinkDatabasePaths($oldNorm, $newNorm, $seriesId, $newEndYear);

        return [
            'success' => true,
            'old_folder' => $oldNorm,
            'new_folder' => $newNorm,
            'series_id' => $relink['series_id'],
            'episodes_updated' => $relink['episodes_updated'],
            'subtitles_updated' => $relink['subtitles_updated'],
            'action' => $action,
        ];
    }

    /**
     * Rewrite Series.folder_path, Series.end_year, Episode.file_path, and Subtitle.file_path
     * (both external and embedded:<stream>:<path>) from an old series folder to the new folder.
     *
     * @return array{series_id: ?int, episodes_updated: int, subtitles_updated: int}
     */
    public function relinkDatabasePaths(
        string $oldFolder,
        string $newFolder,
        ?int $seriesId = null,
        ?int $newEndYear = null
    ): array {
        $oldNorm = rtrim(str_replace('\\', '/', $oldFolder), '/');
        $newNorm = rtrim(str_replace('\\', '/', $newFolder), '/');
        $oldWin = str_replace('/', '\\', $oldNorm);

        if ($oldNorm === '' || $newNorm === '') {
            return ['series_id' => $seriesId, 'episodes_updated' => 0, 'subtitles_updated' => 0];
        }

        return DB::transaction(function () use ($oldNorm, $newNorm, $oldWin, $seriesId, $newEndYear): array {
            $series = null;
            if ($seriesId !== null) {
                $series = Series::withoutGlobalScopes()->find($seriesId);
            }
            if ($series === null) {
                $series = Series::withoutGlobalScopes()
                    ->where('folder_path', $oldNorm)
                    ->orWhere('folder_path', $oldWin)
                    ->first();
            }

            if ($series !== null) {
                $updates = [];
                if ($series->folder_path !== $newNorm) {
                    $updates['folder_path'] = $newNorm;
                }
                if ($newEndYear !== null && $newEndYear > 1880 && ($series->end_year === null || $newEndYear > $series->end_year)) {
                    $updates['end_year'] = $newEndYear;
                }
                if ($updates !== []) {
                    $series->update($updates);
                }
            }

            $episodesUpdated = 0;
            $episodeQuery = Episode::query()->where(function ($q) use ($oldNorm, $oldWin): void {
                $q->where('file_path', 'LIKE', "{$oldNorm}/%")
                    ->orWhere('file_path', 'LIKE', "{$oldWin}\\%");
            });

            foreach ($episodeQuery->get() as $ep) {
                $current = str_replace('\\', '/', (string) $ep->file_path);
                if (stripos($current, $oldNorm.'/') === 0) {
                    $rel = substr($current, strlen($oldNorm));
                    $ep->update(['file_path' => $newNorm.$rel]);
                    $episodesUpdated++;
                }
            }

            $subtitlesUpdated = 0;
            $subtitleQuery = Subtitle::query()->where(function ($q) use ($oldNorm, $oldWin): void {
                $q->where('file_path', 'LIKE', "{$oldNorm}/%")
                    ->orWhere('file_path', 'LIKE', "{$oldWin}\\%")
                    ->orWhere('file_path', 'LIKE', "embedded:%:{$oldNorm}/%")
                    ->orWhere('file_path', 'LIKE', "embedded:%:{$oldWin}\\%");
            });

            foreach ($subtitleQuery->get() as $sub) {
                $rawPath = (string) $sub->file_path;
                if (preg_match('/^(embedded:\d+:)(.+)$/i', $rawPath, $m)) {
                    $prefix = $m[1];
                    $innerNorm = str_replace('\\', '/', $m[2]);
                    if (stripos($innerNorm, $oldNorm.'/') === 0) {
                        $rel = substr($innerNorm, strlen($oldNorm));
                        $sub->update(['file_path' => $prefix.$newNorm.$rel]);
                        $subtitlesUpdated++;
                    }
                } else {
                    $normPath = str_replace('\\', '/', $rawPath);
                    if (stripos($normPath, $oldNorm.'/') === 0) {
                        $rel = substr($normPath, strlen($oldNorm));
                        $sub->update(['file_path' => $newNorm.$rel]);
                        $subtitlesUpdated++;
                    }
                }
            }

            return [
                'series_id' => $series !== null ? $series->id : $seriesId,
                'episodes_updated' => $episodesUpdated,
                'subtitles_updated' => $subtitlesUpdated,
            ];
        });
    }

    /**
     * Reverse a previously executed folder evolution during run rollback.
     *
     * @return array{success: bool, reverted: bool}
     */
    public function rollbackFolderEvolution(string $oldFolder, string $newFolder, ?int $seriesId = null): array
    {
        $oldNorm = rtrim(str_replace('\\', '/', $oldFolder), '/');
        $newNorm = rtrim(str_replace('\\', '/', $newFolder), '/');

        if (! File::isDirectory($newNorm)) {
            return ['success' => false, 'reverted' => false];
        }

        if (! File::isDirectory($oldNorm)) {
            if (! @rename($newNorm, $oldNorm)) {
                return ['success' => false, 'reverted' => false];
            }
        } else {
            $this->mergeDirectoryContents($newNorm, $oldNorm);
            $this->removeDirectoryIfEmpty($newNorm);
        }

        $this->relinkDatabasePaths($newNorm, $oldNorm, $seriesId, null);

        return ['success' => true, 'reverted' => true];
    }

    protected function mergeDirectoryContents(string $sourceDir, string $destDir): void
    {
        if (! File::isDirectory($destDir)) {
            File::makeDirectory($destDir, 0755, true, true);
        }

        $entries = @scandir($sourceDir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $src = "{$sourceDir}/{$entry}";
            $dst = "{$destDir}/{$entry}";

            if (File::isDirectory($src)) {
                $this->mergeDirectoryContents($src, $dst);
                $this->removeDirectoryIfEmpty($src);

                continue;
            }

            if (File::exists($dst)) {
                $base = pathinfo($dst, PATHINFO_FILENAME);
                $ext = pathinfo($dst, PATHINFO_EXTENSION);
                $counter = 1;
                do {
                    $dst = "{$destDir}/{$base} ({$counter})".($ext !== '' ? ".{$ext}" : '');
                    $counter++;
                } while (File::exists($dst));
            }

            if (! @rename($src, $dst)) {
                if (@copy($src, $dst)) {
                    @unlink($src);
                } else {
                    Log::warning("SeriesFolderEvolutionService could not move file [{$src}] to [{$dst}].");
                }
            }
        }
    }

    protected function removeDirectoryIfEmpty(string $dir): void
    {
        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }

        $remaining = array_diff($entries, ['.', '..']);
        if ($remaining === []) {
            @rmdir($dir);
        }
    }

    protected function countVideoFilesInDir(string $dir): int
    {
        if (! File::isDirectory($dir)) {
            return 0;
        }

        $count = 0;
        $exts = ['mp4', 'mkv', 'avi', 'mov', 'm4v', 'webm', 'ts', 'wmv', 'flv'];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), $exts, true)) {
                $count++;
            }
        }

        return $count;
    }
}
