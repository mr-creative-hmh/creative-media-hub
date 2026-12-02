<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MediaItem;
use App\Services\Jobs\BackgroundJobsWorker;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use App\Support\BackgroundArtisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The background worker drives library jobs without a browser tab, and the app starts it when
 * there is work.
 */
class BackgroundJobsWorkerTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    /** @var list<string> commands the app tried to start */
    private array $started = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        // "test" in the path relaxes the scanner's minimum file size.
        $this->sandbox = str_replace('\\', '/', storage_path('app/test_jobs_worker_'.uniqid()));
        File::makeDirectory($this->sandbox.'/library', 0755, true);

        $started = &$this->started;
        $this->app->instance(BackgroundArtisan::class, new class($started) extends BackgroundArtisan
        {
            /** @param list<string> $started */
            public function __construct(private array &$started) {}

            public function run(string $command, array $options = []): bool
            {
                $this->started[] = $command;

                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_worker_finishes_a_library_scan_with_no_browser_involved(): void
    {
        File::put($this->sandbox.'/library/Inception.2010.1080p.mkv', 'test video');
        File::put($this->sandbox.'/library/Interstellar.2014.1080p.mkv', 'test video');
        app(VirtualLibraryScannerService::class)->initScan([['path' => $this->sandbox.'/library', 'type' => 'movies']]);

        $this->runWorkerUntilIdle();

        $this->assertSame(2, MediaItem::count());
        $this->assertSame('completed', app(VirtualLibraryScannerService::class)->getScanStatus()['status']);
    }

    public function test_worker_finishes_moving_organizer_files(): void
    {
        $source = $this->sandbox.'/downloads/Arrival.2016.mkv';
        $destination = $this->sandbox.'/library/Movies/Arrival (2016)/Arrival (2016).mkv';
        File::makeDirectory(dirname($source), 0755, true);
        File::put($source, 'video');

        app(PhysicalOrganizerService::class)->initExecution([[
            'selected' => true,
            'status' => 'ready',
            'source_path' => $source,
            'destination_path' => $destination,
            'filename' => 'Arrival.2016.mkv',
            'size_bytes' => 5,
        ]], 'move', false);

        $this->runWorkerUntilIdle();

        $this->assertFileExists($destination);
        $this->assertFileDoesNotExist($source);
    }

    public function test_paused_jobs_are_left_alone(): void
    {
        File::put($this->sandbox.'/library/Inception.2010.1080p.mkv', 'test video');
        $scanner = app(VirtualLibraryScannerService::class);
        $scanner->initScan([['path' => $this->sandbox.'/library', 'type' => 'movies']]);
        $scanner->pauseScan();

        $this->assertSame([], app(BackgroundJobsWorker::class)->tick());
        $this->assertSame(0, MediaItem::count());
    }

    public function test_job_endpoints_start_the_worker_once_when_there_is_work(): void
    {
        config(['media.background_worker' => true]);
        File::put($this->sandbox.'/library/Inception.2010.1080p.mkv', 'test video');
        app(VirtualLibraryScannerService::class)->initScan([['path' => $this->sandbox.'/library', 'type' => 'movies']]);

        $this->getJson(route('api.scanner.status'))->assertOk();
        $this->getJson(route('api.scanner.status'))->assertOk();

        $this->assertSame(['jobs:work'], $this->started);
    }

    public function test_worker_is_not_started_without_work_or_while_it_is_alive(): void
    {
        config(['media.background_worker' => true]);

        $this->getJson(route('api.scanner.status'))->assertOk();
        $this->assertSame([], $this->started, 'Nothing to do: no worker.');

        AppSetting::set('organizer_watcher_enabled', '1');
        app(BackgroundJobsWorker::class)->heartbeat();
        $this->getJson(route('api.scanner.status'))->assertOk();
        $this->assertSame([], $this->started, 'A live worker is not started twice.');
    }

    public function test_worker_can_be_turned_off(): void
    {
        config(['media.background_worker' => false]);
        AppSetting::set('organizer_watcher_enabled', '1');

        $this->getJson(route('api.scanner.status'))->assertOk();

        $this->assertSame([], $this->started);
    }

    public function test_jobs_work_command_drives_jobs_and_clears_its_heartbeat(): void
    {
        File::put($this->sandbox.'/library/Inception.2010.1080p.mkv', 'test video');
        app(VirtualLibraryScannerService::class)->initScan([['path' => $this->sandbox.'/library', 'type' => 'movies']]);

        $this->artisan('jobs:work', ['--max-seconds' => 1])->assertSuccessful();

        $this->assertSame(1, MediaItem::count());
        $this->assertNull(Cache::get(BackgroundJobsWorker::HEARTBEAT_KEY));
    }

    private function runWorkerUntilIdle(): void
    {
        $worker = app(BackgroundJobsWorker::class);
        for ($i = 0; $i < 50 && $worker->activeJobs() !== []; $i++) {
            $worker->tick();
        }

        $this->assertSame([], $worker->activeJobs(), 'The worker did not finish the jobs.');
    }
}
