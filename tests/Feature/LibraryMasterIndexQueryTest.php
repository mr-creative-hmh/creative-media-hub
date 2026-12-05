<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Services\Metadata\LibraryMasterIndexService;
use App\Services\Metadata\MetadataAggregator;
use App\Services\Metadata\TmdbProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibraryMasterIndexQueryTest extends TestCase
{
    use RefreshDatabase;

    private string $indexDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->indexDirectory = storage_path('framework/testing/master-index-'.uniqid());
        File::ensureDirectoryExists($this->indexDirectory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->indexDirectory);

        parent::tearDown();
    }

    public function test_extended_collections_load_owned_movies_in_a_single_query(): void
    {
        foreach (['Alpha Saga', 'Beta Saga', 'Gamma Saga'] as $name) {
            $this->createMovie("{$name} II", 2005, $name);
            $this->createMovie("{$name} I", 2001, $name);
        }
        $this->createMovie('Lonely One', 2010, 'Single Saga');
        $this->createMovie('Cat Short', 1945, 'Shorts', 1758656);
        $this->createMovie('Mouse Short', 1946, 'Shorts', 1758656);

        DB::enableQueryLog();
        $collections = $this->service()->exposeCollections();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(2, $queries, 'Collections must not run one MediaItem query per collection.');
        $this->assertSame(['Alpha Saga', 'Beta Saga', 'Gamma Saga'], collect($collections)->pluck('name')->sort()->values()->all());

        $alpha = $collections[crc32('Alpha Saga')];
        $this->assertSame(2, $alpha['owned_count']);
        $this->assertSame(['Alpha Saga I', 'Alpha Saga II'], array_column($alpha['parts'], 'title'));
    }

    public function test_rebuilding_collections_keeps_parts_fetched_earlier_from_the_web(): void
    {
        $this->createMovie('Delta Saga I', 2001, 'Delta Saga', null, 101);
        $this->createMovie('Delta Saga II', 2004, 'Delta Saga', null, 102);
        File::put($this->indexDirectory.'/collections_extended.json', json_encode([
            crc32('Delta Saga') => [
                'name_ar' => 'ملحمة دلتا',
                'parts' => [
                    ['tmdb_id' => 101, 'title' => 'Delta Saga I'],
                    ['tmdb_id' => 102, 'title' => 'Delta Saga II'],
                    ['tmdb_id' => 103, 'title' => 'Delta Saga III'],
                ],
            ],
        ]));

        $delta = $this->service()->exposeCollections()[crc32('Delta Saga')];

        $this->assertSame(['Delta Saga I', 'Delta Saga II', 'Delta Saga III'], array_column($delta['parts'], 'title'));
        $this->assertSame([true, true, false], array_column($delta['parts'], 'is_owned'));
        $this->assertSame(2, $delta['owned_count']);
        $this->assertFalse($delta['is_complete']);
        $this->assertSame('ملحمة دلتا', $delta['name_ar']);
    }

    public function test_movies_and_series_indexes_keep_their_shape(): void
    {
        $movie = $this->createMovie('Index Movie', 2012, null, null, 77);
        $series = Series::create(['title' => 'Index Show', 'tmdb_id' => '88', 'folder_path' => 'H:/Entertainment/TV Shows/Index Show']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 2]);
        Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 3,
            'title' => 'Third',
            'file_path' => 'H:/Entertainment/TV Shows/Index Show/Season 02/ep3.mkv',
        ]);

        $service = $this->service();
        $movies = $service->exposeMovies();
        $seriesIndex = $service->exposeSeries();

        $movieEntry = $movies['by_tmdb'][77];
        $this->assertSame($movie->id, $movieEntry['id']);
        $this->assertSame('Movies/Index Movie/Index Movie.mkv', $movieEntry['relative_path']);
        $this->assertSame('Index Movie.mkv', $movieEntry['relative_file_blueprint']);
        $this->assertSame($movieEntry, $movies['by_slug']['index-movie-2012']);

        $seriesEntry = $seriesIndex['by_tmdb']['88'];
        $this->assertSame('TV Shows/Index Show', $seriesEntry['relative_folder']);
        $this->assertSame('Third', $seriesEntry['episodes']['S02E03']['title']);
        $this->assertSame(2, $seriesEntry['episodes']['S02E03']['season_number']);
        $this->assertSame('TV Shows/Index Show/Season 02/ep3.mkv', $seriesEntry['episodes']['S02E03']['relative_path']);
    }

    private function createMovie(string $title, int $year, ?string $collectionName, ?int $collectionId = null, ?int $tmdbId = null): MediaItem
    {
        return MediaItem::create([
            'title' => $title,
            'release_year' => $year,
            'tmdb_id' => $tmdbId,
            'collection_name' => $collectionName,
            'collection_id' => $collectionId,
            'file_path' => "H:/Entertainment/Movies/{$title}/{$title}.mkv",
            'folder_path' => "H:/Entertainment/Movies/{$title}",
        ]);
    }

    private function service(): object
    {
        $directory = $this->indexDirectory;

        return new class(app(TmdbProvider::class), app(MetadataAggregator::class), $directory) extends LibraryMasterIndexService
        {
            public function __construct(TmdbProvider $tmdb, MetadataAggregator $aggregator, string $directory)
            {
                parent::__construct($tmdb, $aggregator);
                $this->indexPath = $directory;
            }

            /**
             * @return array<int, array<string, mixed>>
             */
            public function exposeCollections(): array
            {
                return $this->compileExtendedCollections(false, fn () => null);
            }

            /**
             * @return array{by_tmdb: array<int|string, array<string, mixed>>, by_slug: array<string, array<string, mixed>>}
             */
            public function exposeMovies(): array
            {
                return $this->compileMoviesIndex(fn () => null);
            }

            /**
             * @return array{by_tmdb: array<int|string, array<string, mixed>>, by_slug: array<string, array<string, mixed>>}
             */
            public function exposeSeries(): array
            {
                return $this->compileSeriesIndex(fn () => null);
            }
        };
    }
}
