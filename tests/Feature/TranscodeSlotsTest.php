<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\Streaming\TranscodeSlots;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TranscodeSlotsTest extends TestCase
{
    use RefreshDatabase;

    private const TRANSCODE_COMMAND = ['ffmpeg', '-i', 'in.mkv', '-c:v', 'libx264', 'pipe:1'];

    private const COPY_COMMAND = ['ffmpeg', '-i', 'in.mkv', '-c:v', 'copy', 'pipe:1'];

    public function test_transcode_is_refused_with_503_when_every_slot_is_busy(): void
    {
        AppSetting::set('max_concurrent_transcodes', '1');
        $slots = app(TranscodeSlots::class);
        $busySlot = $slots->acquireFor(self::TRANSCODE_COMMAND);

        try {
            $slots->acquireFor(self::TRANSCODE_COMMAND);
            $this->fail('Expected the second transcode to be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }

        $busySlot->release();
        $this->assertNotNull($slots->acquireFor(self::TRANSCODE_COMMAND));
    }

    public function test_a_slot_held_by_a_dead_worker_is_reclaimed(): void
    {
        Process::fake(['*' => Process::result('INFO: No tasks are running which match the specified criteria.')]);
        AppSetting::set('max_concurrent_transcodes', '1');
        $slots = app(TranscodeSlots::class);
        $slots->acquireFor(self::TRANSCODE_COMMAND);
        Cache::put('ffmpeg_transcode_slot:0:pid', 999999);

        $this->assertNotNull($slots->acquireFor(self::TRANSCODE_COMMAND));
    }

    public function test_stream_copies_never_take_a_slot(): void
    {
        AppSetting::set('max_concurrent_transcodes', '1');
        $slots = app(TranscodeSlots::class);
        $slots->acquireFor(self::TRANSCODE_COMMAND);

        $this->assertNull($slots->acquireFor(self::COPY_COMMAND));
    }
}
