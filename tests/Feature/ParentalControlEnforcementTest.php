<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ParentalControlEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $authenticateAsAdmin = false;

    private string $videoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->videoPath = storage_path('framework/testing/parental_'.uniqid().'.mp4');
        File::ensureDirectoryExists(dirname($this->videoPath));
        File::put($this->videoPath, 'video');
    }

    protected function tearDown(): void
    {
        File::delete($this->videoPath);

        parent::tearDown();
    }

    public function test_kids_profile_cannot_open_or_stream_a_restricted_movie(): void
    {
        $restricted = MediaItem::create(['title' => 'Restricted', 'content_rating' => 'R', 'file_path' => $this->videoPath]);
        $this->actingAs(User::factory()->kids()->create());

        $this->get(route('movies.show', $restricted->id))->assertNotFound();
        $this->assertContains($this->get(route('stream.movie', $restricted->id))->status(), [403, 404]);
    }

    public function test_kids_profile_can_open_and_stream_an_allowed_movie(): void
    {
        $allowed = MediaItem::create(['title' => 'Allowed', 'content_rating' => 'G', 'file_path' => $this->videoPath]);
        $this->actingAs(User::factory()->kids()->create());

        $this->get(route('movies.show', $allowed->id))->assertOk();
        $this->get(route('stream.movie', $allowed->id))->assertOk();
    }

    public function test_kids_profile_cannot_stream_episodes_or_subtitles_of_a_restricted_series(): void
    {
        $series = Series::create(['title' => 'Grown Up Show', 'content_rating' => 'TV-MA']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
            'file_path' => $this->videoPath,
        ]);
        $subtitle = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $episode->id,
            'language' => 'en',
            'language_name' => 'English',
            'file_path' => $this->videoPath,
            'format' => 'srt',
        ]);
        $this->actingAs(User::factory()->kids()->create());

        $this->get(route('stream.episode', $episode->id))->assertForbidden();
        $this->get(route('stream.subtitle', $subtitle->id))->assertForbidden();
    }

    public function test_kids_instant_search_and_movie_catalog_hide_restricted_titles(): void
    {
        MediaItem::create(['title' => 'Matrix Restricted', 'content_rating' => 'R', 'file_path' => 'C:/test/r.mkv']);
        MediaItem::create(['title' => 'Matrix Family', 'content_rating' => 'PG', 'file_path' => 'C:/test/pg.mkv']);
        $this->actingAs(User::factory()->kids()->create());

        $search = $this->getJson(route('api.search.instant', ['q' => 'Matrix']))->assertOk();
        $this->assertSame(['Matrix Family'], collect($search->json('movies'))->pluck('title')->all());

        $this->get(route('movies.index'))->assertInertia(fn ($page) => $page
            ->has('movies.data', 1)
            ->where('movies.data.0.title', 'Matrix Family'));
    }

    public function test_profile_with_blocked_genres_cannot_stream_a_movie_in_that_genre(): void
    {
        $movie = MediaItem::create(['title' => 'Scary', 'content_rating' => 'PG', 'file_path' => $this->videoPath]);
        $horror = Genre::create(['name_en' => 'Horror', 'name_ar' => 'رعب', 'slug' => 'horror']);
        $movie->genres()->attach($horror);
        $this->actingAs(User::factory()->create(['blocked_genres' => ['Horror']]));

        $this->assertContains($this->get(route('stream.movie', $movie->id))->status(), [403, 404]);
    }

    public function test_admin_still_sees_restricted_titles(): void
    {
        $restricted = MediaItem::create(['title' => 'Restricted', 'content_rating' => 'R', 'file_path' => $this->videoPath]);
        $this->actingAsAdmin();

        $this->get(route('movies.show', $restricted->id))->assertOk();
        $this->get(route('stream.movie', $restricted->id))->assertOk();
    }

    public function test_stream_requires_a_valid_stream_access_cookie(): void
    {
        $movie = MediaItem::create(['title' => 'Allowed', 'content_rating' => 'G', 'file_path' => $this->videoPath]);
        $user = User::factory()->create();

        $this->get(route('stream.movie', $movie->id))->assertUnauthorized();

        $this->withUnencryptedCookie('stream_access', $user->id.'.'.str_repeat('a', 64))
            ->get(route('stream.movie', $movie->id))
            ->assertUnauthorized();
    }

    public function test_login_issues_the_stream_access_cookie(): void
    {
        $user = User::factory()->withoutPin()->create();

        $this->postJson(route('api.auth.verify-pin'), ['user_id' => $user->id])
            ->assertOk()
            ->assertCookie('stream_access', encrypted: false);
    }
}
