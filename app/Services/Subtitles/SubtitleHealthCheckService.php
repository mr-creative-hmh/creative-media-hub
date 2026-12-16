<?php

namespace App\Services\Subtitles;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class SubtitleHealthCheckService
{
    protected SubtitleLanguageDetectorService $languageDetector;

    protected SubtitleValidatorService $validator;

    protected EmbeddedSubtitleDetectorService $embeddedDetector;

    /**
     * @var array<mixed>
     */
    protected array $subtitleExtensions = ['srt', 'vtt', 'sub', 'ass', 'ssa'];

    /**
     * @var array<mixed>
     */
    protected array $videoExtensions = ['mkv', 'mp4', 'avi', 'mov', 'm4v', 'webm', 'ts'];

    public function __construct(
        SubtitleLanguageDetectorService $languageDetector,
        SubtitleValidatorService $validator,
        ?EmbeddedSubtitleDetectorService $embeddedDetector = null
    ) {
        $this->languageDetector = $languageDetector;
        $this->validator = $validator;
        $this->embeddedDetector = $embeddedDetector ?? app(EmbeddedSubtitleDetectorService::class);
    }

    /**
     * Run subtitle health check across directories, prune invalid files, and standardize naming.
     *
     * @param  array{dry_run?: bool, delete_invalid?: bool, auto_rename?: bool, deduplicate?: bool, prune_orphans?: bool, repair_embedded?: bool, target_path?: ?string}  $options
     * @return array{total_scanned: int, valid_count: int, invalid_count: int, deleted_count: int, renamed_count: int, already_standard_count: int, encoding_fixed_count: int, deduplicated_count: int, unmatched_count: int, orphans_pruned: int, embedded_repaired: int, dry_run: bool, language_breakdown: array<mixed>, items: array<mixed>}
     */
    public function checkAndNormalize(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $targetPath = $options['target_path'] ?? null;

        $directories = $this->resolveDirectories($targetPath);
        $scannedFiles = $this->collectSubtitleFiles($directories);

        $counters = [
            'valid_count' => 0,
            'invalid_count' => 0,
            'deleted_count' => 0,
            'renamed_count' => 0,
            'already_standard_count' => 0,
            'encoding_fixed_count' => 0,
            'deduplicated_count' => 0,
            'unmatched_count' => 0,
            'orphans_pruned' => 0,
            'embedded_repaired' => 0,
        ];
        $languageBreakdown = [];
        $items = [];

        foreach ($scannedFiles as $filePath) {
            $single = $this->processSingleSubtitleFile($filePath, $options);

            if (! empty($single['item'])) {
                $items[] = $single['item'];
            }

            foreach ($single['summary_increment'] ?? [] as $key => $val) {
                if ($key === 'language_breakdown' && is_array($val)) {
                    foreach ($val as $langCode => $langData) {
                        if (! isset($languageBreakdown[$langCode])) {
                            $languageBreakdown[$langCode] = $langData;
                        } else {
                            $languageBreakdown[$langCode]['count'] += ($langData['count'] ?? 1);
                        }
                    }
                } elseif (array_key_exists($key, $counters)) {
                    $counters[$key] += (int) $val;
                }
            }
        }

        if (! empty($options['prune_orphans']) || ! empty($options['repair_embedded'])) {
            $repairSummary = $this->repairLibrarySubtitles([
                'dry_run' => $dryRun,
                'prune_orphans' => ! empty($options['prune_orphans']),
                'normalize_db_codes' => ! empty($options['prune_orphans']) || ! empty($options['repair_embedded']),
                'repair_embedded' => ! empty($options['repair_embedded']),
            ]);
            $counters['orphans_pruned'] = (int) ($dryRun ? $repairSummary['orphans_found'] : $repairSummary['orphans_pruned']);
            $counters['embedded_repaired'] = (int) $repairSummary['embedded_tracks_updated'];
        }

        // Sort breakdown by count descending
        uasort($languageBreakdown, fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'total_scanned' => count($scannedFiles),
            'valid_count' => $counters['valid_count'],
            'invalid_count' => $counters['invalid_count'],
            'deleted_count' => $counters['deleted_count'],
            'renamed_count' => $counters['renamed_count'],
            'already_standard_count' => $counters['already_standard_count'],
            'encoding_fixed_count' => $counters['encoding_fixed_count'],
            'deduplicated_count' => $counters['deduplicated_count'],
            'unmatched_count' => $counters['unmatched_count'],
            'orphans_pruned' => $counters['orphans_pruned'],
            'embedded_repaired' => $counters['embedded_repaired'],
            'dry_run' => $dryRun,
            'language_breakdown' => $languageBreakdown,
            'items' => $items,
        ];
    }

    /**
     * Resolve directories or single file to inspect.
     *
     * @return string[]
     */
    protected function resolveDirectories(?string $targetPath = null): array
    {
        if (! empty($targetPath)) {
            $cleaned = trim($targetPath, " \t\n\r\0\x0B\"'");
            $norm = rtrim(str_replace('\\', '/', $cleaned), '/');
            if (is_file($norm) || is_dir($norm)) {
                return [$norm];
            }
        }

        $dirs = [];

        // 1. Monitored scanner directories from settings
        $monitoredSetting = AppSetting::where('key', 'scanner_monitored_directories')->first();
        if ($monitoredSetting && ! empty($monitoredSetting->value)) {
            $parsed = json_decode($monitoredSetting->value, true) ?: [];
            foreach ($parsed as $item) {
                $p = rtrim(str_replace('\\', '/', $item['path'] ?? ''), '/');
                if (! empty($p) && is_dir($p)) {
                    $dirs[] = $p;
                }
            }
        }

        // 2. Download destinations
        $destMovies = AppSetting::get('movies_download_path');
        if ($destMovies && is_dir($destMovies)) {
            $dirs[] = rtrim(str_replace('\\', '/', $destMovies), '/');
        }

        $destSeries = AppSetting::get('series_download_path');
        if ($destSeries && is_dir($destSeries)) {
            $dirs[] = rtrim(str_replace('\\', '/', $destSeries), '/');
        }

        // 3. Root directories from indexed MediaItems & Episodes
        $allMediaPaths = MediaItem::whereNotNull('file_path')->pluck('file_path');
        $allEpisodePaths = Episode::whereNotNull('file_path')->pluck('file_path');

        $rootDirs = [];
        foreach ($allMediaPaths->concat($allEpisodePaths) as $fp) {
            $cleanP = str_replace('\\', '/', $fp);
            $d = dirname($cleanP);
            while (in_array(strtolower(basename($d)), ['s01', 's02', 's03', 's04', 's05', 's06', 's07', 's08', 's09', 's10', 'season 1', 'season 2', 'season 3', 'subs', 'subtitles'])) {
                $d = dirname($d);
            }
            $parentRoot = dirname($d);
            if ($parentRoot && is_dir($parentRoot) && strlen($parentRoot) > 3) {
                $rootDirs[$parentRoot] = true;
            } elseif (is_dir($d)) {
                $rootDirs[$d] = true;
            }
        }
        $dirs = array_merge($dirs, array_keys($rootDirs));

        // 4. Default media storage fallback
        $storageMedia = rtrim(str_replace('\\', '/', storage_path('app/media')), '/');
        if (is_dir($storageMedia)) {
            $dirs[] = $storageMedia;
        }

        $storageSubs = rtrim(str_replace('\\', '/', storage_path('app/subtitles')), '/');
        if (is_dir($storageSubs)) {
            $dirs[] = $storageSubs;
        }

        // Filter out redundant subdirectories if their parent is already included
        $uniqueDirs = array_values(array_unique(array_filter($dirs)));
        sort($uniqueDirs);

        $filtered = [];
        foreach ($uniqueDirs as $candidate) {
            $isSubdir = false;
            foreach ($filtered as $parent) {
                if (str_starts_with($candidate, $parent.'/')) {
                    $isSubdir = true;
                    break;
                }
            }
            if (! $isSubdir && is_dir($candidate)) {
                $filtered[] = $candidate;
            }
        }

        return $filtered;
    }

