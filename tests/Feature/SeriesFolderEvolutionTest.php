<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Organizer\OrganizerRunHistoryService;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SeriesFolderEvolutionTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_series_evo_'.uniqid();
        File::ensureDirectoryExists($this->sandbox.'/library/Movies');
        File::ensureDirectoryExists($this->sandbox.'/library/TV Shows');
        File::ensureDirectoryExists($this->sandbox.'/downloads');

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

    public function test_series_year_range_evolution_renames_existing_folder_and_relinks_old_seasons_and_subtitles(): void
    {
        $libRoot = $this->sandbox.'/library';
        $oldSeriesFolder = $libRoot.'/TV Shows/Reacher (2022)';
        $s1Dir = $oldSeriesFolder.'/Season 01';
        File::ensureDirectoryExists($s1Dir);

        $s1EpPath = $s1Dir.'/Reacher - S01E01 [1080p].mkv';
        $s1SubPath = $s1Dir.'/Reacher - S01E01 [1080p].ar.srt';
        File::put($s1EpPath, 'season1-video');
        File::put($s1SubPath, 'season1-sub');

        $series = Series::create([
            'title' => 'Reacher',
            'release_year' => 2022,
            'end_year' => null,
            'folder_path' => $oldSeriesFolder,
        ]);
        $season1 = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
            'title' => 'Season 1',
        ]);
        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season1->id,
            'episode_number' => 1,
            'title' => 'Welcome to Margrave',
            'file_path' => $s1EpPath,
        ]);
        $extSub = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep1->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'srt',
            'file_path' => $s1SubPath,
            'is_embedded' => false,
        ]);
        $embSub = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep1->id,
            'language' => 'en',
            'language_name' => 'English',
            'format' => 'srt',
            'file_path' => "embedded:0:{$s1EpPath}",
            'is_embedded' => true,
        ]);

        // New Season 2 download arriving with year 2024
        $downloadS2 = $this->sandbox.'/downloads/Reacher.2024.S02E01.1080p.mkv';
        File::put($downloadS2, 'season2-video');

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => $downloadS2, 'omit_episode_title' => true],
        ], $libRoot);

        $this->assertCount(1, $plan);
        $newSeriesFolder = $libRoot.'/TV Shows/Reacher (2022 - 2024)';
        $this->assertStringStartsWith($newSeriesFolder.'/Season 02/', $plan[0]['destination_path']);
        $this->assertNotNull($plan[0]['series_folder_migration']);
        $this->assertSame($oldSeriesFolder, $plan[0]['series_folder_migration']['old_folder']);
        $this->assertSame($newSeriesFolder, $plan[0]['series_folder_migration']['new_folder']);
        $this->assertSame(1, $plan[0]['series_folder_migration']['affected_episodes_count']);
        $this->assertSame(2, $plan[0]['series_folder_migration']['affected_subtitles_count']);

        $result = $organizer->execute($plan, 'move', true, 'rename');
        $this->assertTrue($result['success']);

        // Old folder must be evolved (renamed), zero duplicate folder left behind
        $this->assertDirectoryDoesNotExist($oldSeriesFolder);
        $this->assertDirectoryExists($newSeriesFolder);
        $this->assertFileExists($newSeriesFolder.'/Season 01/Reacher - S01E01 [1080p].mkv');
        $this->assertFileExists($newSeriesFolder.'/Season 01/Reacher - S01E01 [1080p].ar.srt');
        $this->assertFileExists($plan[0]['destination_path']);

        // Database paths for Series, old Season 1 Episode, and all Subtitles must be relinked cleanly
        $series->refresh();
        $ep1->refresh();
        $extSub->refresh();
        $embSub->refresh();

        $this->assertSame($newSeriesFolder, $series->folder_path);
        $this->assertSame(2024, $series->end_year);
        $this->assertSame($newSeriesFolder.'/Season 01/Reacher - S01E01 [1080p].mkv', $ep1->file_path);
        $this->assertSame($newSeriesFolder.'/Season 01/Reacher - S01E01 [1080p].ar.srt', $extSub->file_path);
        $this->assertSame("embedded:0:{$newSeriesFolder}/Season 01/Reacher - S01E01 [1080p].mkv", $embSub->file_path);
    }

    public function test_virtual_library_scanner_advances_end_year_and_self_heals_old_episodes_after_folder_rename(): void
    {
        $libRoot = $this->sandbox.'/library';
        $oldFolder = $libRoot.'/TV Shows/Fallout (2024)';
        $newFolder = $libRoot.'/TV Shows/Fallout (2024 - 2026)';
        File::ensureDirectoryExists($newFolder.'/Season 01');
        File::ensureDirectoryExists($newFolder.'/Season 02');
        File::put($newFolder.'/Season 01/Fallout - S01E01.mkv', 'ep1');
        $s2Path = $newFolder.'/Season 02/Fallout - S02E01.mkv';
        File::put($s2Path, 'ep2');

        $series = Series::create([
            'title' => 'Fallout',
            'release_year' => 2024,
            'end_year' => 2025,
            'folder_path' => $oldFolder,
        ]);
        $season1 = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season1->id,
            'episode_number' => 1,
            'title' => 'The End',
            'file_path' => $oldFolder.'/Season 01/Fallout - S01E01.mkv',
        ]);
        $emb = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep1->id,
            'language' => 'en',
            'language_name' => 'English',
            'format' => 'srt',
            'file_path' => "embedded:0:{$oldFolder}/Season 01/Fallout - S01E01.mkv",
            'is_embedded' => true,
        ]);

        /** @var VirtualLibraryScannerService $scanner */
        $scanner = app(VirtualLibraryScannerService::class);
        $method = new \ReflectionMethod($scanner, 'indexSeriesEpisode');
        $method->setAccessible(true);

        $method->invoke($scanner, [
            'path' => $s2Path,
            'size_bytes' => 500,
            'extension' => 'mkv',
            'local_poster' => null,
            'local_backdrop' => null,
        ], [
            'series_title' => 'Fallout',
            'season' => 2,
            'episode' => 1,
            'episode_title' => 'Season 2 Premiere',
            'year' => 2024,
            'end_year' => 2026,
            'resolution' => '1080p',
            'codec' => 'HEVC',
        ]);

        $series->refresh();
        $ep1->refresh();
        $emb->refresh();

        $this->assertSame($newFolder, $series->folder_path);
        $this->assertSame(2026, $series->end_year);
        $this->assertSame($newFolder.'/Season 01/Fallout - S01E01.mkv', $ep1->file_path);
        $this->assertSame("embedded:0:{$newFolder}/Season 01/Fallout - S01E01.mkv", $emb->file_path);
    }

    public function test_unified_library_audit_detects_misclassified_movies_and_merges_split_series_folders(): void
    {
        $libRoot = $this->sandbox.'/library';

        // 1. Misclassified movie inside Movies/Action instead of Thriller
        $moviePath = $libRoot.'/Movies/Action/A Simple Favor (2018)/A Simple Favor (2018) [1080p].mkv';
        File::ensureDirectoryExists(dirname($moviePath));
        File::put($moviePath, 'movie');

        $thriller = Genre::create(['name_en' => 'Thriller', 'name_ar' => 'إثارة', 'slug' => 'thriller']);
        $comedy = Genre::create(['name_en' => 'Comedy', 'name_ar' => 'كوميديا', 'slug' => 'comedy']);
        $movie = MediaItem::create([
            'title' => 'A Simple Favor',
            'release_year' => 2018,
            'file_path' => $moviePath,
            'resolution' => '1080p',
        ]);
        $movie->genres()->attach([$thriller->id, $comedy->id]);

        // 2. Already-split Series folders on disk
        $legacyDir = $libRoot.'/TV Shows/Severance (2022)';
        $targetDir = $libRoot.'/TV Shows/Severance (2022 - 2025)';
        File::ensureDirectoryExists($legacyDir.'/Season 01');
        File::ensureDirectoryExists($targetDir.'/Season 02');
        File::put($legacyDir.'/Season 01/Severance - S01E01.mkv', 's1e1');
        File::put($targetDir.'/Season 02/Severance - S02E01.mkv', 's2e1');

        $series = Series::create([
            'title' => 'Severance',
            'release_year' => 2022,
            'end_year' => 2025,
            'folder_path' => $targetDir,
        ]);
        $s1 = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $s1->id,
            'episode_number' => 1,
            'title' => 'Good News About Hell',
            'file_path' => $legacyDir.'/Season 01/Severance - S01E01.mkv',
        ]);

        $auditResp = $this->getJson(route('api.organizer.audit-library', ['library_root' => $libRoot]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.misclassified_movies_count', 1)
            ->assertJsonPath('summary.split_series_count', 1)
            ->assertJsonPath('misclassified_movies.0.recommended_genre', 'Thriller');

        $splitGroups = $auditResp->json('split_series_folders');
        $this->assertCount(1, $splitGroups);

        $this->postJson(route('api.organizer.audit-library.merge-series'), [
            'library_root' => $libRoot,
            'groups' => $splitGroups,
        ])->assertOk()
            ->assertJsonPath('merged_count', 1);

        $this->assertDirectoryDoesNotExist($legacyDir);
        $this->assertFileExists($targetDir.'/Season 01/Severance - S01E01.mkv');
        $this->assertSame($targetDir.'/Season 01/Severance - S01E01.mkv', $ep1->fresh()->file_path);

        // Verify Artisan audit command exits cleanly too
        $this->artisan('organizer:audit-library', ['--root' => $libRoot])
            ->assertExitCode(0);
    }
}
