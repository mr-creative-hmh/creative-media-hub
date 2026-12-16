<?php

namespace Tests\Feature;

use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Series;
use App\Services\Metadata\OfflineCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OfflineCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $authenticateAsAdmin = false;

    private string $tempDir;

    private OfflineCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_offline_api_'.uniqid();
        File::ensureDirectoryExists($this->tempDir);
        $this->catalog = new OfflineCatalogService($this->tempDir.'/offline_catalog.sqlite');
        $this->app->instance(OfflineCatalogService::class, $this->catalog);
    }

    protected function tearDown(): void
    {
        $this->catalog->close();
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    public function test_guest_and_viewer_cannot_access_offline_catalog_endpoints(): void
    {
        $this->getJson(route('api.organizer.offline-catalog.status'))->assertUnauthorized();
        $this->postJson(route('api.organizer.offline-catalog.sync'), ['source' => 'local'])->assertUnauthorized();

        $this->actingAsUser();
        $this->getJson(route('api.organizer.offline-catalog.status'))->assertForbidden();
        $this->postJson(route('api.organizer.offline-catalog.sync'), ['source' => 'local'])->assertForbidden();
    }

    public function test_status_endpoint_returns_catalog_metrics_and_provider_flags(): void
    {
        $this->actingAsAdmin();
        $this->catalog->upsertTitle([
            'media_type' => 'm',
            'title' => 'Interstellar',
            'release_year' => 2014,
            'genres' => ['Adventure', 'Drama', 'Science Fiction'],
        ]);

        $this->getJson(route('api.organizer.offline-catalog.status'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.movies_count', 1)
            ->assertJsonPath('stats.series_count', 0)
            ->assertJsonStructure([
                'success',
                'stats' => ['exists', 'file_size_bytes', 'movies_count', 'series_count', 'pinned_count'],
                'providers' => ['tmdb_configured', 'omdb_configured'],
            ]);
    }

    public function test_sync_local_library_pins_manual_matches_and_backfills_missing_db_genres(): void
    {
        $this->actingAsAdmin();
        $horror = Genre::create(['name_en' => 'Horror', 'name_ar' => 'رعب', 'slug' => 'horror']);
        $mystery = Genre::create(['name_en' => 'Mystery', 'name_ar' => 'غموض', 'slug' => 'mystery']);

        // Manual film without tmdb_id and custom filename stem -> should be pinned automatically
        $manualMovie = MediaItem::create([
            'title' => 'El Ens Wal Nems',
            'release_year' => 2021,
            'original_language' => 'ar',
            'file_path' => 'D:/Movies/Arabic/El.Ens.Custom.Rip.2021.mkv',
        ]);
        $manualMovie->genres()->attach([$horror->id, $mystery->id]);

        // Pre-seed Verity in offline catalog so backfill populates empty DB genres
        $this->catalog->upsertTitle([
            'media_type' => 'm',
            'title' => 'Verity',
            'tmdb_id' => 111222,
            'release_year' => 2026,
            'genres' => ['Mystery', 'Thriller'],
            'source' => 'tmdb',
        ]);

        $emptyGenreMovie = MediaItem::create([
            'title' => 'Verity',
            'tmdb_id' => '111222',
            'release_year' => 2026,
            'file_path' => 'D:/Movies/Action/Verity (2026).mkv',
        ]);

        Series::create([
            'title' => 'Local Custom Series',
            'release_year' => 2023,
            'end_year' => 2025,
            'folder_path' => 'D:/TV Shows/Local Custom Series (2023 - 2025)',
        ]);

        $response = $this->postJson(route('api.organizer.offline-catalog.sync'), [
            'source' => 'local',
            'backfill_db' => true,
        ])->assertOk();

        $response->assertJsonPath('success', true)
            ->assertJsonPath('results.local.movies_synced', 2)
            ->assertJsonPath('results.local.series_synced', 1)
            ->assertJsonPath('results.local.pinned_manual', 2)
            ->assertJsonPath('results.backfill.db_genres_backfilled', 1);

        // Verify pinned filename stem lookup works offline
        $foundManual = $this->catalog->lookupMovie('El Ens', null, null, null, 'El.Ens.Custom.Rip.2021');
        $this->assertNotNull($foundManual);
        $this->assertTrue($foundManual['is_pinned']);
        $this->assertSame(['Horror', 'Mystery'], $foundManual['genres']);

        // Verify empty-genre owned movie was backfilled cleanly in Laravel DB
        $this->assertEqualsCanonicalizing(
            ['Mystery', 'Thriller'],
            $emptyGenreMovie->fresh()->genres->pluck('name_en')->all()
        );
    }

    public function test_sync_endpoint_validates_source_parameter(): void
    {
        $this->actingAsAdmin();
        $this->postJson(route('api.organizer.offline-catalog.sync'), [
            'source' => 'invalid-provider',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['source']);
    }

    public function test_artisan_sync_offline_catalog_local_command_runs_cleanly(): void
    {
        MediaItem::create([
            'title' => 'Edge of Tomorrow',
            'tmdb_id' => '137113',
            'release_year' => 2014,
            'file_path' => 'D:/Movies/Sci-Fi/Edge of Tomorrow (2014).mkv',
        ]);

        $this->artisan('organizer:sync-offline-catalog', ['--source' => 'local'])
            ->assertExitCode(0);

        $row = $this->catalog->lookupMovie('Edge of Tomorrow', 2014);
        $this->assertNotNull($row);
        $this->assertSame(137113, $row['tmdb_id']);
    }
}