    /**
     * Recursively gather all subtitle files from directory list.
     *
     * @param  string[]  $directories
     * @return string[]
     */
    protected function collectSubtitleFiles(array $directories): array
    {
        $subFiles = [];
        $skipDirs = [
            '$recycle.bin', 'system volume information', '.git', 'node_modules',
            'vendor', '.cache', '__macosx', '.idea', '.vscode',
        ];

        foreach ($directories as $entry) {
            $normEntry = str_replace('\\', '/', $entry);

            // Handle direct single file target
            if (is_file($normEntry)) {
                $ext = strtolower(pathinfo($normEntry, PATHINFO_EXTENSION));
                if (in_array($ext, $this->subtitleExtensions, true)) {
                    $subFiles[] = realpath($normEntry) ?: $normEntry;
                }

                continue;
            }

            if (! is_dir($normEntry)) {
                continue;
            }

            try {
                $dirIterator = new \RecursiveDirectoryIterator(
                    $normEntry,
                    \RecursiveDirectoryIterator::SKIP_DOTS | \RecursiveDirectoryIterator::FOLLOW_SYMLINKS
                );

                $filterIterator = new \RecursiveCallbackFilterIterator(
                    $dirIterator,
                    function ($current, $key, $iterator) use ($skipDirs) {
                        $filename = $current->getFilename();

                        // Skip hidden files, system files, and macOS resource forks
                        if (str_starts_with($filename, '.') || str_starts_with($filename, '._')) {
                            return false;
                        }

                        if ($current->isDir()) {
                            $lower = strtolower($filename);
                            if (in_array($lower, $skipDirs, true)) {
                                return false;
                            }

                            return true;
                        }

                        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                        return in_array($ext, $this->subtitleExtensions, true);
                    }
                );

                $iterator = new \RecursiveIteratorIterator(
                    $filterIterator,
                    \RecursiveIteratorIterator::LEAVES_ONLY,
                    \RecursiveIteratorIterator::CATCH_GET_CHILD
                );

                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isFile()) {
                        $subFiles[] = str_replace('\\', '/', $fileInfo->getPathname());
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Error traversing directory {$normEntry} for subtitles: ".$e->getMessage());
            }
        }

        return array_values(array_unique($subFiles));
    }

    /**
     * Find adjacent media item or episode in the database.
     */
    protected function findAdjacentMediaModel(string $subPath, string $mediaBaseName): MediaItem|Episode|null
    {
        // 1. Try finding by file_path matching video filename
        $episode = Episode::where('file_path', 'LIKE', "%/{$mediaBaseName}.%")->first()
            ?? Episode::where('file_path', 'LIKE', "%\\{$mediaBaseName}.%")->first();
        if ($episode) {
            return $episode;
        }

        $movie = MediaItem::where('file_path', 'LIKE', "%/{$mediaBaseName}.%")->first()
            ?? MediaItem::where('file_path', 'LIKE', "%\\{$mediaBaseName}.%")->first();
        if ($movie) {
            return $movie;
        }

        // 2. Check by episode season/number if SxxExx pattern exists
        if (preg_match('/[sS](\d{1,2})[eE](\d{1,2})/i', $mediaBaseName, $m)) {
            $seasonNum = (int) $m[1];
            $episodeNum = (int) $m[2];

            $seriesFolder = basename(dirname(dirname($subPath)));
            $ep = Episode::where('episode_number', $episodeNum)
                ->whereHas('season', function ($q) use ($seasonNum) {
                    $q->where('season_number', $seasonNum);
                })
                ->whereHas('series', function ($q) use ($seriesFolder) {
                    $q->where('title', 'LIKE', "%{$seriesFolder}%")
                        ->orWhere('folder_path', 'LIKE', "%{$seriesFolder}%");
                })
                ->first();

            if ($ep) {
                return $ep;
            }
        }

        return null;
    }

