<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaSegment;
use App\Models\Season;
use App\Models\Series;
use App\Services\Media\AudioFingerprintService;
use App\Services\Media\IntroCreditsDetectionService;
use App\Services\Media\SegmentDetectionProgress;
use App\Services\Media\SharedAudioSegmentMatcher;
use App\Services\Streaming\WatchHistoryService;
use App\Support\BackgroundArtisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Mockery;
use Tests\TestCase;

class IntroCreditsDetectionTest extends TestCase
{
    use RefreshDatabase;

    private Season $season;

    /** @var list<Episode> */
    private array $episodes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $series = Series::create(['title' => 'Dark']);
        $this->season = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);

        foreach ([1, 2, 3] as $number) {
            $this->episodes[] = Episode::create([
                'series_id' => $series->id,
                'season_id' => $this->season->id,
                'episode_number' => $number,
                'title' => "Episode {$number}",
                'file_path' => tempnam(sys_get_temp_dir(), 'ep'),
                'duration_seconds' => 3000,
            ]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->episodes as $episode) {
            @unlink((string) $episode->file_path);
        }

        parent::tearDown();
    }

    /**
     * @return list<int>
     */
    private function points(int $count, int $seed): array
    {
        mt_srand($seed);

        return array_map(fn (): int => mt_rand(0, 0xFFFFFFFF), range(1, $count));
    }

    /**
     * Each episode: a unique cold open of 100 + 10 * index points, then the same theme (300 points
     * unless given).
     * Its credits window: 1000 unique points, then the same 500-point credits music.
     */
    private function fakeFingerprints(int $themePoints = 300): void
    {
        $theme = $this->points($themePoints, 100);
        $creditsMusic = $this->points(500, 200);
        $byPath = [];
        foreach ($this->episodes as $index => $episode) {
            $byPath[$episode->file_path] = [
                'intro' => [...$this->points(100 + $index * 10, $index + 1), ...$theme, ...$this->points(1000, $index + 10)],
                'credits' => [...$this->points(1000, $index + 20), ...$creditsMusic, ...$this->points(100, $index + 30)],
            ];
        }

        $fake = Mockery::mock(AudioFingerprintService::class);
        $fake->shouldReceive('fingerprint')->andReturnUsing(
            fn (string $path, float $start): array => $byPath[$path][$start > 0 ? 'credits' : 'intro'],
        );
        $this->app->instance(AudioFingerprintService::class, $fake);
    }

    public function test_it_stores_the_shared_intro_and_credits_of_each_episode(): void
    {
        $this->fakeFingerprints();

        $summary = app(IntroCreditsDetectionService::class)->detectSeason($this->season);

        $this->assertSame(['episodes' => 3, 'intros' => 3, 'credits' => 3, 'stopped' => false], $summary);

        $point = SharedAudioSegmentMatcher::SECONDS_PER_POINT;
        $intro = MediaSegment::where('episode_id', $this->episodes[1]->id)->where('type', 'intro')->sole();
        $this->assertEqualsWithDelta(110 * $point, $intro->start_seconds, 0.2);
        $this->assertEqualsWithDelta(410 * $point, $intro->end_seconds, 0.2);
        $this->assertSame('auto', $intro->source);

        $credits = MediaSegment::where('episode_id', $this->episodes[0]->id)->where('type', 'credits')->sole();
        $this->assertEqualsWithDelta(2700 + 1000 * $point, $credits->start_seconds, 0.2);
    }

    public function test_checking_a_season_again_reports_the_segments_it_already_has(): void
    {
        $this->fakeFingerprints();
        $service = app(IntroCreditsDetectionService::class);
        $service->detectSeason($this->season);

        $summary = $service->detectSeason($this->season);

        $this->assertSame(['episodes' => 3, 'intros' => 3, 'credits' => 3, 'stopped' => false], $summary);
    }

    public function test_a_title_song_over_three_minutes_still_counts_as_the_intro(): void
    {
        // About 3 minutes 4 seconds, like the opening song of many Arabic series.
        $this->fakeFingerprints(1490);

        app(IntroCreditsDetectionService::class)->detectSeason($this->season);

        $intro = MediaSegment::where('episode_id', $this->episodes[1]->id)->where('type', 'intro')->sole();
        $this->assertEqualsWithDelta(1490 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $intro->end_seconds - $intro->start_seconds, 1.0);
    }

    public function test_a_shared_opening_over_five_minutes_is_not_taken_as_the_intro(): void
    {
        $this->fakeFingerprints(2500);

        app(IntroCreditsDetectionService::class)->detectSeason($this->season);

        $this->assertSame(0, MediaSegment::where('type', 'intro')->count());
    }

    public function test_seasons_checked_without_any_intro_are_put_back_in_line(): void
    {
        $withIntro = Season::create(['series_id' => $this->season->series_id, 'season_number' => 2, 'title' => 'Season 2']);
        $episode = Episode::create(['series_id' => $this->season->series_id, 'season_id' => $withIntro->id, 'episode_number' => 1, 'title' => 'E1']);
        MediaSegment::factory()->create(['episode_id' => $episode->id]);
        // Adding episodes resets a season's check, so mark both checked afterwards.
        Season::query()->update(['segments_checked_at' => now()]);
        MediaSegment::factory()->credits()->create(['episode_id' => $this->episodes[0]->id]);

        $this->assertSame(1, app(IntroCreditsDetectionService::class)->requeueSeasonsWithoutIntros());

        $this->assertNull($this->season->fresh()->segments_checked_at);
        $this->assertNotNull($withIntro->fresh()->segments_checked_at);
        $this->assertSame(1, MediaSegment::where('episode_id', $this->episodes[0]->id)->count());
    }

    public function test_it_never_overwrites_a_manual_segment(): void
    {
        $this->fakeFingerprints();
        MediaSegment::factory()->manual()->create([
            'episode_id' => $this->episodes[0]->id,
            'start_seconds' => 5,
            'end_seconds' => 50,
        ]);

        app(IntroCreditsDetectionService::class)->detectSeason($this->season, force: true);

        $intro = MediaSegment::where('episode_id', $this->episodes[0]->id)->where('type', 'intro')->sole();
        $this->assertSame(5.0, $intro->start_seconds);
        $this->assertSame('manual', $intro->source);
    }

    public function test_admin_can_set_and_clear_a_segment_by_hand(): void
    {
        $episode = $this->episodes[0];

        $this->putJson(route('api.episodes.segments.update', [$episode, 'intro']), ['start_seconds' => 12, 'end_seconds' => 70])
            ->assertOk()
            ->assertJsonPath('segment.source', 'manual');

        $this->putJson(route('api.episodes.segments.update', [$episode, 'intro']), ['start_seconds' => 80, 'end_seconds' => 70])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_seconds');

        $this->deleteJson(route('api.episodes.segments.destroy', [$episode, 'intro']))->assertOk();
        $this->assertDatabaseCount('media_segments', 0);
    }

    public function test_detection_for_a_series_starts_in_the_background(): void
    {
        $background = Mockery::mock(BackgroundArtisan::class);
        $background->shouldReceive('run')->once()->with('media:detect-segments', ['--series' => $this->season->series_id])->andReturnTrue();
        $this->app->instance(BackgroundArtisan::class, $background);

        $this->postJson(route('api.series.detect-segments', $this->season->series_id))->assertAccepted();
    }

    public function test_the_library_wide_run_checks_each_season_once_until_it_gets_a_new_episode(): void
    {
        $this->fakeFingerprints();

        $this->artisan('media:detect-segments', ['--all' => true])->assertSuccessful();
        $this->assertNotNull($this->season->fresh()->segments_checked_at);
        $this->assertSame(6, MediaSegment::count());

        // Already checked: a second run does not touch the season.
        MediaSegment::query()->delete();
        $this->artisan('media:detect-segments', ['--all' => true])->assertSuccessful();
        $this->assertSame(0, MediaSegment::count());

        // A new episode in the season puts it back in line.
        Episode::create(['series_id' => $this->season->series_id, 'season_id' => $this->season->id, 'episode_number' => 9, 'title' => 'New']);
        $this->assertNull($this->season->fresh()->segments_checked_at);
    }

    public function test_library_wide_detection_starts_in_the_background_and_shows_on_the_health_panel(): void
    {
        $background = Mockery::mock(BackgroundArtisan::class);
        $background->shouldReceive('run')->once()->with('media:detect-segments', ['--all' => true])->andReturnTrue();
        $this->app->instance(BackgroundArtisan::class, $background);

        $this->postJson(route('api.segments.detect-all'))->assertAccepted();

        $this->get(route('analytics.index'))->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('health.intro_detection.checked_seasons', 0)
                ->where('health.intro_detection.total_seasons', 1)
                ->where('health.intro_detection.running', false)
                ->where('health.intro_detection.status', 'warning')));
    }

    public function test_a_fingerprint_never_holds_more_points_than_the_requested_length(): void
    {
        // A broken file tail can make ffmpeg emit hours of audio for a five-minute window.
        Process::fake(['*' => Process::result(output: pack('V*', ...array_fill(0, 100000, 7)))]);

        $points = app(AudioFingerprintService::class)->fingerprint('episode.mkv', 2400, 300);

        $this->assertCount((int) ceil(300 / SharedAudioSegmentMatcher::SECONDS_PER_POINT) + 8, $points);
        Process::assertRan(fn (PendingProcess $process): bool => in_array('asetpts=N/SR/TB,atrim=duration=300', (array) $process->command, true));
    }

    public function test_long_silence_does_not_stop_the_shared_music_from_being_found(): void
    {
        $music = $this->points(400, 300);
        $silence = array_fill(0, 20000, 627964279);

        $found = app(SharedAudioSegmentMatcher::class)->findLongestSharedSegment(
            [...$this->points(200, 1), ...$music, ...$silence],
            [...$this->points(50, 2), ...$music, ...$silence],
        );

        $this->assertNotNull($found);
        // The run ends where the music ends, not at the end of the silence (a start may bridge a short gap).
        $this->assertEqualsWithDelta(200 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $found['first_start'], 3.5);
        $this->assertEqualsWithDelta(600 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $found['first_end'], 0.2);
    }

    public function test_a_season_stopped_part_way_keeps_its_episodes_and_stays_unchecked(): void
    {
        $this->fakeFingerprints();
        $reported = [];

        $summary = app(IntroCreditsDetectionService::class)->detectSeason($this->season, afterEpisode: function (int $done, int $total) use (&$reported): bool {
            $reported[] = "{$done}/{$total}";

            return false;
        });

        $this->assertTrue($summary['stopped']);
        $this->assertSame(['1/3'], $reported);
        $this->assertSame(2, MediaSegment::where('episode_id', $this->episodes[0]->id)->count());
        $this->assertSame(0, MediaSegment::where('episode_id', $this->episodes[1]->id)->count());
        $this->assertNull($this->season->fresh()->segments_checked_at);
    }

    public function test_the_library_wide_run_reports_where_it_is_and_can_be_stopped(): void
    {
        $progress = app(SegmentDetectionProgress::class);
        $lock = Cache::lock(SegmentDetectionProgress::LOCK, 60);
        $lock->get();
        $progress->start(5);
        $progress->season($this->season->load('series'), 2);
        $progress->episode(1, 3);

        $this->getJson(route('api.segments.detect-all.status'))
            ->assertOk()
            ->assertJsonPath('running', true)
            ->assertJsonPath('run.state', 'running')
            ->assertJsonPath('run.series', 'Dark')
            ->assertJsonPath('run.season_number', 1)
            ->assertJsonPath('run.episode', 1)
            ->assertJsonPath('run.episodes', 3)
            ->assertJsonPath('run.seasons_done', 2);

        $this->postJson(route('api.segments.detect-all.stop'))->assertOk();
        $this->assertTrue($progress->stopRequested());
        $this->getJson(route('api.segments.detect-all.status'))->assertJsonPath('run.state', 'stopping');

        $lock->release();
    }

    public function test_a_run_that_stopped_answering_shows_as_stalled_and_can_be_started_again(): void
    {
        $progress = app(SegmentDetectionProgress::class);
        Cache::lock(SegmentDetectionProgress::LOCK, 3600)->get();
        $progress->start(5);
        $this->travel(SegmentDetectionProgress::STALLED_AFTER_SECONDS + 60)->seconds();

        $this->getJson(route('api.segments.detect-all.status'))
            ->assertJsonPath('running', false)
            ->assertJsonPath('run.state', 'stalled')
            ->assertJsonPath('status', 'warning');

        $background = Mockery::mock(BackgroundArtisan::class);
        $background->shouldReceive('run')->once()->andReturnTrue();
        $this->app->instance(BackgroundArtisan::class, $background);

        $this->postJson(route('api.segments.detect-all'))->assertAccepted();
        $this->assertSame('idle', $progress->status()['state']);
    }

    public function test_the_run_logs_each_season_and_keeps_how_it_ended(): void
    {
        $this->fakeFingerprints();

        $this->artisan('media:detect-segments', ['--all' => true])->assertSuccessful();

        $run = app(SegmentDetectionProgress::class)->status();
        $this->assertSame('idle', $run['state']);
        $this->assertSame('completed', $run['last_run']['outcome']);
        $this->assertSame(1, $run['seasons_done']);
        $this->assertSame(3, $run['intros_found']);
        $this->assertSame(3, $run['credits_found']);
        $this->assertContains('Dark S1: 3 intros, 3 credits across 3 episodes.', array_column($run['logs'], 'message'));
    }

    public function test_a_season_that_fails_is_logged_and_the_run_moves_on(): void
    {
        $broken = Season::create(['series_id' => $this->season->series_id, 'season_number' => 0, 'title' => 'Specials']);
        $detector = Mockery::mock(IntroCreditsDetectionService::class);
        $detector->shouldReceive('detectSeason')->andReturnUsing(function (Season $season) use ($broken): array {
            if ($season->is($broken)) {
                throw new \RuntimeException('ffmpeg crashed');
            }
            $season->forceFill(['segments_checked_at' => now()])->save();

            return ['episodes' => 3, 'intros' => 0, 'credits' => 0, 'stopped' => false];
        });
        $this->app->instance(IntroCreditsDetectionService::class, $detector);

        $this->artisan('media:detect-segments', ['--all' => true])->assertSuccessful();

        $this->assertNull($broken->fresh()->segments_checked_at);
        $this->assertNotNull($this->season->fresh()->segments_checked_at);
        $logs = app(SegmentDetectionProgress::class)->status()['logs'];
        $this->assertContains(['error', 'Dark S0: ffmpeg crashed'], array_map(fn (array $line): array => [$line['level'], $line['message']], $logs));
    }

    public function test_the_season_list_shows_what_is_done_running_and_waiting(): void
    {
        $waiting = Season::create(['series_id' => $this->season->series_id, 'season_number' => 2, 'title' => 'Season 2']);
        $running = Season::create(['series_id' => $this->season->series_id, 'season_number' => 3, 'title' => 'Season 3']);
        $this->season->forceFill(['segments_checked_at' => now()])->save();
        MediaSegment::factory()->create(['episode_id' => $this->episodes[0]->id]);
        MediaSegment::factory()->credits()->create(['episode_id' => $this->episodes[0]->id]);
        MediaSegment::factory()->credits()->create(['episode_id' => $this->episodes[1]->id]);

        $lock = Cache::lock(SegmentDetectionProgress::LOCK, 60);
        $lock->get();
        app(SegmentDetectionProgress::class)->start(2);
        app(SegmentDetectionProgress::class)->season($running->load('series'), 0);

        $seasons = $this->getJson(route('api.segments.seasons'))->assertOk()->json('series.0.seasons');
        $lock->release();

        $this->assertSame(['done', 'waiting', 'running'], array_column($seasons, 'state'));
        $this->assertSame([3, 1, 2], [$seasons[0]['episodes'], $seasons[0]['intros'], $seasons[0]['credits']]);
        $this->assertSame($waiting->id, $seasons[1]['id']);
    }

    public function test_the_intro_and_credits_page_renders(): void
    {
        $this->get(route('segments.index'))->assertOk()->assertInertia(fn ($page) => $page->component('Segments/Index'));
    }

    public function test_the_player_playlist_carries_each_episodes_segments(): void
    {
        MediaSegment::factory()->create(['episode_id' => $this->episodes[0]->id, 'start_seconds' => 10, 'end_seconds' => 60]);
        MediaSegment::factory()->credits()->create(['episode_id' => $this->episodes[0]->id, 'start_seconds' => 2900, 'end_seconds' => 3000]);

        $playlist = app(WatchHistoryService::class)->buildPlaylistForWatchable($this->episodes[0]);

        $this->assertEqualsCanonicalizing([
            ['type' => 'intro', 'start' => 10.0, 'end' => 60.0],
            ['type' => 'credits', 'start' => 2900.0, 'end' => 3000.0],
        ], $playlist[0]['segments']);
        $this->assertSame([], $playlist[1]['segments']);
    }

    public function test_the_watch_page_item_carries_its_segments(): void
    {
        MediaSegment::factory()->create(['episode_id' => $this->episodes[0]->id, 'start_seconds' => 10, 'end_seconds' => 60]);

        $this->get(route('watch.episode', $this->episodes[0]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('item.segments', [['type' => 'intro', 'start' => 10, 'end' => 60]]));
    }
}
