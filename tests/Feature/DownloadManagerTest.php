<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\DownloadItem;
use App\Models\MediaItem;
use App\Services\Downloader\Aria2Service;
use App\Services\Downloader\DownloadManagerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\Fakes\OnlineAria2Service;
use Tests\TestCase;

class DownloadManagerTest extends TestCase
{
    use RefreshDatabase;

    private string $destinationFolder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->destinationFolder = str_replace('\\', '/', sys_get_temp_dir()).'/cmh-download-manager-tests';
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->destinationFolder);

        parent::tearDown();
    }

    public function test_downloader_settings_can_be_retrieved_and_saved(): void
    {
        $getResponse = $this->getJson('/api/downloads/settings');
        $getResponse->assertStatus(200);
        $getResponse->assertJsonStructure(['settings', 'destinations']);

        $saveResponse = $this->postJson('/api/downloads/settings', [
            'movies_download_path' => 'D:/Media/CustomMovies',
            'series_download_path' => 'D:/Media/CustomSeries',
            'max_concurrent_downloads' => 4,
            'download_speed_limit_kb' => 5000,
        ]);

        $saveResponse->assertStatus(200);
        $saveResponse->assertJson([
            'success' => true,
            'settings' => [
                'movies_download_path' => 'D:/Media/CustomMovies',
                'series_download_path' => 'D:/Media/CustomSeries',
                'max_concurrent_downloads' => 4,
                'download_speed_limit_kb' => 5000,
            ],
        ]);
    }

    public function test_url_inspection_handles_direct_and_magnet(): void
    {
        // Direct stream inspect
        $directRes = $this->postJson('/api/downloads/inspect', [
            'url' => 'https://example.com/videos/Inception.2010.1080p.BluRay.mp4',
            'type' => 'direct',
        ]);
        $directRes->assertStatus(200);
        $this->assertEquals('direct', $directRes->json('download_type'));
        $this->assertStringContainsString('Inception', $directRes->json('title'));
        $this->assertEquals('movie', $directRes->json('media_type'));
        $this->assertNotEmpty($directRes->json('files'));

        // Magnet inspect
        $magnetRes = $this->postJson('/api/downloads/inspect', [
            'url' => 'magnet:?xt=urn:btih:d6b9f71c42959828e8ab66fa5a60000000000000&dn=Breaking+Bad+S01E01+720p',
            'type' => 'torrent',
        ]);
        $magnetRes->assertStatus(200);
        $this->assertEquals('torrent', $magnetRes->json('download_type'));
        $this->assertEquals('series', $magnetRes->json('media_type'));
        $this->assertNotEmpty($magnetRes->json('files'));
    }

    public function test_torrent_download_created_while_aria2_is_offline_is_parked_paused(): void
    {
        $res = $this->postJson('/api/downloads', [
            'title' => 'Oppenheimer (2023)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => 'magnet:?xt=urn:btih:abcdef1234567890abcdef1234567890abcdef12&dn=Oppenheimer.2023',
            'destination_folder' => $this->destinationFolder,
            'selected_files' => [0],
            'torrent_files' => [
                ['index' => 0, 'path' => 'Oppenheimer.2023.mkv', 'size' => 4500000000, 'is_video' => true, 'selected' => true],
                ['index' => 1, 'path' => 'Sample.mkv', 'size' => 50000000, 'is_video' => true, 'selected' => false],
            ],
            'info_hash' => 'abcdef1234567890abcdef1234567890abcdef12',
        ]);

        $res->assertStatus(200);

        $item = DownloadItem::where('title', 'Oppenheimer (2023)')->firstOrFail();
        $this->assertSame('torrent', $item->download_type);
        $this->assertEquals([0], $item->selected_files);
        $this->assertSame(4500000000, $item->total_bytes);
        $this->assertSame('paused', $item->status);
        $this->assertNull($item->aria2_gid);
        $this->assertStringContainsString('Aria2 daemon not connected', (string) $item->error_message);

        $this->postJson("/api/downloads/{$item->id}/resume")->assertOk()->assertJson(['success' => true]);
        $this->assertSame('downloading', $item->fresh()->status);

        // Without a daemon the batch must not fake progress: the item goes back to paused.
        $this->postJson('/api/downloads/process-batch')->assertOk();
        $item->refresh();
        $this->assertSame('paused', $item->status);
        $this->assertSame(0, $item->downloaded_bytes);
        $this->assertStringContainsString('Aria2 daemon not connected', (string) $item->error_message);

        $this->deleteJson("/api/downloads/{$item->id}")->assertOk();
        $this->assertDatabaseMissing('download_items', ['id' => $item->id]);
    }

    public function test_torrent_download_is_dispatched_to_aria2_and_tracks_its_progress_when_online(): void
    {
        $this->app->instance(Aria2Service::class, new OnlineAria2Service);

        $res = $this->postJson('/api/downloads', [
            'title' => 'Dune (2021)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => 'magnet:?xt=urn:btih:00000000000000000000000000000000000000aa&dn=Dune.2021',
            'destination_folder' => $this->destinationFolder,
        ]);

        $res->assertOk();
        $item = DownloadItem::findOrFail($res->json('id'));
        $this->assertSame('downloading', $item->status);
        $this->assertSame(OnlineAria2Service::GID, $item->aria2_gid);
        $this->assertNull($item->error_message);

        $this->postJson('/api/downloads/process-batch')->assertOk();
        $item->refresh();
        $this->assertSame('downloading', $item->status);
        $this->assertSame(1500000, $item->downloaded_bytes);
        $this->assertSame(6000000, $item->total_bytes);

        $this->postJson("/api/downloads/{$item->id}/pause")->assertOk()->assertJson(['success' => true]);
        $this->assertSame('paused', $item->fresh()->status);
    }

    public function test_requeueing_a_failed_torrent_while_aria2_is_offline_keeps_it_paused(): void
    {
        $hash = '99887766554433221100998877665544332211ff';
        $failed = DownloadItem::create([
            'title' => 'Arrival (2016)',
            'media_type' => 'movie',
            'source_url' => "magnet:?xt=urn:btih:{$hash}&dn=Arrival.2016",
            'download_type' => 'torrent',
            'destination_folder' => $this->destinationFolder,
            'destination_path' => "{$this->destinationFolder}/Arrival (2016).mkv",
            'info_hash' => $hash,
            'total_bytes' => 1000,
            'downloaded_bytes' => 0,
            'status' => 'failed',
            'speed_bytes_sec' => 0,
            'error_message' => 'Download failed in aria2',
        ]);

        $res = $this->postJson('/api/downloads', [
            'title' => 'Arrival (2016)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => "magnet:?xt=urn:btih:{$hash}&dn=Arrival.2016",
            'destination_folder' => $this->destinationFolder,
            'info_hash' => $hash,
        ]);

        $res->assertOk();
        $this->assertSame($failed->id, $res->json('id'));
        $failed->refresh();
        $this->assertSame('paused', $failed->status);
        $this->assertStringContainsString('Aria2 daemon not connected', (string) $failed->error_message);
    }

    public function test_creating_duplicate_download_by_info_hash_returns_existing_item(): void
    {
        $hash = '1122334455667788990011223344556677889900';

        $firstRes = $this->postJson('/api/downloads', [
            'title' => 'Interstellar (2014)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => "magnet:?xt=urn:btih:{$hash}&dn=Interstellar.2014",
            'destination_folder' => $this->destinationFolder,
            'info_hash' => $hash,
        ]);

        $firstRes->assertStatus(200);
        $firstId = $firstRes->json('id');

        // Create duplicate with same info_hash
        $secondRes = $this->postJson('/api/downloads', [
            'title' => 'Interstellar (2014)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'source_url' => "magnet:?xt=urn:btih:{$hash}&dn=Interstellar.2014",
            'destination_folder' => $this->destinationFolder,
            'info_hash' => $hash,
        ]);

        $secondRes->assertStatus(200);
        $secondId = $secondRes->json('id');

        $this->assertEquals($firstId, $secondId);
        $this->assertEquals(1, DownloadItem::where('info_hash', $hash)->count());
    }

    public function test_default_destinations_come_from_the_configured_fallback_folders(): void
    {
        config([
            'media.fallback_movies_dir' => "{$this->destinationFolder}/Movies",
            'media.fallback_series_dir' => "{$this->destinationFolder}/Series",
        ]);
        File::ensureDirectoryExists($this->destinationFolder);

        $destinations = app(DownloadManagerService::class)->getDefaultDestinations();

        $this->assertSame("{$this->destinationFolder}/Movies", $destinations['movies']);
        $this->assertSame("{$this->destinationFolder}/Series", $destinations['series']);
    }

    public function test_default_destinations_fall_back_to_the_user_videos_folder_when_the_drive_is_missing(): void
    {
        config([
            'media.fallback_movies_dir' => 'missing-drive-for-tests/Media/Movies',
            'media.fallback_series_dir' => 'missing-drive-for-tests/Media/Series',
        ]);
        $originalProfile = getenv('USERPROFILE');
        putenv('USERPROFILE=C:\\Users\\Tester');

        try {
            $destinations = app(DownloadManagerService::class)->getDefaultDestinations();
        } finally {
            putenv($originalProfile === false ? 'USERPROFILE' : "USERPROFILE={$originalProfile}");
        }

        $this->assertSame('C:/Users/Tester/Videos/Movies', $destinations['movies']);
        $this->assertSame('C:/Users/Tester/Videos/Series', $destinations['series']);
    }

    public function test_post_download_workflow_recovers_already_moved_file_and_cleans_residual_folder(): void
    {
        $sourceRoot = "{$this->destinationFolder}/Downloads/Movies";
        $sourceSubfolder = "{$sourceRoot}/Sample Movie (2026) [1080p]";
        $targetMoviesRoot = "{$this->destinationFolder}/Library/Movies";
        $canonicalDir = "{$targetMoviesRoot}/Action/Sample Movie (2026)";
        $canonicalFile = "{$canonicalDir}/Sample Movie (2026) [1080p].mp4";

        File::ensureDirectoryExists($sourceSubfolder);
        File::ensureDirectoryExists($canonicalDir);
        file_put_contents("{$sourceSubfolder}/YTS-info.txt", 'tracker txt');
        file_put_contents($canonicalFile, 'moved video payload');

        AppSetting::set('scanner_monitored_directories', json_encode([
            ['path' => $targetMoviesRoot, 'type' => 'movies'],
        ]));

        $indexedMedia = MediaItem::create([
            'title' => 'Sample Movie',
            'release_year' => 2026,
            'file_path' => $canonicalFile,
        ]);

        $scannerMock = Mockery::mock(VirtualLibraryScannerService::class);
        $scannerMock->shouldReceive('processSingleFile')
            ->once()
            ->with($canonicalFile, 'movie')
            ->andReturn($indexedMedia);
        $this->app->instance(VirtualLibraryScannerService::class, $scannerMock);

        $item = DownloadItem::create([
            'title' => 'Sample Movie (2026) [1080p]',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'destination_folder' => $sourceRoot,
            'destination_path' => "{$sourceSubfolder}/Sample.Movie.2026.1080p.mp4",
            'torrent_files' => [
                'auto_organize' => true,
                'movie_title' => 'Sample Movie',
                'release_year' => 2026,
                'genre' => 'Action',
            ],
            'total_bytes' => 19,
            'downloaded_bytes' => 19,
            'status' => 'completed',
            'workflow_stage' => 'organizing',
            'organize_status' => 'in_progress',
        ]);

        $res = $this->postJson("/api/downloads/{$item->id}/organize");
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('workflow_stage', 'ready')
            ->assertJsonPath('organize_status', 'completed')
            ->assertJsonPath('organized_path', $canonicalFile);

        $item->refresh();
        $this->assertSame('ready', $item->workflow_stage);
        $this->assertSame('completed', $item->organize_status);
        $this->assertSame($canonicalFile, $item->organized_path);
        $this->assertSame($indexedMedia->id, $item->indexed_id);
        $this->assertFalse(File::isDirectory($sourceSubfolder));
    }

    public function test_process_batch_marks_stale_stuck_organizing_downloads_as_failed(): void
    {
        $item = DownloadItem::create([
            'title' => 'Stuck Movie (2026)',
            'media_type' => 'movie',
            'download_type' => 'torrent',
            'destination_folder' => $this->destinationFolder,
            'destination_path' => "{$this->destinationFolder}/Stuck.Movie.2026.mp4",
            'total_bytes' => 1000,
            'downloaded_bytes' => 1000,
            'status' => 'completed',
            'workflow_stage' => 'organizing',
            'organize_status' => 'in_progress',
        ]);
        DownloadItem::where('id', $item->id)->update(['updated_at' => now()->subMinutes(10)]);

        $this->postJson('/api/downloads/process-batch')->assertOk();

        $item->refresh();
        $this->assertSame('failed', $item->workflow_stage);
        $this->assertSame('failed', $item->organize_status);
        $this->assertStringContainsString('interrupted', (string) $item->error_details);
    }
}