    /**
     * Find adjacent media filename (e.g. Inception (2010)) to pair subtitle with.
     * Returns null when multiple video files live in the directory and none unambiguously match.
     */
    protected function findAdjacentMediaBaseName(string $subPath): ?string
    {
        $dir = dirname($subPath);
        $subName = basename($subPath);
        $subBase = pathinfo($subName, PATHINFO_FILENAME);

        // Strip trailing known language & modifier tags without touching movie title dots
        $segments = explode('.', $subBase);
        while (count($segments) > 1) {
            $tail = strtolower($segments[count($segments) - 1]);
            if (in_array($tail, ['forced', 'force', 'sdh', 'cc', 'hi', 'default', 'ai_ar', 'ai', 'translated', 'sub', 'subs'], true)
                || SubtitleLanguageRegistry::normalize($tail) !== 'und') {
                array_pop($segments);

                continue;
            }
            break;
        }
        $cleanSubBase = implode('.', $segments);

        // Check if there are video files in this same directory (or parent of Subs/ folder)
        $parentDir = $dir;
        $isSubsSubdir = in_array(strtolower(basename($dir)), ['subs', 'subtitles', 'sub'], true);
        if (! $isSubsSubdir && in_array(strtolower(basename(dirname($dir))), ['subs', 'subtitles', 'sub'], true)) {
            // Handle Subs/<EpisodeFolder>/2_English.srt nesting
            $parentDir = dirname(dirname($dir));
            $isSubsSubdir = true;
        } elseif ($isSubsSubdir) {
            $parentDir = dirname($dir);
        }

        try {
            $siblingFiles = File::files($parentDir);
            $videoFiles = [];
            foreach ($siblingFiles as $f) {
                $ext = strtolower($f->getExtension());
                if (in_array($ext, $this->videoExtensions, true)) {
                    $videoFiles[] = pathinfo($f->getFilename(), PATHINFO_FILENAME);
                }
            }

            if (! empty($videoFiles)) {
                // If only 1 video file in folder, that's definitely the one!
                if (count($videoFiles) === 1) {
                    return $videoFiles[0];
                }

                // Multi-video folder: match by SxxExx or 1x02 in filename or Subs/<EpisodeFolder>
                $episodeCandidate = $subName.' '.($isSubsSubdir ? basename($dir) : '');
                if (preg_match('/(?:[sS](\d{1,2})[eE](\d{1,2})|\b(\d{1,2})x(\d{1,2})\b)/', $episodeCandidate, $subEpMatches)) {
                    $subSeason = (int) ($subEpMatches[1] !== '' ? $subEpMatches[1] : $subEpMatches[3]);
                    $subEpisode = (int) ($subEpMatches[2] !== '' ? $subEpMatches[2] : $subEpMatches[4]);

                    foreach ($videoFiles as $vf) {
                        if (preg_match('/(?:[sS](\d{1,2})[eE](\d{1,2})|\b(\d{1,2})x(\d{1,2})\b)/', $vf, $vEpMatches)) {
                            $vSeason = (int) ($vEpMatches[1] !== '' ? $vEpMatches[1] : $vEpMatches[3]);
                            $vEpisode = (int) ($vEpMatches[2] !== '' ? $vEpMatches[2] : $vEpMatches[4]);
                            if ($vSeason === $subSeason && $vEpisode === $subEpisode) {
                                return $vf;
                            }
                        }
                    }
                }

                // Match by meaningful stem equality or containment
                $subStemSource = $isSubsSubdir && basename($dir) !== basename($parentDir) ? basename($dir) : $cleanSubBase;
                $normSubStem = strtolower($subStemSource);
                if (strlen($normSubStem) >= 4) {
                    foreach ($videoFiles as $vf) {
                        $normVf = strtolower($vf);
                        if ($normSubStem === $normVf || str_starts_with($normSubStem, $normVf) || str_contains($normSubStem, $normVf)) {
                            return $vf;
                        }
                    }
                }

                // Refuse unsafe guessing across multiple unrelated videos
                return null;
            }
        } catch (\Throwable $e) {
        }

        return $cleanSubBase;
    }

    const CACHE_KEY = 'subtitle_health_job_status';

