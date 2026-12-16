<?php

namespace App\Services\Scanner;

use App\Http\Controllers\CollectionController;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\LibraryMasterIndexService;
use App\Services\Metadata\MediaCollectionResolverService;
use App\Services\Metadata\MetadataAggregator;
use App\Services\Metadata\TmdbProvider;
use App\Services\Metadata\WebArtworkSearchService;
use App\Services\Organizer\FilesystemScannerService;
use App\Services\Organizer\SceneNameParserService;
use App\Services\Organizer\SeriesFolderEvolutionService;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\SubtitleLanguageDetectorService;
use App\Services\Subtitles\SubtitleLanguageRegistry;
use App\Support\BackgroundArtisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VirtualLibraryScannerService
{
    protected FilesystemScannerService $fsScanner;

    protected SceneNameParserService $nameParser;

    protected MetadataAggregator $metadata;

    protected WebArtworkSearchService $webArtwork;

    protected EmbeddedSubtitleDetectorService $embeddedSubDetector;

    protected MediaProbeService $mediaProbe;

    protected LibraryMasterIndexService $masterIndex;

    protected MediaCollectionResolverService $collectionResolver;

    /**
     * @var array<mixed>
     */
    protected array $tmdbSeasonCache = [];

    public function __construct(
        FilesystemScannerService $fsScanner,
        SceneNameParserService $nameParser,
        MetadataAggregator $metadata,
        WebArtworkSearchService $webArtwork,
        EmbeddedSubtitleDetectorService $embeddedSubDetector,
        MediaProbeService $mediaProbe,
        ?LibraryMasterIndexService $masterIndex = null,
        ?MediaCollectionResolverService $collectionResolver = null
    ) {
        $this->fsScanner = $fsScanner;
        $this->nameParser = $nameParser;
        $this->metadata = $metadata;
        $this->webArtwork = $webArtwork;
        $this->embeddedSubDetector = $embeddedSubDetector;
        $this->mediaProbe = $mediaProbe;
        $this->masterIndex = $masterIndex ?: app(LibraryMasterIndexService::class);
        $this->collectionResolver = $collectionResolver ?: app(MediaCollectionResolverService::class);
    }

    /**
     * @return array<mixed>
     */
    public function getScanStatus(): array
    {
        return Cache::get('virtual_scanner_job_status', [
            'status' => 'idle',
            'progress_percent' => 0,
            'total_files' => 0,
            'processed_files' => 0,
            'current_file' => null,
            'scanned_items' => [],
            'logs' => [],
            'started_at' => null,
            'updated_at' => null,
        ]);
    }

    /**
     * @param  array<mixed>  $directories
     * @return array<mixed>
     */
    public function initScan(array $directories, string $scanMode = 'incremental'): array
    {
        $allFiles = [];
        foreach ($directories as $dir) {
            $path = $dir['path'] ?? '';
            $typeHint = $dir['type'] ?? 'mixed';
            if (! empty($path) && (is_dir($path) || is_dir(str_replace('\\', '/', $path)))) {
                $scanned = $this->fsScanner->scanDirectory($path, true);
                foreach ($scanned as $f) {
                    $f['type_hint'] = $typeHint;
                    $allFiles[] = $f;
                }
            }
        }

        // In incremental mode, filter out already-indexed files
        if ($scanMode === 'incremental') {
            $allFiles = $this->filterAlreadyIndexedFiles($allFiles);
        }

        $totalFiles = count($allFiles);

        $jobData = [
            'status' => $totalFiles > 0 ? 'scanning' : 'completed',
            'progress_percent' => 0,
            'total_files' => $totalFiles,
            'processed_files' => 0,
            'current_file' => null,
            'queue' => $allFiles,
            'scanned_items' => [],
            'scan_mode' => $scanMode,
            'logs' => [
                [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => "Scanner initialized ({$scanMode}). Found {$totalFiles} video files to index.",
                ],
            ],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        Cache::put('virtual_scanner_job_status', $jobData, now()->addHours(6));

        return [
            'total_files' => $totalFiles,
            'status' => $jobData['status'],
            'scan_mode' => $scanMode,
        ];
    }

    /**
     * @return array<mixed>
     */
    public function initScanForFolder(string $folderPath, string $typeHint = 'mixed', string $scanMode = 'incremental'): array
    {
        return $this->initScanForPaths([['path' => $folderPath, 'type' => $typeHint]], $scanMode);
    }

    /**
     * Start a scan job covering several folders at once (one de-duplicated queue).
     *
     * @param  list<array{path: string, type?: string}>  $folders
     * @return array{total_files: int, status: string, scan_mode: string}
     */
    public function initScanForPaths(array $folders, string $scanMode = 'incremental'): array
    {
        $allFiles = [];
        $cleanPaths = [];

        foreach ($folders as $folder) {
            $cleanPath = rtrim(str_replace('\\', '/', $folder['path']), '/');
            if ($cleanPath === '' || ! is_dir($cleanPath)) {
                continue;
            }

            $cleanPaths[] = $cleanPath;
            foreach ($this->fsScanner->scanDirectory($cleanPath, true) as $f) {
                $f['type_hint'] = $folder['type'] ?? 'mixed';
                $allFiles[str_replace('\\', '/', (string) $f['path'])] = $f;
            }
        }

        $allFiles = array_values($allFiles);

        // In incremental mode, filter out already-indexed files
        if ($scanMode === 'incremental') {
            $allFiles = array_values($this->filterAlreadyIndexedFiles($allFiles));
        }

        $cleanPath = count($cleanPaths) === 1 ? $cleanPaths[0] : count($cleanPaths).' folders';
        $totalFiles = count($allFiles);

        $jobData = [
            'status' => $totalFiles > 0 ? 'scanning' : 'completed',
            'progress_percent' => 0,
            'total_files' => $totalFiles,
            'processed_files' => 0,
            'current_file' => null,
            'queue' => $allFiles,
            'scanned_items' => [],
            'scan_mode' => $scanMode,
            'logs' => [
                [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => "Folder scanner initialized for {$cleanPath} ({$scanMode}). Found {$totalFiles} files.",
                ],
            ],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        Cache::put('virtual_scanner_job_status', $jobData, now()->addHours(6));

        return [
            'total_files' => $totalFiles,
            'status' => $jobData['status'],
            'scan_mode' => $scanMode,
        ];
    }

    /**
     * @return array<mixed>
     */
    public function processBatch(int $batchSize = 10): array
    {
        return $this->processNextBatch($batchSize);
    }

    /**
     * After a scan, optionally fill in seek bar previews and intro / credits when explicitly
     * enabled. Both launch at low OS priority so playback and UI stay responsive.
     */
    protected function startSeekPreviewGeneration(): void
    {
        if (! config('media.background_worker', true)) {
            return;
        }

        $artisan = app(BackgroundArtisan::class);

        if (config('media.auto_generate_seek_previews', false)) {
            $artisan->runLowPriority('media:generate-seek-previews');
        }

        if (config('media.auto_detect_segments', false)) {
            $artisan->runLowPriority('media:detect-segments', ['--all' => true]);
        }
    }

    /**
     * Process the next scan batch. Only one batch runs at a time; concurrent callers get the current
     * progress back instead of scanning (and inserting) the same files twice.
     *
     * @return array<mixed>
     */
    public function processNextBatch(int $batchSize = 10): array
    {
        $lock = Cache::lock('virtual_scanner_job_status:batch_lock', 900);
        if (! $lock->get()) {
            $jobData = $this->getScanStatus();

            return [
                'status' => $jobData['status'] ?? 'scanning',
                'busy' => true,
                'has_more' => true,
                'progress_percent' => $jobData['progress_percent'] ?? 0,
                'processed_files' => $jobData['processed_files'] ?? 0,
                'total_files' => $jobData['total_files'] ?? 0,
                'current_file' => null,
                'latest_scanned' => [],
                'latest_logs' => [],
            ];
        }

        try {
            return $this->runNextScanBatch($batchSize);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function runNextScanBatch(int $batchSize): array
    {
        $jobData = $this->getScanStatus();

        // If paused, immediately return without processing any files and keep has_more = true
        if (($jobData['status'] ?? '') === 'paused') {
            return [
                'status' => 'paused',
                'has_more' => true,
                'progress_percent' => $jobData['progress_percent'] ?? 0,
                'processed_files' => $jobData['processed_files'] ?? 0,
                'total_files' => $jobData['total_files'] ?? 0,
                'current_file' => null,
                'latest_scanned' => [],
                'latest_logs' => [],
            ];
        }

        // If cancelled, immediately return has_more = false
        if (($jobData['status'] ?? '') === 'cancelled') {
            return [
                'status' => 'cancelled',
                'has_more' => false,
                'progress_percent' => $jobData['progress_percent'] ?? 0,
                'processed_files' => $jobData['processed_files'] ?? 0,
                'total_files' => $jobData['total_files'] ?? 0,
                'current_file' => null,
                'latest_scanned' => [],
                'latest_logs' => [],
            ];
        }

        if (empty($jobData['queue']) || $jobData['status'] !== 'scanning') {
            if ($jobData['status'] === 'scanning') {
                $jobData['status'] = 'completed';
                $jobData['progress_percent'] = 100;
                $jobData['logs'][] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'success',
                    'message' => 'Library scan completed successfully!',
                ];
                $this->startSeekPreviewGeneration();
                Cache::put('virtual_scanner_job_status', $jobData, now()->addHours(6));
            }

            return [
                'status' => $jobData['status'],
                'has_more' => false,
                'progress_percent' => $jobData['progress_percent'] ?? 100,
                'processed_files' => $jobData['processed_files'] ?? 0,
                'total_files' => $jobData['total_files'] ?? 0,
                'current_file' => null,
                'latest_scanned' => [],
                'latest_logs' => [],
            ];
        }

        $queue = $jobData['queue'];
        $scannedItems = $jobData['scanned_items'] ?? [];
        $logs = $jobData['logs'] ?? [];

        $batch = array_splice($queue, 0, $batchSize);

        // Process files with high performance
        foreach ($batch as $file) {
            try {
                $jobData['current_file'] = $file['filename'];
                $indexed = $this->processFileItem($file);
                $jobData['processed_files']++;

                $mediaType = $file['parsed']['type'] ?? 'movie';
                $title = $indexed->title ?? ($indexed->name ?? $file['filename']);

                if ($this->lastDuplicateOf !== null) {
                    $logs[] = [
                        'time' => now()->format('H:i:s'),
                        'level' => 'warning',
                        'message' => "Duplicate file skipped: {$file['filename']} (already indexed as ".basename($this->lastDuplicateOf).')',
                    ];

                    continue;
                }

                $scannedItems[] = [
                    'id' => $indexed->id,
                    'title' => $title,
                    'type' => $mediaType,
                    'file' => $file['filename'],
                    'resolution' => $indexed->resolution ?? ($file['parsed']['resolution'] ?? null),
                    'subtitles_count' => count($file['subtitles'] ?? []),
                ];

                $subCount = count($file['subtitles'] ?? []);
                $subText = $subCount > 0 ? " (+{$subCount} subtitles)" : '';

                $logs[] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'success',
                    'message' => "Indexed: [{$mediaType}] {$title}{$subText}",
                ];
            } catch (\Throwable $e) {
                $jobData['processed_files']++;
                $logs[] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'error',
                    'message' => "Failed to index {$file['filename']}: ".substr($e->getMessage(), 0, 80),
                ];
            }
        }

        $jobData['queue'] = $queue;
        $jobData['scanned_items'] = array_slice($scannedItems, -40);
        $jobData['logs'] = array_slice($logs, -100);
        $jobData['updated_at'] = now()->toDateTimeString();

        $total = max(1, $jobData['total_files']);
        $jobData['progress_percent'] = min(100, (int) round(($jobData['processed_files'] / $total) * 100));

        $hasMore = count($queue) > 0;
        if (! $hasMore) {
            $jobData['status'] = 'completed';
            $jobData['progress_percent'] = 100;
            $jobData['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'success',
                'message' => 'All files processed and indexed successfully!',
            ];
            $this->startSeekPreviewGeneration();
        }

        // Check if an asynchronous pause or cancel occurred while this batch was running
        $latestInCache = Cache::get('virtual_scanner_job_status');
        if ($latestInCache && ($latestInCache['status'] === 'paused')) {
            $jobData['status'] = 'paused';
        } elseif ($latestInCache && ($latestInCache['status'] === 'cancelled')) {
            $jobData['status'] = 'cancelled';
            $jobData['queue'] = [];
            $hasMore = false;
        }

        Cache::put('virtual_scanner_job_status', $jobData, now()->addHours(6));

        return [
            'status' => $jobData['status'],
            'has_more' => $hasMore,
            'progress_percent' => $jobData['progress_percent'],
            'processed_files' => $jobData['processed_files'],
            'total_files' => $jobData['total_files'],
            'current_file' => $jobData['current_file'],
            'latest_scanned' => array_slice($scannedItems, -10),
            'latest_logs' => array_slice($logs, -15),
        ];
    }

    public function pauseScan(): void
    {
        $job = $this->getScanStatus();
        $job['status'] = 'paused';
        $job['logs'][] = [
            'time' => now()->format('H:i:s'),
            'level' => 'warning',
            'message' => 'Scan paused by user.',
        ];
        Cache::put('virtual_scanner_job_status', $job, now()->addHours(6));
    }

    public function resumeScan(): void
    {
        $job = $this->getScanStatus();
        $job['status'] = 'scanning';
        $job['logs'][] = [
            'time' => now()->format('H:i:s'),
            'level' => 'info',
            'message' => 'Scan resumed.',
        ];
        Cache::put('virtual_scanner_job_status', $job, now()->addHours(6));
    }

    public function cancelScan(): void
    {
        $job = $this->getScanStatus();
        $job['status'] = 'cancelled';
        $job['queue'] = [];
        $job['logs'][] = [
            'time' => now()->format('H:i:s'),
            'level' => 'error',
            'message' => 'Scan cancelled by user.',
        ];
        Cache::put('virtual_scanner_job_status', $job, now()->addHours(6));
    }

    /**
     * Process and index a single media file into the virtual library.
     */
    public function processSingleFile(string $filePath, ?string $typeHint = null): mixed
    {
        $cleanPath = str_replace('\\', '/', $filePath);
        if (! file_exists($cleanPath)) {
            return null;
        }

        $parsed = $this->nameParser->parse($cleanPath);
        if (($parsed['type'] ?? '') === 'series') {
            $parsed['collection_name'] = null;
        } elseif (empty($parsed['collection_name']) && $this->collectionResolver) {
            $pathColl = $this->collectionResolver->detectCollectionFromPath($cleanPath);
            if ($pathColl) {
                $parsed['collection_name'] = $pathColl;
            }
        }

        // Detect companion subtitles in the same directory and Subs/ / Subtitles/ subfolders
        $dir = dirname($cleanPath);
        $baseName = pathinfo($cleanPath, PATHINFO_FILENAME);
        $cleanBase = strtolower(preg_replace('/[^a-z0-9]/i', '', $baseName));
        $subs = [];
        $candidates = glob("{$dir}/*.{srt,vtt,ass,ssa,sub}", GLOB_BRACE) ?: [];
        foreach (['Subs', 'Subtitles', 'sub'] as $subFolder) {
            if (is_dir("{$dir}/{$subFolder}")) {
                $candidates = array_merge($candidates, glob("{$dir}/{$subFolder}/*.{srt,vtt,ass,ssa,sub}", GLOB_BRACE) ?: []);
            }
        }
        $subDetector = app(SubtitleLanguageDetectorService::class);

        foreach ($candidates as $subFile) {
            $subFilename = basename($subFile);
            $cleanSubBase = strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo($subFilename, PATHINFO_FILENAME)));
            $normSubPath = str_replace('\\', '/', $subFile);
            if (str_starts_with($cleanSubBase, $cleanBase) || str_starts_with($cleanBase, $cleanSubBase) || str_contains($normSubPath, '/Subs/') || str_contains($normSubPath, '/Subtitles/')) {
                $subExt = strtolower(pathinfo($subFilename, PATHINFO_EXTENSION));
                $detection = $subDetector->detectLanguage($subFile, $subFilename);
                $lang = $detection['language'];
                $languageName = $detection['name_en'];
                if ($lang === 'und') {
                    $lang = (bool) preg_match('/(\.ar|\.arabic)\b/i', $subFilename) ? 'ar' : 'en';
                    $languageName = SubtitleLanguageDetectorService::$languageInfo[$lang]['name_en'] ?? 'Unknown';
                }
                $subs[] = [
                    'path' => $normSubPath,
                    'filename' => $subFilename,
                    'extension' => $subExt,
                    'language' => $lang,
                    'language_name' => $languageName,
                    'format' => $subExt,
                ];
            }
        }

        $fileItem = [
            'path' => $cleanPath,
            'filename' => basename($cleanPath),
            'size_bytes' => filesize($cleanPath),
            'extension' => strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION)),
            'type_hint' => $typeHint ?: ($parsed['type'] ?? 'mixed'),
            'parsed' => $parsed,
            'subtitles' => $subs,
        ];

        return $this->processFileItem($fileItem);
    }

    /**
     * @param  array<mixed>  $file
     */
    public function processFileItem(array $file): mixed
    {
        $this->lastDuplicateOf = null;
        $parsed = $file['parsed'] ?? $this->nameParser->parse($file['path']);
        $typeHint = $file['type_hint'] ?? 'mixed';

        $isSeries = ($parsed['type'] === 'series') || ($typeHint === 'series');

        if ($isSeries) {
            return $this->indexSeriesEpisode($file, $parsed);
        }

        return $this->indexMovie($file, $parsed);
    }

    /**
     * Detects if an incoming video file corresponds to an existing movie that was
     * physically moved/relocated or upgraded in resolution/quality.
     *
     * @param  array<mixed>  $file
     * @param  array<mixed>  $parsed
     * @param  array<mixed>  $probeData
     */
    protected function detectRelocatedOrUpgradedMovie(array $file, array $parsed, array $probeData, string $resolution, string $videoCodec, string $audioCodec): ?MediaItem
    {
        $newPath = str_replace('\\', '/', $file['path']);
        $newDir = dirname($newPath);
        $fileSize = $file['size_bytes'] ?? (file_exists($file['path']) ? filesize($file['path']) : 0);

        // 1. Check exact size match where old path is missing on disk (Fast relocation detection)
        if ($fileSize > 0) {
            $sizeMatches = MediaItem::where('file_size_bytes', $fileSize)->get();
            foreach ($sizeMatches as $cand) {
                if (! file_exists($cand->file_path)) {
                    // Exact file relocation detected!
                    $cand->file_path = $newPath;
                    $cand->folder_path = $newDir;
                    $cand->save();

                    $this->relocateSubtitlesForMovie($cand, $file['path']);

                    return $cand;
                }
            }
        }

        // 2. Semantic Title + Year matching (Quality/Resolution upgrade detection where file size changed)
        $cleanTitle = $parsed['clean_title'] ?? ($parsed['title'] ?? pathinfo($file['filename'], PATHINFO_FILENAME));
        $year = $parsed['year'] ?? null;

        $titleQuery = MediaItem::where('title', 'like', $cleanTitle);
        if ($year) {
            $titleQuery->where('release_year', $year);
        }
        $candidates = $titleQuery->get();

        // Also search by normalized alphanumeric title if no direct title match
        if ($candidates->isEmpty()) {
            $normClean = preg_replace('/[^a-z0-9]/i', '', $cleanTitle);
            if (! empty($normClean)) {
                $candidates = MediaItem::all()->filter(function ($cand) use ($normClean, $year) {
                    if ($year && $cand->release_year && (int) $cand->release_year !== (int) $year) {
                        return false;
                    }

                    return preg_replace('/[^a-z0-9]/i', '', $cand->title) === $normClean;
                });
            }
        }

        foreach ($candidates as $cand) {
            if (! file_exists($cand->file_path)) {
                // Movie was replaced/upgraded! Update existing record in-place without duplicating
                $cand->file_path = $newPath;
                $cand->folder_path = $newDir;
                $cand->file_size_bytes = $fileSize;
                $cand->resolution = $resolution;
                $cand->video_codec = $videoCodec;
                $cand->audio_codec = $audioCodec;
                if (! empty($probeData['duration']) && $probeData['duration'] > 0) {
                    $cand->duration_seconds = (int) round($probeData['duration']);
                    $cand->runtime_minutes = (int) round($probeData['duration'] / 60);
                }
                $cand->save();

                $this->relocateSubtitlesForMovie($cand, $file['path']);

                return $cand;
            }
        }

        return null;
    }

    protected function relocateSubtitlesForMovie(MediaItem $movie, string $newVideoPath): void
    {
        $newDir = dirname($newVideoPath);
        $subs = $movie->subtitles()->get();
        foreach ($subs as $sub) {
            if (! file_exists($sub->file_path)) {
                $base = pathinfo($sub->file_path, PATHINFO_BASENAME);
                $candidatePath = $newDir.'/'.$base;
                if (file_exists($candidatePath)) {
                    $sub->file_path = str_replace('\\', '/', $candidatePath);
                    $sub->save();
                }
            }
        }
    }

    /**
     * @param  array<mixed>  $file
     * @param  array<mixed>  $parsed
     */
    protected function indexMovie(array $file, array $parsed): MediaItem
    {
        $cleanTitle = $parsed['clean_title'] ?? ($parsed['title'] ?? pathinfo($file['filename'], PATHINFO_FILENAME));
        $year = $parsed['year'] ?? null;

        $existing = MediaItem::where('file_path', $file['path'])->first();
        if ($existing) {
            $this->attachAllSubtitles($existing, $file);

            return $existing;
        }

        // Probe actual file for accurate technical metadata
        $probeData = $this->mediaProbe->probe($file['path']);

        $resolution = $this->mediaProbe->resolveBestResolution(
            $probeData['resolution'] ?? null,
            $parsed['resolution'] ?? null
        );
        $videoCodec = (! empty($probeData['video_codec']) && $probeData['video_codec'] !== 'Unknown')
            ? $probeData['video_codec']
            : ($parsed['codec'] ?? 'Unknown');
        $audioCodec = (! empty($probeData['audio_codec']) && $probeData['audio_codec'] !== 'Unknown')
            ? $probeData['audio_codec']
            : ($parsed['audio'] ?? 'Unknown');
        $runtimeMinutes = ($probeData['duration'] ?? 0) > 0 ? (int) round($probeData['duration'] / 60) : 110;

        // Check for moved or upgraded existing movie record
        $relocated = $this->detectRelocatedOrUpgradedMovie($file, $parsed, $probeData, $resolution, $videoCodec, $audioCodec);
        if ($relocated) {
            $this->attachAllSubtitles($relocated, $file);

            return $relocated;
        }

        $posterUrl = $file['local_poster'] ?? null;
        $backdropUrl = $file['local_backdrop'] ?? null;

        // Perform rapid metadata search (TMDb / Online) with tight timeout
        $meta = $this->masterIndex->lookupMovie($cleanTitle, $year) ?? [];
        try {
            if (empty($meta)) {
                $meta = $this->metadata->aggregateMovieMetadata($cleanTitle, $year, 'en', true);
            }
            if (! empty($meta['poster_path']) && empty($posterUrl)) {
                $posterUrl = $meta['poster_path'];
            }
            if (! empty($meta['backdrop_path']) && empty($backdropUrl)) {
                $backdropUrl = $meta['backdrop_path'];
            }
            if (! empty($meta['runtime_minutes'])) {
                $runtimeMinutes = $meta['runtime_minutes'];
            }
        } catch (\Throwable $e) {
        }

        $movie = retry(4, function () use ($cleanTitle, $year, $meta, $file, $posterUrl, $backdropUrl, $resolution, $videoCodec, $audioCodec, $runtimeMinutes, $probeData, $parsed) {
            $colName = $meta['collection_name'] ?? null;
            $colId = $meta['collection_id'] ?? null;
            $colPoster = $meta['collection_poster'] ?? null;

            if (empty($colName)) {
                $colRes = $this->collectionResolver->resolveCollection(
                    filePath: $file['path'] ?? '',
                    parsed: $parsed,
                    explicitColl: null,
                    allowOnline: true
                );
                if ($colRes && ! empty($colRes['name'])) {
                    $colName = $colRes['name'];
                    $colId = $colRes['id'] ?? null;
                    $colPoster = $colRes['poster'] ?? null;
                } else {
                    $colName = TmdbProvider::inferCollectionFromTitle($meta['title'] ?? $cleanTitle);
                }
            }

            $origLang = $meta['original_language'] ?? (preg_match('/\p{Arabic}/u', $cleanTitle) ? 'ar' : 'en');
            $origCountry = $meta['origin_country'] ?? (preg_match('/\p{Arabic}/u', $cleanTitle) ? 'EG' : null);

            $m = MediaItem::create([
                'title' => $meta['title'] ?? $cleanTitle,
                'original_title' => $meta['original_title'] ?? $cleanTitle,
                'title_ar' => $meta['title_ar'] ?? null,
                'release_year' => $meta['release_year'] ?? ($meta['year'] ?? $year),
                'overview' => $meta['overview'] ?? "Enjoy watching {$cleanTitle}.",
                'overview_ar' => $meta['overview_ar'] ?? null,
                'collection_name' => $colName,
                'collection_id' => $colId,
                'collection_poster' => $colPoster,
                'original_language' => $origLang,
                'origin_country' => $origCountry,
                'tmdb_id' => $meta['tmdb_id'] ?? null,
                'imdb_id' => $meta['imdb_id'] ?? null,
                'rating' => $meta['rating'] ?? 7.5,
                'runtime_minutes' => $runtimeMinutes,
                'duration_seconds' => ! empty($probeData['duration']) && $probeData['duration'] > 0 ? (int) round($probeData['duration']) : ($runtimeMinutes * 60),
                'file_path' => $file['path'],
                'folder_path' => str_replace('\\', '/', dirname($file['path'])),
                'file_size_bytes' => $file['size_bytes'] ?? 0,
                'resolution' => $resolution,
                'video_codec' => $videoCodec,
                'audio_codec' => $audioCodec,
                'video_profile' => $probeData['video_profile'] ?? null,
                'video_bitrate' => $probeData['video_bitrate'] ?? 0,
                'audio_channels' => $probeData['audio_channels'] ?? 0,
                'audio_channel_layout' => $probeData['audio_channel_layout'] ?? null,
                'audio_bitrate' => $probeData['audio_bitrate'] ?? 0,
                'framerate' => $probeData['framerate'] ?? 0,
                'container_format' => $probeData['container'] ?? null,
                'hdr_format' => $probeData['hdr_format'] ?? null,
                'color_space' => $probeData['color_space'] ?? null,
                'color_transfer' => $probeData['color_transfer'] ?? null,
                'total_bitrate' => $probeData['total_bitrate'] ?? 0,
                'poster_path' => $posterUrl,
                'backdrop_path' => $backdropUrl,
                'is_favorite' => false,
            ]);

            if (! empty($meta['genres'])) {
                $genreIds = [];
                foreach ($meta['genres'] as $gName) {
                    $genre = Genre::firstOrCreate(
                        ['slug' => Str::slug($gName)],
                        ['name_en' => $gName, 'name_ar' => $gName]
                    );
                    $genreIds[] = $genre->id;
                }
                $m->genres()->sync($genreIds);
            }

            return $m;
        }, 150);

        $this->attachAllSubtitles($movie, $file);

        if (! empty($movie->collection_name)) {
            CollectionController::clearCache();
        }

        return $movie;
    }

    /**
     * Path of the already-indexed file that the last processed file duplicates, if any.
     */
    protected ?string $lastDuplicateOf = null;

    /**
     * Whether the episode is already owned by a different, still-existing file that is at least as
     * large as the incoming one.
     *
     * Two copies of the same episode (e.g. "S01E01.mkv" and "S01E01 [1080p].mkv") must not take
     * turns overwriting the episode's path on every incremental scan. The episode only moves to the
     * incoming file when the indexed file is gone (a rename/move) or the incoming file is larger
     * (a quality upgrade) — so the outcome is stable and never flips back.
     */
    protected function isDuplicateOfIndexedFile(Episode $episode, string $fileNormPath, int $fileSizeBytes): bool
    {
        $indexedPath = (string) $episode->file_path;

        if ($indexedPath === '' || $indexedPath === $fileNormPath || ! file_exists($indexedPath)) {
            return false;
        }

        return $fileSizeBytes <= (int) @filesize($indexedPath);
    }

    /**
     * @param  array<mixed>  $file
     * @param  array<mixed>  $parsed
     */
    protected function indexSeriesEpisode(array $file, array $parsed): Episode
    {
        $rawShowTitle = $parsed['series_title'] ?? ($parsed['clean_title'] ?? 'Unknown Series');
        $showTitle = $this->nameParser->cleanTitleString($rawShowTitle);
        $seasonNum = (int) ($parsed['season'] ?? 1);
        $epNum = (int) ($parsed['episode'] ?? 1);
        $epEnd = isset($parsed['episode_end']) ? (int) $parsed['episode_end'] : null;
        $epTitle = $parsed['episode_title'] ?? "Episode {$epNum}";
        $year = $parsed['year'] ?? null;
        $endYear = $parsed['end_year'] ?? null;

        $epPath = str_replace('\\', '/', $file['path']);
        $epDir = dirname($epPath);
        $epDirBase = strtolower(basename($epDir));
        $seriesFolder = preg_match('/^(season\s*\d+|s\d+|specials?)$/i', $epDirBase) ? dirname($epDir) : $epDir;
        $seriesFolderNorm = str_replace('\\', '/', $seriesFolder);

        // 1. First, match Series by exact folder_path (handles relocated/renamed series folders)
        $series = Series::where('folder_path', $seriesFolderNorm)->first();

        // 2. If not found by folder_path, match by title / original_title
        if (! $series) {
            $series = Series::where('title', 'like', $showTitle)
                ->orWhere('original_title', 'like', $showTitle)
                ->first();
        }

        // 3. If not found, match by normalized alphanumeric title (e.g. "Sense8" vs "Sense 8")
        if (! $series) {
            $normShowTitle = preg_replace('/[^a-z0-9]/i', '', $showTitle);
            if (! empty($normShowTitle)) {
                $series = Series::all()->first(function ($s) use ($normShowTitle) {
                    return preg_replace('/[^a-z0-9]/i', '', $s->title) === $normShowTitle
                        || preg_replace('/[^a-z0-9]/i', '', $s->original_title ?? '') === $normShowTitle;
                });
            }
        }

        // If existing series was found, update missing year, advancing end_year, or renamed folder_path
        if ($series) {
            $previousFolder = $series->folder_path;
            $updates = [];
            if ($series->folder_path !== $seriesFolderNorm && is_dir($seriesFolderNorm)) {
                $updates['folder_path'] = $seriesFolderNorm;
            }
            if (empty($series->release_year) && $year) {
                $updates['release_year'] = $year;
            }
            if ($endYear && (empty($series->end_year) || (int) $endYear > (int) $series->end_year)) {
                $updates['end_year'] = (int) $endYear;
            }
            if (! empty($updates)) {
                $series->update($updates);
            }

            // Self-heal old seasons/episodes/subtitles if main series folder was renamed on disk (e.g. (2024) -> (2024 - 2026))
            if (! empty($previousFolder)
                && strtolower(str_replace('\\', '/', $previousFolder)) !== strtolower($seriesFolderNorm)
                && ! is_dir($previousFolder)
                && is_dir($seriesFolderNorm)) {
                app(SeriesFolderEvolutionService::class)->relinkDatabasePaths(
                    $previousFolder,
                    $seriesFolderNorm,
                    $series->id,
                    $endYear ? (int) $endYear : null
                );
            }
        } else {
            // Before creating a new series, query TMDB metadata to check if TMDb ID already exists
            $meta = [];
            try {
                $meta = $this->metadata->aggregateSeriesMetadata($showTitle, $year, 'en', true);
            } catch (\Throwable $e) {
                // ignore
            }

            if (! empty($meta['tmdb_id'])) {
                $seriesByTmdb = Series::where('tmdb_id', $meta['tmdb_id'])->first();
                if ($seriesByTmdb) {
                    $series = $seriesByTmdb;
                    if ($series->folder_path !== $seriesFolderNorm && is_dir($seriesFolderNorm)) {
                        $series->folder_path = $seriesFolderNorm;
                        $series->save();
                    }
                }
            }

            if (! $series) {
                $series = retry(4, function () use ($showTitle, $year, $endYear, $seriesFolderNorm) {
                    return Series::create([
                        'title' => $showTitle,
                        'original_title' => $showTitle,
                        'release_year' => $year,
                        'end_year' => $endYear,
                        'folder_path' => $seriesFolderNorm,
                        'overview' => "Experience the complete series of {$showTitle}.",
                        'rating' => 8.0,
                        'status' => $endYear ? 'Ended' : 'Continuing',
                    ]);
                }, 150);

                if (! empty($meta)) {
                    $posterUrl = $meta['poster_path'] ?? ($file['local_poster'] ?? null);
                    $backdropUrl = $meta['backdrop_path'] ?? ($file['local_backdrop'] ?? null);
                    $seriesYear = $meta['release_year'] ?? ($meta['year'] ?? $year);
                    $seriesEndYear = $meta['end_year'] ?? $endYear;
                    $seriesStatus = ! empty($meta['status']) ? $meta['status'] : ($seriesEndYear ? 'Ended' : $series->status);

                    try {
                        $series->update([
                            'title_ar' => $meta['title_ar'] ?? null,
                            'overview' => $meta['overview'] ?? $series->overview,
                            'overview_ar' => $meta['overview_ar'] ?? null,
                            'tmdb_id' => $meta['tmdb_id'] ?? null,
                            'imdb_id' => $meta['imdb_id'] ?? null,
                            'poster_path' => $posterUrl,
                            'backdrop_path' => $backdropUrl,
                            'release_year' => $seriesYear,
                            'end_year' => $seriesEndYear,
                            'status' => $seriesStatus,
                            'rating' => $meta['rating'] ?? 8.0,
                        ]);

                        if (! empty($meta['genres'])) {
                            $genreIds = [];
                            foreach ($meta['genres'] as $gName) {
                                $g = Genre::firstOrCreate(
                                    ['slug' => Str::slug($gName)],
                                    ['name_en' => $gName, 'name_ar' => $gName]
                                );
                                $genreIds[] = $g->id;
                            }
                            $series->genres()->sync($genreIds);
                        }
                    } catch (\Throwable $e) {
                        Log::warning("Could not sync metadata to series {$series->id}: ".$e->getMessage());
                    }
                }
            }
        }

        $season = Season::firstOrCreate(
            ['series_id' => $series->id, 'season_number' => $seasonNum],
            ['title' => "Season {$seasonNum}"]
        );

        $fileNormPath = str_replace('\\', '/', $file['path']);
        $epNumbers = ($epEnd && $epEnd > $epNum) ? range($epNum, $epEnd) : [$epNum];
        $fileSizeBytes = (int) ($file['size_bytes'] ?? (file_exists($file['path']) ? filesize($file['path']) : 0));

        $existingEpisodes = Episode::where('series_id', $series->id)
            ->where('season_id', $season->id)
            ->whereIn('episode_number', $epNumbers)
            ->get();

        if ($existingEpisodes->count() === count($epNumbers)
            && $existingEpisodes->every(fn (Episode $episode): bool => $this->isDuplicateOfIndexedFile($episode, $fileNormPath, $fileSizeBytes))) {
            $this->lastDuplicateOf = $existingEpisodes->first()->file_path;
            Log::info("Duplicate episode file skipped: {$fileNormPath} (already indexed as {$this->lastDuplicateOf})");

            return $existingEpisodes->sortBy('episode_number')->first();
        }

        // Probe actual file for accurate technical metadata
        $probeData = $this->mediaProbe->probe($file['path']);
        $resolution = $this->mediaProbe->resolveBestResolution(
            $probeData['resolution'] ?? null,
            $parsed['resolution'] ?? null
        );
        $videoCodec = (! empty($probeData['video_codec']) && $probeData['video_codec'] !== 'Unknown')
            ? $probeData['video_codec']
            : ($parsed['codec'] ?? 'Unknown');
        $audioCodec = (! empty($probeData['audio_codec']) && $probeData['audio_codec'] !== 'Unknown')
            ? $probeData['audio_codec']
            : ($parsed['audio'] ?? 'Unknown');
        $runtimeMinutes = ($probeData['duration'] ?? 0) > 0 ? (int) round($probeData['duration'] / 60) : 45;

        $processedEpisodes = [];

        foreach ($epNumbers as $currentEpNum) {
            $existingEp = Episode::where('series_id', $series->id)
                ->where('season_id', $season->id)
                ->where('episode_number', $currentEpNum)
                ->first();

            if ($existingEp) {
                if ($this->isDuplicateOfIndexedFile($existingEp, $fileNormPath, $fileSizeBytes)) {
                    $processedEpisodes[] = $existingEp;

                    continue;
                }

                if ($existingEp->file_path !== $fileNormPath) {
                    $existingEp->file_path = $fileNormPath;
                    $existingEp->file_size_bytes = $fileSizeBytes;
                    $existingEp->resolution = $resolution;
                    $existingEp->video_codec = $videoCodec;
                    $existingEp->audio_codec = $audioCodec;
                    if (! empty($probeData['duration']) && $probeData['duration'] > 0) {
                        $existingEp->duration_seconds = (int) round($probeData['duration']);
                        $existingEp->runtime_minutes = (int) round($probeData['duration'] / 60);
                    }
                    $existingEp->save();
                }
                $this->attachAllSubtitles($existingEp, $file);
                $processedEpisodes[] = $existingEp;

                continue;
            }

            // Resolve bilingual episode metadata from TMDb if series has tmdb_id
            $currEpTitle = ($currentEpNum === $epNum && ! empty($parsed['episode_title']))
                ? $parsed['episode_title']
                : "Episode {$currentEpNum}";
            $currEpTitleAr = null;
            $currEpOverview = "Episode {$currentEpNum}";
            $currEpOverviewAr = null;
            $currEpStillPath = null;
            $currEpRating = 0;
            $currEpAirDate = null;
            $currRuntimeMinutes = $runtimeMinutes;

            if ($series->tmdb_id) {
                $cacheKey = "{$series->tmdb_id}_s{$seasonNum}";
                if (! isset($this->tmdbSeasonCache[$cacheKey])) {
                    $this->tmdbSeasonCache[$cacheKey] = $this->metadata->getSeasonEpisodesBilingual($series->tmdb_id, $seasonNum);
                }
                $tmdbEp = $this->tmdbSeasonCache[$cacheKey][$currentEpNum] ?? null;
                if ($tmdbEp) {
                    $currEpTitle = $tmdbEp['title'];
                    $currEpTitleAr = $tmdbEp['title_ar'] ?? null;
                    $currEpOverview = $tmdbEp['overview'] ?: $currEpOverview;
                    $currEpOverviewAr = $tmdbEp['overview_ar'] ?? null;
                    $currEpStillPath = $tmdbEp['still_path'] ?? null;
                    $currEpRating = $tmdbEp['rating'] ?? 0;
                    $currEpAirDate = $tmdbEp['air_date'] ?? null;
                    if (! empty($tmdbEp['runtime_minutes']) && $currRuntimeMinutes === 45) {
                        $currRuntimeMinutes = $tmdbEp['runtime_minutes'];
                    }
                }
            }

            $newEp = retry(4, function () use ($series, $season, $currentEpNum, $currEpTitle, $currEpTitleAr, $currEpOverview, $currEpOverviewAr, $currEpStillPath, $currEpRating, $currEpAirDate, $fileNormPath, $fileSizeBytes, $resolution, $videoCodec, $audioCodec, $currRuntimeMinutes, $probeData) {
                return Episode::create([
                    'series_id' => $series->id,
                    'season_id' => $season->id,
                    'episode_number' => $currentEpNum,
                    'title' => $currEpTitle,
                    'title_ar' => $currEpTitleAr,
                    'overview' => $currEpOverview,
                    'overview_ar' => $currEpOverviewAr,
                    'still_path' => $currEpStillPath,
                    'rating' => $currEpRating,
                    'air_date' => $currEpAirDate,
                    'runtime_minutes' => $currRuntimeMinutes,
                    'duration_seconds' => ! empty($probeData['duration']) && $probeData['duration'] > 0 ? (int) round($probeData['duration']) : ($currRuntimeMinutes * 60),
                    'file_path' => $fileNormPath,
                    'file_size_bytes' => $fileSizeBytes,
                    'resolution' => $resolution,
                    'video_codec' => $videoCodec,
                    'audio_codec' => $audioCodec,
                    'video_profile' => $probeData['video_profile'] ?? null,
                    'video_bitrate' => $probeData['video_bitrate'] ?? 0,
                    'audio_channels' => $probeData['audio_channels'] ?? 0,
                    'audio_channel_layout' => $probeData['audio_channel_layout'] ?? null,
                    'audio_bitrate' => $probeData['audio_bitrate'] ?? 0,
                    'framerate' => $probeData['framerate'] ?? 0,
                    'container_format' => $probeData['container'] ?? null,
                    'hdr_format' => $probeData['hdr_format'] ?? null,
                    'color_space' => $probeData['color_space'] ?? null,
                    'color_transfer' => $probeData['color_transfer'] ?? null,
                    'total_bitrate' => $probeData['total_bitrate'] ?? 0,
                ]);
            }, 150);

            $this->attachAllSubtitles($newEp, $file);
            $processedEpisodes[] = $newEp;
        }

        return $processedEpisodes[0];
    }

    /**
     * @param  array<mixed>  $files
     * @return array<mixed>
     */
    protected function filterAlreadyIndexedFiles(array $files): array
    {
        if (empty($files)) {
            return [];
        }

        $paths = array_column($files, 'path');
        $paths = array_filter($paths, fn ($p) => ! empty($p));

        if (empty($paths)) {
            return $files;
        }

        // Get all already indexed file paths in chunked queries to respect SQLite variable limits
        $indexedPaths = [];
        $indexedEpisodes = [];

        foreach (array_chunk($paths, 500) as $chunk) {
            $chunkPaths = MediaItem::whereIn('file_path', $chunk)
                ->pluck('file_path')
                ->toArray();
            if (! empty($chunkPaths)) {
                $indexedPaths = array_merge($indexedPaths, $chunkPaths);
            }

            $chunkEpisodes = Episode::whereIn('file_path', $chunk)
                ->pluck('file_path')
                ->toArray();
            if (! empty($chunkEpisodes)) {
                $indexedEpisodes = array_merge($indexedEpisodes, $chunkEpisodes);
            }
        }

        $allIndexed = array_merge($indexedPaths, $indexedEpisodes);

        // Filter out files that are already indexed
        $unindexed = array_filter($files, fn ($f) => ! in_array($f['path'] ?? '', $allIndexed, true));

        return $this->withoutDuplicateEpisodeFiles($unindexed);
    }

    /**
     * Drop series files whose episode (same folder, season and episode number) is already indexed
     * from another file that still exists, so duplicate copies are not re-queued on every scan.
     *
     * @param  array<int|string, array<string, mixed>>  $files
     * @return array<int|string, array<string, mixed>>
     */
    protected function withoutDuplicateEpisodeFiles(array $files): array
    {
        $candidateDirs = [];
        foreach ($files as $file) {
            $parsed = $file['parsed'] ?? [];
            if (($parsed['type'] ?? null) === 'series' && isset($parsed['episode'])) {
                $candidateDirs[dirname(str_replace('\\', '/', (string) $file['path']))] = true;
            }
        }

        if ($candidateDirs === []) {
            return $files;
        }

        $owners = [];
        foreach (array_chunk(array_keys($candidateDirs), 50) as $dirs) {
            $episodes = Episode::query()
                ->join('seasons', 'seasons.id', '=', 'episodes.season_id')
                ->where(function ($query) use ($dirs): void {
                    foreach ($dirs as $dir) {
                        $pattern = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $dir).'/%';
                        $query->orWhereRaw("episodes.file_path LIKE ? ESCAPE '\\'", [$pattern]);
                    }
                })
                ->toBase()
                ->get(['episodes.file_path', 'episodes.episode_number', 'seasons.season_number']);

            foreach ($episodes as $episode) {
                $owners[dirname($episode->file_path).'|'.$episode->season_number.'|'.$episode->episode_number] = $episode->file_path;
            }
        }

        return array_filter($files, function (array $file) use ($owners): bool {
            $parsed = $file['parsed'] ?? [];
            if (($parsed['type'] ?? null) !== 'series' || ! isset($parsed['episode'])) {
                return true;
            }

            $path = str_replace('\\', '/', (string) $file['path']);
            $key = dirname($path).'|'.(int) ($parsed['season'] ?? 1).'|'.(int) $parsed['episode'];
            $owner = $owners[$key] ?? null;

            if ($owner === null || $owner === $path || ! file_exists($owner)) {
                return true;
            }

            // Larger file = quality upgrade: let indexSeriesEpisode() take it over once.
            $size = (int) ($file['size_bytes'] ?? @filesize($path));

            return $size > (int) @filesize($owner);
        });
    }

    /**
     * @param  array<mixed>  $file
     */
    protected function attachAllSubtitles(mixed $model, array $file): void
    {
        $normalizedVideoPath = str_replace('\\', '/', $file['path'] ?? '');

        // Clean up obsolete embedded tracks for this model that point to non-existent or obsolete video paths
        Subtitle::where('subtitlable_type', get_class($model))
            ->where('subtitlable_id', $model->id)
            ->where('is_embedded', true)
            ->where('file_path', 'NOT LIKE', "%:{$normalizedVideoPath}")
            ->delete();

        // Get existing normalized subtitle paths and prune ghost external files missing on disk
        $existingSubs = Subtitle::where('subtitlable_type', get_class($model))
            ->where('subtitlable_id', $model->id)
            ->get();

        $existingPathsMap = [];
        $survivingSubs = collect();
        foreach ($existingSubs as $es) {
            $normExisting = str_replace('\\', '/', (string) $es->file_path);
            if (! $es->is_embedded && ($normExisting === '' || ! file_exists($normExisting))) {
                $es->delete();

                continue;
            }
            $existingPathsMap[$normExisting] = $es;
            $survivingSubs->push($es);
        }

        $hasDefault = $survivingSubs->contains('is_default', true);
        $hasArabic = $survivingSubs->contains('language', 'ar');

        // 1. External Subtitle Files matching video
        if (! empty($file['subtitles'])) {
            foreach ($file['subtitles'] as $sub) {
                $subPath = str_replace('\\', '/', $sub['path'] ?? '');
                if (empty($subPath)) {
                    continue;
                }

                $lang = SubtitleLanguageRegistry::normalize((string) ($sub['language'] ?? 'und'));
                $langName = $lang === 'und' ? ($sub['language_name'] ?? 'Track') : SubtitleLanguageRegistry::nameEn($lang);

                if ($lang === 'und') {
                    $detection = app(SubtitleLanguageDetectorService::class)->detectLanguage($subPath, basename($subPath));
                    if ($detection['language'] !== 'und') {
                        $lang = $detection['language'];
                        $langName = $detection['name_en'];
                    }
                }

                $isDefault = false;
                if (! $hasDefault && ! $hasArabic && $lang === 'ar') {
                    $isDefault = true;
                    $hasDefault = true;
                    $hasArabic = true;
                } elseif (! $hasDefault && empty($existingPathsMap)) {
                    $isDefault = true;
                    $hasDefault = true;
                }

                Subtitle::updateOrCreate(
                    [
                        'subtitlable_type' => get_class($model),
                        'subtitlable_id' => $model->id,
                        'file_path' => $subPath,
                    ],
                    [
                        'language' => $lang,
                        'language_name' => $langName,
                        'format' => $sub['format'] ?? pathinfo($subPath, PATHINFO_EXTENSION),
                        'is_embedded' => false,
                        'is_default' => $isDefault,
                    ]
                );

                $existingPathsMap[$subPath] = true;
            }
        }

        // 2. Embedded subtitle tracks from container header
        try {
            $embedded = $this->embeddedSubDetector->detectEmbeddedSubtitles($normalizedVideoPath);
            foreach ($embedded as $sub) {
                $subKey = "embedded:{$sub['stream_index']}:{$normalizedVideoPath}";
                $lang = $sub['language'] ?? 'und';
                $langName = $sub['language_name'] ?? 'Embedded Track';

                $isDefault = false;
                if (! $hasDefault && ! $hasArabic && $lang === 'ar') {
                    $isDefault = true;
                    $hasDefault = true;
                    $hasArabic = true;
                }

                Subtitle::updateOrCreate(
                    [
                        'subtitlable_type' => get_class($model),
                        'subtitlable_id' => $model->id,
                        'file_path' => $subKey,
                    ],
                    [
                        'language' => $lang,
                        'language_name' => $langName,
                        'format' => $sub['codec'] ?? 'subrip',
                        'is_embedded' => true,
                        'is_default' => $isDefault,
                    ]
                );

                $existingPathsMap[$subKey] = true;
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * @return array<mixed>
     */
    public function enrichMissingMetadata(int $limit = 50): array
    {
        $enrichedCount = 0;

        $movies = MediaItem::whereNull('poster_path')
            ->orWhereNull('overview_ar')
            ->orWhereNull('title_ar')
            ->orWhere('overview', 'like', 'Enjoy watching%')
            ->take($limit)
            ->get();

        foreach ($movies as $movie) {
            try {
                $meta = $this->metadata->aggregateMovieMetadata($movie->title, $movie->release_year);
                $poster = $meta['poster_path'] ?? null;
                if (empty($poster)) {
                    $poster = $this->webArtwork->searchAndDownloadArtwork($movie->title, $movie->release_year, 'movie');
                }

                retry(3, function () use ($movie, $meta, $poster) {
                    $movie->update([
                        'title_ar' => $meta['title_ar'] ?? $movie->title_ar,
                        'overview_ar' => $meta['overview_ar'] ?? $movie->overview_ar,
                        'overview' => $meta['overview'] ?? $movie->overview,
                        'tmdb_id' => $meta['tmdb_id'] ?? $movie->tmdb_id,
                        'imdb_id' => $meta['imdb_id'] ?? $movie->imdb_id,
                        'poster_path' => $poster ?? $movie->poster_path,
                        'backdrop_path' => $meta['backdrop_path'] ?? $movie->backdrop_path,
                        'trailer_url' => $meta['trailer_url'] ?? $movie->trailer_url,
                        'rating' => $meta['rating'] ?? $movie->rating,
                        'runtime_minutes' => $meta['runtime_minutes'] ?? $movie->runtime_minutes,
                    ]);

                    if (! empty($meta['genres'])) {
                        $genreIds = [];
                        foreach ($meta['genres'] as $gName) {
                            $g = Genre::firstOrCreate(
                                ['slug' => Str::slug($gName)],
                                ['name_en' => $gName, 'name_ar' => $gName]
                            );
                            $genreIds[] = $g->id;
                        }
                        $movie->genres()->sync($genreIds);
                    }
                }, 100);
                $enrichedCount++;
            } catch (\Throwable $e) {
            }
        }

        $seriesList = Series::whereNull('poster_path')
            ->orWhereNull('overview_ar')
            ->orWhereNull('title_ar')
            ->orWhere('overview', 'like', 'Experience the complete series%')
            ->take($limit)
            ->get();

        foreach ($seriesList as $series) {
            try {
                $meta = $this->metadata->aggregateSeriesMetadata($series->title, $series->release_year);
                $poster = $meta['poster_path'] ?? null;
                if (empty($poster)) {
                    $poster = $this->webArtwork->searchAndDownloadArtwork($series->title, $series->release_year, 'series');
                }

                retry(3, function () use ($series, $meta, $poster) {
                    $series->update([
                        'title_ar' => $meta['title_ar'] ?? $series->title_ar,
                        'overview_ar' => $meta['overview_ar'] ?? $series->overview_ar,
                        'overview' => $meta['overview'] ?? $series->overview,
                        'tmdb_id' => $meta['tmdb_id'] ?? $series->tmdb_id,
                        'imdb_id' => $meta['imdb_id'] ?? $series->imdb_id,
                        'poster_path' => $poster ?? $series->poster_path,
                        'backdrop_path' => $meta['backdrop_path'] ?? $series->backdrop_path,
                        'trailer_url' => $meta['trailer_url'] ?? $series->trailer_url,
                        'rating' => $meta['rating'] ?? $series->rating,
                        'release_year' => $series->release_year ?? ($meta['release_year'] ?? $meta['year'] ?? null),
                        'end_year' => $series->end_year ?? ($meta['end_year'] ?? null),
                        'status' => (! empty($meta['status']) && $series->status === 'Continuing') ? $meta['status'] : $series->status,
                    ]);

                    if (! empty($meta['genres'])) {
                        $genreIds = [];
                        foreach ($meta['genres'] as $gName) {
                            $g = Genre::firstOrCreate(
                                ['slug' => Str::slug($gName)],
                                ['name_en' => $gName, 'name_ar' => $gName]
                            );
                            $genreIds[] = $g->id;
                        }
                        $series->genres()->sync($genreIds);
                    }
                }, 100);
                $enrichedCount++;
            } catch (\Throwable $e) {
            }
        }

        return [
            'enriched_count' => $enrichedCount,
            'remaining_movies' => MediaItem::whereNull('overview_ar')->count(),
            'remaining_series' => Series::whereNull('overview_ar')->count(),
        ];
    }
}
