<?php

declare(strict_types=1);

namespace App\Services\Scanner;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Services\Organizer\PhysicalOrganizerService;

/**
 * Adds the files written by the last organizer run to the library catalog by running an
 * incremental scan of just the folders the organizer wrote to.
 *
 * Moved/hardlinked items that were already indexed have had their paths updated by the organizer,
 * so the incremental scan skips them and only indexes files the library doesn't know yet.
 */
class OrganizedFilesScanService
{
    public function __construct(
        protected PhysicalOrganizerService $organizer,
        protected VirtualLibraryScannerService $scanner,
    ) {}

    /**
     * Folders to scan for the last organizer run, limited to configured library directories.
     *
     * @return array{folders: list<array{path: string, type: string}>, skipped_outside_library: int, copy_duplicates: int}
     */
    public function resolveTargets(): array
    {
        $execution = $this->organizer->getExecutionStatus();
        $completed = $execution['completed_items'] ?? [];

        $destinationFolders = [];
        foreach ($completed as $item) {
            $destination = str_replace('\\', '/', (string) ($item['destination'] ?? ''));
            if ($destination !== '') {
                $destinationFolders[dirname($destination)] = true;
            }
        }

        $roots = $this->libraryRoots();
        $folders = [];
        $skippedOutsideLibrary = 0;

        foreach ($this->collapseNestedFolders(array_keys($destinationFolders)) as $folder) {
            $root = $this->rootContaining($folder, $roots);
            if ($root === null) {
                $skippedOutsideLibrary++;

                continue;
            }

            if (is_dir($folder)) {
                $folders[] = ['path' => $folder, 'type' => $root['type']];
            }
        }

        return [
            'folders' => $folders,
            'skipped_outside_library' => $skippedOutsideLibrary,
            'copy_duplicates' => ($execution['mode'] ?? null) === 'copy' ? $this->countIndexedSources($completed) : 0,
        ];
    }

    /**
     * Whether the scanner is already running (or paused) a job, which a new scan would replace.
     */
    public function scannerIsBusy(): bool
    {
        return in_array($this->scanner->getScanStatus()['status'] ?? null, ['scanning', 'paused'], true);
    }

    /**
     * Start an incremental scan of the given folders (the browser then drives its batches).
     *
     * @param  list<array{path: string, type: string}>  $folders
     * @return array<string, mixed>
     */
    public function start(array $folders): array
    {
        return $this->scanner->initScanForPaths($folders, 'incremental');
    }

    /**
     * Scan the last run's folders to completion in-process (used by the unattended watcher).
     *
     * @return array{scanned_folders: int, indexed: int}
     */
    public function scanSynchronously(): array
    {
        $targets = $this->resolveTargets();
        if ($targets['folders'] === [] || $this->scannerIsBusy()) {
            return ['scanned_folders' => 0, 'indexed' => 0];
        }

        $init = $this->start($targets['folders']);
        $guard = 0;
        while (($init['total_files'] ?? 0) > 0 && $guard++ < 10000) {
            if (! ($this->scanner->processNextBatch(10)['has_more'] ?? false)) {
                break;
            }
        }

        return ['scanned_folders' => count($targets['folders']), 'indexed' => (int) ($init['total_files'] ?? 0)];
    }

    /**
     * @return list<array{path: string, type: string}>
     */
    protected function libraryRoots(): array
    {
        $configured = json_decode((string) AppSetting::where('key', 'scanner_monitored_directories')->value('value'), true);

        return collect(is_array($configured) ? $configured : [])
            ->filter(fn ($dir): bool => is_array($dir) && ! empty($dir['path']))
            ->map(fn (array $dir): array => [
                'path' => rtrim(str_replace('\\', '/', (string) $dir['path']), '/'),
                'type' => (string) ($dir['type'] ?? 'mixed'),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{path: string, type: string}>  $roots
     * @return array{path: string, type: string}|null
     */
    protected function rootContaining(string $folder, array $roots): ?array
    {
        $folderKey = strtolower($folder).'/';
        foreach ($roots as $root) {
            if (str_starts_with($folderKey, strtolower($root['path']).'/')) {
                return $root;
            }
        }

        return null;
    }

    /**
     * Drop folders that sit inside another listed folder (a folder scan is recursive).
     *
     * @param  list<string>  $folders
     * @return list<string>
     */
    protected function collapseNestedFolders(array $folders): array
    {
        sort($folders);
        $kept = [];
        foreach ($folders as $folder) {
            $isNested = false;
            foreach ($kept as $parent) {
                if (str_starts_with(strtolower($folder).'/', strtolower($parent).'/')) {
                    $isNested = true;
                    break;
                }
            }
            if (! $isNested) {
                $kept[] = $folder;
            }
        }

        return $kept;
    }

    /**
     * In copy mode the original stays indexed, so scanning the copy creates a second catalog entry.
     *
     * @param  array<int, array<string, mixed>>  $completed
     */
    protected function countIndexedSources(array $completed): int
    {
        $sources = array_values(array_filter(array_map(
            fn ($item): string => str_replace('\\', '/', (string) ($item['source'] ?? '')),
            $completed,
        )));

        if ($sources === []) {
            return 0;
        }

        return MediaItem::withoutGlobalScopes()->whereIn('file_path', $sources)->count()
            + Episode::whereIn('file_path', $sources)->count();
    }
}