    /**
     * Start background health check and normalization job.
     *
     * @param  array<mixed>  $options
     * @return array<mixed>
     */
    public function startHealthJob(array $options = []): array
    {
        $targetPath = $options['target_path'] ?? null;
        $directories = $this->resolveDirectories($targetPath);
        $scannedFiles = $this->collectSubtitleFiles($directories);

        $state = [
            'status' => 'running',
            'options' => $options,
            'pending_queue' => $scannedFiles,
            'total_files' => count($scannedFiles),
            'processed_count' => 0,
            'progress_percent' => 0,
            'current_file' => null,
            'current_action' => 'Initializing subtitle audit...',
            'logs' => [
                [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => 'Discovered '.count($scannedFiles).' subtitle files across library folders.',
                ],
            ],
            'summary' => [
                'valid_count' => 0,
                'invalid_count' => 0,
                'deleted_count' => 0,
                'renamed_count' => 0,
                'already_standard_count' => 0,
                'encoding_fixed_count' => 0,
                'deduplicated_count' => 0,
                'unmatched_count' => 0,
                'orphans_pruned' => 0,
                'embedded_repaired' => 0,
                'language_breakdown' => [],
            ],
            'items' => [],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        if (empty($scannedFiles)) {
            $dryRun = (bool) ($options['dry_run'] ?? false);
            if (! empty($options['prune_orphans']) || ! empty($options['repair_embedded'])) {
                $repairSummary = $this->repairLibrarySubtitles([
                    'dry_run' => $dryRun,
                    'prune_orphans' => ! empty($options['prune_orphans']),
                    'normalize_db_codes' => true,
                    'repair_embedded' => ! empty($options['repair_embedded']),
                ]);
                $state['summary']['orphans_pruned'] = (int) ($dryRun ? $repairSummary['orphans_found'] : $repairSummary['orphans_pruned']);
                $state['summary']['embedded_repaired'] = (int) $repairSummary['embedded_tracks_updated'];
            }
            $state['status'] = 'completed';
            $state['progress_percent'] = 100;
            $state['current_action'] = 'No subtitle files found.';
        }

        Cache::put(self::CACHE_KEY, $state, now()->addHours(6));

        return $state;
    }

    /**
     * Process next batch of subtitle files.
     *
     * @return array<mixed>
     */
    public function processHealthBatch(int $batchSize = 25): array
    {
        // One batch at a time: the background worker and an open tab may both ask.
        $lock = Cache::lock(self::CACHE_KEY.':batch_lock', 900);
        if (! $lock->get()) {
            return [
                'success' => true,
                'busy' => true,
                'has_more' => true,
                'status' => $this->getHealthJobStatus(),
            ];
        }

        try {
            return $this->runHealthBatch($batchSize);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function runHealthBatch(int $batchSize): array
    {
        $state = Cache::get(self::CACHE_KEY);

        if (! $state) {
            return [
                'success' => true,
                'has_more' => false,
                'status' => $this->getHealthJobStatus(),
            ];
        }

        // Check if paused
        if (($state['status'] ?? '') === 'paused') {
            return [
                'success' => true,
                'has_more' => true,
                'status' => $state,
            ];
        }

        // Check if cancelled
        if (($state['status'] ?? '') === 'cancelled') {
            return [
                'success' => true,
                'has_more' => false,
                'status' => $state,
            ];
        }

        if (($state['status'] ?? '') !== 'running' || empty($state['pending_queue'])) {
            if (($state['status'] ?? '') === 'running') {
                $state['status'] = 'completed';
                $state['progress_percent'] = 100;
                $state['current_action'] = 'Subtitle health audit and normalization complete!';
                Cache::put(self::CACHE_KEY, $state, now()->addHours(6));
            }

            return [
                'success' => true,
                'has_more' => false,
                'status' => $state,
            ];
        }

        $queue = $state['pending_queue'];
        $batch = array_splice($queue, 0, $batchSize);
        $state['pending_queue'] = $queue;
        $options = $state['options'] ?? [];

        foreach ($batch as $filePath) {
            $filename = basename($filePath);
            $state['current_file'] = $filename;
            $state['current_action'] = "Analyzing {$filename}...";

            try {
                $itemResult = $this->processSingleSubtitleFile($filePath, $options);
                $state['processed_count']++;

                if (! empty($itemResult['item'])) {
                    $state['items'][] = $itemResult['item'];
                }

                // Merge summary
                if (! empty($itemResult['summary_increment'])) {
                    foreach ($itemResult['summary_increment'] as $k => $v) {
                        if ($k === 'language_breakdown' && is_array($v)) {
                            foreach ($v as $langCode => $langData) {
                                if (! isset($state['summary']['language_breakdown'][$langCode])) {
                                    $state['summary']['language_breakdown'][$langCode] = $langData;
                                } else {
                                    $state['summary']['language_breakdown'][$langCode]['count'] += ($langData['count'] ?? 1);
                                }
                            }
                        } elseif (isset($state['summary'][$k])) {
                            $state['summary'][$k] += $v;
                        }
                    }
                }

                if (! empty($itemResult['log'])) {
                    $state['logs'][] = $itemResult['log'];
                }
            } catch (\Throwable $e) {
                $state['processed_count']++;
                $state['logs'][] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'error',
                    'message' => "Error analyzing {$filename}: ".substr($e->getMessage(), 0, 80),
                ];
            }
        }

        $total = max(1, (int) $state['total_files']);
        $processed = (int) $state['processed_count'];
        $state['progress_percent'] = min(100, (int) round(($processed / $total) * 100));

        if (count($state['logs']) > 150) {
            $state['logs'] = array_slice($state['logs'], -150);
        }

        // Preserve all actionable items (up to 2000) and cap already_standard rows at last 200
        $actionableItems = [];
        $standardItems = [];
        foreach ($state['items'] as $entry) {
            if (($entry['action'] ?? '') === 'already_standard') {
                $standardItems[] = $entry;
            } else {
                $actionableItems[] = $entry;
            }
        }
        if (count($actionableItems) > 2000) {
            $actionableItems = array_slice($actionableItems, -2000);
        }
        if (count($standardItems) > 200) {
            $standardItems = array_slice($standardItems, -200);
        }
        $state['items'] = array_merge($actionableItems, $standardItems);

        $isDone = empty($state['pending_queue']) || $processed >= $total;
        if ($isDone) {
            $dryRun = (bool) ($options['dry_run'] ?? false);
            if (! empty($options['prune_orphans']) || ! empty($options['repair_embedded'])) {
                $repairSummary = $this->repairLibrarySubtitles([
                    'dry_run' => $dryRun,
                    'prune_orphans' => ! empty($options['prune_orphans']),
                    'normalize_db_codes' => true,
                    'repair_embedded' => ! empty($options['repair_embedded']),
                ]);
                $state['summary']['orphans_pruned'] = (int) ($dryRun ? $repairSummary['orphans_found'] : $repairSummary['orphans_pruned']);
                $state['summary']['embedded_repaired'] = (int) $repairSummary['embedded_tracks_updated'];
                $state['logs'][] = [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => sprintf(
                        'DB cleanup: %d orphan(s), %d embedded track(s) %s.',
                        $state['summary']['orphans_pruned'],
                        $state['summary']['embedded_repaired'],
                        $dryRun ? 'flagged' : 'repaired'
                    ),
                ];
            }

            $state['status'] = 'completed';
            $state['progress_percent'] = 100;
            $state['current_action'] = "Audit complete! Processed {$total} subtitles.";
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'success',
                'message' => "Finished analyzing all {$total} subtitles successfully.",
            ];
        }

        $state['updated_at'] = now()->toDateTimeString();

        // Safeguard against in-flight race conditions
        $latestInCache = Cache::get(self::CACHE_KEY);
        if ($latestInCache && ($latestInCache['status'] === 'paused')) {
            $state['status'] = 'paused';
        } elseif ($latestInCache && ($latestInCache['status'] === 'cancelled')) {
            $state['status'] = 'cancelled';
            $state['pending_queue'] = [];
            $isDone = true;
        }

        Cache::put(self::CACHE_KEY, $state, now()->addHours(6));

        return [
            'success' => true,
            'has_more' => ! $isDone,
            'status' => $state,
        ];
    }

    /**
     * Get current status of background health job.
     *
     * @return array<mixed>
     */
    public function getHealthJobStatus(): array
    {
        return Cache::get(self::CACHE_KEY, [
            'status' => 'idle',
            'progress_percent' => 0,
            'total_files' => 0,
            'processed_count' => 0,
            'current_file' => null,
            'current_action' => 'Idle',
            'logs' => [],
            'summary' => [
                'valid_count' => 0,
                'invalid_count' => 0,
                'deleted_count' => 0,
                'renamed_count' => 0,
                'already_standard_count' => 0,
                'encoding_fixed_count' => 0,
                'deduplicated_count' => 0,
                'unmatched_count' => 0,
                'orphans_pruned' => 0,
                'embedded_repaired' => 0,
                'language_breakdown' => [],
            ],
            'items' => [],
            'started_at' => null,
            'updated_at' => null,
        ]);
    }

    /**
     * Pause background health job.
     *
     * @return array<mixed>
     */
    public function pauseHealthJob(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['status'] = 'paused';
            $state['current_action'] = 'Job paused by user.';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'warning',
                'message' => 'Subtitle audit paused by user.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(6));
        }

        return $this->getHealthJobStatus();
    }

    /**
     * Resume background health job.
     *
     * @return array<mixed>
     */
    public function resumeHealthJob(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['status'] = 'running';
            $state['current_action'] = 'Resuming subtitle audit...';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'info',
                'message' => 'Subtitle audit resumed.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(6));
        }

