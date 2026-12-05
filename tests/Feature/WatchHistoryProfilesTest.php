<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use App\Models\WatchHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Watch progress belongs to one profile: other profiles never see, remove or clear it.
 */
class WatchHistoryProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_is_completed_once_92_percent_has_been_watched(): void
    {
        $movie = MediaItem::create(['title' => 'Threshold Movie', 'release_year' => 2020]);

        $this->postJson(route('api.playback.progress'), [
            'watchable_id' => $movie->id, 'watchable_type' => 'movie', 'progress_seconds' => 91, 'duration_seconds' => 100,
        ])->assertOk();
        $this->assertDatabaseHas('watch_histories', ['watchable_id' => $movie->id, 'is_completed' => false]);

        $this->postJson(route('api.playback.progress'), [
            'watchable_id' => $movie->id, 'watchable_type' => 'movie', 'progress_seconds' => 92, 'duration_seconds' => 100,
        ])->assertOk();
        $this->assertDatabaseHas('watch_histories', ['watchable_id' => $movie->id, 'is_completed' => true]);
        $this->assertDatabaseCount('watch_histories', 1);
    }

    public function test_progress_without_a_duration_is_rejected(): void
    {
        $movie = MediaItem::create(['title' => 'No Duration', 'release_year' => 2020]);

        $this->postJson(route('api.playback.progress'), [
            'watchable_id' => $movie->id, 'watchable_type' => 'movie', 'progress_seconds' => 50, 'duration_seconds' => 0,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('watch_histories', 0);
    }

    public function test_continue_watching_only_lists_the_active_profiles_progress(): void
    {
        $other = User::factory()->create();
        $mine = MediaItem::create(['title' => 'My Movie', 'release_year' => 2020]);
        $theirs = MediaItem::create(['title' => 'Their Movie', 'release_year' => 2020]);
        $this->recordProgress(auth()->id(), $mine);
        $this->recordProgress($other->id, $theirs);

        $titles = collect($this->getJson('/api/watch-history')->assertOk()->json('items'))->pluck('title')->all();

        $this->assertContains('My Movie', $titles);
        $this->assertNotContains('Their Movie', $titles);
    }

    public function test_a_profile_cannot_remove_another_profiles_history_entry(): void
    {
        $other = User::factory()->create();
        $movie = MediaItem::create(['title' => 'Their Movie', 'release_year' => 2020]);
        $theirs = $this->recordProgress($other->id, $movie);

        $this->deleteJson('/api/watch-history/'.$theirs->id);

        $this->assertDatabaseHas('watch_histories', ['id' => $theirs->id]);
    }

    public function test_clearing_history_leaves_other_profiles_untouched(): void
    {
        $other = User::factory()->create();
        $movie = MediaItem::create(['title' => 'Shared Movie', 'release_year' => 2020]);
        $mine = $this->recordProgress(auth()->id(), $movie);
        $theirs = $this->recordProgress($other->id, $movie);

        $this->deleteJson('/api/watch-history')->assertOk();

        $this->assertDatabaseMissing('watch_histories', ['id' => $mine->id]);
        $this->assertDatabaseHas('watch_histories', ['id' => $theirs->id]);
    }

    private function recordProgress(int $userId, MediaItem $movie): WatchHistory
    {
        return WatchHistory::create([
            'user_id' => $userId,
            'watchable_id' => $movie->id,
            'watchable_type' => MediaItem::class,
            'progress_seconds' => 600,
            'duration_seconds' => 3600,
            'is_completed' => false,
            'last_watched_at' => now(),
        ]);
    }
}
