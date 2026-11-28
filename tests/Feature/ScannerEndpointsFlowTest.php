<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MediaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The browser-driven library scan: start over the monitored folders, then poll batches until done,
 * with pause and cancel honoured between batches.
 */
class ScannerEndpointsFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $libraryDir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        // The scanner's minimum-size filter is relaxed for paths containing "test".
        $this->libraryDir = str_replace('\\', '/', storage_path('app/test_scanner_endpoints_'.uniqid()));
        File::makeDirectory($this->libraryDir, 0755, true);
        File::put($this->libraryDir.'/Inception.2010.1080p.mkv', 'test video');
        File::put($this->libraryDir.'/Interstellar.2014.1080p.mkv', 'test video');

        AppSetting::set('scanner_monitored_directories', json_encode([
            ['path' => $this->libraryDir, 'type' => 'movies'],
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->libraryDir);

        parent::tearDown();
    }

    public function test_a_scan_of_the_monitored_folders_runs_to_completion_through_batches(): void
    {
        $this->postJson(route('api.scanner.start'))
            ->assertOk()
            ->assertJsonPath('init.total_files', 2);

        $guard = 0;
        do {
            $batch = $this->postJson(route('api.scanner.process-batch'), ['batch_size' => 1])->assertOk();
            $this->assertLessThan(20, ++$guard, 'The scan did not finish.');
        } while ($batch->json('has_more'));

        $this->assertSame(2, MediaItem::count());
        $this->getJson(route('api.scanner.status'))
            ->assertOk()
            ->assertJsonPath('status', 'completed');
    }

    public function test_a_paused_scan_indexes_nothing_until_resumed(): void
    {
        $this->postJson(route('api.scanner.start'))->assertOk();
        $this->postJson(route('api.scanner.pause'))->assertOk()->assertJsonPath('status.status', 'paused');

        $this->postJson(route('api.scanner.process-batch'))->assertOk();
        $this->assertSame(0, MediaItem::count());

        $this->postJson(route('api.scanner.resume'))->assertOk();
        $this->postJson(route('api.scanner.process-batch'), ['batch_size' => 10])->assertOk();
        $this->assertSame(2, MediaItem::count());
    }

    public function test_a_cancelled_scan_stops_indexing(): void
    {
        $this->postJson(route('api.scanner.start'))->assertOk();
        $this->postJson(route('api.scanner.cancel'))->assertOk()->assertJsonPath('status.status', 'cancelled');

        $this->postJson(route('api.scanner.process-batch'), ['batch_size' => 10])
            ->assertOk()
            ->assertJsonPath('has_more', false);
        $this->assertSame(0, MediaItem::count());
    }

    public function test_viewers_cannot_drive_the_scanner(): void
    {
        $this->actingAsUser();

        $this->postJson(route('api.scanner.start'))->assertForbidden();
        $this->postJson(route('api.scanner.process-batch'))->assertForbidden();
    }
}
