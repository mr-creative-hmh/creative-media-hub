<?php

declare(strict_types=1);

namespace App\Services\Streaming;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Daily watch-time limit for a profile (set by an admin, meant for kids profiles).
 *
 * The player saves progress every 15 s while playing; each save adds the real time since the
 * previous one (at most 20 s), so a paused or closed player stops counting by itself.
 */
class WatchTimeLimitService
{
    /** A gap longer than this means playback stopped in between: nothing is counted. */
    protected const MAX_GAP_SECONDS = 45;

    /** Never count more than this for one save. */
    protected const MAX_STEP_SECONDS = 20;

    public function recordPlayback(User $user): void
    {
        if (! $user->daily_watch_limit_minutes) {
            return;
        }

        $now = now()->getTimestamp();
        $key = 'watch_time.last_ping.'.$user->id;
        $last = Cache::get($key);
        Cache::put($key, $now, self::MAX_GAP_SECONDS * 2);

        $gap = is_numeric($last) ? $now - (int) $last : null;
        if ($gap === null || $gap <= 0 || $gap > self::MAX_GAP_SECONDS) {
            return;
        }

        $today = now()->toDateString();
        DB::table('daily_watch_times')->insertOrIgnore([
            'user_id' => $user->id,
            'watched_on' => $today,
            'seconds' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('daily_watch_times')
            ->where('user_id', $user->id)
            ->where('watched_on', $today)
            ->update([
                'seconds' => DB::raw('seconds + '.min($gap, self::MAX_STEP_SECONDS)),
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{limit_minutes: int, used_seconds: int, remaining_seconds: int, reached: bool}|null null when the profile has no limit
     */
    public function status(User $user): ?array
    {
        $limitMinutes = (int) $user->daily_watch_limit_minutes;
        if ($limitMinutes <= 0) {
            return null;
        }

        $used = (int) DB::table('daily_watch_times')
            ->where('user_id', $user->id)
            ->where('watched_on', now()->toDateString())
            ->value('seconds');
        $remaining = max(0, $limitMinutes * 60 - $used);

        return [
            'limit_minutes' => $limitMinutes,
            'used_seconds' => $used,
            'remaining_seconds' => $remaining,
            'reached' => $remaining === 0,
        ];
    }

    public function hasReachedLimit(?User $user): bool
    {
        return $user !== null && ($this->status($user)['reached'] ?? false);
    }
}
