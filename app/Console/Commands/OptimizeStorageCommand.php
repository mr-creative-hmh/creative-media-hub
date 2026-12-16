<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Storage\StorageMaintenanceService;
use Illuminate\Console\Command;

class OptimizeStorageCommand extends Command
{
    protected $signature = 'media:optimize-storage
                            {--keep-legacy-previews : Keep legacy storage/app/seek-previews frame folders}
                            {--vacuum : Run full SQLite VACUUM on database.sqlite}
                            {--no-logs : Skip pruning old log files}';

    protected $description = 'Prune expired caches/sessions, reclaim legacy seek preview JPEGs, trim logs, and compact SQLite databases';

    public function handle(StorageMaintenanceService $maintenance): int
    {
        $cleanLegacy = ! (bool) $this->option('keep-legacy-previews');
        $vacuumFull = (bool) $this->option('vacuum');
        $pruneLogs = ! (bool) $this->option('no-logs');

        $this->info('Optimizing Media Hub databases and runtime caches...');

        $result = $maintenance->optimize($cleanLegacy, $vacuumFull, $pruneLogs);
        $health = $result['storage_health'];

        $this->line("Freed storage: {$result['freed_formatted']}");
        $this->line("Expired cache rows purged: {$result['expired_cache_deleted']}");
        $this->line("Expired sessions purged: {$result['expired_sessions_deleted']}");
        $this->line("Legacy seek-preview folders removed: {$result['legacy_folders_deleted']}");
        $this->line("LRU-pruned seek sprites: {$result['sprites_deleted']}");
        $this->line("Poison subtitle cache files deleted: {$result['poison_subtitles_deleted']}");
        $this->line("Old/oversized logs cleaned: {$result['logs_deleted']}");
        $this->line("Primary DB: {$health['database_formatted']} | Cache DB: {$health['cache_db_formatted']} | Sprites: {$health['seek_sprites_formatted']}");

        return self::SUCCESS;
    }
}
