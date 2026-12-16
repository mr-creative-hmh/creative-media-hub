<?php

namespace Tests\Unit;

use App\Models\AppSetting;
use App\Services\Metadata\OfflineCatalogService;
use App\Services\Metadata\OmdbProvider;
use App\Services\Metadata\TmdbProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OfflineCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    private OfflineCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_offline_catalog_'.uniqid();
        File::ensureDirectoryExists($this->tempDir);
        $this->catalog = new OfflineCatalogService($this->tempDir.'/offline_catalog.sqlite');
    }

    protected function tearDown(): void
    {
        $this->catalog->close();
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    public function test_initializes_schema_and_reports_empty_stats(): void
    {
        $before = $this->catalog->getStats();
        $this->assertFalse($before['exists']);
        $this->assertSame(0, $before['total_count']);

        $this->catalog->connection();
        $after = $this->catalog->getStats();

        $this->assertTrue($after['exists']);
        $this->assertGreaterThan(0, $after['file_size_bytes']);
        $this->assertSame(0, $after['movies_count']);
        $this->assertSame(0, $after['series_count']);
    }

    public function test_streams_imdb_gzip_datasets_with_vote_threshold_and_fast_lookups(): void
    {
        $basicsLines = [
            "tconst\ttitleType\tprimaryTitle\toriginalTitle\tisAdult\tstartYear\tendYear\truntimeMinutes\tgenres",
            "tt0113277\tmovie\tHeat\tHeat\t0\t1995\t\\N\t170\tAction,Crime,Drama",
            "tt9990001\tmovie\tObscure Home Video\tObscure Home Video\t0\t2021\t\\N\t80\tDrama",
            "tt9990002\tmovie\tAdult Title\tAdult Title\t1\t2022\t\\N\t90\tDrama",
            "tt5753856\ttvSeries\tDark\tDark\t0\t2017\t2020\t60\tCrime,Drama,Mystery",
            "tt1234567\tmovie\tThe Blue Elephant\tAl-Fil Al-Azraq\t0\t2014\t\\N\t170\tDrama,Mystery,Thriller",
        ];
        $ratingsLines = [
            "tconst\taverageRating\tnumVotes",
            "tt0113277\t8.3\t720000",
            "tt9990001\t5.1\t25",
            "tt9990002\t6.0\t900",
            "tt5753856\t8.7\t450000",
            "tt1234567\t8.0\t32000",
        ];

        $basicsGz = $this->tempDir.'/title.basics.tsv.gz';
        $ratingsGz = $this->tempDir.'/title.ratings.tsv.gz';
        file_put_contents($basicsGz, gzencode(implode("\n", $basicsLines)."\n"));
        file_put_contents($ratingsGz, gzencode(implode("\n", $ratingsLines)."\n"));

        $result = $this->catalog->importImdbDatasets($basicsGz, $ratingsGz, 200);

        $this->assertSame(3, $result['imported']);
        $this->assertSame(1, $result['skipped_votes']);

        $heat = $this->catalog->lookupMovie('Heat', 1995);
        $this->assertNotNull($heat);
        $this->assertSame('tt0113277', $heat['imdb_id']);
        $this->assertSame(['Action', 'Crime', 'Drama'], $heat['genres']);

        // Year +-1 tolerance and original_title lookup
        $elephant = $this->catalog->lookupMovie('Al-Fil Al-Azraq', 2015);
        $this->assertNotNull($elephant);
        $this->assertSame('The Blue Elephant', $elephant['title']);
        $this->assertSame(['Drama', 'Mystery', 'Thriller'], $elephant['genres']);

        // Series lookup includes end_year
        $dark = $this->catalog->lookupSeries('Dark', 2017);
        $this->assertNotNull($dark);
        $this->assertSame(2017, $dark['release_year']);
        $this->assertSame(2020, $dark['end_year']);

        // Low-vote title was filtered out
        $this->assertNull($this->catalog->lookupMovie('Obscure Home Video', 2021));
    }

    public function test_pinned_manual_matches_are_never_overwritten_by_imdb_or_tmdb_syncs(): void
    {
        $this->catalog->pinManualMatch([
            'media_type' => 'm',
            'title' => 'My Custom Film',
            'release_year' => 2024,
            'original_language' => 'ar',
            'origin_country' => 'EG',
            'genres' => ['Mystery', 'Thriller'],
            'collection_name' => 'Custom Trilogy',
            'aliases' => ['weird.scene.release.cut.2024'],
        ]);

        // Bulk IMDb import matches the same slug + year but tries to replace genres & title
        $basicsGz = $this->tempDir.'/basics_pin.tsv.gz';
        file_put_contents($basicsGz, gzencode(
            "tconst\ttitleType\tprimaryTitle\toriginalTitle\tisAdult\tstartYear\tendYear\truntimeMinutes\tgenres\n".
            "tt7778889\tmovie\tMy Custom Film\tMy Custom Film\t0\t2024\t\\N\t105\tAction,Comedy\n"
        ));

        $imdbRes = $this->catalog->importImdbDatasets($basicsGz, null, 0);
        $this->assertSame(1, $imdbRes['skipped_pinned']);

        // Lookup by filename stem alias still returns the exact pinned manual genres
        $resolved = $this->catalog->lookupMovie('Unrelated Parsed Name', null, null, null, 'weird.scene.release.cut.2024');
        $this->assertNotNull($resolved);
        $this->assertTrue($resolved['is_pinned']);
        $this->assertSame('local_manual', $resolved['source']);
        $this->assertSame(['Mystery', 'Thriller'], $resolved['genres']);
        $this->assertSame('ar', $resolved['original_language']);
        $this->assertSame('Custom Trilogy', $resolved['collection_name']);
        // Missing imdb_id was safely attached without touching user fields
        $this->assertSame('tt7778889', $resolved['imdb_id']);

        // Subsequent normal upsert also respects pin
        $this->catalog->upsertTitle([
            'media_type' => 'm',
            'imdb_id' => 'tt7778889',
            'title' => 'TMDb Overwrite Attempt',
            'genres' => ['Horror'],
            'source' => 'tmdb',
        ], true);

        $afterUpsert = $this->catalog->lookupMovie('My Custom Film', 2024);
        $this->assertSame(['Mystery', 'Thriller'], $afterUpsert['genres']);
        $this->assertSame('My Custom Film', $afterUpsert['title']);
    }

    public function test_sync_tmdb_pack_and_enrich_missing_with_omdb_use_api_keys_and_write_sqlite(): void
    {
        AppSetting::set('tmdb_api_key', 'fake-tmdb-key');
        AppSetting::set('omdb_api_key', 'fake-omdb-key');

        // Seed one IMDb-only series lacking genres & end_year so OMDb enriches it
        $this->catalog->upsertTitle([
            'media_type' => 's',
            'imdb_id' => 'tt0903747',
            'title' => 'Breaking Bad',
            'release_year' => 2008,
            'genres' => [],
            'popularity' => 95000,
            'source' => 'imdb',
        ]);

        Http::fake([
            'api.themoviedb.org/3/genre/movie/list*' => Http::response([
                'genres' => [
                    ['id' => 16, 'name' => 'Animation'],
                    ['id' => 35, 'name' => 'Comedy'],
                ],
            ]),
            'api.themoviedb.org/3/genre/tv/list*' => Http::response([
                'genres' => [
                    ['id' => 18, 'name' => 'Drama'],
                    ['id' => 80, 'name' => 'Crime'],
                ],
            ]),
            'api.themoviedb.org/3/discover/movie*' => Http::response([
                'results' => [
                    [
                        'id' => 150540,
                        'title' => 'Inside Out',
                        'original_title' => 'Inside Out',
                        'release_date' => '2015-06-19',
                        'original_language' => 'en',
                        'genre_ids' => [16, 35],
                        'vote_average' => 7.9,
                        'popularity' => 88.5,
                    ],
                ],
            ]),
            'api.themoviedb.org/3/discover/tv*' => Http::response([
                'results' => [],
            ]),
            'https://www.omdbapi.com*' => Http::response([
                'Response' => 'True',
                'imdbID' => 'tt0903747',
                'Title' => 'Breaking Bad',
                'Year' => '2008–2013',
                'Genre' => 'Crime, Drama, Thriller',
                'Language' => 'English, Spanish',
                'Country' => 'United States',
                'imdbRating' => '9.5',
                'imdbVotes' => '2,200,000',
            ]),
        ]);

        $tmdbRes = $this->catalog->syncTmdbPack(app(TmdbProvider::class), 1);
        $this->assertTrue($tmdbRes['configured']);
        $this->assertGreaterThanOrEqual(1, $tmdbRes['movies_upserted']);

        $insideOut = $this->catalog->lookupMovie('Inside Out', 2015);
        $this->assertNotNull($insideOut);
        $this->assertSame(['Animation', 'Comedy'], $insideOut['genres']);
        $this->assertSame(150540, $insideOut['tmdb_id']);

        $omdbRes = $this->catalog->enrichMissingWithOmdb(app(OmdbProvider::class), 5);
        $this->assertTrue($omdbRes['configured']);
        $this->assertSame(1, $omdbRes['enriched']);

        $bb = $this->catalog->lookupSeries('Breaking Bad', 2008);
        $this->assertNotNull($bb);
        $this->assertSame(2013, $bb['end_year']);
        $this->assertSame('en', $bb['original_language']);
        $this->assertSame('US', $bb['origin_country']);
        $this->assertSame(['Crime', 'Drama', 'Thriller'], $bb['genres']);
    }
}
