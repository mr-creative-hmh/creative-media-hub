<?php

declare(strict_types=1);

namespace App\Services\Streaming;

use App\Models\AppSetting;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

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
        for ($slot = 0; $slot < $this->limit(); $slot++) {
            $lock = Cache::lock("ffmpeg_transcode_slot:{$slot}", self::SLOT_TTL_SECONDS);

            if ($lock->get()) {
                register_shutdown_function(fn () => $lock->release());

                return $lock;
            }
        }

        return null;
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
