<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Services\Database\DatabaseBackupService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Migrates the in-memory database directly instead of using RefreshDatabase: SQLite forbids VACUUM INTO
 * and ATTACH inside the transaction that RefreshDatabase wraps each test in.
 */
class SqliteSnapshotBackupTest extends TestCase
{
    private string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->backupDir = str_replace('\\', '/', sys_get_temp_dir().'/cmh_sqlite_backup_'.uniqid('', true));
        File::ensureDirectoryExists($this->backupDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->backupDir);

        parent::tearDown();
    }

    public function test_full_sqlite_restore_brings_back_snapshot_rows_and_keeps_safety_backups(): void
    {
        $service = new DatabaseBackupService($this->backupDir);
        MediaItem::create(['title' => 'Kept', 'file_path' => 'C:/test/kept.mkv']);

        $snapshot = $service->createLocalBackup('snapshot', 'sqlite');

        MediaItem::query()->delete();
        MediaItem::create(['title' => 'Added After Snapshot', 'file_path' => 'C:/test/after.mkv']);

        $this->travelTo(now()->addSecond());
        $service->restoreFromFile($snapshot['files']['sqlite']['path']);
        $this->travelTo(now()->addSeconds(2));
        $service->restoreFromFile($snapshot['files']['sqlite']['path']);

        $this->assertSame(['Kept'], MediaItem::pluck('title')->all());
        $this->assertCount(2, glob($this->backupDir.'/auto_pre_restore_safety_backup_*.sqlite'));
    }
}