        return $this->getHealthJobStatus();
    }

    /**
     * Cancel background health job.
     *
     * @return array<mixed>
     */
    public function cancelHealthJob(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['status'] = 'cancelled';
            $state['pending_queue'] = [];
            $state['current_action'] = 'Job cancelled by user.';
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'error',
                'message' => 'Subtitle audit cancelled by user.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(6));
        }

        return $this->getHealthJobStatus();
    }

    /**
     * Process a single subtitle file according to health rules.
     *
     * @param  array<mixed>  $options
     * @return array<mixed>
     */
    public function processSingleSubtitleFile(string $filePath, array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $deleteInvalid = (bool) ($options['delete_invalid'] ?? true);
        $autoRename = (bool) ($options['auto_rename'] ?? true);
        $deduplicate = (bool) ($options['deduplicate'] ?? true);

        $normalizedPath = str_replace('\\', '/', $filePath);
        $altPath = str_replace('/', '\\', $normalizedPath);
        $fileName = basename($normalizedPath);
        $dirName = dirname($normalizedPath);

        $summaryInc = [];
        $log = null;

        // 1. Validate file integrity and check for stubs/corruption
        $validation = $this->validator->validate($normalizedPath, $fileName);

        if (! $validation['is_valid']) {
            $summaryInc['invalid_count'] = 1;
            $actionTaken = $dryRun ? 'flagged_for_deletion' : 'deleted_invalid';

            if (! $dryRun && $deleteInvalid) {
                try {
                    if (File::exists($normalizedPath)) {
                        File::delete($normalizedPath);
                        $summaryInc['deleted_count'] = 1;
                    }
                    Subtitle::whereIn('file_path', [$normalizedPath, $altPath])->delete();
                    $actionTaken = 'deleted';
                } catch (\Throwable $e) {
                    $actionTaken = 'delete_failed';
                }
            }

            $log = [
                'time' => now()->format('H:i:s'),
                'level' => 'error',
                'message' => "Corrupt/Empty stub removed: {$fileName}",
            ];

            return [
                'item' => [
                    'original_path' => $normalizedPath,
                    'file_name' => $fileName,
                    'is_valid' => false,
                    'cue_count' => $validation['cue_count'],
                    'file_size' => $validation['file_size'],
                    'issues' => $validation['issues'],
                    'detected_language' => 'und',
                    'language_name' => 'Invalid Stub',
                    'flag' => '⚠️',
                    'action' => $actionTaken,
                    'target_filename' => null,
                ],
                'summary_increment' => $summaryInc,
                'log' => $log,
            ];
        }

        $summaryInc['valid_count'] = 1;

        // 2. High-accuracy language detection from dialogue content
        $langResult = $this->languageDetector->detectLanguage($normalizedPath, $fileName);
        $langCode = $langResult['language'];

        $summaryInc['language_breakdown'] = [
            $langCode => [
                'code' => $langCode,
                'name_en' => $langResult['name_en'],
                'name_ar' => $langResult['name_ar'],
                'flag' => $langResult['flag'],
                'count' => 1,
            ],
        ];

        // 3. Check and normalize encoding before any rename or unmatched exit
        $rawContent = @file_get_contents($normalizedPath);
        $needsEncodingFix = ($rawContent !== false && ! mb_check_encoding($rawContent, 'UTF-8'));
        if ($needsEncodingFix && ! $dryRun) {
            try {
                $cleanUtf8 = $this->languageDetector->sanitizeToUtf8($rawContent);
                if (mb_check_encoding($cleanUtf8, 'UTF-8')) {
                    File::put($normalizedPath, $cleanUtf8);
                    $summaryInc['encoding_fixed_count'] = 1;
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to normalize encoding for {$normalizedPath}: {$e->getMessage()}");
            }
        }

        $issues = [];
        if ($needsEncodingFix) {
            $issues[] = $dryRun ? 'non_utf8_encoding' : 'converted_to_utf8';
        }

        // 4. Match adjacent media item (movie or episode)
        $mediaBaseName = $this->findAdjacentMediaBaseName($normalizedPath);
        if ($mediaBaseName === null) {
            $summaryInc['unmatched_count'] = 1;
            $issues[] = 'unmatched_media';

            return [
                'item' => [
                    'original_path' => $normalizedPath,
                    'file_name' => $fileName,
                    'is_valid' => true,
                    'cue_count' => $validation['cue_count'],
                    'file_size' => $validation['file_size'],
                    'issues' => $issues,
                    'detected_language' => $langCode,
                    'language_name' => $langResult['name_en'],
                    'language_name_ar' => $langResult['name_ar'],
                    'flag' => $langResult['flag'],
                    'confidence' => $langResult['confidence'],
                    'action' => 'unmatched_media',
                    'target_filename' => null,
                ],
                'summary_increment' => $summaryInc,
                'log' => [
                    'time' => now()->format('H:i:s'),
                    'level' => 'warning',
                    'message' => "Skipped auto-rename (multiple videos in folder, no episode match): {$fileName}",
                ],
            ];
        }

        $fileStem = pathinfo($fileName, PATHINFO_FILENAME);
        $isForced = (bool) preg_match('/(?:^|[._\-\s\[(])forced(?:$|[._\-\s\]])/i', $fileStem);
        $isSDH = (bool) preg_match('/(?:^|[._\-\s\[(])(?:sdh|cc|hi)(?:$|[._\-\s\]])/i', $fileStem);

        $modifier = '';
        if ($isForced) {
            $modifier = '.forced';
        } elseif ($isSDH) {
            $modifier = '.sdh';
        }

        $sourceExt = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION)) ?: 'srt';
        $targetExt = in_array($sourceExt, ['srt', 'vtt', 'ass', 'ssa', 'sub'], true) ? $sourceExt : 'srt';

        $targetFileName = "{$mediaBaseName}.{$langCode}{$modifier}.{$targetExt}";
        $targetPath = "{$dirName}/{$targetFileName}";

        $isAlreadyStandard = (strtolower($fileName) === strtolower($targetFileName));
        $mediaModel = $this->findAdjacentMediaModel($normalizedPath, $mediaBaseName);

        if ($isAlreadyStandard) {
            $summaryInc['already_standard_count'] = 1;
            if (! $dryRun) {
                $this->syncSubtitleRecord($mediaModel, $normalizedPath, $langCode, $langResult['name_en']);
            }

            $log = [
                'time' => now()->format('H:i:s'),
                'level' => 'success',
                'message' => "Standard: {$fileName} [{$langResult['name_en']}]",
            ];

            return [
                'item' => [
                    'original_path' => $normalizedPath,
                    'file_name' => $fileName,
                    'is_valid' => true,
                    'cue_count' => $validation['cue_count'],
                    'file_size' => $validation['file_size'],
                    'issues' => $issues,
                    'detected_language' => $langCode,
                    'language_name' => $langResult['name_en'],
                    'language_name_ar' => $langResult['name_ar'],
                    'flag' => $langResult['flag'],
                    'confidence' => $langResult['confidence'],
                    'action' => $needsEncodingFix ? ($dryRun ? 'would_normalize_utf8' : 'normalized_utf8') : 'already_standard',
                    'target_filename' => $targetFileName,
                ],
                'summary_increment' => $summaryInc,
                'log' => $log,
            ];
        }

        $targetExists = ($normalizedPath !== $targetPath && File::exists($targetPath));
        $actionTaken = $dryRun ? ($targetExists && $deduplicate ? 'would_deduplicate' : 'would_rename') : 'renamed';

        if (! $dryRun && $autoRename) {
            try {
                if ($targetExists && $deduplicate) {
                    $existingValidation = $this->validator->validate($targetPath, $targetFileName);
                    $existingScore = $this->scoreSubtitleCandidate($existingValidation);
                    $candidateScore = $this->scoreSubtitleCandidate($validation);

                    if ($existingScore >= $candidateScore) {
                        File::delete($normalizedPath);
                        Subtitle::whereIn('file_path', [$normalizedPath, $altPath])->delete();
                        $this->syncSubtitleRecord($mediaModel, $targetPath, $langCode, $langResult['name_en']);
                        $summaryInc['deduplicated_count'] = 1;
                        $summaryInc['deleted_count'] = 1;
                        $actionTaken = 'deduplicated';
                    } else {
                        File::delete($targetPath);
                        Subtitle::whereIn('file_path', [$targetPath, str_replace('/', '\\', $targetPath)])->delete();
                        File::move($normalizedPath, $targetPath);
                        $this->syncSubtitleRecord($mediaModel, $targetPath, $langCode, $langResult['name_en'], $normalizedPath);
                        $summaryInc['deduplicated_count'] = 1;
                        $summaryInc['renamed_count'] = 1;
                        $actionTaken = 'deduplicated_replaced';
                    }
                } else {
                    if ($targetExists) {
                        $counter = 2;
                        do {
                            $targetFileName = "{$mediaBaseName}.{$langCode}{$modifier}.{$counter}.{$targetExt}";
                            $targetPath = "{$dirName}/{$targetFileName}";
                            $counter++;
                        } while (File::exists($targetPath) && $counter < 50);
                    }

                    if ($normalizedPath !== $targetPath) {
                        File::move($normalizedPath, $targetPath);
                        $summaryInc['renamed_count'] = 1;
                        $this->syncSubtitleRecord($mediaModel, $targetPath, $langCode, $langResult['name_en'], $normalizedPath);
                    }
                }
            } catch (\Throwable $e) {
                Log::error("Failed to rename subtitle: {$normalizedPath} to {$targetPath}", ['error' => $e->getMessage()]);
                $actionTaken = 'rename_failed';
            }
        }

        $log = [
            'time' => now()->format('H:i:s'),
            'level' => 'info',
            'message' => match ($actionTaken) {
                'deduplicated' => "Deduplicated: removed {$fileName} (kept {$targetFileName})",
                'deduplicated_replaced' => "Deduplicated: replaced {$targetFileName} with higher-quality {$fileName}",
                default => "Standardized: {$fileName} -> {$targetFileName} [{$langResult['name_en']}]",
            },
        ];

        return [
            'item' => [
                'original_path' => $normalizedPath,
                'file_name' => $fileName,
                'is_valid' => true,
                'cue_count' => $validation['cue_count'],
                'file_size' => $validation['file_size'],
                'issues' => array_merge($issues, [$targetExists && $deduplicate ? 'duplicate_track' : 'non_standard_naming']),
                'detected_language' => $langCode,
                'language_name' => $langResult['name_en'],
                'language_name_ar' => $langResult['name_ar'],
                'flag' => $langResult['flag'],
                'confidence' => $langResult['confidence'],
                'action' => $actionTaken,
                'target_filename' => $targetFileName,
            ],
            'summary_increment' => $summaryInc,
            'log' => $log,
        ];
    }

    /**
     * Score subtitle candidate quality for collision deduplication.
     *
     * @param  array<string, mixed>  $validation
     */
    protected function scoreSubtitleCandidate(array $validation): int
    {
        $validPoints = ! empty($validation['is_valid']) ? 1_000_000 : 0;
        $cuePoints = ((int) ($validation['cue_count'] ?? 0)) * 100;
        $sizePoints = min(99, (int) floor(((int) ($validation['file_size'] ?? 0)) / 1024));

        return $validPoints + $cuePoints + $sizePoints;
    }

    /**
     * Safely link or update subtitle record ensuring zero duplicates.
     */
    public function syncSubtitleRecord(MediaItem|Episode|null $mediaModel, string $filePath, string $langCode, string $langName, ?string $oldPath = null): void
    {
        $normNew = str_replace('\\', '/', $filePath);
        $altNew = str_replace('/', '\\', $normNew);
        $ext = strtolower(pathinfo($normNew, PATHINFO_EXTENSION)) ?: 'srt';

        if ($oldPath) {
            $normOld = str_replace('\\', '/', $oldPath);
            $altOld = str_replace('/', '\\', $normOld);
            Subtitle::whereIn('file_path', [$normOld, $altOld])->update([
                'file_path' => $normNew,
                'language' => $langCode,
                'language_name' => $langName,
                'format' => $ext,
            ]);
        }

        // Deduplicate any multiple rows for this exact new path
        $existing = Subtitle::whereIn('file_path', [$normNew, $altNew])->get();
        if ($existing->count() > 1) {
            $keep = $existing->first();
            foreach ($existing->slice(1) as $dupe) {
                $dupe->delete();
            }
            $existing = collect([$keep]);
        }

        if ($existing->isNotEmpty()) {
            $row = $existing->first();
            $attrs = [
                'file_path' => $normNew,
                'language' => $langCode,
                'language_name' => $langName,
                'format' => $ext,
                'is_default' => $row->is_default || ($langCode === 'ar'),
            ];
            if ($mediaModel) {
                $attrs['subtitlable_type'] = get_class($mediaModel);
                $attrs['subtitlable_id'] = $mediaModel->id;
            }
            $row->update($attrs);
        } elseif ($mediaModel) {
            Subtitle::updateOrCreate(
                [
                    'subtitlable_type' => get_class($mediaModel),
                    'subtitlable_id' => $mediaModel->id,
                    'file_path' => $normNew,
                ],
                [
                    'language' => $langCode,
                    'language_name' => $langName,
                    'format' => $ext,
                    'is_embedded' => false,
                    'is_default' => ($langCode === 'ar'),
                ]
            );
        }
    }

    /**
     * Repair DB subtitle integrity across external orphans, unnormalized ISO codes, and embedded container tracks.
     *
     * @param  array{dry_run?: bool, prune_orphans?: bool, normalize_db_codes?: bool, repair_embedded?: bool, reprobe_all?: bool, series_filter?: ?string}  $options
     * @return array{dry_run: bool, orphans_found: int, orphans_pruned: int, db_codes_normalized: int, embedded_parents_scanned: int, embedded_parents_repaired: int, embedded_tracks_updated: int, embedded_tracks_pruned: int, missing_video_files: int, details: array<int, array<string, mixed>>}
     */
    public function repairLibrarySubtitles(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? true);
        $pruneOrphans = (bool) ($options['prune_orphans'] ?? true);
        $normalizeDbCodes = (bool) ($options['normalize_db_codes'] ?? true);
        $repairEmbedded = (bool) ($options['repair_embedded'] ?? true);
        $reprobeAll = (bool) ($options['reprobe_all'] ?? false);
        $seriesFilter = isset($options['series_filter']) ? trim((string) $options['series_filter']) : '';

        $summary = [
            'dry_run' => $dryRun,
            'orphans_found' => 0,
            'orphans_pruned' => 0,
            'db_codes_normalized' => 0,
            'embedded_parents_scanned' => 0,
            'embedded_parents_repaired' => 0,
            'embedded_tracks_updated' => 0,
            'embedded_tracks_pruned' => 0,
            'missing_video_files' => 0,
            'details' => [],
        ];

        $appendDetail = function (array $detail) use (&$summary): void {
            if (count($summary['details']) < 120) {
                $summary['details'][] = $detail;
            }
        };

        // Resolve allowed parent keys when filtering by series/movie title
        $allowedParents = $this->resolveFilteredParentMap($seriesFilter);

        // 1. Prune orphan external DB rows whose file_path no longer exists on disk
        if ($pruneOrphans) {
            Subtitle::query()
                ->where('is_embedded', false)
                ->select(['id', 'subtitlable_type', 'subtitlable_id', 'language', 'file_path'])
                ->chunkById(500, function ($rows) use ($dryRun, $allowedParents, &$summary, $appendDetail): void {
                    $idsToDelete = [];
                    foreach ($rows as $row) {
                        if ($allowedParents !== null && ! isset($allowedParents[$row->subtitlable_type.':'.$row->subtitlable_id])) {
                            continue;
                        }
                        $path = (string) ($row->file_path ?? '');
                        $norm = str_replace('\\', '/', $path);
                        $alt = str_replace('/', '\\', $norm);
                        if ($path === '' || (! is_file($norm) && ! is_file($alt))) {
                            $summary['orphans_found']++;
                            $idsToDelete[] = $row->id;
                            $appendDetail([
                                'type' => 'orphan_external',
                                'subtitle_id' => $row->id,
                                'file_path' => $path,
                                'action' => $dryRun ? 'would_prune' : 'pruned',
                            ]);
                        }
                    }

                    if (! $dryRun && ! empty($idsToDelete)) {
                        $deleted = (int) Subtitle::whereIn('id', $idsToDelete)->delete();
                        $summary['orphans_pruned'] += $deleted;
                    }
                });
        }

        // 2. Normalize non-canonical ISO codes or unresolved language names using SubtitleLanguageRegistry
        if ($normalizeDbCodes) {
            Subtitle::query()
                ->select(['id', 'subtitlable_type', 'subtitlable_id', 'language', 'language_name'])
                ->chunkById(500, function ($rows) use ($dryRun, $allowedParents, &$summary, $appendDetail): void {
                    foreach ($rows as $row) {
                        if ($allowedParents !== null && ! isset($allowedParents[$row->subtitlable_type.':'.$row->subtitlable_id])) {
                            continue;
                        }

                        $rawCode = trim((string) $row->language);
                        $rawName = trim((string) $row->language_name);

                        $canonical = $rawCode !== '' ? SubtitleLanguageRegistry::normalize($rawCode) : 'und';
                        if ($canonical === 'und' && $rawName !== '' && strcasecmp($rawName, 'Undetermined') !== 0) {
                            $canonical = SubtitleLanguageRegistry::normalize($rawName);
                        }

                        if ($canonical === 'und') {
                            continue;
                        }

                        $expectedName = SubtitleLanguageRegistry::nameEn($canonical);
                        $needsUpdate = ($row->language !== $canonical)
                            || $rawName === ''
                            || strcasecmp($rawName, 'Undetermined') === 0
                            || strcasecmp($rawName, $rawCode) === 0;

                        if ($needsUpdate) {
                            $summary['db_codes_normalized']++;
                            $appendDetail([
                                'type' => 'code_normalized',
                                'subtitle_id' => $row->id,
                                'from' => "{$row->language} ({$row->language_name})",
                                'to' => "{$canonical} ({$expectedName})",
                                'action' => $dryRun ? 'would_normalize' : 'normalized',
                            ]);
                            if (! $dryRun) {
                                $row->update([
                                    'language' => $canonical,
                                    'language_name' => $expectedName,
                                ]);
                            }
                        }
                    }
                });
        }

        // 3. Re-probe & repair embedded tracks (targets Undetermined, collisions, or filename-matched misclassifications)
        if ($repairEmbedded) {
            $embeddedGroups = $this->collectCandidateEmbeddedParents($reprobeAll, $allowedParents);

            foreach ($embeddedGroups as $group) {
                /** @var Episode|MediaItem $parent */
                $parent = $group['parent'];
                /** @var array<int, Subtitle> $existingRows */
                $existingRows = $group['rows'];
                $videoPath = (string) ($parent->file_path ?? '');
                $normVideo = str_replace('\\', '/', $videoPath);
                $altVideo = str_replace('/', '\\', $normVideo);
                $resolvedVideo = is_file($normVideo) ? $normVideo : (is_file($altVideo) ? $altVideo : null);

                if ($resolvedVideo === null) {
                    $summary['missing_video_files']++;

                    continue;
                }

                $summary['embedded_parents_scanned']++;
                $detectedTracks = $this->embeddedDetector->detectEmbeddedSubtitles($resolvedVideo);
                if (empty($detectedTracks)) {
                    continue;
                }

                $parentChanged = false;
                $seenIds = [];

                foreach ($detectedTracks as $track) {
                    $streamIdx = (int) ($track['stream_index'] ?? $track['index'] ?? 0);
                    $codec = (string) ($track['codec'] ?? $track['format'] ?? 'srt');
                    $expectedPath = "embedded:{$streamIdx}:{$resolvedVideo}";

                    // Locate matching DB row by stream index prefix or exact stream path
                    $matchingRow = null;
                    foreach ($existingRows as $row) {
                        $rowIdx = $this->parseEmbeddedStreamIndex((string) ($row->file_path ?? ''));
                        if ($rowIdx !== null && $rowIdx === $streamIdx && ! in_array($row->id, $seenIds, true)) {
                            $matchingRow = $row;
                            break;
                        }
                    }

                    if ($matchingRow !== null) {
                        $seenIds[] = $matchingRow->id;
                        $needsTrackUpdate = $matchingRow->language !== $track['language']
                            || $matchingRow->language_name !== $track['language_name']
                            || $matchingRow->file_path !== $expectedPath
                            || $matchingRow->format !== $codec;

                        if ($needsTrackUpdate) {
                            $parentChanged = true;
                            $summary['embedded_tracks_updated']++;
                            $appendDetail([
                                'type' => 'embedded_track_repaired',
                                'media' => basename($resolvedVideo),
                                'stream' => $streamIdx,
                                'from' => "{$matchingRow->language} ({$matchingRow->language_name})",
                                'to' => "{$track['language']} ({$track['language_name']})",
                                'action' => $dryRun ? 'would_repair' : 'repaired',
                            ]);

                            if (! $dryRun) {
                                $matchingRow->update([
                                    'language' => $track['language'],
                                    'language_name' => $track['language_name'],
                                    'format' => $codec,
                                    'file_path' => $expectedPath,
                                    'is_default' => (bool) ($track['is_default'] ?? $matchingRow->is_default),
                                ]);
                            }
                        }
                    } else {
                        $parentChanged = true;
                        $summary['embedded_tracks_updated']++;
                        $appendDetail([
                            'type' => 'embedded_track_added',
                            'media' => basename($resolvedVideo),
                            'stream' => $streamIdx,
                            'to' => "{$track['language']} ({$track['language_name']})",
                            'action' => $dryRun ? 'would_create' : 'created',
                        ]);

                        if (! $dryRun) {
                            Subtitle::create([
                                'subtitlable_type' => get_class($parent),
                                'subtitlable_id' => $parent->id,
                                'language' => $track['language'],
                                'language_name' => $track['language_name'],
                                'format' => $codec,
                                'file_path' => $expectedPath,
                                'is_embedded' => true,
                                'is_default' => (bool) ($track['is_default'] ?? false),
                            ]);
                        }
                    }
                }

                // Prune duplicate/removed embedded rows for this parent
                foreach ($existingRows as $row) {
                    if (in_array($row->id, $seenIds, true)) {
                        continue;
                    }
                    $parentChanged = true;
                    $summary['embedded_tracks_pruned']++;
                    if (! $dryRun) {
                        $row->delete();
                    }
                }

                if ($parentChanged) {
                    $summary['embedded_parents_repaired']++;
                }
            }
        }

        return $summary;
    }

    /**
     * Build optional map of allowed morph keys ("ClassName:ID") matching a title/series filter.
     *
     * @return ?array<string, true>
     */
    protected function resolveFilteredParentMap(string $seriesFilter): ?array
    {
        if ($seriesFilter === '') {
            return null;
        }

        $allowed = [];
        $needle = mb_strtolower($seriesFilter);

        $episodes = Episode::query()
            ->whereHas('series', function ($q) use ($needle): void {
                $q->withoutGlobalScopes()->whereRaw('LOWER(title) LIKE ?', ["%{$needle}%"]);
            })
            ->select(['id'])
            ->get();

        foreach ($episodes as $ep) {
            $allowed[Episode::class.':'.$ep->id] = true;
        }

        $movies = MediaItem::withoutGlobalScopes()
            ->whereRaw('LOWER(title) LIKE ?', ["%{$needle}%"])
            ->select(['id'])
            ->get();

        foreach ($movies as $movie) {
            $allowed[MediaItem::class.':'.$movie->id] = true;
        }

        return $allowed;
    }

    /**
     * Collect embedded subtitle parent groups that need FFprobe verification/repair.
     *
     * @param  ?array<string, true>  $allowedParents
     * @return array<int, array{parent: Episode|MediaItem, rows: array<int, Subtitle>}>
     */
    protected function collectCandidateEmbeddedParents(bool $reprobeAll, ?array $allowedParents): array
    {
        $allEmbedded = Subtitle::query()
            ->where('is_embedded', true)
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($allEmbedded as $row) {
            $key = $row->subtitlable_type.':'.$row->subtitlable_id;
            if ($allowedParents !== null && ! isset($allowedParents[$key])) {
                continue;
            }
            $grouped[$key][] = $row;
        }

        $episodeIds = [];
        $movieIds = [];
        foreach ($grouped as $key => $rows) {
            [$type, $id] = explode(':', $key);
            if ($type === Episode::class) {
                $episodeIds[] = (int) $id;
            } elseif ($type === MediaItem::class) {
                $movieIds[] = (int) $id;
            }
        }

        $episodes = Episode::whereIn('id', $episodeIds)->get()->keyBy('id');
        $movies = MediaItem::withoutGlobalScopes()->whereIn('id', $movieIds)->get()->keyBy('id');

        $candidates = [];
        foreach ($grouped as $key => $rows) {
            [$type, $id] = explode(':', $key);
            $parent = $type === Episode::class ? ($episodes->get((int) $id)) : ($movies->get((int) $id));
            if (! $parent instanceof Episode && ! $parent instanceof MediaItem) {
                continue;
            }

            if ($reprobeAll || $this->embeddedGroupNeedsRepair($parent, $rows)) {
                $candidates[] = [
                    'parent' => $parent,
                    'rows' => $rows,
                ];
            }
        }

        return $candidates;
    }

    /**
     * Determine whether an embedded track group shows symptoms of scanner/legacy misclassification.
     *
     * @param  array<int, Subtitle>  $rows
     */
    protected function embeddedGroupNeedsRepair(Episode|MediaItem $parent, array $rows): bool
    {
        $langs = [];
        $streamIndices = [];
        foreach ($rows as $row) {
            $code = strtolower(trim((string) $row->language));
            $name = trim((string) $row->language_name);

            if ($code === '' || $code === 'und' || strlen($code) !== 2 || strcasecmp($name, 'Undetermined') === 0) {
                return true;
            }

            if ($this->parseEmbeddedStreamIndex((string) ($row->file_path ?? '')) === null) {
                return true;
            }

            $idx = $this->parseEmbeddedStreamIndex((string) ($row->file_path ?? ''));
            if (isset($streamIndices[$idx])) {
                return true;
            }
            $streamIndices[$idx] = true;
            $langs[] = $code;
        }

        // Multiple embedded tracks all collapsed into a single non-English language (e.g. all 'no')
        $uniqueLangs = array_values(array_unique($langs));
        if (count($rows) >= 2 && count($uniqueLangs) === 1 && $uniqueLangs[0] !== 'en') {
            return true;
        }

        // Check if video filename contains a 2/3-letter word matching an assigned non-English embedded language
        $videoStem = pathinfo((string) ($parent->file_path ?? ''), PATHINFO_FILENAME);
        if ($videoStem !== '' && preg_match_all('/\b([a-z]{2,3})\b/i', $videoStem, $matches)) {
            $nonEnAssigned = array_diff($uniqueLangs, ['en']);
            if (! empty($nonEnAssigned)) {
                foreach ($matches[1] as $word) {
                    $normalizedWord = SubtitleLanguageRegistry::normalize($word);
                    if ($normalizedWord !== 'und' && $normalizedWord !== 'en' && in_array($normalizedWord, $nonEnAssigned, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function parseEmbeddedStreamIndex(string $filePath): ?int
    {
        $trimmed = trim($filePath);
        if (preg_match('/^embedded:(\d+):/i', $trimmed, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^(\d+)(?::[a-z0-9_]+)?$/i', $trimmed, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
