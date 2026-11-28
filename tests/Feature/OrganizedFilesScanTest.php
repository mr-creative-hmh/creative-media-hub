<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MediaItem;
use App\Services\Scanner\OrganizedFilesScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrganizedFilesScanTest extends TestCase
{
    use RefreshDatabase;

    private string $libraryRoot;

    private string $outsideRoot;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->libraryRoot = str_replace('\\', '/', storage_path('app/test_organized_library'));
        $this->outsideRoot = str_replace('\\', '/', storage_path('app/test_organized_outside'));
        File::deleteDirectory($this->libraryRoot);
        File::deleteDirectory($this->outsideRoot);

        AppSetting::set('scanner_monitored_directories', json_encode([
            ['path' => "{$this->libraryRoot}/Movies", 'type' => 'movies'],
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->libraryRoot);
        File::deleteDirectory($this->outsideRoot);

        parent::tearDown();
    }

    private function organizedFile(string $path): string
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'organized test video '.basename($path));

        return $path;
    }

    /**
     * @param  list<string>  $destinations
     */
    private function finishOrganizerRun(array $destinations, string $mode = 'move'): void
    {
        Cache::put('organizer_execution_state', [
            'is_active' => false,
            'is_completed' => true,
            'mode' => $mode,
            'completed_items' => array_map(fn (string $destination): array => [
                'source' => 'D:/Downloads/'.basename($destination),
                'destination' => $destination,
                'title' => basename($destination),
            ], $destinations),
        ]);
    }

    public function test_it_scans_only_new_files_in_organized_folders_inside_the_library(): void
    {
        $newMovie = $this->organizedFile("{$this->libraryRoot}/Movies/Dune (2021)/Dune (2021).mkv");
        $knownMovie = $this->organizedFile("{$this->libraryRoot}/Movies/Arrival (2016)/Arrival (2016).mkv");
        $outside = $this->organizedFile("{$this->outsideRoot}/Heat (1995)/Heat (1995).mkv");
        MediaItem::create(['title' => 'Arrival', 'file_path' => $knownMovie]);
        $this->finishOrganizerRun([$newMovie, $knownMovie, $outside]);

        $response = $this->postJson(route('api.organizer.execute-scan-organized'));

        $response->assertOk()
            ->assertJsonPath('init.total_files', 1)
            ->assertJsonPath('skipped_outside_library', 1)
            ->assertJsonCount(2, 'folders');
        $this->assertSame([$newMovie], array_column($response->json('status.queue'), 'path'));
    }

    public function test_unattended_runs_index_the_organized_files_to_completion(): void
    {
        $newMovie = $this->organizedFile("{$this->libraryRoot}/Movies/Dune (2021)/Dune (2021).mkv");
        $this->finishOrganizerRun([$newMovie]);

        $result = app(OrganizedFilesScanService::class)->scanSynchronously();

        $this->assertSame(['scanned_folders' => 1, 'indexed' => 1], $result);
        $this->assertTrue(MediaItem::where('file_path', $newMovie)->exists());
    }

    public function test_it_refuses_while_a_library_scan_is_running(): void
    {
        $this->finishOrganizerRun([$this->organizedFile("{$this->libraryRoot}/Movies/Dune (2021)/Dune (2021).mkv")]);
        Cache::put('virtual_scanner_job_status', ['status' => 'scanning', 'queue' => ['x']]);

        $this->postJson(route('api.organizer.execute-scan-organized'))->assertConflict();
    }

    public function test_it_reports_when_there_is_nothing_to_scan(): void
    {
        $this->postJson(route('api.organizer.execute-scan-organized'))->assertUnprocessable();
    }
}
