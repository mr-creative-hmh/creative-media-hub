<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Services\Streaming\SeekPreviewService;
use App\Support\ByteFormatter;
use App\Support\CacheDatabaseBootstrapper;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspects and cleans all runtime databases, media caches, seek previews, and log files
 * without blocking HTTP requests on multi-million-file legacy folders.
 */
class StorageMaintenanceService
{
    private const LEGACY_FOLDER_AVG_BYTES = 990000;

    private const MAX_LEGACY_EXACT_SCAN_FOLDERS = 40;

    public function __construct(
        protected SeekPreviewService $seekPreviews,
    ) {}

    /**
     * Collect live sizes and counts across all 6 managed runtime stores.
     *
     * @return array{
     *     database_bytes: int,
     *     database_formatted: string,
     *     database_freelist_pages: int,
     *     cache_db_bytes: int,
     *     cache_db_formatted: string,
     *     cache_expired_rows: int,
     *     seek_sprites_bytes: int,
     *     seek_sprites_formatted: string,
     *     seek_sprites_count: int,
     *     legacy_previews_folders: int,
     *     legacy_previews_estimated_bytes: int,
     *     legacy_previews_formatted: string,
     *     subtitles_cache_bytes: int,
     *     subtitles_cache_formatted: string,
     *     subtitles_cache_count: int,
     *     media_streams_bytes: int,
     *     media_streams_formatted: string,
     *     media_streams_count: int,
     *     logs_bytes: int,
     *     logs_formatted: string,
     *     logs_count: int
     * }
     */
    public function healthStats(): array
    {
        $mainDb = $this->sqliteFileStats(config('database.default', 'sqlite'));
        $cacheDb = $this->sqliteCacheStats();
        $sprites = $this->flatDirectoryStats($this->seekPreviews->spriteDirectory(), '.jpg');
        $legacy = $this->legacySeekPreviewStats();
        $subtitles = $this->flatDirectoryStats(storage_path('app/subtitles/cache'));
        $streams = $this->flatDirectoryStats(storage_path('app/cache/media_streams'));
        $logs = $this->flatDirectoryStats(storage_path('logs'), '.log');

        return [
            'database_bytes' => $mainDb['bytes'],
            'database_formatted' => ByteFormatter::format($mainDb['bytes'], 1),
            'database_freelist_pages' => $mainDb['freelist_pages'],
            'cache_db_bytes' => $cacheDb['bytes'],
            'cache_db_formatted' => ByteFormatter::format($cacheDb['bytes'], 1),
            'cache_expired_rows' => $cacheDb['expired_rows'],
            'seek_sprites_bytes' => $sprites['bytes'],
            'seek_sprites_formatted' => ByteFormatter::format($sprites['bytes'], 1),
            'seek_sprites_count' => $sprites['count'],
            'legacy_previews_folders' => $legacy['folders'],
            'legacy_previews_estimated_bytes' => $legacy['bytes'],
            'legacy_previews_formatted' => ByteFormatter::format($legacy['bytes'], 1),
            'subtitles_cache_bytes' => $subtitles['bytes'],
            'subtitles_cache_formatted' => ByteFormatter::format($subtitles['bytes'], 1),
            'subtitles_cache_count' => $subtitles['count'],
            'media_streams_bytes' => $streams['bytes'],
            'media_streams_formatted' => ByteFormatter::format($streams['bytes'], 1),
            'media_streams_count' => $streams['count'],
            'logs_bytes' => $logs['bytes'],
            'logs_formatted' => ByteFormatter::format($logs['bytes'], 1),
            'logs_count' => $logs['count'],
        ];
    }

    /**
     * Reclaim bloated storage, prune expired ephemeral records, trim logs, and vacuum SQLite databases.
     *
     * @return array{
     *     freed_bytes: int,
     *     freed_formatted: string,
     *     expired_cache_deleted: int,
     *     expired_sessions_deleted: int,
     *     legacy_folders_deleted: int,
     *     sprites_deleted: int,
     *     poison_subtitles_deleted: int,
     *     logs_deleted: int,
     *     storage_health: array<string, int|string>
     * }
     */
    public function optimize(
        bool $cleanLegacySeekPreviews = true,
        bool $vacuumFull = false,
        bool $pruneLogs = true,
    ): array {
        $before = $this->healthStats();

        $cacheCleanup = $this->pruneEphemeralDatabases($vacuumFull);
        $spriteCleanup = $this->seekPreviews->pruneSprites();
        $legacyDeleted = $cleanLegacySeekPreviews ? $this->deleteLegacySeekPreviews() : 0;
        $poisonSubtitles = $this->cleanPoisonSubtitles();
        $logsDeleted = $pruneLogs ? $this->pruneOldLogs() : 0;

        $after = $this->healthStats();

        $reclaimedFromStats = max(
            0,
            ($before['database_bytes'] - $after['database_bytes'])
            + ($before['cache_db_bytes'] - $after['cache_db_bytes'])
            + ($before['seek_sprites_bytes'] - $after['seek_sprites_bytes'])
            + ($before['legacy_previews_estimated_bytes'] - $after['legacy_previews_estimated_bytes'])
            + ($before['subtitles_cache_bytes'] - $after['subtitles_cache_bytes'])
            + ($before['logs_bytes'] - $after['logs_bytes'])
        );

        $freedBytes = max($reclaimedFromStats, $spriteCleanup['freed_bytes']);

        return [
            'freed_bytes' => $freedBytes,
            'freed_formatted' => ByteFormatter::format($freedBytes, 1),
            'expired_cache_deleted' => $cacheCleanup['expired_cache_deleted'],
            'expired_sessions_deleted' => $cacheCleanup['expired_sessions_deleted'],
            'legacy_folders_deleted' => $legacyDeleted,
            'sprites_deleted' => $spriteCleanup['deleted_sprites'],
            'poison_subtitles_deleted' => $poisonSubtitles,
            'logs_deleted' => $logsDeleted,
            'storage_health' => $after,
        ];
    }

