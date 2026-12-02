<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use App\Models\WatchHistory;
use App\Services\Media\ProfileRecommendationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private Genre $scifi;

    private Genre $drama;

    private Genre $horror;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scifi = Genre::create(['name_en' => 'Sci-Fi', 'name_ar' => 'خيال علمي', 'slug' => 'sci-fi']);
        $this->drama = Genre::create(['name_en' => 'Drama', 'name_ar' => 'دراما', 'slug' => 'drama']);
        $this->horror = Genre::create(['name_en' => 'Horror', 'name_ar' => 'رعب', 'slug' => 'horror']);
    }

    /**
     * @param  list<Genre>  $genres
     * @param  array<string, mixed>  $attributes
     */
    private function movie(string $title, array $genres, array $attributes = []): MediaItem
    {
        $movie = MediaItem::create(['title' => $title, 'rating' => 7, ...$attributes]);
        $movie->genres()->attach(array_map(fn (Genre $genre): int => $genre->id, $genres));

        return $movie;
    }

    private function watch(User $user, Model $watchable, int $minutesAgo): void
    {
        WatchHistory::create([
            'user_id' => $user->id,
            'watchable_type' => $watchable::class,
            'watchable_id' => $watchable->getKey(),
            'progress_seconds' => 600,
            'duration_seconds' => 6000,
            'is_completed' => false,
            'last_watched_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<string>
     */
    private function titles(array $cards): array
    {
        return array_map(fn (array $card): string => $card['title'], $cards);
    }

    public function test_because_you_watched_ranks_same_collection_and_shared_genres_first(): void
    {
        $user = User::factory()->create();
        $source = $this->movie('Dune', [$this->scifi, $this->drama], ['collection_name' => 'Dune Collection']);
        $this->movie('Dune Part Two', [$this->scifi], ['collection_name' => 'Dune Collection']);
        $this->movie('Arrival', [$this->scifi, $this->drama]);
        $this->movie('Interstellar', [$this->scifi], ['rating' => 9]);
        $this->movie('Saw', [$this->horror]);
        $series = Series::create(['title' => 'Dark', 'rating' => 8.7]);
        $series->genres()->attach($this->drama->id);
        $this->watch($user, $source, 1);

        $rows = app(ProfileRecommendationService::class)->rowsFor($user);

        $this->assertSame('Dune', $rows['because']['source']['title']);
        $this->assertSame(['Dune Part Two', 'Arrival', 'Interstellar', 'Dark'], $this->titles($rows['because']['items']));
        $this->assertSame('series', $rows['because']['items'][3]['type']);
    }

    public function test_top_picks_follow_recent_genres_and_skip_watched_titles(): void
    {
        $user = User::factory()->create();
        $first = $this->movie('Dune', [$this->scifi]);
        $series = Series::create(['title' => 'Haunting of Hill House']);
        $series->genres()->attach($this->horror->id);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $episode = Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 1, 'title' => 'Pilot']);
        $this->watch($user, $first, 1);
        $this->watch($user, $episode, 30);
        $this->movie('Interstellar', [$this->scifi]);
        $this->movie('Saw', [$this->horror]);
        $this->movie('Notting Hill', [$this->drama]);

        $rows = app(ProfileRecommendationService::class)->rowsFor($user);

        $this->assertSame(['Interstellar'], $this->titles($rows['because']['items']));
        $this->assertSame(['Saw'], $this->titles($rows['top_picks']));
    }

    public function test_a_kids_profile_never_gets_titles_above_its_rating(): void
    {
        $kid = User::factory()->kids()->create();
        $source = $this->movie('Wall-E', [$this->scifi], ['content_rating' => 'G']);
        $this->movie('Alien', [$this->scifi], ['content_rating' => 'R']);
        $this->movie('Lilo & Stitch', [$this->scifi], ['content_rating' => 'PG']);
        $this->watch($kid, $source, 1);
        $this->actingAs($kid);

        $rows = app(ProfileRecommendationService::class)->rowsFor($kid);

        $this->assertSame(['Lilo & Stitch'], $this->titles($rows['because']['items']));
        $this->assertNotContains('Alien', $this->titles($rows['top_picks']));
    }

    public function test_the_dashboard_loads_the_rows_as_a_deferred_prop(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->missing('recommendations')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('recommendations', ['because' => null, 'top_picks' => []])));
    }

    public function test_a_profile_with_no_history_gets_no_rows(): void
    {
        $this->movie('Dune', [$this->scifi]);

        $this->assertSame(
            ['because' => null, 'top_picks' => []],
            app(ProfileRecommendationService::class)->rowsFor(User::factory()->create()),
        );
    }
}
