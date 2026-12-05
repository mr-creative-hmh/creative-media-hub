<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Season;
use Illuminate\Support\Facades\Cache;

/**
 * Where the library-wide intro / credits run is: the season and episode it is on, a heartbeat
 * written after every episode, and a stop request the run checks between episodes.
 */
class SegmentDetectionProgress
{
    /** Held while a library-wide run is going, so a second start does nothing. */
    public const LOCK = 'segments.detect_all';

    /** No heartbeat for this long while the lock is held: the run died or hangs. */
    public const STALLED_AFTER_SECONDS = 900;

    protected const STATE_KEY = 'segments.detect_all.state';

    protected const STOP_KEY = 'segments.detect_all.stop';

    public function start(int $seasonsToCheck): void
    {
        Cache::forget(self::STOP_KEY);
        Cache::forever(self::STATE_KEY, [
            'started_at' => now()->toIso8601String(),
            'heartbeat_at' => now()->getTimestamp(),
            'seasons_to_check' => $seasonsToCheck,
            'seasons_done' => 0,
            'series' => null,
            'season_number' => null,
            'episode' => 0,
            'episodes' => 0,
        ]);
    }

    public function season(Season $season, int $seasonsDone): void
    {
        $this->update([
            'series' => $season->series?->title,
            'series_ar' => $season->series?->title_ar ?: $season->series?->title,
            'season_number' => $season->season_number,
            'seasons_done' => $seasonsDone,
            'episode' => 0,
            'episodes' => 0,
        ]);
    }

    public function episode(int $done, int $total): void
    {
        $this->update(['episode' => $done, 'episodes' => $total]);
    }

    public function finish(): void
    {
        Cache::forget(self::STATE_KEY);
        Cache::forget(self::STOP_KEY);
    }

    public function requestStop(): void
    {
        Cache::put(self::STOP_KEY, true, 3600);
    }

    public function stopRequested(): bool
    {
        return (bool) Cache::get(self::STOP_KEY, false);
    }

    /**
     * Clears what a run that died left behind, so a new one can start.
     */
    public function clearStalled(): void
    {
        Cache::lock(self::LOCK)->forceRelease();
        $this->finish();
    }

    /**
     * @return array{
     *     state: 'idle'|'running'|'stopping'|'stalled',
     *     series: ?string,
     *     series_ar: ?string,
     *     season_number: ?int,
     *     episode: int,
     *     episodes: int,
     *     seasons_done: int,
     *     seasons_to_check: int
     * }
     */
    public function status(): array
    {
        $lock = Cache::lock(self::LOCK);
        $held = ! $lock->get();
        if (! $held) {
            $lock->release();
        }

        /** @var array<string, mixed> $saved */
        $saved = $held ? (array) Cache::get(self::STATE_KEY, []) : [];
        $heartbeat = (int) ($saved['heartbeat_at'] ?? now()->getTimestamp());

        $state = match (true) {
            ! $held => 'idle',
            now()->getTimestamp() - $heartbeat > self::STALLED_AFTER_SECONDS => 'stalled',
            $this->stopRequested() => 'stopping',
            default => 'running',
        };

        return [
            'state' => $state,
            'series' => isset($saved['series']) ? (string) $saved['series'] : null,
            'series_ar' => isset($saved['series_ar']) ? (string) $saved['series_ar'] : null,
            'season_number' => isset($saved['season_number']) ? (int) $saved['season_number'] : null,
            'episode' => (int) ($saved['episode'] ?? 0),
            'episodes' => (int) ($saved['episodes'] ?? 0),
            'seasons_done' => (int) ($saved['seasons_done'] ?? 0),
            'seasons_to_check' => (int) ($saved['seasons_to_check'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function update(array $changes): void
    {
        /** @var array<string, mixed> $state */
        $state = (array) Cache::get(self::STATE_KEY, []);
        Cache::forever(self::STATE_KEY, [...$state, ...$changes, 'heartbeat_at' => now()->getTimestamp()]);
    }
}
