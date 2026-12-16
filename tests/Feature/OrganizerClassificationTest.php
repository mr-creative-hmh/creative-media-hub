<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Organizer\PhysicalOrganizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrganizerClassificationTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    private OfflineCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_org_classify_'.uniqid();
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

    public function test_unindexed_movie_classifies_from_offline_sqlite_catalog_without_network(): void
    {
        Http::fake();

        $this->catalog->upsertTitle([
            'media_type' => 'm',
            'title' => 'A Simple Favor',
            'release_year' => 2018,
            'original_language' => 'en',
            'genres' => ['Thriller', 'Comedy', 'Mystery'],
            'popularity' => 50000,
            'source' => 'imdb',
        ]);

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/A.Simple.Favor.2018.1080p.WEB-DL.mkv'],
        ], 'H:/Entertainment');

        $this->assertCount(1, $plan);
        $this->assertSame('Thriller', $plan[0]['genre']);
        $this->assertSame('offline_catalog', $plan[0]['classification_source']);
        $this->assertSame('high', $plan[0]['classification_confidence']);
        $this->assertFalse($plan[0]['needs_review']);
        $this->assertStringContainsString('/Movies/Thriller/A Simple Favor (2018)/', $plan[0]['destination_path']);

        Http::assertNothingSent();
    }

    public function test_pinned_manual_entry_wins_over_standard_catalog_genres(): void
    {
        Http::fake();

        $this->catalog->pinManualMatch([
            'media_type' => 'm',
            'title' => 'Custom Arthouse Cut',
            'release_year' => 2023,
            'genres' => ['Documentary'],
            'aliases' => ['Custom.Arthouse.Cut.2023.1080p'],
        ]);

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/Custom.Arthouse.Cut.2023.1080p.mkv'],
        ], 'H:/Entertainment');

        $this->assertSame('Documentary', $plan[0]['genre']);
        $this->assertSame('pinned_manual', $plan[0]['classification_source']);
        Http::assertNothingSent();
    }

    public function test_tmdb_online_classification_writes_through_to_offline_catalog(): void
    {
        AppSetting::set('tmdb_api_key', 'fake-tmdb-key');

        Http::fake([
            'api.themoviedb.org/3/search/movie*' => Http::response([
                'results' => [
                    [
                        'id' => 998877,
                        'title' => 'Verity',
                        'original_title' => 'Verity',
                        'release_date' => '2026-10-02',
                        'original_language' => 'en',
                        'genre_ids' => [9648, 53],
                    ],
                ],
            ]),
            'api.themoviedb.org/3/movie/998877*' => Http::response([
                'id' => 998877,
                'imdb_id' => 'tt9988770',
                'title' => 'Verity',
                'original_title' => 'Verity',
                'release_date' => '2026-10-02',
                'original_language' => 'en',
                'production_countries' => [['iso_3166_1' => 'US']],
                'genres' => [
                    ['id' => 9648, 'name' => 'Mystery'],
                    ['id' => 53, 'name' => 'Thriller'],
                ],
                'vote_average' => 7.8,
                'vote_count' => 1400,
                'translations' => ['translations' => []],
                'images' => ['posters' => [], 'backdrops' => []],
                'credits' => ['cast' => [], 'crew' => []],
                'videos' => ['results' => []],
            ]),
        ]);

        $organizer = app(PhysicalOrganizerService::class);
        $plan1 = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/Verity.2026.1080p.mkv'],
        ], 'H:/Entertainment');

        $this->assertSame('Mystery', $plan1[0]['genre']);
        $this->assertSame('tmdb', $plan1[0]['classification_source']);
        $this->assertFalse($plan1[0]['needs_review']);
        $this->assertStringContainsString('/Movies/Mystery/Verity (2026)/', $plan1[0]['destination_path']);

        // Written through into offline_catalog.sqlite for permanent offline lookup
        $cached = $this->catalog->lookupMovie('Verity', 2026);
        $this->assertNotNull($cached);
        $this->assertSame(['Mystery', 'Thriller'], $cached['genres']);

        // Clearing runtime cache and disabling online enrichment proves second run works offline
        PhysicalOrganizerService::resetStaticCaches();
        AppSetting::set('organizer_online_enrichment', '0');

        $plan2 = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/Verity.2026.1080p.mkv'],
        ], 'H:/Entertainment');
        $this->assertSame('Mystery', $plan2[0]['genre']);
        $this->assertSame('offline_catalog', $plan2[0]['classification_source']);
    }

    public function test_omdb_fallback_enriches_and_caches_when_tmdb_is_unconfigured(): void
    {
        AppSetting::set('tmdb_api_key', '');
        AppSetting::set('omdb_api_key', 'fake-omdb-key');

        Http::fake([
            'https://www.omdbapi.com*s=Unabomber*' => Http::response([
                'Response' => 'True',
                'Search' => [
                    [
                        'imdbID' => 'tt5566778',
                        'Title' => 'Unabomber',
                        'Year' => '2025',
                        'Poster' => 'N/A',
                    ],
                ],
            ]),
            'https://www.omdbapi.com*i=tt5566778*' => Http::response([
                'Response' => 'True',
                'imdbID' => 'tt5566778',
                'Title' => 'Unabomber',
                'Year' => '2025',
                'Genre' => 'Drama, Crime, Thriller',
                'Language' => 'English',
                'Country' => 'United States',
                'imdbRating' => '7.4',
                'imdbVotes' => '4,200',
            ]),
        ]);

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/Unabomber.2025.1080p.mkv'],
        ], 'H:/Entertainment');

        $this->assertSame('Crime', $plan[0]['genre']);
        $this->assertSame('omdb', $plan[0]['classification_source']);
        $this->assertStringContainsString('/Movies/Crime/Unabomber (2025)/', $plan[0]['destination_path']);
        $this->assertNotNull($this->catalog->lookupMovie('Unabomber', 2025));
    }

    public function test_unmatched_movie_without_metadata_routes_to_uncategorized_review_bucket(): void
    {
        Http::fake();

        $organizer = app(PhysicalOrganizerService::class);
        $plan = $organizer->generateDryRun([
            ['path' => 'D:/Downloads/Completely.Unknown.Screener.2026.mkv'],
        ], 'H:/Entertainment');

        $this->assertSame('Uncategorized', $plan[0]['genre']);
        $this->assertSame('fallback', $plan[0]['classification_source']);
        $this->assertSame('low', $plan[0]['classification_confidence']);
        $this->assertTrue($plan[0]['needs_review']);
        $this->assertStringContainsString('/Movies/Uncategorized/', $plan[0]['destination_path']);
    }

    public function test_resolve_cached_movie_does_not_cross_match_short_titles(): void
    {
        $comedy = Genre::create(['name_en' => 'Comedy', 'name_ar' => 'كوميديا', 'slug' => 'comedy']);
        $grownUps = MediaItem::create([
            'title' => 'Grown Ups',
            'release_year' => 2010,
            'file_path' => 'H:/Entertainment/Movies/Comedy/Grown Ups (2010)/Grown Ups (2010).mkv',
        ]);
        $grownUps->genres()->attach($comedy->id);

        $organizer = app(PhysicalOrganizerService::class);
        $matched = $organizer->resolveCachedMovie('Up', 'D:/Downloads/Up.2009.1080p.mkv', 2009);

        $this->assertNull($matched);
    }
}