    /**
     * Prune expired cache/session rows and incrementally reclaim SQLite freelist pages.
     *
     * @return array{expired_cache_deleted: int, expired_sessions_deleted: int}
     */
    public function pruneEphemeralDatabases(bool $vacuumFull = false): array
    {
        $now = time();
        $sessionCutoff = $now - ((int) config('session.lifetime', 43200) * 60);
        $expiredCacheDeleted = 0;
        $expiredSessionsDeleted = 0;

        if (config('database.connections.sqlite_cache') !== null) {
            CacheDatabaseBootstrapper::ensureReady('sqlite_cache');
            $cacheConn = DB::connection('sqlite_cache');

            $expiredCacheDeleted += (int) $cacheConn->table('cache')->where('expiration', '<', $now)->delete();
            $cacheConn->table('cache_locks')->where('expiration', '<', $now)->delete();
            $expiredSessionsDeleted += (int) $cacheConn->table('sessions')->where('last_activity', '<', $sessionCutoff)->delete();

            $this->compactSqliteConnection($cacheConn, 'sqlite_cache', false, 400);
        }

        // Also clear legacy cache/session bloat that accumulated inside the primary database.
        $defaultConnection = (string) config('database.default', 'sqlite');
        $mainConn = DB::connection($defaultConnection);

        if ($mainConn->getDriverName() === 'sqlite') {
            $schema = Schema::connection($defaultConnection);

            if ($schema->hasTable('cache')) {
                if ((string) config('cache.stores.database.connection') === 'sqlite_cache') {
                    // Cache migrated cleanly to sqlite_cache, so old catalog-DB cache rows can be purged.
                    $expiredCacheDeleted += (int) $mainConn->table('cache')->delete();
                } else {
                    $expiredCacheDeleted += (int) $mainConn->table('cache')->where('expiration', '<', $now)->delete();
                }
            }

            if ($schema->hasTable('cache_locks')) {
                $mainConn->table('cache_locks')->where('expiration', '<', $now)->delete();
            }

            if ($schema->hasTable('sessions')) {
                $expiredSessionsDeleted += (int) $mainConn->table('sessions')->where('last_activity', '<', $sessionCutoff)->delete();
            }

            $this->compactSqliteConnection($mainConn, $defaultConnection, $vacuumFull, 500);
        }

        return [
            'expired_cache_deleted' => $expiredCacheDeleted,
            'expired_sessions_deleted' => $expiredSessionsDeleted,
        ];
    }

    protected function compactSqliteConnection(
        ConnectionInterface $conn,
        string $connectionName,
        bool $vacuumFull,
        int $incrementalPages,
    ): void {
        $conn->statement('PRAGMA optimize');

        $dbPath = (string) config("database.connections.{$connectionName}.database", '');
        if ($dbPath === '' || $dbPath === ':memory:') {
            return;
        }

        if ($conn instanceof Connection && $conn->transactionLevel() > 0) {
            return;
        }

        if ($vacuumFull) {
            $conn->statement('VACUUM');
        } else {
            $conn->statement("PRAGMA incremental_vacuum({$incrementalPages})");
        }

        $conn->statement('PRAGMA wal_checkpoint(TRUNCATE)');
    }

