<?php

namespace Tests\Feature;

use App\Http\Controllers\CollectionController;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Services\Scout\LibraryGapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibraryGapQueryRefactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_episodes_are_detected_from_local_files_only(): void
    {
        Http::preventStrayRequests();
        $series = $this->seedSeriesWithEpisodeGap();

        $missing = app(LibraryGapService::class)->getMissingEpisodesSummary(true);

        $this->assertCount(1, $missing);
        $this->assertSame([
            'id' => "ep_{$series->id}_1_3",
            'type' => 'episode',
            'series_id' => $series->id,
            'series_title' => 'Gap Show',
            'series_title_ar' => 'مسلسل',
            'series_poster' => '/gap.jpg',
            'season_number' => 1,
            'episode_number' => 3,
            'episode_code' => 'S01E03',
            'episode_title' => 'The Third',
            'episode_title_ar' => null,
            'air_date' => '2020-01-15',
            'overview' => null,
            'overview_ar' => null,
            'still_path' => null,
            'rating' => 0,
            'tmdb_id' => '4242',
            'imdb_id' => 'tt4242',
        ], $missing[0]);
    }

    public function test_grouped_collection_gaps_match_owned_and_missing_parts(): void
    {
        Http::preventStrayRequests();
        $this->seedCollectionFixture();

        $grouped = app(LibraryGapService::class)->getGroupedCollectionGaps(true);

        $this->assertCount(1, $grouped, 'The shorts anthology collection must be skipped.');
        $collection = $grouped[0];

        $this->assertSame(500, $collection['collection_id']);
        $this->assertSame('Saga Collection', $collection['collection_name']);
        $this->assertSame(1, $collection['owned_count']);
        $this->assertSame(1, $collection['missing_count']);
        $this->assertSame(2, $collection['total_count']);
        $this->assertEquals(50, $collection['completion_percent']);
        $this->assertSame([11], array_column($collection['owned_movies'], 'tmdb_id'));
        $this->assertSame(12, $collection['missing_movies'][0]['tmdb_id']);
        $this->assertSame(2, $collection['missing_movies'][0]['part_number']);
        $this->assertSame(1, $collection['missing_movies'][0]['owned_parts_count']);

        // A sibling with the collection name but no id inherits the collection id.
        $this->assertSame(500, (int) MediaItem::where('title', 'Side Story')->value('collection_id'));
    }

    public function test_metrics_aggregate_episode_season_and_collection_gaps(): void
    {
        Http::preventStrayRequests();
        $series = $this->seedSeriesWithEpisodeGap();
        Cache::put("scout_tmdb_series_{$series->tmdb_id}", [
            'seasons' => [
                ['season_number' => 1, 'episode_count' => 4, 'air_date' => '2020-01-01'],
                ['season_number' => 2, 'episode_count' => 8, 'air_date' => '2021-01-01'],
                ['season_number' => 3, 'episode_count' => 8, 'air_date' => '2999-01-01'],
            ],
        ], 3600);
        $this->seedCollectionFixture();

        $metrics = app(LibraryGapService::class)->getMetrics(true);

        $this->assertSame(1, $metrics['missing_episodes_count']);
        $this->assertSame(1, $metrics['missing_seasons_count']);
        $this->assertSame(1, $metrics['missing_movies_count']);
        $this->assertSame(1, $metrics['incomplete_franchises_count']);
        $this->assertSame(1, $metrics['incomplete_series_count']);
        $this->assertSame(3, $metrics['total_gaps_count']);
        $this->assertEquals(80.0, $metrics['series_completion_rate']);
        $this->assertSame(3, $metrics['total_library_movies']);
    }

    public function test_collections_index_is_cached_until_cleared(): void
    {
        $this->createMovie('First Part', 2001, null, 'Cached Saga', 777);
        $this->createMovie('Second Part', 2003, null, 'Cached Saga', 777);

        $this->get('/collections')->assertOk();

        $this->createMovie('Third Part', 2005, null, 'Cached Saga', 777);

        $cached = collect($this->get('/collections')->viewData('page')['props']['collections'])->firstWhere('name', 'Cached Saga');
        $this->assertSame(2, $cached['movies_count']);

        CollectionController::clearCache();

        $fresh = collect($this->get('/collections')->viewData('page')['props']['collections'])->firstWhere('name', 'Cached Saga');
        $this->assertSame(3, $fresh['movies_count']);
    }

    private function seedSeriesWithEpisodeGap(): Series
    {
        $series = Series::create([
            'title' => 'Gap Show',
            'title_ar' => 'مسلسل',
            'poster_path' => '/gap.jpg',
            'tmdb_id' => '4242',
            'imdb_id' => 'tt4242',
            'status' => 'Returning Series',
        ]);
        Series::create(['title' => 'No Tmdb Show']);

        $specials = Season::create(['series_id' => $series->id, 'season_number' => 0]);
        Episode::create(['series_id' => $series->id, 'season_id' => $specials->id, 'episode_number' => 5, 'title' => 'Special', 'file_path' => 'X:/s0e5.mkv']);

        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        foreach ([1, 2, 4] as $number) {
            Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => $number, 'title' => "Episode {$number}", 'file_path' => "X:/s1e{$number}.mkv"]);
        }
        Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 3, 'title' => 'Episode 3']);

        Cache::put("scout_tmdb_s_eps_{$series->tmdb_id}_1", [
            3 => ['title' => 'The Third', 'air_date' => '2020-01-15'],
        ], 3600);

        return $series;
    }

    private function seedCollectionFixture(): void
    {
        $this->createMovie('Saga One', 2001, 11, 'Saga Collection', 500);
        $this->createMovie('Side Story', 2002, null, 'Saga Collection', null);
        $this->createMovie('Cat Short', 1945, 91, 'Shorts Collection', 1758656);

        Cache::put('scout_tmdb_col_500', [
            'name' => 'Saga Collection',
            'parts' => [
                ['id' => 11, 'title' => 'Saga One', 'release_date' => '2001-05-01'],
                ['id' => 12, 'title' => 'Saga Two', 'release_date' => '2003-05-01'],
                ['id' => 13, 'title' => 'Saga Three', 'release_date' => '2999-05-01'],
            ],
        ], 3600);
        Cache::put('scout_tmdb_col_1758656', [
            'name' => 'Shorts Collection',
            'parts' => [
                ['id' => 91, 'title' => 'Cat Short', 'release_date' => '1945-01-01'],
                ['id' => 92, 'title' => 'Mouse Short', 'release_date' => '1946-01-01'],
            ],
        ], 3600);
    }

    private function createMovie(string $title, int $year, ?int $tmdbId, string $collectionName, ?int $collectionId): MediaItem
    {
        return MediaItem::create([
            'title' => $title,
            'release_year' => $year,
            'tmdb_id' => $tmdbId,
            'collection_name' => $collectionName,
            'collection_id' => $collectionId,
            'file_path' => "X:/Movies/{$title}.mkv",
        ]);
    }
}
