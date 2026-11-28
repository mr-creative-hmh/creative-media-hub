<?php

declare(strict_types=1);

namespace App\Services\Streaming;

use App\Models\AppSetting;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * Caps how many full video re-encodes (the CPU-heavy ffmpeg streams) run at once, so several devices
 * streaming at the same time cannot pin the laptop's CPU. Stream copies (-c:v copy) are cheap and uncapped.
 */
class TranscodeSlots
{
    public const DEFAULT_LIMIT = 2;

    /**
     * Upper bound for a single transcode; a slot whose PHP worker was hard-killed frees itself after this.
     */
    protected const SLOT_TTL_SECONDS = 4 * 60 * 60;

    public function limit(): int
    {
        return max(1, (int) AppSetting::get('max_concurrent_transcodes', self::DEFAULT_LIMIT));
    }

    /**
     * Whether the ffmpeg command re-encodes video (as opposed to copying the video stream).
     *
     * @param  array<int, string>  $command
     */
    public function isVideoTranscode(array $command): bool
    {
        $codecIndex = array_search('-c:v', $command, true);

        return $codecIndex !== false && ($command[$codecIndex + 1] ?? null) !== 'copy';
    }

    /**
     * Claim a free slot, or null when every slot is busy. Callers must release the returned lock.
     */
    public function acquire(): ?Lock
    {
        return $this->claimFreeSlot() ?? ($this->reclaimAbandonedSlots() > 0 ? $this->claimFreeSlot() : null);
    }

    protected function claimFreeSlot(): ?Lock
    {
        for ($slot = 0; $slot < $this->limit(); $slot++) {
            $lock = Cache::lock("ffmpeg_transcode_slot:{$slot}", self::SLOT_TTL_SECONDS);

            if ($lock->get()) {
                Cache::put("ffmpeg_transcode_slot:{$slot}:pid", getmypid(), self::SLOT_TTL_SECONDS);
                register_shutdown_function(fn () => $lock->release());

                return $lock;
            }
        }

        return null;
    }

    /**
     * Release slots whose PHP worker no longer exists (hard-killed or restarted mid-stream), which
     * would otherwise refuse every transcode for up to SLOT_TTL_SECONDS.
     */
    protected function reclaimAbandonedSlots(): int
    {
        $reclaimed = 0;
        for ($slot = 0; $slot < $this->limit(); $slot++) {
            $pid = Cache::get("ffmpeg_transcode_slot:{$slot}:pid");
            if (is_int($pid) && $pid > 0 && $pid !== getmypid() && ! $this->processIsAlive($pid)) {
                Cache::lock("ffmpeg_transcode_slot:{$slot}")->forceRelease();
                Cache::forget("ffmpeg_transcode_slot:{$slot}:pid");
                $reclaimed++;
            }
        }

        return $reclaimed;
    }

    protected function processIsAlive(int $pid): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $result = Process::timeout(5)->run(['tasklist', '/FI', "PID eq {$pid}", '/NH', '/FO', 'CSV']);

            return ! $result->successful() || str_contains($result->output(), "\"{$pid}\"");
        }

        return function_exists('posix_kill') ? posix_kill($pid, 0) : true;
    }

    /**
     * Claim a slot for the command when it re-encodes video; abort with 503 when the laptop is already busy.
     *
     * @param  array<int, string>  $command
     */
    public function acquireFor(array $command): ?Lock
    {
        if (! $this->isVideoTranscode($command)) {
            return null;
        }

        $lock = $this->acquire();

        abort_if($lock === null, 503, 'Too many videos are being converted right now. Try again when another stream stops.', ['Retry-After' => '30']);

        return $lock;
    }
}
