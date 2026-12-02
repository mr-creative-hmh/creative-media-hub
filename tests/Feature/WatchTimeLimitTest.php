<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use App\Services\Streaming\WatchTimeLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WatchTimeLimitTest extends TestCase
{
    use RefreshDatabase;

    private function kidWithLimit(int $minutes): User
    {
        return User::factory()->kids()->create(['daily_watch_limit_minutes' => $minutes]);
    }

    private function usedSecondsToday(User $user): int
    {
        return (int) DB::table('daily_watch_times')->where('user_id', $user->id)->where('watched_on', today()->toDateString())->value('seconds');
    }

    public function test_progress_saves_count_real_playing_time_and_skip_long_gaps(): void
    {
        $kid = $this->kidWithLimit(30);
        $service = app(WatchTimeLimitService::class);

        $this->travelTo(now()->startOfDay()->addHours(10));
        $service->recordPlayback($kid); // first save only starts the clock
        $this->travel(15)->seconds();
        $service->recordPlayback($kid);
        $this->travel(15)->seconds();
        $service->recordPlayback($kid);
        $this->travel(10)->minutes(); // paused for ten minutes
        $service->recordPlayback($kid);
        $this->travel(15)->seconds();
        $service->recordPlayback($kid);

        $this->assertSame(45, $this->usedSecondsToday($kid));
        $this->assertSame(30 * 60 - 45, $service->status($kid)['remaining_seconds']);
    }

    public function test_profiles_without_a_limit_are_not_tracked(): void
    {
        $user = User::factory()->create();

        app(WatchTimeLimitService::class)->recordPlayback($user);
        $this->travel(15)->seconds();
        app(WatchTimeLimitService::class)->recordPlayback($user);

        $this->assertDatabaseCount('daily_watch_times', 0);
        $this->assertNull(app(WatchTimeLimitService::class)->status($user));
    }

    public function test_streams_are_refused_once_the_limit_is_used_up(): void
    {
        $kid = $this->kidWithLimit(15);
        $movie = MediaItem::create(['title' => 'Up', 'content_rating' => 'PG', 'file_path' => 'H:/missing/up.mkv']);
        DB::table('daily_watch_times')->insert(['user_id' => $kid->id, 'watched_on' => today()->toDateString(), 'seconds' => 15 * 60]);
        $this->actingAs($kid);

        $this->get(route('stream.movie', $movie))->assertForbidden();
        $this->get(route('watch.movie', $movie))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('watchTimeLimit.reached', true));
    }

    public function test_the_progress_response_reports_the_remaining_time(): void
    {
        $kid = $this->kidWithLimit(60);
        $movie = MediaItem::create(['title' => 'Up', 'content_rating' => 'PG']);
        $this->actingAs($kid);

        $this->postJson(route('api.playback.progress'), [
            'watchable_id' => $movie->id,
            'watchable_type' => 'movie',
            'progress_seconds' => 30,
            'duration_seconds' => 5000,
        ])->assertOk()->assertJsonPath('time_limit.limit_minutes', 60)->assertJsonPath('time_limit.reached', false);
    }

    public function test_an_admin_sets_and_validates_the_limit(): void
    {
        $kid = $this->kidWithLimit(60);
        $payload = ['name' => $kid->name, 'username' => $kid->username, 'role' => 'user', 'is_kids' => true, 'max_content_rating' => 'PG'];

        $this->putJson(route('api.users.update', $kid), [...$payload, 'daily_watch_limit_minutes' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('daily_watch_limit_minutes');

        $this->putJson(route('api.users.update', $kid), [...$payload, 'daily_watch_limit_minutes' => 90])
            ->assertOk()
            ->assertJsonPath('user.daily_watch_limit_minutes', 90);

        $this->putJson(route('api.users.update', $kid), [...$payload, 'daily_watch_limit_minutes' => null])->assertOk();
        $this->assertNull($kid->fresh()->daily_watch_limit_minutes);
    }
}
