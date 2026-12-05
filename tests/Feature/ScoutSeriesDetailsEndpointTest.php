<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Season;
use App\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScoutSeriesDetailsEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('tmdb_api_key', 'test_api_key');
    }

    public function test_series_details_lists_seasons_and_marks_the_owned_ones(): void
    {
        Http::fake([
            'api.themoviedb.org/3/tv/1396*' => Http::response([
                'id' => 1396,
                'name' => 'Breaking Bad',
                'original_name' => 'Breaking Bad',
                'overview' => 'A chemistry teacher turns to crime.',
                'poster_path' => '/bb.jpg',
                'backdrop_path' => '/bb_bg.jpg',
                'first_air_date' => '2008-01-20',
                'seasons' => [
                    ['season_number' => 0, 'name' => 'Specials', 'episode_count' => 9, 'poster_path' => '/s0.jpg'],
                    ['season_number' => 1, 'name' => 'Season 1', 'episode_count' => 7, 'air_date' => '2008-01-20', 'poster_path' => '/s1.jpg'],
                    ['season_number' => 2, 'name' => 'Season 2', 'episode_count' => 13, 'air_date' => '2009-03-08', 'poster_path' => null],
                ],
            ], 200),
        ]);

        $series = Series::create(['title' => 'Breaking Bad', 'tmdb_id' => 1396]);
        Season::create(['series_id' => $series->id, 'season_number' => 1]);

        $response = $this->getJson('/api/scout/discover/series-details?tmdb_id=1396');

        $response->assertOk()
            ->assertJsonPath('series.tmdb_id', 1396)
            ->assertJsonPath('series.title', 'Breaking Bad')
            ->assertJsonPath('series.in_library', true)
            ->assertJsonPath('series.local_id', $series->id)
            ->assertJsonPath('series.poster_path', 'https://image.tmdb.org/t/p/w780/bb.jpg')
            ->assertJsonCount(2, 'seasons')
            ->assertJsonPath('seasons.0.season_number', 1)
            ->assertJsonPath('seasons.0.name', 'Season 1')
            ->assertJsonPath('seasons.0.episode_count', 7)
            ->assertJsonPath('seasons.0.poster_path', 'https://image.tmdb.org/t/p/w500/s1.jpg')
            ->assertJsonPath('seasons.0.in_library', true)
            ->assertJsonPath('seasons.1.season_number', 2)
            ->assertJsonPath('seasons.1.poster_path', null)
            ->assertJsonPath('seasons.1.in_library', false);
    }

    public function test_series_details_returns_404_when_tmdb_does_not_know_the_series(): void
    {
        Http::fake([
            'api.themoviedb.org/*' => Http::response(['status_message' => 'not found'], 404),
        ]);

        $this->getJson('/api/scout/discover/series-details?tmdb_id=999999')
            ->assertNotFound()
            ->assertJson(['error' => 'Series not found on TMDb']);
    }

    public function test_series_details_requires_a_numeric_tmdb_id(): void
    {
        Http::fake();

        $this->getJson('/api/scout/discover/series-details?tmdb_id=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tmdb_id');

        Http::assertNothingSent();
    }
}
