<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Season;
use Illuminate\Support\Facades\Cache;

/**
 * Where the library-wide intro / credits run is: the season and episode it is on, a heartbeat
 * written after every episode, a log of each season, a stop request the run checks between
 * episodes, and how the last run ended.
 */
class SegmentDetectionProgress
{
    /** Held while a library-wide run is going, so a second start does nothing. */
    public const LOCK = 'segments.detect_all';

    /** No heartbeat for this long while the lock is held: the run died or hangs. */
    public const STALLED_AFTER_SECONDS = 900;

    /** Log lines kept for the jobs window. */
    protected const MAX_LOG_LINES = 150;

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
            'intros_found' => 0,
            'credits_found' => 0,
            'season_id' => null,
            'series' => null,
            'series_ar' => null,
            'season_number' => null,
            'episode' => 0,
            'episodes' => 0,
            'logs' => [],
            'last_run' => null,
        ]);
        $this->log('info', "Started: {$seasonsToCheck} seasons to check.");
    }

    public function season(Season $season, int $seasonsDone): void
    {
        $this->update([
            'season_id' => $season->id,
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

    /**
     * @param  array{episodes: int, intros: int, credits: int, stopped: bool}  $result
     */
    public function seasonDone(Season $season, array $result): void
    {
        $state = $this->state();
        $this->update([
            'intros_found' => (int) ($state['intros_found'] ?? 0) + $result['intros'],
            'credits_found' => (int) ($state['credits_found'] ?? 0) + $result['credits'],
        ]);

        $name = "{$season->series?->title} S{$season->season_number}";
        if ($result['stopped']) {
            $this->log('warning', "{$name}: paused part-way; it carries on from here next time.");

            return;
        }

        $this->update(['seasons_done' => (int) ($state['seasons_done'] ?? 0) + 1]);
        $this->log(
            $result['intros'] + $result['credits'] > 0 ? 'success' : 'info',
            "{$name}: {$result['intros']} intros, {$result['credits']} credits across {$result['episodes']} episodes.",
        );
    }

    public function log(string $level, string $message): void
    {
        $logs = (array) ($this->state()['logs'] ?? []);
        $logs[] = ['time' => now()->format('H:i:s'), 'level' => $level, 'message' => $message];

        $this->update(['logs' => array_slice($logs, -self::MAX_LOG_LINES)]);
    }

    /**
     * @param  'completed'|'paused'|'interrupted'  $outcome
     */
    public function finish(string $outcome): void
    {
        $this->log($outcome === 'completed' ? 'success' : 'warning', match ($outcome) {
            'completed' => 'Finished: every season is checked.',
            'paused' => 'Paused. Start again to carry on.',
            default => 'The run stopped responding and was cleared.',
        });
        $this->update([
            'last_run' => ['outcome' => $outcome, 'finished_at' => now()->toIso8601String()],
            'season_id' => null,
            'episode' => 0,
            'episodes' => 0,
        ]);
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
        $this->finish('interrupted');
    }

    /**
     * @return array{
     *     state: 'idle'|'running'|'stopping'|'stalled',
     *     season_id: ?int,
     *     series: ?string,
     *     series_ar: ?string,
     *     season_number: ?int,
     *     episode: int,
     *     episodes: int,
     *     seasons_done: int,
     *     seasons_to_check: int,
     *     intros_found: int,
     *     credits_found: int,
     *     started_at: ?string,
     *     last_run: array{outcome: string, finished_at: string}|null,
     *     logs: list<array{time: string, level: string, message: string}>
     * }
     */
    public function status(): array
    {
        $lock = Cache::lock(self::LOCK);
        $held = ! $lock->get();
        if (! $held) {
            $lock->release();
        }

        $saved = $this->state();
        $heartbeat = (int) ($saved['heartbeat_at'] ?? now()->getTimestamp());

        $state = match (true) {
            ! $held => 'idle',
            now()->getTimestamp() - $heartbeat > self::STALLED_AFTER_SECONDS => 'stalled',
            $this->stopRequested() => 'stopping',
            default => 'running',
        };
        $current = $held && isset($saved['season_number']);

        /** @var array{outcome: string, finished_at: string}|null $lastRun */
        $lastRun = $saved['last_run'] ?? null;
        /** @var list<array{time: string, level: string, message: string}> $logs */
        $logs = array_values((array) ($saved['logs'] ?? []));

        return [
            'state' => $state,
            'season_id' => $current && isset($saved['season_id']) ? (int) $saved['season_id'] : null,
            'series' => $current ? (string) $saved['series'] : null,
            'series_ar' => $current ? (string) ($saved['series_ar'] ?? $saved['series']) : null,
            'season_number' => $current ? (int) $saved['season_number'] : null,
            'episode' => $held ? (int) ($saved['episode'] ?? 0) : 0,
            'episodes' => $held ? (int) ($saved['episodes'] ?? 0) : 0,
            'seasons_done' => (int) ($saved['seasons_done'] ?? 0),
            'seasons_to_check' => (int) ($saved['seasons_to_check'] ?? 0),
            'intros_found' => (int) ($saved['intros_found'] ?? 0),
            'credits_found' => (int) ($saved['credits_found'] ?? 0),
            'started_at' => isset($saved['started_at']) ? (string) $saved['started_at'] : null,
            'last_run' => $held ? null : $lastRun,
            'logs' => $logs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function state(): array
    {
        return (array) Cache::get(self::STATE_KEY, []);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function update(array $changes): void
    {
        Cache::forever(self::STATE_KEY, [...$this->state(), ...$changes, 'heartbeat_at' => now()->getTimestamp()]);
    }
}
