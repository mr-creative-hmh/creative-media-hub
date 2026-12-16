<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Organizer\OrganizerRunHistoryService;
use App\Services\Organizer\PhysicalOrganizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrganizerConflictAndUndoTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_conflict_undo_'.uniqid();
        File::ensureDirectoryExists($this->sandbox.'/downloads');
        File::ensureDirectoryExists($this->sandbox.'/library');

        $this->app->instance(
            OfflineCatalogService::class,
            new OfflineCatalogService($this->sandbox.'/offline_catalog.sqlite')
        );
        $this->app->instance(
            OrganizerRunHistoryService::class,
            new OrganizerRunHistoryService($this->sandbox.'/runs')
        );
    }

    protected function tearDown(): void
    {
        app(OfflineCatalogService::class)->close();
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_conflict_strategies_skip_rename_overwrite_and_keep_higher_quality_work_deterministically(): void
    {
        $organizer = app(PhysicalOrganizerService::class);
        $destFile = $this->sandbox.'/library/Movies/Action/Gladiator (2000)/Gladiator (2000) [1080p].mkv';
        File::ensureDirectoryExists(dirname($destFile));

        // 1. SKIP keeps destination untouched and leaves source intact
        File::put($destFile, 'EXISTING_DEST');
        $srcSkip = $this->sandbox.'/downloads/Gladiator.2000.1080p.skip.mkv';
        File::put($srcSkip, 'NEW_SOURCE');

        $resSkip = $organizer->execute([[
            'source_path' => $srcSkip,
            'destination_path' => $destFile,
            'filename' => basename($srcSkip),
            'clean_title' => 'Gladiator',
            'selected' => true,
            'status' => 'collision_exists',
        ]], 'move', true, 'skip');

        $this->assertSame(1, $resSkip['skipped']);
        $this->assertSame('EXISTING_DEST', File::get($destFile));
        $this->assertFileExists($srcSkip);

        // 2. OVERWRITE safely replaces destination
        $srcOverwrite = $this->sandbox.'/downloads/Gladiator.2000.1080p.overwrite.mkv';
        File::put($srcOverwrite, 'OVERWRITTEN_SOURCE');

        $organizer->execute([[
            'source_path' => $srcOverwrite,
            'destination_path' => $destFile,
            'filename' => basename($srcOverwrite),
            'clean_title' => 'Gladiator',
            'selected' => true,
            'status' => 'collision_exists',
        ]], 'move', true, 'overwrite');

        $this->assertSame('OVERWRITTEN_SOURCE', File::get($destFile));
        $this->assertFileDoesNotExist($srcOverwrite);

        // 3. KEEP_HIGHER_QUALITY replaces lower-ranked destination when 2160p arrives, skips 720p arrival
        $src4k = $this->sandbox.'/downloads/Gladiator.2000.2160p.4K.mkv';
        File::put($src4k, 'ULTRA_4K_SOURCE');

        $organizer->execute([[
            'source_path' => $src4k,
            'destination_path' => $destFile,
            'filename' => basename($src4k),
            'clean_title' => 'Gladiator',
            'selected' => true,
            'status' => 'collision_exists',
        ]], 'move', true, 'keep_higher_quality');

        $this->assertSame('ULTRA_4K_SOURCE', File::get($destFile));

        // Now try moving a 720p file to a [4K] existing destination -> must be skipped
        $dest4k = $this->sandbox.'/library/Movies/Action/Gladiator (2000)/Gladiator (2000) [2160p].mkv';
        File::put($dest4k, 'EXISTING_4K');
        $src720p = $this->sandbox.'/downloads/Gladiator.2000.720p.mkv';
        File::put($src720p, 'LOW_720P');

        $resKeep = $organizer->execute([[
            'source_path' => $src720p,
            'destination_path' => $dest4k,
            'filename' => basename($src720p),
            'clean_title' => 'Gladiator',
            'selected' => true,
            'status' => 'collision_exists',
        ]], 'move', true, 'keep_higher_quality');

        $this->assertSame(1, $resKeep['skipped']);
        $this->assertSame('EXISTING_4K', File::get($dest4k));
        $this->assertFileExists($src720p);
    }

    public function test_run_history_and_one_click_undo_reverse_files_subtitles_and_series_folder_evolution(): void
    {
        $libRoot = $this->sandbox.'/library';
        $oldSeriesFolder = $libRoot.'/TV Shows/Halo (2022)';
        File::ensureDirectoryExists($oldSeriesFolder.'/Season 01');
        $oldEp = $oldSeriesFolder.'/Season 01/Halo - S01E01.mkv';
        File::put($oldEp, 's1e1');

        $series = Series::create([
            'title' => 'Halo',
            'release_year' => 2022,
            'folder_path' => $oldSeriesFolder,
        ]);
        $s1 = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $s1->id,
            'episode_number' => 1,
            'title' => 'Contact',
            'file_path' => $oldEp,
        ]);

        // Also include an owned movie move + companion subtitle in the same run
        $srcMovieDir = $this->sandbox.'/downloads/Gladiator_Pack';
        File::ensureDirectoryExists($srcMovieDir);
        $srcMovie = $srcMovieDir.'/Gladiator.2000.1080p.mkv';
        $srcSub = $srcMovieDir.'/Gladiator.2000.1080p.ar.srt';
        File::put($srcMovie, 'gladiator-video');
        File::put($srcSub, 'gladiator-sub');

        $movie = MediaItem::create([
            'title' => 'Gladiator',
            'release_year' => 2000,
            'file_path' => $srcMovie,
        ]);
        $sub = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'srt',
            'file_path' => $srcSub,
            'is_embedded' => false,
        ]);

        $srcS2 = $this->sandbox.'/downloads/Halo.2024.S02E01.1080p.mkv';
        File::put($srcS2, 's2e1');

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => $srcS2, 'omit_episode_title' => true],
            [
                'path' => $srcMovie,
                'genres' => ['Action'],
                'subtitles' => [['path' => $srcSub, 'language' => 'ar']],
            ],
        ], $libRoot);

        $this->postJson(route('api.organizer.execute'), [
            'plan' => $plan,
            'mode' => 'move',
            'conflict_strategy' => 'rename',
        ])->assertOk()->assertJsonPath('success', true);

        $historyResp = $this->getJson(route('api.organizer.history'))
            ->assertOk()
            ->assertJsonPath('success', true);

        $runs = $historyResp->json('runs');
        $this->assertCount(1, $runs);
        $runId = $runs[0]['run_id'];
        $this->assertSame(1, $runs[0]['folder_migrations_count']);
        $this->assertSame(2, $runs[0]['items_count']);

        // Execute 1-click Undo
        $this->postJson(route('api.organizer.runs.undo', ['runId' => $runId]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('restored_files', 2)
            ->assertJsonPath('restored_subtitles', 1)
            ->assertJsonPath('restored_folders', 1);

        // Files, subtitles, and series folder are all restored cleanly
        $this->assertFileExists($srcS2);
        $this->assertFileExists($srcMovie);
        $this->assertFileExists($srcSub);
        $this->assertDirectoryExists($oldSeriesFolder);
        $this->assertDirectoryDoesNotExist($libRoot.'/TV Shows/Halo (2022 - 2024)');
        $this->assertSame($srcMovie, $movie->fresh()->file_path);
        $this->assertSame($srcSub, $sub->fresh()->file_path);
        $this->assertSame($oldSeriesFolder, $series->fresh()->folder_path);
        $this->assertSame($oldEp, $ep1->fresh()->file_path);

        // Repeating undo returns 422
        $this->postJson(route('api.organizer.runs.undo', ['runId' => $runId]))
            ->assertStatus(422);
    }
}
