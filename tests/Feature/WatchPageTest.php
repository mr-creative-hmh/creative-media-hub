<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use App\Models\WatchHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WatchPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_movie_watch_page_resumes_saved_progress_and_lists_the_collection(): void
    {
        $first = MediaItem::create(['title' => 'Mad Max', 'collection_name' => 'Mad Max Collection', 'release_year' => 1979, 'file_path' => 'H:/m1.mkv']);
        $second = MediaItem::create(['title' => 'Furiosa', 'collection_name' => 'Mad Max Collection', 'release_year' => 2024, 'file_path' => 'H:/m2.mkv', 'video_codec' => 'H.264 / AVC']);
        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_type' => MediaItem::class,
            'watchable_id' => $second->id,
            'progress_seconds' => 1200,
            'duration_seconds' => 8800,
        ]);

        $this->get(route('watch.movie', $second))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Watch/Show')
                ->where('item.id', $second->id)
                ->where('item.watchable_type', 'movie')
                ->where('initialProgress', 1200)
                ->where('backUrl', route('movies.show', $second))
                ->has('playlist', 2)
                ->where('playlist.0.id', $first->id)
                ->where('playlist.1.video_codec', 'H.264 / AVC'));
    }

    public function test_explicit_start_time_overrides_saved_progress(): void
    {
        $movie = MediaItem::create(['title' => 'Dune', 'file_path' => 'H:/dune.mkv']);

        $this->get(route('watch.movie', ['mediaItem' => $movie, 't' => 0]))
            ->assertInertia(fn ($page) => $page->where('initialProgress', 0));
    }

    public function test_episode_watch_page_builds_series_playlist_and_returns_to_the_series(): void
    {
        $series = Series::create(['title' => 'Dark Matter']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        $pilot = Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 1, 'title' => 'Pilot', 'file_path' => 'H:/e1.mkv']);
        Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 2, 'title' => 'Second', 'file_path' => 'H:/e2.mkv']);

        $this->get(route('watch.episode', $pilot))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Watch/Show')
                ->where('item.type', 'episode')
                ->where('item.series_title', 'Dark Matter')
                ->where('item.title', 'Dark Matter - Season 1 - Episode 1 - Pilot')
                ->where('backUrl', route('series.show', $series))
                ->has('playlist', 2));
    }

    public function test_return_path_from_the_page_that_opened_the_player_is_used(): void
    {
        $movie = MediaItem::create(['title' => 'Dune', 'file_path' => 'H:/dune.mkv']);

        $this->get(route('watch.movie', ['mediaItem' => $movie, 'from' => '/series?page=2']))
            ->assertInertia(fn ($page) => $page->where('backUrl', '/series?page=2'));
    }

    public function test_external_or_player_return_paths_are_ignored(): void
    {
        $movie = MediaItem::create(['title' => 'Dune', 'file_path' => 'H:/dune.mkv']);

        foreach (['https://evil.test/x', '//evil.test/x', '/watch/movie/9'] as $from) {
            $this->get(route('watch.movie', ['mediaItem' => $movie, 'from' => $from]))
                ->assertInertia(fn ($page) => $page->where('backUrl', route('movies.show', $movie)));
        }
    }

    public function test_kids_profile_cannot_open_a_restricted_title(): void
    {
        $restricted = MediaItem::create(['title' => 'Restricted', 'content_rating' => 'R', 'file_path' => 'H:/r.mkv']);
        $this->actingAs(User::factory()->kids()->create());

        $this->get(route('watch.movie', $restricted))->assertNotFound();
    }
}
