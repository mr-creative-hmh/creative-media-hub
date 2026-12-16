<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\Metadata\OfflineCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrganizerIdentifyAndPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    private OfflineCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_identify_'.uniqid();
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

    public function test_identify_endpoint_searches_tmdb_and_falls_back_to_omdb(): void
    {
        AppSetting::set('tmdb_api_key', 'fake-tmdb-key');
        AppSetting::set('omdb_api_key', 'fake-omdb-key');

        Http::fake([
            'api.themoviedb.org/3/search/movie*' => Http::response([
                'results' => [
                    [
                        'id' => 456123,
                        'title' => 'A Simple Favor',
                        'original_title' => 'A Simple Favor',
                        'release_date' => '2018-09-14',
                        'original_language' => 'en',
                    ],
                ],
            ]),
            'api.themoviedb.org/3/movie/456123*' => Http::response([
                'id' => 456123,
                'imdb_id' => 'tt7040874',
                'title' => 'A Simple Favor',
                'original_title' => 'A Simple Favor',
                'release_date' => '2018-09-14',
                'original_language' => 'en',
                'production_countries' => [['iso_3166_1' => 'US']],
                'genres' => [
                    ['id' => 53, 'name' => 'Thriller'],
                    ['id' => 35, 'name' => 'Comedy'],
                    ['id' => 9648, 'name' => 'Mystery'],
                ],
                'vote_average' => 6.6,
                'translations' => ['translations' => []],
                'images' => ['posters' => [], 'backdrops' => []],
                'credits' => ['cast' => [], 'crew' => []],
                'videos' => ['results' => []],
            ]),
        ]);

        $this->getJson(route('api.organizer.identify', ['query' => 'A Simple Favor', 'type' => 'movie']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('results.0.provider', 'TMDb')
            ->assertJsonPath('results.0.tmdb_id', 456123)
            ->assertJsonPath('results.0.recommended_genre', 'Thriller');

        // Clear TMDb key -> OMDb fallback handles query cleanly
        AppSetting::set('tmdb_api_key', '');
        Http::fake([
            'https://www.omdbapi.com*s=Secret%20Test*' => Http::response([
                'Response' => 'True',
                'Search' => [
                    ['imdbID' => 'tt1122334', 'Title' => 'Secret Test', 'Year' => '2024', 'Poster' => 'N/A'],
                ],
            ]),
            'https://www.omdbapi.com*i=tt1122334*' => Http::response([
                'Response' => 'True',
                'imdbID' => 'tt1122334',
                'Title' => 'Secret Test',
                'Year' => '2024',
                'Genre' => 'Mystery, Drama',
                'Language' => 'English',
                'Country' => 'United States',
                'imdbRating' => '7.5',
            ]),
        ]);

        $this->getJson(route('api.organizer.identify', ['query' => 'Secret Test', 'type' => 'movie']))
            ->assertOk()
            ->assertJsonPath('results.0.provider', 'OMDb')
            ->assertJsonPath('results.0.recommended_genre', 'Mystery');
    }

    public function test_pin_catalog_match_endpoint_pins_custom_filename_override_offline(): void
    {
        $this->postJson(route('api.organizer.offline-catalog.pin'), [
            'media_type' => 'movie',
            'title' => 'My Rare Cut',
            'release_year' => 2025,
            'primary_genre' => 'Mystery',
            'genres' => ['Mystery', 'Thriller'],
            'filename_stem' => 'Weird.Scene.Rip.2025',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.pinned_count', 1);

        $found = $this->catalog->lookupMovie('Unknown', null, null, null, 'Weird.Scene.Rip.2025');
        $this->assertNotNull($found);
        $this->assertTrue($found['is_pinned']);
        $this->assertSame(['Mystery', 'Thriller'], $found['genres']);
    }

    public function test_classification_preferences_get_update_and_validation(): void
    {
        $this->getJson(route('api.organizer.preferences.get'))
            ->assertOk()
            ->assertJsonPath('preferences.default_fallback_genre', 'Uncategorized')
            ->assertJsonPath('preferences.priority_arabic', true)
            ->assertJsonPath('preferences.online_enrichment', true);

        $this->postJson(route('api.organizer.preferences.update'), [
            'default_fallback_genre' => 'Drama',
            'priority_arabic' => false,
            'online_enrichment' => false,
        ])->assertOk()
            ->assertJsonPath('preferences.default_fallback_genre', 'Drama')
            ->assertJsonPath('preferences.priority_arabic', false)
            ->assertJsonPath('preferences.online_enrichment', false);

        $this->postJson(route('api.organizer.preferences.update'), [
            'default_fallback_genre' => 'NotARealGenre',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['default_fallback_genre']);
    }
}
