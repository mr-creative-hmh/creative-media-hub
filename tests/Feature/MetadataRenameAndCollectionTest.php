<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\MediaFileRenamingService;
use App\Services\Scout\LibraryAcquisitionService;
use App\Services\Scout\LibraryGapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MetadataRenameAndCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_show_returns_rich_movie_data(): void
    {
        MediaItem::create([
            'title' => 'The Matrix',
            'collection_name' => 'The Matrix Collection',
            'release_year' => 1999,
            'file_path' => 'C:/test/matrix.mkv',
        ]);

        MediaItem::create([
            'title' => 'The Matrix Reloaded',
            'collection_name' => 'The Matrix Collection',
            'release_year' => 2003,
            'file_path' => 'C:/test/reloaded.mkv',
        ]);

        $response = $this->get(route('collections.show', 'the-matrix-collection'));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Collections/Show')
            ->has('collection.movies', 2)
            ->where('collection.name', 'The Matrix Collection')
        );
    }

    public function test_physical_file_rename_movie_updates_disk_and_database(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cmh_test_'.uniqid();
        $movieFolder = $root.DIRECTORY_SEPARATOR.'2.Fast.2.Furious.2003.BluRay.720p';
        mkdir($movieFolder, 0777, true);

        $oldFile = $movieFolder.DIRECTORY_SEPARATOR.'2.Fast.2.Furious.2003.BluRay.720p.mkv';
        file_put_contents($oldFile, 'fake video stream data');

        $movie = MediaItem::create([
            'title' => '2 Fast 2 Furious',
            'release_year' => 2003,
            'file_path' => str_replace('\\', '/', $oldFile),
            'folder_path' => str_replace('\\', '/', $movieFolder),
        ]);

        $response = $this->postJson("/api/metadata/movie/{$movie->id}/rename-file");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $movie->refresh();
        $expectedFolder = str_replace('\\', '/', $root.DIRECTORY_SEPARATOR.'2 Fast 2 Furious (2003)');
        $expectedNewFile = str_replace('\\', '/', $expectedFolder.DIRECTORY_SEPARATOR.'2 Fast 2 Furious (2003).mkv');

        $this->assertEquals($expectedNewFile, $movie->file_path);
        $this->assertEquals($expectedFolder, $movie->folder_path);
        $this->assertTrue(file_exists($expectedNewFile));
        $this->assertFalse(file_exists($oldFile));

        // Clean up
        @unlink($expectedNewFile);
        @rmdir($expectedFolder);
        @rmdir($root);
    }

    public function test_physical_file_rename_movie_moves_language_tagged_subtitles(): void
    {
        $root = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_test_'.uniqid();
        $movieFolder = $root.'/Dune.2021.1080p';
        mkdir($movieFolder, 0777, true);

        $oldFile = $movieFolder.'/Dune.2021.1080p.mkv';
        $oldSub = $movieFolder.'/Dune.2021.1080p.en.srt';
        file_put_contents($oldFile, 'fake video stream data');
        file_put_contents($oldSub, "1\n00:00:01,000 --> 00:00:02,000\nHello\n");

        $movie = MediaItem::create([
            'title' => 'Dune',
            'release_year' => 2021,
            'file_path' => $oldFile,
            'folder_path' => $movieFolder,
        ]);
        $subtitle = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'en',
            'language_name' => 'English',
            'file_path' => $oldSub,
            'format' => 'srt',
        ]);

        $this->postJson("/api/metadata/movie/{$movie->id}/rename-file")->assertOk();

        $expectedSub = $root.'/Dune (2021)/Dune (2021).en.srt';
        $this->assertSame($expectedSub, $subtitle->fresh()->file_path);
        $this->assertFileExists($expectedSub);

        File::deleteDirectory($root);
    }

    public function test_physical_folder_rename_series_updates_disk_and_database(): void
    {
        $tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cmh_series_test_'.uniqid();
        $oldFolder = $tempDir.DIRECTORY_SEPARATOR.'Breaking.Bad.Complete.Series';
        mkdir($oldFolder, 0777, true);

        $series = Series::create([
            'title' => 'Breaking Bad',
            'release_year' => 2008,
            'folder_path' => str_replace('\\', '/', $oldFolder),
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,

        ]);

        $epFile = $oldFolder.DIRECTORY_SEPARATOR.'S01E01.mkv';
        file_put_contents($epFile, 'fake ep data');

        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
            'file_path' => str_replace('\\', '/', $epFile),
        ]);

        $response = $this->postJson("/api/metadata/series/{$series->id}/rename-file");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $series->refresh();
        $episode->refresh();

        $expectedNewFolder = str_replace('\\', '/', $tempDir.DIRECTORY_SEPARATOR.'Breaking Bad (2008)');
        $this->assertEquals($expectedNewFolder, $series->folder_path);
        $this->assertTrue(is_dir($expectedNewFolder));
        $this->assertFalse(is_dir($oldFolder));

        // Clean up
        @unlink($expectedNewFolder.DIRECTORY_SEPARATOR.'S01E01.mkv');
        @rmdir($expectedNewFolder);
        @rmdir($tempDir);
    }

    public function test_delete_item_from_library_index_movie(): void
    {
        $movie = MediaItem::create([
            'title' => 'Garbage Movie',
            'release_year' => 2020,
            'file_path' => 'C:/test/garbage.mkv',
        ]);

        $response = $this->deleteJson("/api/metadata/movie/{$movie->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseMissing('media_items', ['id' => $movie->id]);
    }

    public function test_delete_item_from_library_index_series(): void
    {
        $series = Series::create([
            'title' => 'Garbage Series',
            'release_year' => 2020,
            'folder_path' => 'C:/test/garbage_series',
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
            'file_path' => 'C:/test/garbage_series/ep1.mkv',
        ]);

        $response = $this->deleteJson("/api/metadata/series/{$series->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseMissing('series', ['id' => $series->id]);
        $this->assertDatabaseMissing('seasons', ['id' => $season->id]);
        $this->assertDatabaseMissing('episodes', ['id' => $episode->id]);
    }

    public function test_fix_match_get_collections_and_update_collection(): void
    {
        $movie = MediaItem::create([
            'title' => 'Test Action Movie',
            'release_year' => 2024,
            'collection_name' => 'Test Franchise',
            'collection_id' => '99999',
            'collection_id_source' => 'tmdb',
            'file_path' => 'C:/test/action/Test Action Movie (2024).mkv',
            'folder_path' => 'C:/test/action',
        ]);

        // 1. Test GET /api/fix-match/collections
        $getRes = $this->getJson('/api/fix-match/collections');
        $getRes->assertStatus(200);
        $getRes->assertJsonStructure([
            'success',
            'collections' => [
                '*' => ['name', 'id', 'source', 'count'],
            ],
        ]);

        // 2. Test updating collection to a new collection
        $postRes = $this->postJson('/api/fix-match/collection', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'collection_mode' => 'new',
            'new_collection_name' => 'Awesome New Saga',
            'collection_external_id' => '123456',
            'collection_source' => 'tmdb',
            'reorganize_folder' => false,
        ]);
        $postRes->assertStatus(200);
        $postRes->assertJson([
            'success' => true,
            'collection_name' => 'Awesome New Saga',
            'collection_id' => '123456',
            'collection_id_source' => 'tmdb',
        ]);

        $this->assertDatabaseHas('media_items', [
            'id' => $movie->id,
            'collection_name' => 'Awesome New Saga',
            'collection_id' => '123456',
            'collection_id_source' => 'tmdb',
        ]);

        // 3. Test detaching from collection
        $detachRes = $this->postJson('/api/fix-match/collection', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'collection_mode' => 'none',
        ]);
        $detachRes->assertStatus(200);
        $detachRes->assertJson([
            'success' => true,
            'collection_name' => null,
            'collection_id' => null,
            'collection_id_source' => null,
        ]);

        $this->assertDatabaseHas('media_items', [
            'id' => $movie->id,
            'collection_name' => null,
            'collection_id' => null,
            'collection_id_source' => null,
        ]);
    }

    public function test_collection_index_and_show_strictly_enforce_two_or_more_movies(): void
    {
        // Franchise with only 1 movie: must NOT appear in collections
        MediaItem::create([
            'title' => 'Single Franchise Movie',
            'collection_name' => 'Single Movie Collection',
            'release_year' => 2021,
            'file_path' => 'C:/test/single.mkv',
        ]);

        // Franchise with 2 movies: MUST appear in collections
        MediaItem::create([
            'title' => 'Dune: Part One',
            'collection_name' => 'Dune Collection',
            'release_year' => 2021,
            'file_path' => 'C:/test/dune1.mkv',
        ]);
        MediaItem::create([
            'title' => 'Dune: Part Two',
            'collection_name' => 'Dune Collection',
            'release_year' => 2024,
            'file_path' => 'C:/test/dune2.mkv',
        ]);

        // Collections Index test
        $resIndex = $this->get(route('collections.index'));
        $resIndex->assertStatus(200);
        $resIndex->assertInertia(fn ($page) => $page->component('Collections/Index')
            ->has('collections', 1)
            ->where('collections.0.name', 'Dune Collection')
        );

        // Direct show route on 1-movie franchise must 404
        $resSingle = $this->get(route('collections.show', 'single-movie-collection'));
        $resSingle->assertStatus(404);

        // Direct show route on 2-movie franchise must 200
        $resDune = $this->get(route('collections.show', 'dune-collection'));
        $resDune->assertStatus(200);
    }

    public function test_incomplete_collection_displays_missing_parts_and_in_progress_status(): void
    {
        // Create 2 movies in Avengers Collection
        MediaItem::create([
            'title' => 'Avengers: Age of Ultron',
            'collection_name' => 'The Avengers Collection',
            'collection_id' => 86311,
            'collection_id_source' => 'tmdb',
            'tmdb_id' => 99861,
            'release_year' => 2015,
            'file_path' => 'C:/test/avengers2.mkv',
        ]);
        MediaItem::create([
            'title' => 'Avengers: Infinity War',
            'collection_name' => 'The Avengers Collection',
            'collection_id' => 86311,
            'collection_id_source' => 'tmdb',
            'tmdb_id' => 299536,
            'release_year' => 2018,
            'file_path' => 'C:/test/avengers3.mkv',
        ]);

        // Mock LibraryGapService to return gap for Avengers Collection
        $mockGapService = $this->mock(LibraryGapService::class);
        $mockGapService->shouldReceive('getGroupedCollectionGaps')->andReturn([
            [
                'collection_id' => 86311,
                'collection_name' => 'The Avengers Collection',
                'total_count' => 4,
                'owned_count' => 2,
                'missing_count' => 2,
                'completion_percent' => 50,
                'missing_movies' => [
                    [
                        'tmdb_id' => 24428,
                        'movie_title' => 'The Avengers',
                        'title' => 'The Avengers',
                        'title_ar' => 'المنتقمون',
                        'release_year' => 2012,
                        'poster_path' => 'https://image.tmdb.org/t/p/w500/avengers1.jpg',
                        'overview' => 'Earths mightiest heroes.',
                    ],
                    [
                        'tmdb_id' => 299534,
                        'movie_title' => 'Avengers: Endgame',
                        'title' => 'Avengers: Endgame',
                        'title_ar' => 'المنتقمون: نهاية اللعبة',
                        'release_year' => 2019,
                        'poster_path' => 'https://image.tmdb.org/t/p/w500/endgame.jpg',
                        'overview' => 'The grave course of events.',
                    ],
                ],
            ],
        ]);

        // 1. Collections Index should show it as in-progress with missing parts
        $resIndex = $this->get(route('collections.index'));
        $resIndex->assertStatus(200);
        $resIndex->assertInertia(fn ($page) => $page->component('Collections/Index')
            ->has('collections', 1)
            ->where('collections.0.name', 'The Avengers Collection')
            ->where('collections.0.is_complete', false)
            ->where('collections.0.movies_count', 2)
            ->where('collections.0.total_parts', 4)
            ->where('collections.0.completion_percentage', 50)
            ->has('collections.0.missing_parts', 2)
            ->where('collections.0.missing_parts.0.title', 'The Avengers')
        );

        // 2. Collections Show should show it as in-progress with missing parts list
        $resShow = $this->get(route('collections.show', 'the-avengers-collection'));
        $resShow->assertStatus(200);
        $resShow->assertInertia(fn ($page) => $page->component('Collections/Show')
            ->where('collection.name', 'The Avengers Collection')
            ->where('collection.is_complete', false)
            ->where('collection.movies_count', 2)
            ->where('collection.total_parts', 4)
            ->where('collection.completion_percentage', 50)
            ->has('collection.missing_parts', 2)
            ->where('collection.missing_parts.0.title', 'The Avengers')
            ->where('collection.missing_parts.1.title', 'Avengers: Endgame')
        );
    }

    public function test_library_acquisition_canonical_destination_and_real_episode_title(): void
    {
        $service = app(LibraryAcquisitionService::class);

        // 1. Pre-seed Series with years & real Episode title in DB
        $series = Series::create([
            'title' => 'Sense8',
            'release_year' => 2015,
            'end_year' => 2018,
            'status' => 'Ended',
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Limbic Resonance',
            'file_path' => 'H:/Entertainment/TV Shows/Sense8 (2015 - 2018)/Season 01/Sense8 - S01E01 - Limbic Resonance [1080p].mkv',
        ]);

        // Destination calculation for episode without title in metadata
        $dest = $service->calculateCanonicalDestination(
            'D:/Downloads/Sense8.S01E01.1080p.mkv',
            'H:/Entertainment/TV Shows',
            'series',
            [
                'series_title' => 'Sense 8', // Test normalization
                'season_number' => 1,
                'episode_number' => 1,
                'resolution' => '1080p',
            ]
        );

        $this->assertEquals(
            'H:/Entertainment/TV Shows/Sense8 (2015 - 2018)/Season 01/Sense8 - S01E01 - Limbic Resonance [1080p].mkv',
            $dest
        );

        // 2. Test Franchise Movie routing to {Collection Name} Collection
        $movieDest = $service->calculateCanonicalDestination(
            'D:/Downloads/Bad.Boys.Ride.or.Die.2024.1080p.mkv',
            'H:/Entertainment/Movies',
            'movie',
            [
                'movie_title' => 'Bad Boys: Ride or Die',
                'release_year' => 2024,
                'genre' => 'Action',
                'collection_name' => 'Bad Boys Collection',
            ]
        );

        $this->assertEquals(
            'H:/Entertainment/Movies/Action/Bad Boys Collection/Bad Boys Ride or Die (2024)/Bad Boys Ride or Die (2024) [1080p].mkv',
            $movieDest
        );
    }

    public function test_collection_index_supports_sorting_and_filtering(): void
    {
        MediaItem::create([
            'title' => 'Avatar',
            'collection_name' => 'Avatar Collection',
            'release_year' => 2009,
            'rating' => 7.9,
            'file_path' => 'C:/test/avatar.mkv',
        ]);
        MediaItem::create([
            'title' => 'Avatar: The Way of Water',
            'collection_name' => 'Avatar Collection',
            'release_year' => 2022,
            'rating' => 7.7,
            'file_path' => 'C:/test/avatar2.mkv',
        ]);

        MediaItem::create([
            'title' => 'Batman Begins',
            'collection_name' => 'The Dark Knight Collection',
            'release_year' => 2005,
            'rating' => 8.2,
            'file_path' => 'C:/test/batman.mkv',
        ]);
        MediaItem::create([
            'title' => 'The Dark Knight',
            'collection_name' => 'The Dark Knight Collection',
            'release_year' => 2008,
            'rating' => 9.0,
            'file_path' => 'C:/test/tdk.mkv',
        ]);

        // 1. Default alphabetical sort (A-Z)
        $resAlpha = $this->get('/collections?sort=name&direction=asc');
        $resAlpha->assertStatus(200);
        $resAlpha->assertInertia(fn ($page) => $page->component('Collections/Index')
            ->where('collections.0.name', 'Avatar Collection')
            ->where('collections.1.name', 'The Dark Knight Collection')
        );

        // 2. Alphabetical descending sort (Z-A)
        $resDesc = $this->get('/collections?sort=name&direction=desc');
        $resDesc->assertStatus(200);
        $resDesc->assertInertia(fn ($page) => $page->component('Collections/Index')
            ->where('collections.0.name', 'The Dark Knight Collection')
            ->where('collections.1.name', 'Avatar Collection')
        );

        // 3. Rating descending sort
        $resRating = $this->get('/collections?sort=rating&direction=desc');
        $resRating->assertStatus(200);
        $resRating->assertInertia(fn ($page) => $page->component('Collections/Index')
            ->where('collections.0.name', 'The Dark Knight Collection')
        );
    }

    public function test_metadata_index_paginates_combined_items_and_returns_pagination_props(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            MediaItem::create([
                'title' => "Movie {$i}",
                'release_year' => 2020,
                'file_path' => "C:/test/movie_{$i}.mkv",
            ]);
        }

        for ($i = 1; $i <= 5; $i++) {
            Series::create([
                'title' => "Series {$i}",
                'release_year' => 2021,
                'folder_path' => "C:/test/series_{$i}",
            ]);
        }

        $page1 = $this->get('/metadata?page=1&per_page=12');
        $page1->assertStatus(200);
        $page1->assertInertia(fn ($page) => $page->component('Metadata/Index')
            ->has('items', 12)
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 2)
            ->where('pagination.per_page', 12)
            ->where('pagination.total', 15)
            ->where('pagination.from', 1)
            ->where('pagination.to', 12)
            ->where('filters.per_page', 12)
        );

        $page2 = $this->get('/metadata?page=2&per_page=12');
        $page2->assertStatus(200);
        $page2->assertInertia(fn ($page) => $page->component('Metadata/Index')
            ->has('items', 3)
            ->where('pagination.current_page', 2)
            ->where('pagination.last_page', 2)
            ->where('pagination.per_page', 12)
            ->where('pagination.total', 15)
            ->where('pagination.from', 13)
            ->where('pagination.to', 15)
        );
    }

    public function test_metadata_missing_arabic_filter_respects_search_term(): void
    {
        MediaItem::create(['title' => 'Dune', 'title_ar' => null, 'file_path' => 'C:/test/dune.mkv']);
        MediaItem::create(['title' => 'Arrival', 'title_ar' => null, 'file_path' => 'C:/test/arrival.mkv']);

        $this->get(route('metadata.index', ['filter' => 'missing_arabic', 'search' => 'Dune']))
            ->assertInertia(fn ($page) => $page->component('Metadata/Index')
                ->has('items', 1)
                ->where('items.0.title', 'Dune')
                ->where('stats.missing_arabic_count', 2)
            );
    }

    public function test_metadata_index_orders_newest_first_across_movies_and_series_on_later_pages(): void
    {
        // 14 items, one created per day: odd days are movies, even days are series.
        $start = now()->startOfDay()->subDays(30);
        for ($day = 1; $day <= 14; $day++) {
            $this->travelTo($start->copy()->addDays($day));
            if ($day % 2 === 1) {
                MediaItem::create(['title' => "Day {$day}", 'file_path' => "C:/test/day_{$day}.mkv"]);
            } else {
                Series::create(['title' => "Day {$day}", 'folder_path' => "C:/test/day_{$day}"]);
            }
        }
        $this->travelBack();

        $this->get('/metadata?page=2&per_page=12')
            ->assertInertia(fn ($page) => $page->component('Metadata/Index')
                ->has('items', 2)
                ->where('items.0.title', 'Day 2')
                ->where('items.0.type', 'series')
                ->where('items.1.title', 'Day 1')
                ->where('items.1.type', 'movie')
                ->where('pagination.total', 14)
                ->where('pagination.last_page', 2)
                ->where('pagination.from', 13)
                ->where('pagination.to', 14)
            );

        $this->get('/metadata?page=1&per_page=12')
            ->assertInertia(fn ($page) => $page
                ->where('items.0.title', 'Day 14')
                ->where('items.11.title', 'Day 3')
                ->where('items.0.seasons_count', 0)
                ->where('items.1.subtitles_count', 0)
            );
    }

    public function test_metadata_index_combines_type_filter_with_search(): void
    {
        MediaItem::create(['title' => 'Breaking Point', 'file_path' => 'C:/test/breaking_point.mkv']);
        Series::create(['title' => 'Breaking Bad', 'folder_path' => 'C:/test/breaking_bad']);
        Series::create(['title' => 'Better Call Saul', 'folder_path' => 'C:/test/bcs']);

        $this->get(route('metadata.index', ['filter' => 'series', 'search' => 'Breaking']))
            ->assertInertia(fn ($page) => $page->component('Metadata/Index')
                ->has('items', 1)
                ->where('items.0.title', 'Breaking Bad')
                ->where('items.0.type', 'series')
                ->where('pagination.total', 1)
                ->where('stats.total_items', 3)
                ->where('filters.filter', 'series')
                ->where('filters.search', 'Breaking')
            );

        $this->get(route('metadata.index', ['filter' => 'movies', 'search' => 'Breaking']))
            ->assertInertia(fn ($page) => $page
                ->has('items', 1)
                ->where('items.0.title', 'Breaking Point')
                ->where('items.0.type', 'movie')
            );
    }

    public function test_metadata_index_clamps_out_of_range_page_to_last_page(): void
    {
        MediaItem::create(['title' => 'Only Movie', 'file_path' => 'C:/test/only.mkv']);

        $this->get('/metadata?page=9')
            ->assertInertia(fn ($page) => $page
                ->has('items', 1)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 1)
            );
    }

    public function test_metadata_stats_are_cached_and_refreshed_after_a_studio_write(): void
    {
        $movie = MediaItem::create(['title' => 'Cached', 'file_path' => 'C:/test/cached.mkv']);

        $this->get('/metadata')->assertInertia(fn ($page) => $page->where('stats.movies_count', 1));

        // A write outside the studio is not visible until the short cache expires...
        MediaItem::create(['title' => 'Elsewhere', 'file_path' => 'C:/test/elsewhere.mkv']);
        $this->get('/metadata')->assertInertia(fn ($page) => $page->where('stats.movies_count', 1));

        // ...but a studio write clears it immediately.
        $this->deleteJson("/api/metadata/movie/{$movie->id}")->assertOk();
        $this->get('/metadata')->assertInertia(fn ($page) => $page->where('stats.movies_count', 1)->where('stats.total_items', 1));

        MediaItem::create(['title' => 'Later', 'file_path' => 'C:/test/later.mkv']);
        $this->travel(61)->seconds();
        $this->get('/metadata')->assertInertia(fn ($page) => $page->where('stats.movies_count', 2));
    }

    public function test_relocate_file_requires_a_new_path(): void
    {
        $movie = MediaItem::create(['title' => 'Lost', 'file_path' => 'C:/test/lost.mkv']);

        $this->postJson("/api/metadata/movie/{$movie->id}/relocate-file", ['new_path' => '  '])
            ->assertStatus(422)
            ->assertJsonPath('message', 'New path is required.');
    }

    public function test_relocate_file_rejects_a_missing_movie_file(): void
    {
        $movie = MediaItem::create(['title' => 'Lost', 'file_path' => 'C:/test/lost.mkv']);

        $this->postJson("/api/metadata/movie/{$movie->id}/relocate-file", ['new_path' => sys_get_temp_dir().'/cmh_missing_'.uniqid().'.mkv'])
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'Specified file does not exist on disk.']);
    }

    public function test_relocate_series_folder_relinks_missing_episodes_by_filename(): void
    {
        $root = str_replace('\\', '/', sys_get_temp_dir().'/cmh_relocate_'.uniqid());
        File::ensureDirectoryExists($root.'/Dark/Season 01');
        File::put($root.'/Dark/Season 01/Dark - S01E01.mkv', 'video');

        $series = Series::create(['title' => 'Dark', 'folder_path' => 'C:/gone/Dark']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Secrets',
            'file_path' => 'C:/gone/Dark/Season 01/Dark - S01E01.mkv',
        ]);

        try {
            $this->postJson("/api/metadata/series/{$series->id}/relocate-file", ['new_path' => $root.'/Dark'])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('message', 'Series folder updated successfully! (Relinked 1 episodes)');

            $this->assertSame($root.'/Dark', $series->fresh()->folder_path);
            $this->assertSame(
                str_replace('\\', '/', realpath($root.'/Dark/Season 01/Dark - S01E01.mkv')),
                $episode->fresh()->file_path
            );
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_rename_file_reports_missing_movie_and_missing_file(): void
    {
        $this->postJson('/api/metadata/movie/999999/rename-file')
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'Movie not found.']);

        $movie = MediaItem::create(['title' => 'Ghost', 'file_path' => 'C:/nowhere/ghost.mkv']);

        $this->postJson("/api/metadata/movie/{$movie->id}/rename-file")
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'Physical file does not exist on disk: C:/nowhere/ghost.mkv']);
    }

    public function test_rename_file_refuses_to_overwrite_an_existing_target(): void
    {
        $root = str_replace('\\', '/', sys_get_temp_dir().'/cmh_rename_clash_'.uniqid());
        File::ensureDirectoryExists($root);
        File::put($root.'/heat.1995.mkv', 'old');
        File::put($root.'/Heat (1995).mkv', 'existing');

        $movie = MediaItem::create(['title' => 'Heat', 'release_year' => 1995, 'file_path' => $root.'/heat.1995.mkv']);

        try {
            $this->postJson("/api/metadata/movie/{$movie->id}/rename-file")
                ->assertStatus(400)
                ->assertJson(['success' => false, 'message' => 'Target file already exists: Heat (1995).mkv']);

            $this->assertFileExists($root.'/heat.1995.mkv');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_monitored_library_root_is_never_treated_as_a_dedicated_movie_folder(): void
    {
        $root = str_replace('\\', '/', sys_get_temp_dir().'/cmh_monitored_'.uniqid());
        File::ensureDirectoryExists($root);
        AppSetting::create([
            'key' => 'scanner_monitored_directories',
            'value' => json_encode([['id' => 'dir-1', 'path' => $root, 'type' => 'movies']]),
        ]);
        $movie = MediaItem::create(['title' => 'Arrival', 'file_path' => $root.'/Arrival.mkv']);

        try {
            $this->assertFalse(app(MediaFileRenamingService::class)->isDedicatedMovieFolder($root, $movie->id));
            $this->assertTrue(app(MediaFileRenamingService::class)->isDedicatedMovieFolder($root.'/Arrival (2016)', $movie->id));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_verify_file_suggests_a_series_folder_from_the_configured_library(): void
    {
        $root = str_replace('\\', '/', sys_get_temp_dir().'/cmh_library_'.uniqid());
        File::ensureDirectoryExists($root.'/TV Shows/Severance (2022)');
        config(['media.library_root' => $root, 'media.series_folder' => 'TV Shows']);

        $series = Series::create(['title' => 'Severance', 'folder_path' => 'C:/gone/Severance']);

        try {
            $this->postJson("/api/metadata/series/{$series->id}/verify-file")
                ->assertOk()
                ->assertJsonPath('exists', false)
                ->assertJsonPath('candidate_path', str_replace('\\', '/', realpath($root.'/TV Shows/Severance (2022)')));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_fix_match_rejects_a_non_numeric_external_collection_id(): void
    {
        $movie = MediaItem::create(['title' => 'Saga Movie']);

        $this->postJson('/api/fix-match/collection', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'collection_mode' => 'new',
            'new_collection_name' => 'Saga',
            'collection_external_id' => 'abc',
            'collection_source' => 'tmdb',
            'reorganize_folder' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('collection_external_id');
    }
}
