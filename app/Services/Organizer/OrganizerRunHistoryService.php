<?php

namespace App\Services\Organizer;

use App\Models\Subtitle;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class OrganizerRunHistoryService
{
    protected string $historyDir;

    public function __construct(?string $historyDir = null)
    {
        $this->historyDir = rtrim(str_replace('\\', '/', $historyDir ?? storage_path('app/organizer-runs')), '/');
    }

    /**
     * Save a completed execution run manifest and retain the most recent 10 runs.
     *
     * @param  array<string, mixed>  $manifest
     */
    public function recordRun(array $manifest): string
    {
        File::ensureDirectoryExists($this->historyDir);

        $rawId = (string) ($manifest['run_id'] ?? ('run_'.now()->format('Ymd_His').'_'.substr(uniqid(), -6)));
        $runId = $this->sanitizeRunId($rawId);
        if ($runId === '') {
            $runId = 'run_'.now()->format('Ymd_His').'_'.substr(uniqid(), -6);
        }

        $payload = [
            'run_id' => $runId,
            'created_at' => (string) ($manifest['created_at'] ?? now()->toIso8601String()),
            'mode' => (string) ($manifest['mode'] ?? 'move'),
            'conflict_strategy' => (string) ($manifest['conflict_strategy'] ?? 'rename'),
            'status' => 'completed',
            'undone_at' => null,
            'items' => array_values(is_array($manifest['items'] ?? null) ? $manifest['items'] : []),
            'folder_migrations' => array_values(is_array($manifest['folder_migrations'] ?? null) ? $manifest['folder_migrations'] : []),
        ];

        $path = $this->manifestPath($runId);
        File::put($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->pruneOldRuns(10);

        return $runId;
    }

    /**
     * List the most recent Organizer execution runs (newest first).
     *
     * @return list<array<string, mixed>>
     */
    public function listRuns(): array
    {
        if (! File::isDirectory($this->historyDir)) {
            return [];
        }

        $files = File::files($this->historyDir);
        usort($files, static fn (\SplFileInfo $a, \SplFileInfo $b): int => $b->getMTime() <=> $a->getMTime());

        $runs = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'json') {
                continue;
            }
            $data = json_decode((string) File::get($file->getPathname()), true);
            if (! is_array($data) || empty($data['run_id'])) {
                continue;
            }
            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            $migrations = is_array($data['folder_migrations'] ?? null) ? $data['folder_migrations'] : [];

            $runs[] = [
                'run_id' => (string) $data['run_id'],
                'created_at' => (string) ($data['created_at'] ?? ''),
                'mode' => (string) ($data['mode'] ?? 'move'),
                'conflict_strategy' => (string) ($data['conflict_strategy'] ?? 'rename'),
                'status' => (string) ($data['status'] ?? 'completed'),
                'undone_at' => $data['undone_at'] ?? null,
                'items_count' => count($items),
                'folder_migrations_count' => count($migrations),
                'sample_titles' => array_values(array_slice(array_filter(array_map(
                    static fn (array $item): string => (string) ($item['title'] ?? basename((string) ($item['destination'] ?? ''))),
                    $items
                )), 0, 5)),
            ];
        }

        return $runs;
    }

    /**
     * @return ?array<string, mixed>
     */
    public function getRun(string $runId): ?array
    {
        $cleanId = $this->sanitizeRunId($runId);
        if ($cleanId === '' || $cleanId !== $runId) {
            return null;
        }

        $path = $this->manifestPath($cleanId);
        if (! File::isFile($path)) {
            return null;
        }

        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Rollback moved/copied files, companion subtitles, series folder evolutions, and DB paths.
     *
     * @return array{
     *     success: bool,
     *     not_found?: bool,
     *     already_undone?: bool,
     *     run_id: string,
     *     restored_files: int,
     *     restored_subtitles: int,
     *     restored_folders: int,
     *     errors: list<string>
     * }
     */
    public function undoRun(string $runId, ?SeriesFolderEvolutionService $evolutionService = null, ?PhysicalOrganizerService $organizer = null): array
    {
        $manifest = $this->getRun($runId);
        if ($manifest === null) {
            return [
                'success' => false,
                'not_found' => true,
                'run_id' => $runId,
                'restored_files' => 0,
                'restored_subtitles' => 0,
                'restored_folders' => 0,
                'errors' => ["Run '{$runId}' was not found."],
            ];
        }

        if (($manifest['status'] ?? 'completed') === 'undone') {
            return [
                'success' => false,
                'already_undone' => true,
                'run_id' => $runId,
                'restored_files' => 0,
                'restored_subtitles' => 0,
                'restored_folders' => 0,
                'errors' => ["Run '{$runId}' has already been rolled back."],
            ];
        }

        $evolutionService ??= app(SeriesFolderEvolutionService::class);
        $organizer ??= app(PhysicalOrganizerService::class);

        $mode = (string) ($manifest['mode'] ?? 'move');
        $items = array_reverse(is_array($manifest['items'] ?? null) ? $manifest['items'] : []);
        $migrations = array_reverse(is_array($manifest['folder_migrations'] ?? null) ? $manifest['folder_migrations'] : []);

        $restoredFiles = 0;
        $restoredSubtitles = 0;
        $restoredFolders = 0;
        /** @var list<string> $errors */
        $errors = [];

        foreach ($items as $item) {
            $source = str_replace('\\', '/', (string) ($item['source'] ?? ''));
            $destination = str_replace('\\', '/', (string) ($item['destination'] ?? ''));

            if ($destination !== '' && $source !== '' && File::exists($destination)) {
                if ($mode === 'copy') {
                    // Only remove copy if original source file is still intact
                    if (File::exists($source)) {
                        if (@unlink($destination)) {
                            $restoredFiles++;
                        } else {
                            $errors[] = "Could not delete copy [{$destination}].";
                        }
                    }
                } else {
                    if ($this->movePathSafely($destination, $source)) {
                        $organizer->restoreDatabasePath($destination, $source);
                        $this->pruneEmptyCreatedDir(dirname($destination));
                        $restoredFiles++;
                    } else {
                        $errors[] = "Could not restore [{$destination}] back to [{$source}].";
                    }
                }
            }

            $subs = is_array($item['subtitles'] ?? null) ? $item['subtitles'] : [];
            foreach ($subs as $sub) {
                $subSrc = str_replace('\\', '/', (string) ($sub['source'] ?? ''));
                $subDest = str_replace('\\', '/', (string) ($sub['destination'] ?? ''));
                if ($subSrc === '' || $subDest === '' || ! File::exists($subDest)) {
                    continue;
                }

                if ($mode === 'copy') {
                    if (File::exists($subSrc) && @unlink($subDest)) {
                        $restoredSubtitles++;
                    }
                } else {
                    if ($this->movePathSafely($subDest, $subSrc)) {
                        Subtitle::where('file_path', $subDest)->update(['file_path' => $subSrc]);
                        $restoredSubtitles++;
                    } else {
                        $errors[] = "Could not restore subtitle [{$subDest}] back to [{$subSrc}].";
                    }
                }
            }
        }

        // Reverse any series main-folder year-range evolutions after individual new files have moved out
        foreach ($migrations as $mig) {
            $oldFolder = (string) ($mig['old_folder'] ?? '');
            $newFolder = (string) ($mig['new_folder'] ?? '');
            $seriesId = isset($mig['series_id']) && is_numeric($mig['series_id']) ? (int) $mig['series_id'] : null;
            if ($oldFolder === '' || $newFolder === '') {
                continue;
            }
            $res = $evolutionService->rollbackFolderEvolution($oldFolder, $newFolder, $seriesId);
            if ($res['reverted']) {
                $restoredFolders++;
            } else {
                $errors[] = "Could not restore series folder [{$newFolder}] to [{$oldFolder}].";
            }
        }

        $manifest['status'] = $errors === [] ? 'undone' : 'partial_undone';
        $manifest['undone_at'] = now()->toIso8601String();
        File::put($this->manifestPath($runId), (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return [
            'success' => $errors === [],
            'run_id' => $runId,
            'restored_files' => $restoredFiles,
            'restored_subtitles' => $restoredSubtitles,
            'restored_folders' => $restoredFolders,
            'errors' => $errors,
        ];
    }

    protected function movePathSafely(string $from, string $to): bool
    {
        $destDir = dirname($to);
        if (! File::isDirectory($destDir)) {
            File::makeDirectory($destDir, 0755, true, true);
        }

        if (@rename($from, $to)) {
            return true;
        }

        try {
            if (@copy($from, $to) && File::exists($to) && File::size($to) === File::size($from)) {
                @unlink($from);

                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('OrganizerRunHistoryService movePathSafely failed: '.$e->getMessage());
        }

        return false;
    }

    protected function sanitizeRunId(string $runId): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $runId);
    }

    protected function pruneEmptyCreatedDir(string $dir): void
    {
        $entries = @scandir($dir);
        if ($entries !== false && array_diff($entries, ['.', '..']) === []) {
            @rmdir($dir);
        }
    }

    protected function manifestPath(string $runId): string
    {
        return "{$this->historyDir}/{$runId}.json";
    }

    protected function pruneOldRuns(int $keep): void
    {
        if (! File::isDirectory($this->historyDir)) {
            return;
        }

        $files = File::files($this->historyDir);
        usort($files, static fn (\SplFileInfo $a, \SplFileInfo $b): int => $b->getMTime() <=> $a->getMTime());

        foreach (array_slice($files, $keep) as $oldFile) {
            @unlink($oldFile->getPathname());
        }
    }
}