    /**
     * Delete all legacy per-frame folders in storage/app/seek-previews without invoking shell tools.
     */
    public function deleteLegacySeekPreviews(): int
    {
        $root = storage_path('app/seek-previews');
        if (! is_dir($root)) {
            return 0;
        }

        $entries = @scandir($root);
        if (! is_array($entries)) {
            return 0;
        }

        $deletedDirs = 0;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $fullPath = $root.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($fullPath)) {
                $this->deleteDirectoryTree($fullPath);
                $deletedDirs++;
            } else {
                @unlink($fullPath);
            }
        }

        return $deletedDirs;
    }

    public function cleanPoisonSubtitles(): int
    {
        $dir = storage_path('app/subtitles/cache');
        if (! is_dir($dir)) {
            return 0;
        }

        $deleted = 0;
        $entries = @scandir($dir);
        if (! is_array($entries)) {
            return 0;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$entry;
            if (is_file($path) && (@filesize($path) ?: 0) <= 20) {
                if (@unlink($path)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    public function pruneOldLogs(): int
    {
        $dir = storage_path('logs');
        if (! is_dir($dir)) {
            return 0;
        }

        $retentionDays = max(1, (int) config('logging.channels.daily.days', 7));
        $cutoff = time() - ($retentionDays * 86400);
        $deleted = 0;

        $entries = @scandir($dir);
        if (! is_array($entries)) {
            return 0;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || ! str_ends_with(strtolower($entry), '.log')) {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$entry;
            if (! is_file($path)) {
                continue;
            }

            // Truncate massive single-file laravel.log above 10 MB; delete dated logs older than retention.
            if (strtolower($entry) === 'laravel.log') {
                if ((@filesize($path) ?: 0) > 10 * 1024 * 1024) {
                    @file_put_contents($path, '');
                    $deleted++;
                }

                continue;
            }

            if ((@filemtime($path) ?: time()) < $cutoff && @unlink($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @return array{bytes: int, freelist_pages: int}
     */
    protected function sqliteFileStats(string $connectionName): array
    {
        $dbPath = (string) config("database.connections.{$connectionName}.database", '');
        $bytes = 0;
        $freelist = 0;

        if ($dbPath !== '' && $dbPath !== ':memory:') {
            foreach ([$dbPath, "{$dbPath}-wal", "{$dbPath}-shm"] as $file) {
                if (is_file($file)) {
                    $bytes += (int) (@filesize($file) ?: 0);
                }
            }
        }

        try {
            if (config("database.connections.{$connectionName}.driver") === 'sqlite') {
                $row = DB::connection($connectionName)->selectOne('PRAGMA freelist_count');
                if ($row !== null) {
                    $freelist = (int) (array_values((array) $row)[0] ?? 0);
                }
            }
        } catch (\Throwable) {
            // Connection may be uninitialized yet; bytes=0 and freelist=0 are safe fallbacks.
        }

        return ['bytes' => $bytes, 'freelist_pages' => $freelist];
    }

    /**
     * @return array{bytes: int, expired_rows: int}
     */
    protected function sqliteCacheStats(): array
    {
        if (config('database.connections.sqlite_cache') === null) {
            return ['bytes' => 0, 'expired_rows' => 0];
        }

        $stats = $this->sqliteFileStats('sqlite_cache');
        $expired = 0;

        try {
            $conn = DB::connection('sqlite_cache');
            if (Schema::connection('sqlite_cache')->hasTable('cache')) {
                $expired += (int) $conn->table('cache')->where('expiration', '<', time())->count();
            }
        } catch (\Throwable) {
            // Ignore uninitialized sqlite_cache in unit tests using array cache store.
        }

        return ['bytes' => $stats['bytes'], 'expired_rows' => $expired];
    }

    /**
     * @return array{bytes: int, count: int}
     */
    protected function flatDirectoryStats(string $directory, ?string $suffix = null): array
    {
        if (! is_dir($directory)) {
            return ['bytes' => 0, 'count' => 0];
        }

        $entries = @scandir($directory);
        if (! is_array($entries)) {
            return ['bytes' => 0, 'count' => 0];
        }

        $bytes = 0;
        $count = 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$entry;
            if (! is_file($path)) {
                continue;
            }

            $size = (int) (@filesize($path) ?: 0);
            $bytes += $size;

            if ($suffix === null || str_ends_with(strtolower($entry), $suffix)) {
                $count++;
            }
        }

        return ['bytes' => $bytes, 'count' => $count];
    }

    /**
     * Measure legacy per-frame seek preview folders without freezing requests on 1M+ small files.
     *
     * @return array{folders: int, bytes: int}
     */
    protected function legacySeekPreviewStats(): array
    {
        $root = storage_path('app/seek-previews');
        if (! is_dir($root)) {
            return ['folders' => 0, 'bytes' => 0];
        }

        $entries = @scandir($root);
        if (! is_array($entries)) {
            return ['folders' => 0, 'bytes' => 0];
        }

        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $root.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($path)) {
                $dirs[] = $path;
            }
        }

        $folderCount = count($dirs);
        if ($folderCount === 0) {
            return ['folders' => 0, 'bytes' => 0];
        }

        if ($folderCount <= self::MAX_LEGACY_EXACT_SCAN_FOLDERS) {
            $bytes = 0;
            foreach ($dirs as $dir) {
                $bytes += $this->flatDirectoryStats($dir)['bytes'];
            }

            return ['folders' => $folderCount, 'bytes' => $bytes];
        }

        return [
            'folders' => $folderCount,
            'bytes' => $folderCount * self::LEGACY_FOLDER_AVG_BYTES,
        ];
    }

    protected function deleteDirectoryTree(string $dir): void
    {
        $entries = @scandir($dir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $dir.DIRECTORY_SEPARATOR.$entry;
                if (is_dir($path)) {
                    $this->deleteDirectoryTree($path);
                } else {
                    @unlink($path);
                }
            }
        }

        @rmdir($dir);
    }
}
