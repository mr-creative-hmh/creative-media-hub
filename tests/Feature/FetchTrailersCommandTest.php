<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MediaItem;
use App\Models\Series;
use App\Services\Metadata\MetadataAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class FetchTrailersCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_saves_youtube_trailers_for_titles_with_a_tmdb_id(): void
    {
        AppSetting::set('tmdb_api_key', 'test_api_key');
        Http::fake([
            'api.themoviedb.org/3/movie/27205*' => Http::response(['id' => 27205, 'title' => 'Inception', 'videos' => ['results' => [
                ['site' => 'Vimeo', 'type' => 'Trailer', 'key' => 'nope'],
                ['site' => 'YouTube', 'type' => 'Trailer', 'key' => 'YoHD9XEInc0'],
            ]]]),
            'api.themoviedb.org/3/tv/1396*' => Http::response(['id' => 1396, 'name' => 'Breaking Bad', 'videos' => ['results' => []]]),
        ]);

        $movie = MediaItem::create(['title' => 'Inception', 'tmdb_id' => '27205']);
        $untouched = MediaItem::create(['title' => 'Home Video']);
        $series = Series::create(['title' => 'Breaking Bad', 'tmdb_id' => '1396']);

        $this->artisan('media:fetch-trailers')->expectsOutput('Saved 1 trailers.')->assertSuccessful();

        $this->assertSame('https://www.youtube.com/watch?v=YoHD9XEInc0', $movie->fresh()->trailer_url);
        $this->assertNull($untouched->fresh()->trailer_url);
        $this->assertNull($series->fresh()->trailer_url);
    }

    public function test_reparsing_a_movie_keeps_the_trailer_from_the_metadata(): void
    {
        $movie = MediaItem::create(['title' => 'Inception', 'release_year' => 2010]);
        $metadata = Mockery::mock(MetadataAggregator::class);
        $metadata->shouldReceive('aggregateMovieMetadata')->andReturn([
            'title' => 'Inception',
            'trailer_url' => 'https://www.youtube.com/watch?v=YoHD9XEInc0',
        ]);
        $this->app->instance(MetadataAggregator::class, $metadata);

        $this->postJson(route('api.metadata.reparse', ['type' => 'movie', 'id' => $movie->id]))->assertOk();

        $this->assertSame('https://www.youtube.com/watch?v=YoHD9XEInc0', $movie->fresh()->trailer_url);
    }

    public function test_it_fails_without_a_tmdb_key(): void
    {
        config(['services.tmdb.key' => null]);
        AppSetting::set('tmdb_api_key', '');

        $this->artisan('media:fetch-trailers')->assertFailed();
    }
}
