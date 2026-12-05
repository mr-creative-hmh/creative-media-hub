<?php

namespace Tests\Feature;

use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BatchProcessingLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_batch_is_skipped_while_another_batch_holds_the_lock(): void
    {
        $state = ['is_active' => true, 'queue' => [['source' => 'C:/in/a.mkv']], 'processed_count' => 0];
        Cache::put('organizer_execution_state', $state);
        $lock = Cache::lock('organizer_execution_state:batch_lock', 60);
        $lock->get();

        $result = app(PhysicalOrganizerService::class)->processNextBatch();

        $this->assertTrue($result['busy']);
        $this->assertTrue($result['has_more']);
        $this->assertSame($state, Cache::get('organizer_execution_state'));

        $lock->release();
    }

    public function test_scanner_batch_is_skipped_while_another_batch_holds_the_lock(): void
    {
        $state = ['status' => 'scanning', 'queue' => ['C:/in/a.mkv'], 'processed_files' => 0, 'total_files' => 1];
        Cache::put('virtual_scanner_job_status', $state);
        $lock = Cache::lock('virtual_scanner_job_status:batch_lock', 60);
        $lock->get();

        $result = app(VirtualLibraryScannerService::class)->processNextBatch();

        $this->assertTrue($result['busy']);
        $this->assertSame($state, Cache::get('virtual_scanner_job_status'));

        $lock->release();
    }
}
