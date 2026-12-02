<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use App\Services\ParentalControlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_successfully(): void
    {
        $response = $this->get('/dashboard');
        $response->assertStatus(200);
        $response->assertDontSee('@routes');
    }

    public function test_movies_index_renders_successfully(): void
    {
        $response = $this->get(route('movies.index'));
        $response->assertStatus(200);
        $response->assertDontSee('@routes');
    }

    public function test_dashboard_featured_media_contains_correct_types_and_series_first_episode(): void
    {
        $movie = MediaItem::create([
            'title' => 'Inception',
            'backdrop_path' => '/backdrop.jpg',
            'rating' => 9.0,
            'release_year' => 2010,
        ]);

        $series = Series::create([
            'title' => 'Breaking Bad',
            'backdrop_path' => '/bb-backdrop.jpg',
            'rating' => 9.5,
            'release_year' => 2008,
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
            'title' => 'Season 1',
        ]);

        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
        ]);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);

        $featured = $response->viewData('page')['props']['featuredMedia'];
        $this->assertNotEmpty($featured);

        $seriesFeatured = collect($featured)->firstWhere('type', 'series');
        $this->assertNotNull($seriesFeatured);
        $this->assertEquals('Breaking Bad', $seriesFeatured['title']);
        $this->assertNotNull($seriesFeatured['first_episode']);
        $this->assertEquals('Pilot', $seriesFeatured['first_episode']['title']);

        $movieFeatured = collect($featured)->firstWhere('type', 'movie');
        $this->assertNotNull($movieFeatured);
        $this->assertEquals('Inception', $movieFeatured['title']);
        $this->assertEquals('media_item', $movieFeatured['watchable_type']);
    }

    public function test_dashboard_sends_lean_props_with_the_fields_the_page_reads(): void
    {
        $scifi = Genre::create(['name_en' => 'Sci-Fi', 'name_ar' => 'خيال علمي', 'slug' => 'sci-fi']);
        $movie = MediaItem::create([
            'title' => 'Arrival',
            'poster_path' => '/arrival.jpg',
            'rating' => 8.0,
            'release_year' => 2016,
            'file_path' => 'H:/Movies/Arrival.mkv',
            'file_size_bytes' => 1024,
            'overview' => 'Linguist meets heptapods.',
        ]);
        $movie->genres()->attach($scifi->id);
        $movie->subtitles()->create([
            'language' => 'ar',
            'file_path' => 'H:/Movies/Arrival.ar.srt',
        ]);
        $series = Series::create(['title' => 'Dark', 'poster_path' => '/dark.jpg', 'rating' => 8.7, 'release_year' => 2017]);
        Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);

        $props = $this->get('/dashboard')->assertOk()->viewData('page')['props'];

        $recent = $props['recentlyAddedMovies'][0];
        $this->assertSame('Arrival', $recent['title']);
        $this->assertSame('H:/Movies/Arrival.mkv', $recent['file_path']);
        $this->assertSame('Linguist meets heptapods.', $recent['overview']);
        $this->assertSame('Sci-Fi', $recent['genres'][0]['name_en']);
        $this->assertSame('ar', $recent['subtitles'][0]['language']);
        $this->assertArrayNotHasKey('file_path', $recent['subtitles'][0]);
        $this->assertArrayNotHasKey('file_size_bytes', $recent);
        $this->assertArrayNotHasKey('mood_tags', $recent);

        $popular = $props['popularSeries'][0];
        $this->assertSame('Dark', $popular['title']);
        $this->assertCount(1, $popular['seasons']);

        $featuredMovie = collect($props['featuredMedia'])->firstWhere('type', 'movie');
        $this->assertSame($movie->id, $featuredMovie['watchable_id']);
        $this->assertSame('/arrival.jpg', $featuredMovie['poster_path']);

        $vibe = collect($props['vibes'])->firstWhere('id', 'mind-bending');
        $this->assertSame(1, $vibe['match_count']);
        $this->assertSame(
            ['id' => $movie->id, 'title' => 'Arrival', 'title_ar' => null, 'slug' => $movie->slug, 'poster_path' => '/arrival.jpg', 'release_year' => 2016, 'rating' => $movie->fresh()->rating, 'resolution' => $movie->fresh()->resolution, 'type' => 'movie'],
            $vibe['matches'][0],
        );
        $this->assertCount(5, $props['vibes']);
    }

    public function test_kids_profile_dashboard_hides_restricted_titles_and_uses_its_own_vibe_cache(): void
    {
        $action = Genre::create(['name_en' => 'Action', 'name_ar' => 'أكشن', 'slug' => 'action']);
        $restricted = MediaItem::create(['title' => 'Rated R Action', 'poster_path' => '/r.jpg', 'rating' => 9.0, 'content_rating' => 'R']);
        $family = MediaItem::create(['title' => 'Family Action', 'poster_path' => '/g.jpg', 'rating' => 6.0, 'content_rating' => 'G']);
        $restricted->genres()->attach($action->id);
        $family->genres()->attach($action->id);

        $adminProps = $this->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertTrue(Cache::has('dashboard.vibes.all'));
        $this->assertContains('Rated R Action', $this->titlesIn($adminProps));

        $kid = User::factory()->kids()->create();
        $kidsScope = app(ParentalControlService::class)->cacheScopeKey($kid);
        $this->assertNotSame('all', $kidsScope);

        $kidsProps = $this->actingAs($kid)->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertTrue(Cache::has("dashboard.vibes.{$kidsScope}"));

        $kidsTitles = $this->titlesIn($kidsProps);
        $this->assertNotContains('Rated R Action', $kidsTitles);
        $this->assertContains('Family Action', $kidsTitles);

        $adrenaline = collect($kidsProps['vibes'])->firstWhere('id', 'adrenaline');
        $this->assertSame(['Family Action'], array_column($adrenaline['matches'], 'title'));
    }

    /**
     * Every movie/series title shown anywhere on the dashboard.
     *
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private function titlesIn(array $props): array
    {
        return collect($props['featuredMedia'])
            ->concat($props['recentlyAddedMovies'])
            ->concat($props['popularSeries'])
            ->concat(collect($props['vibes'])->pluck('matches')->flatten(1))
            ->pluck('title')
            ->unique()
            ->values()
            ->all();
    }
}
