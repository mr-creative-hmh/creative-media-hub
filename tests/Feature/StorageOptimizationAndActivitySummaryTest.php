<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\DownloadItem;
use App\Models\User;
use App\Services\Storage\StorageMaintenanceService;
use App\Support\CacheDatabaseBootstrapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorageOptimizationAndActivitySummaryTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_perf_'.uniqid());
        File::makeDirectory($this->sandbox, 0755, true);
        $this->app->useStoragePath($this->sandbox.'/storage');
    }

    protected function tearDown(): void
    {
        CacheDatabaseBootstrapper::reset();
        DB::purge('sqlite_cache_test');
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_cache_database_bootstrapper_creates_ephemeral_tables_idempotently(): void
    {
        $cacheDbPath = $this->sandbox.'/cache_isolated.sqlite';

        Config::set('database.connections.sqlite_cache_test', [
            'driver' => 'sqlite',
            'database' => $cacheDbPath,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);

        CacheDatabaseBootstrapper::ensureReady('sqlite_cache_test');
        CacheDatabaseBootstrapper::ensureReady('sqlite_cache_test');

        $this->assertFileExists($cacheDbPath);

        $schema = Schema::connection('sqlite_cache_test');
        $this->assertTrue($schema->hasTable('cache'));
        $this->assertTrue($schema->hasTable('cache_locks'));
        $this->assertTrue($schema->hasTable('sessions'));
        $this->assertTrue($schema->hasTable('jobs'));
        $this->assertTrue($schema->hasTable('job_batches'));
        $this->assertTrue($schema->hasTable('failed_jobs'));
    }

    public function test_app_setting_get_batch_loads_and_invalidates_on_set(): void
    {
        AppSetting::set('tmdb_api_key', 'first-key');
        AppSetting::set('default_language', 'ar');
        AppSetting::flushMemo();

        DB::enableQueryLog();
        $first = AppSetting::get('tmdb_api_key');
        $second = AppSetting::get('default_language');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('first-key', $first);
        $this->assertSame('ar', $second);
        $this->assertCount(1, $queries);

        AppSetting::set('tmdb_api_key', 'updated-key');
        $this->assertSame('updated-key', AppSetting::get('tmdb_api_key'));
    }

    public function test_optimize_storage_endpoint_cleans_legacy_previews_poison_subtitles_and_old_logs(): void
    {
        $legacyDir = $this->sandbox.'/storage/app/seek-previews/abc123';
        $subCacheDir = $this->sandbox.'/storage/app/subtitles/cache';
        $logsDir = $this->sandbox.'/storage/logs';

        File::makeDirectory($legacyDir, 0755, true);
        File::makeDirectory($subCacheDir, 0755, true);
        File::makeDirectory($logsDir, 0755, true);

        file_put_contents($legacyDir.'/0.jpg', str_repeat('x', 2048));
        file_put_contents($subCacheDir.'/poison.vtt', "WEBVTT\n\n");
        file_put_contents($subCacheDir.'/valid.vtt', "WEBVTT\n\n00:00:01.000 --> 00:00:04.000\nValid line\n");
        $oldLog = $logsDir.'/laravel-2020-01-01.log';
        file_put_contents($oldLog, 'stale log entry');
        touch($oldLog, time() - (30 * 86400));

        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->postJson('/api/settings/optimize-storage', [
            'clean_legacy_previews' => true,
            'vacuum_full' => false,
            'prune_logs' => true,
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'legacy_folders_deleted' => 1,
            ]);

        $this->assertDirectoryDoesNotExist($legacyDir);
        $this->assertFileDoesNotExist($subCacheDir.'/poison.vtt');
        $this->assertFileExists($subCacheDir.'/valid.vtt');
        $this->assertFileDoesNotExist($oldLog);
    }

    public function test_health_stats_reports_all_managed_storage_sections(): void
    {
        $health = app(StorageMaintenanceService::class)->healthStats();

        $this->assertArrayHasKey('database_formatted', $health);
        $this->assertArrayHasKey('cache_db_formatted', $health);
        $this->assertArrayHasKey('seek_sprites_formatted', $health);
        $this->assertArrayHasKey('legacy_previews_folders', $health);
        $this->assertArrayHasKey('subtitles_cache_count', $health);
        $this->assertArrayHasKey('logs_count', $health);
    }

    public function test_activity_summary_returns_consolidated_payload_for_admin_and_forbids_non_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);

        DownloadItem::create([
            'title' => 'Sample Movie Release',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => 'magnet:?xt=urn:btih:123456',
            'status' => 'queued',
            'total_bytes' => 1024,
            'downloaded_bytes' => 0,
            'speed_bytes_sec' => 0,
        ]);

        $this->actingAs($viewer)
            ->getJson('/api/activity/summary')
            ->assertForbidden();

        $response = $this->actingAs($admin)->getJson('/api/activity/summary');

        $response->assertOk()
            ->assertJsonStructure([
                'scanner' => ['status', 'total_files', 'processed_files'],
                'organizer' => ['is_active', 'is_completed'],
                'downloads' => [['id', 'title', 'status']],
                'segments' => ['checked_seasons', 'total_seasons', 'running', 'status', 'run'],
            ]);
    }
}
