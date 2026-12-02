<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use App\Services\Database\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_health_report_flags_missing_files_failed_jobs_and_old_backups(): void
    {
        $this->app->instance(DatabaseBackupService::class, new class extends DatabaseBackupService
        {
            public function __construct() {}

            public function listLocalBackups(): array
            {
                return [['created_timestamp' => now()->subDays(10)->getTimestamp()]];
            }
        });

        $existing = tempnam(sys_get_temp_dir(), 'cmh');
        MediaItem::create(['title' => 'Here', 'file_path' => $existing]);
        MediaItem::create(['title' => 'Gone', 'file_path' => 'Z:/nowhere/gone.mkv']);
        DB::table('failed_jobs')->insert([
            'uuid' => 'abc', 'connection' => 'sync', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'boom', 'failed_at' => now(),
        ]);

        $this->get(route('analytics.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->missing('health')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('health.missing_files.count', 1)
                    ->where('health.missing_files.examples.0', 'Z:/nowhere/gone.mkv')
                    ->where('health.failed_jobs.count', 1)
                    ->where('health.backup.age_days', 10)
                    ->where('health.backup.status', 'warning')
                    ->where('health.worker.status', 'ok')));

        @unlink($existing);
    }

    public function test_only_admins_can_see_the_health_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('analytics.index'))
            ->assertRedirect();
    }
}
