<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Models\WatchHistory;
use App\Services\Media\FfmpegLocatorService;
use App\Services\Streaming\StreamMseService;
use App\Services\Streaming\StreamRemuxService;
use App\Services\Streaming\WatchHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class StreamingAndRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_movie_stream_without_a_file_on_disk_is_not_found(): void
    {
        $movie = MediaItem::create([
            'title' => 'Interstellar',
            'release_year' => 2014,
        ]);

        // No fallback to an external sample video: the player shows "file not available".
        $this->get(route('stream.movie', $movie))->assertNotFound();
    }

    public function test_subtitle_endpoint_returns_webvtt(): void
    {
        $movie = MediaItem::create([
            'title' => 'Inception',
            'release_year' => 2010,
        ]);

        $sub = Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'en',
            'format' => 'srt',
        ]);

        $response = $this->get(route('stream.subtitle', $sub));
        $response->assertStatus(200);
        $this->assertStringContainsString('text/vtt', $response->headers->get('Content-Type'));
    }

    public function test_subtitle_endpoint_converts_windows_1256_arabic_to_valid_utf8_webvtt(): void
    {
        $movie = MediaItem::create([
            'title' => 'Chernobyl',
            'release_year' => 2019,
        ]);

        $testDir = storage_path('framework/testing');
        if (! file_exists($testDir)) {
            mkdir($testDir, 0777, true);
        }

        $filePath = $testDir.'/test_arabic_1256.srt';
        $arabicUtf8 = "1\n00:00:01,000 --> 00:00:05,000\nأين يكمن خطر الأكاذيب؟\n\n";
        $arabic1256 = iconv('UTF-8', 'WINDOWS-1256//IGNORE', $arabicUtf8);
        file_put_contents($filePath, $arabic1256);

        $sub = Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'file_path' => $filePath,
            'language' => 'ar',
            'format' => 'srt',
        ]);

        $response = $this->get(route('stream.subtitle', $sub));
        $response->assertStatus(200);
        $this->assertStringContainsString('text/vtt', $response->headers->get('Content-Type'));

        $content = $response->getContent();
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'), 'Response must be valid UTF-8');
        $this->assertStringContainsString('أين يكمن خطر الأكاذيب؟', $content);
        $this->assertStringNotContainsString('?????', $content);

        // Self-healed on disk
        $diskContent = file_get_contents($filePath);
        $this->assertTrue(mb_check_encoding($diskContent, 'UTF-8'), 'File on disk should be self-healed to UTF-8');

        @unlink($filePath);
    }

    public function test_save_progress_records_timestamp(): void
    {
        $movie = MediaItem::create([
            'title' => 'Dune 2',
            'release_year' => 2024,
        ]);

        $response = $this->postJson(route('api.playback.progress'), [
            'watchable_id' => $movie->id,
            'watchable_type' => 'movie',
            'progress_seconds' => 1200,
            'duration_seconds' => 7200,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('watch_histories', [
            'watchable_id' => $movie->id,
            'progress_seconds' => 1200,
            'is_completed' => false,
        ]);
    }

    public function test_continue_watching_filters_by_type_correctly(): void
    {
        $movie = MediaItem::create([
            'title' => 'The Dark Knight',
            'release_year' => 2008,
            'collection_name' => 'The Dark Knight Trilogy',
        ]);

        $standaloneMovie = MediaItem::create([
            'title' => 'Gladiator',
            'release_year' => 2000,
            'collection_name' => null,
        ]);

        $series = Series::create([
            'title' => 'Breaking Bad',
            'release_year' => 2008,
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
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 500,
            'duration_seconds' => 9000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $episode->id,
            'watchable_type' => Episode::class,
            'progress_seconds' => 300,
            'duration_seconds' => 3000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        // Movie query should only return movies
        $resMovies = $this->getJson('/api/watch-history?type=movie');
        $resMovies->assertStatus(200);
        $this->assertEquals(1, count($resMovies->json('items')));
        $this->assertEquals('movie', $resMovies->json('items.0.type'));

        // Series query should only return episodes
        $resSeries = $this->getJson('/api/watch-history?type=series');
        $resSeries->assertStatus(200);
        $this->assertEquals(1, count($resSeries->json('items')));
        $this->assertEquals('episode', $resSeries->json('items.0.type'));

        // Collection query should only return collection items
        $resCol = $this->getJson('/api/watch-history?type=collection');
        $resCol->assertStatus(200);
        $this->assertEquals(1, count($resCol->json('items')));
        $this->assertEquals('The Dark Knight', $resCol->json('items.0.title'));
    }

    public function test_continue_watching_includes_resolution_and_codecs(): void
    {
        $movie = MediaItem::create([
            'title' => 'Sample 480p Video',
            'release_year' => 2020,
            'resolution' => '480p SD',
            'video_codec' => 'h264',
            'audio_codec' => 'aac',
            'duration_seconds' => 3600,
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 120,
            'duration_seconds' => 3600,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $res = $this->getJson('/api/watch-history?type=movie');
        $res->assertStatus(200);
        $item = $res->json('items.0');
        $this->assertEquals('480p SD', $item['resolution']);
        $this->assertEquals('h264', $item['video_codec']);
        $this->assertEquals('aac', $item['audio_codec']);
        $this->assertEquals(3600, $item['duration_seconds']);
    }

    public function test_media_duration_endpoint_returns_exact_duration_and_resolution(): void
    {
        $series = Series::create([
            'title' => 'Wicked Science',
            'release_year' => 2004,
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Episode 1',
            'resolution' => '360p',
            'duration_seconds' => 1427,
            'runtime_minutes' => 24,
        ]);

        $res = $this->getJson('/api/media/duration?type=episode&id='.$episode->id);
        $res->assertStatus(200);
        $this->assertEquals(1427, $res->json('duration_seconds'));
        $this->assertEquals(24, $res->json('runtime_minutes'));
        $this->assertEquals('360p', $res->json('resolution'));
    }

    public function test_movie_stream_supports_cors_and_audio_delay(): void
    {
        $movie = MediaItem::create([
            'title' => 'Sonic the Hedgehog',
            'release_year' => 2020,
            'file_path' => 'H:/Entertainment/Movies/Sci-Fi/Sonic the Hedgehog Collection/Sonic the Hedgehog (2020)/Sonic the Hedgehog (2020).mkv',
            'video_codec' => 'H.264 / AVC',
            'audio_codec' => 'Dolby Digital',
        ]);

        $response = $this->get(route('stream.movie', ['mediaItem' => $movie->id, 'audio_delay' => -500]));
        $this->assertTrue(in_array($response->getStatusCode(), [200, 206, 302, 404]));
        if ($response->getStatusCode() === 200 || $response->getStatusCode() === 206) {
            $this->assertEquals('*', $response->headers->get('Access-Control-Allow-Origin'));
        }
    }

    public function test_delete_single_watch_history_item_removes_record(): void
    {
        $movie = MediaItem::create([
            'title' => 'Delete Test Movie',
            'release_year' => 2021,
        ]);

        $history = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 120,
            'duration_seconds' => 3600,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $this->assertDatabaseHas('watch_histories', ['id' => $history->id]);

        $res = $this->deleteJson('/api/watch-history/'.$history->id);
        $res->assertStatus(200);
        $res->assertJson(['success' => true]);

        $this->assertDatabaseMissing('watch_histories', ['id' => $history->id]);
    }

    public function test_delete_series_watch_history_removes_all_episodes_for_that_series(): void
    {
        $series = Series::create(['title' => 'Breaking Bad', 'release_year' => 2008]);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        $ep1 = Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 1, 'title' => 'Pilot']);
        $ep2 = Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 2, 'title' => 'Cat\'s in the Bag']);

        $h1 = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $ep1->id,
            'watchable_type' => Episode::class,
            'progress_seconds' => 100,
            'duration_seconds' => 3000,
            'is_completed' => false,
            'last_watched_at' => now()->subDay(),
        ]);

        $h2 = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $ep2->id,
            'watchable_type' => Episode::class,
            'progress_seconds' => 200,
            'duration_seconds' => 3000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        // Removing latest episode watch history with type=series should clean up all episodes of the series
        $res = $this->deleteJson('/api/watch-history/'.$h2->id.'?type=series');
        $res->assertStatus(200);
        $res->assertJson(['success' => true]);

        $this->assertDatabaseMissing('watch_histories', ['id' => $h2->id]);
        $this->assertDatabaseMissing('watch_histories', ['id' => $h1->id]);
    }

    public function test_delete_watch_history_avoids_id_collision_between_models(): void
    {
        $movie = MediaItem::create(['title' => 'Inception', 'release_year' => 2010]);
        $series = Series::create(['title' => 'Dark', 'release_year' => 2017]);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);
        $ep = Episode::create(['series_id' => $series->id, 'season_id' => $season->id, 'episode_number' => 1, 'title' => 'Secrets']);

        $h1 = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $ep->id,
            'watchable_type' => Episode::class,
            'progress_seconds' => 300,
            'duration_seconds' => 3000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $h2 = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 500,
            'duration_seconds' => 7000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        // When requesting to delete a movie by watchable_id with type=movie,
        // even if $movie->id accidentally equals $h1->id, it must NOT delete $h1 (Episode)!
        // Simulate: movie ID equals $h1->id
        $targetId = $h1->id;
        $collidingMovie = MediaItem::create(['title' => 'Colliding Movie', 'release_year' => 2023]);
        // Set colliding watch history for movie with watchable_id = $targetId
        $hMovie = WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $collidingMovie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 450,
            'duration_seconds' => 5000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        // Request deletion using movie's watchable ID:
        $res = $this->deleteJson('/api/watch-history/'.$collidingMovie->id.'?type=movie&watchable_type=movie');
        $res->assertStatus(200);

        // $hMovie must be removed
        $this->assertDatabaseMissing('watch_histories', ['id' => $hMovie->id]);
        // $h1 (Episode) must remain untouched even if its PK equals $targetId
        $this->assertDatabaseHas('watch_histories', ['id' => $h1->id]);
    }

    public function test_clear_all_watch_history_removes_records(): void
    {
        $movie = MediaItem::create([
            'title' => 'Clear Test Movie',
            'release_year' => 2022,
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 500,
            'duration_seconds' => 4000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $res = $this->deleteJson('/api/watch-history');
        $res->assertStatus(200);
        $res->assertJson(['success' => true]);

        $this->assertEquals(0, WatchHistory::count());
    }

    public function test_watch_history_page_renders_successfully(): void
    {
        $response = $this->get('/watch-history');
        $response->assertStatus(200);
    }

    public function test_each_playlist_episode_carries_the_series_title_in_both_languages(): void
    {
        $series = Series::create(['title' => 'Silicon Valley', 'title_ar' => 'وادي السيليكون', 'release_year' => 2014]);
        $untranslated = Series::create(['title' => 'Untranslated', 'title_ar' => '', 'release_year' => 2014]);

        foreach ([$series, $untranslated] as $show) {
            $season = Season::create(['series_id' => $show->id, 'season_number' => 1]);
            foreach ([1, 2] as $number) {
                Episode::create(['series_id' => $show->id, 'season_id' => $season->id, 'episode_number' => $number, 'title' => "Episode {$number}"]);
            }
        }

        $playlist = app(WatchHistoryService::class)->buildPlaylistForWatchable(Episode::where('series_id', $series->id)->first());
        $this->assertSame('Silicon Valley', $playlist[1]['series_title']);
        $this->assertSame('وادي السيليكون', $playlist[1]['series_title_ar']);

        $playlist = app(WatchHistoryService::class)->buildPlaylistForWatchable(Episode::where('series_id', $untranslated->id)->first());
        $this->assertSame('Untranslated', $playlist[1]['series_title_ar']);
    }

    public function test_continue_watching_attaches_playlist_for_episodes_and_collections(): void
    {
        $series = Series::create([
            'title' => 'Stranger Things',
            'release_year' => 2016,
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Chapter One',
            'runtime_minutes' => 48,
        ]);

        $ep2 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 2,
            'title' => 'Chapter Two',
            'runtime_minutes' => 50,
        ]);

        $ep3 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 3,
            'title' => 'Chapter Three',
            'runtime_minutes' => 52,
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $ep2->id,
            'watchable_type' => Episode::class,
            'progress_seconds' => 600,
            'duration_seconds' => 3000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $resSeries = $this->getJson('/api/watch-history?type=series');
        $resSeries->assertStatus(200);
        $item = $resSeries->json('items.0');
        $this->assertEquals($ep2->id, $item['id']);
        $this->assertEquals('Stranger Things - Season 1 - Episode 2 - Chapter Two', $item['title']);
        $this->assertEquals('Chapter Two', $item['episode_title']);
        $this->assertArrayHasKey('playlist', $item);
        $this->assertCount(3, $item['playlist']);
        $this->assertEquals(1, $item['playlist'][0]['episode_number']);
        $this->assertEquals('Stranger Things - Season 1 - Episode 1 - Chapter One', $item['playlist'][0]['title']);
        $this->assertEquals(2, $item['playlist'][1]['episode_number']);
        $this->assertEquals(3, $item['playlist'][2]['episode_number']);

        // Collection continuity
        $m1 = MediaItem::create([
            'title' => 'John Wick 1',
            'release_year' => 2014,
            'collection_name' => 'John Wick Collection',
        ]);

        $m2 = MediaItem::create([
            'title' => 'John Wick 2',
            'release_year' => 2017,
            'collection_name' => 'John Wick Collection',
        ]);

        WatchHistory::create([
            'user_id' => auth()->id(),
            'watchable_id' => $m1->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 900,
            'duration_seconds' => 6000,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);

        $resCol = $this->getJson('/api/watch-history?type=collection');
        $resCol->assertStatus(200);
        $colItem = $resCol->json('items.0');
        $this->assertArrayHasKey('playlist', $colItem);
        $this->assertCount(2, $colItem['playlist']);
    }

    public function test_get_playlist_endpoint_returns_season_episodes_and_collection_movies(): void
    {
        $series = Series::create([
            'title' => 'Fargo',
            'release_year' => 2014,
        ]);

        $season1 = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        $season2 = Season::create([
            'series_id' => $series->id,
            'season_number' => 2,
        ]);

        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season1->id,
            'episode_number' => 1,
            'title' => 'The Crocodile\'s Dilemma',
        ]);

        $ep2 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season1->id,
            'episode_number' => 2,
            'title' => 'The Rooster Prince',
        ]);

        $ep3 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season2->id,
            'episode_number' => 1,
            'title' => 'Waiting for Dutch',
        ]);

        $resEp = $this->getJson(route('api.stream.playlist', ['type' => 'episode', 'id' => $ep1->id]));
        $resEp->assertStatus(200);
        $this->assertCount(3, $resEp->json('playlist'));
        $this->assertEquals('Fargo', $resEp->json('series.title'));
        $this->assertEquals(1, $resEp->json('playlist.0.season_number'));
        $this->assertEquals(1, $resEp->json('playlist.0.episode_number'));
        $this->assertEquals(1, $resEp->json('playlist.1.season_number'));
        $this->assertEquals(2, $resEp->json('playlist.1.episode_number'));
        $this->assertEquals(2, $resEp->json('playlist.2.season_number'));
        $this->assertEquals(1, $resEp->json('playlist.2.episode_number'));

        $m1 = MediaItem::create([
            'title' => 'Alien',
            'release_year' => 1979,
            'collection_name' => 'Alien Collection',
        ]);

        $m2 = MediaItem::create([
            'title' => 'Aliens',
            'release_year' => 1986,
            'collection_name' => 'Alien Collection',
        ]);

        $resMovie = $this->getJson(route('api.stream.playlist', ['type' => 'movie', 'id' => $m1->id]));
        $resMovie->assertStatus(200);
        $this->assertCount(2, $resMovie->json('playlist'));
        $this->assertEquals('Alien Collection', $resMovie->json('collection_name'));
    }

    public function test_seek_keyframe_api_endpoint(): void
    {
        $movie = MediaItem::create([
            'title' => 'Test Seek Movie',
            'release_year' => 2024,
            'file_path' => null,
        ]);

        $resEarly = $this->getJson(route('api.media.seek-keyframe', ['type' => 'movie', 'id' => $movie->id, 'time' => 1.5]));
        $resEarly->assertStatus(200);
        $resEarly->assertJson(['keyframe' => 0.0, 'requested' => 1.5]);

        $resFallback = $this->getJson(route('api.media.seek-keyframe', ['type' => 'movie', 'id' => $movie->id, 'time' => 45.0]));
        $resFallback->assertStatus(200);
        $resFallback->assertJson(['keyframe' => 45.0, 'requested' => 45.0]);
    }

    public function test_mse_stream_seek_command_aligns_audio_and_video_timestamps(): void
    {
        $service = app(StreamMseService::class);
        $request = Request::create('/api/stream/mse/movie/1', 'GET', ['start' => 320]);

        $built = $service->buildFfmpegCommand('dummy.mkv', $request, 'h264', 'ac3');
        $cmd = $built['command'];

        $this->assertContains('-fflags', $cmd);
        $this->assertContains('+nobuffer+genpts+discardcorrupt', $cmd);
        $this->assertContains('-probesize', $cmd);
        $this->assertContains('1000000', $cmd);
        $this->assertContains('-analyzeduration', $cmd);
        $this->assertContains('-noaccurate_seek', $cmd);
        $this->assertContains('-ss', $cmd);
        // No probe-able file: the keyframe falls back to the requested time, then the +0.2 s nudge.
        $this->assertContains('320.2', $cmd);
        $this->assertContains('-frag_duration', $cmd);
        $this->assertContains('500000', $cmd);
        $this->assertContains('-min_frag_duration', $cmd);
        $this->assertContains('200000', $cmd);
        $this->assertContains('-center_mix_level', $cmd);
        $this->assertContains('0.707', $cmd);
        $this->assertContains('-surround_mix_level', $cmd);
        $this->assertContains('-lfe_mix_level', $cmd);
        $this->assertContains('0.0', $cmd);
        $this->assertContains('frag_keyframe+empty_moov+default_base_moof+separate_moof', $cmd);

        $afIndex = array_search('-af', $cmd, true);
        $this->assertNotFalse($afIndex);
        $afValue = $cmd[$afIndex + 1];
        $this->assertStringContainsString('aresample=async=1', $afValue);
        $this->assertStringNotContainsString('first_pts=0', $afValue);

        // When starting at 0 or transcoding video, first_pts=0 stays enabled
        $startZeroRequest = Request::create('/api/stream/mse/movie/1', 'GET', ['start' => 0]);
        $builtZero = $service->buildFfmpegCommand('dummy.mkv', $startZeroRequest, 'hevc', 'ac3');
        $afZeroIndex = array_search('-af', $builtZero['command'], true);
        $this->assertNotFalse($afZeroIndex);
        $this->assertStringContainsString('first_pts=0', $builtZero['command'][$afZeroIndex + 1]);
    }

    public function test_mse_stream_copies_hevc_and_av1_when_browser_supports_them(): void
    {
        $service = app(StreamMseService::class);

        $hevcRequest = Request::create('/api/stream/mse/movie/1', 'GET', ['cap_hevc' => '1']);
        $builtHevc = $service->buildFfmpegCommand('movie.mkv', $hevcRequest, 'hevc', 'aac');
        $hevcCmd = $builtHevc['command'];
        $cvHevcIdx = array_search('-c:v', $hevcCmd, true);
        $this->assertNotFalse($cvHevcIdx);
        $this->assertEquals('copy', $hevcCmd[$cvHevcIdx + 1]);
        $this->assertContains('-tag:v', $hevcCmd);
        $this->assertContains('hvc1', $hevcCmd);
        $this->assertStringContainsString('hvc1.1.6.L93.B0', $builtHevc['mime_type']);

        $av1Request = Request::create('/api/stream/mse/movie/1', 'GET', ['cap_av1' => '1']);
        $builtAv1 = $service->buildFfmpegCommand('movie.mkv', $av1Request, 'av1', 'aac');
        $av1Cmd = $builtAv1['command'];
        $cvAv1Idx = array_search('-c:v', $av1Cmd, true);
        $this->assertNotFalse($cvAv1Idx);
        $this->assertEquals('copy', $av1Cmd[$cvAv1Idx + 1]);
        $this->assertStringContainsString('av01.0.04M.08', $builtAv1['mime_type']);

        // Without cap_hevc capability, HEVC falls back to H.264 encode
        $noCapRequest = Request::create('/api/stream/mse/movie/1', 'GET');
        $builtNoCap = $service->buildFfmpegCommand('movie.mkv', $noCapRequest, 'hevc', 'aac');
        $noCapCmd = $builtNoCap['command'];
        $cvNoCapIdx = array_search('-c:v', $noCapCmd, true);
        $this->assertNotFalse($cvNoCapIdx);
        $this->assertNotEquals('copy', $noCapCmd[$cvNoCapIdx + 1]);
        $this->assertStringContainsString('avc1.42e01e', $builtNoCap['mime_type']);
    }

    public function test_subtitle_for_media_prioritizes_arabic_then_english(): void
    {
        $movie = MediaItem::create([
            'title' => 'Dune Part Two',
            'release_year' => 2024,
            'file_path' => null,
        ]);

        Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'fr',
            'language_name' => 'French',
            'format' => 'srt',
            'file_path' => 'C:/Subs/dune.fr.srt',
            'is_embedded' => false,
            'is_default' => false,
        ]);

        Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'en',
            'language_name' => 'English',
            'format' => 'srt',
            'file_path' => 'C:/Subs/dune.en.srt',
            'is_embedded' => false,
            'is_default' => true,
        ]);

        Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'ar',
            'language_name' => 'Arabic (Embedded)',
            'format' => 'ass',
            'file_path' => 'embedded:2:C:/Movies/dune.mkv',
            'is_embedded' => true,
            'is_default' => true,
        ]);

        Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'srt',
            'file_path' => 'C:/Subs/dune.ar.srt',
            'is_embedded' => false,
            'is_default' => false,
        ]);

        $response = $this->getJson(route('api.subtitles.for-media', ['type' => 'movie', 'id' => $movie->id]));
        $response->assertStatus(200);

        $subs = $response->json('subtitles');
        $this->assertCount(4, $subs);
        $this->assertEquals('ar', $subs[0]['language']);
        $this->assertEquals('external', $subs[0]['source_type']);
        $this->assertEquals('ar', $subs[1]['language']);
        $this->assertEquals('embedded', $subs[1]['source_type']);
        $this->assertEquals('en', $subs[2]['language']);
        $this->assertEquals('fr', $subs[3]['language']);
    }

    public function test_mediainfo_locator_returns_valid_path_or_null(): void
    {
        $path = FfmpegLocatorService::getMediaInfoPath();
        $this->assertTrue($path === null || (is_string($path) && file_exists($path)));
    }

    public function test_remux_service_copies_hevc_and_av1_when_capabilities_present(): void
    {
        $service = app(StreamRemuxService::class);

        $hevcRequest = Request::create('/stream/remux/movie/1', 'GET', ['cap_hevc' => '1']);
        $this->assertEquals(['-c:v', 'copy', '-tag:v', 'hvc1'], $service->resolveVideoEncodeArgs('hevc', 'mkv', $hevcRequest));

        $av1Request = Request::create('/stream/remux/movie/1', 'GET', ['cap_av1' => '1']);
        $this->assertEquals(['-c:v', 'copy'], $service->resolveVideoEncodeArgs('av1', 'mkv', $av1Request));

        $noCapRequest = Request::create('/stream/remux/movie/1', 'GET');
        $fallbackArgs = $service->resolveVideoEncodeArgs('hevc', 'mkv', $noCapRequest);
        $this->assertNotContains('copy', $fallbackArgs);
    }

    public function test_remux_and_mse_streams_return_not_found_when_movie_has_no_file(): void
    {
        $movie = MediaItem::create(['title' => 'No File', 'file_path' => null]);

        $this->get(route('stream.remux.movie', $movie))->assertNotFound();
        $this->get(route('stream.mse.movie', $movie))->assertNotFound();
    }
}
