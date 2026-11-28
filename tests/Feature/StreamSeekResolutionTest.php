<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Services\Scanner\MediaProbeService;
use App\Services\Streaming\StreamMseService;
use App\Services\Streaming\StreamRemuxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Resume/seek must start the stream exactly on a keyframe the player knows about. Measured on a real
 * H.264/MKV file: `-ss <keyframe>` lands one GOP early (1.4–3.3 s), while `-noaccurate_seek
 * -ss <keyframe + 0.2>` starts exactly on the keyframe with audio and video within ~10 ms.
 */
class StreamSeekResolutionTest extends TestCase
{
    use RefreshDatabase;

    private const KEYFRAME = 1199.495;

    private function remuxWithKeyframe(float $keyframe = self::KEYFRAME): StreamRemuxService
    {
        $service = new class extends StreamRemuxService
        {
            public float $keyframe = 0.0;

            public function findPrecedingKeyframe(string $filePath, float $time): float
            {
                return $this->keyframe;
            }
        };
        $service->keyframe = $keyframe;
        $this->app->instance(StreamRemuxService::class, $service);

        return $service;
    }

    public function test_copied_video_seeks_just_past_the_keyframe_and_reports_the_keyframe_as_start(): void
    {
        $seek = $this->remuxWithKeyframe()->resolveSeek('movie.mkv', 1200.0, true, 'media', 1);

        $this->assertSame(['-noaccurate_seek', '-ss', '1199.695'], $seek['seek_args']);
        $this->assertSame(self::KEYFRAME, $seek['start']);
    }

    public function test_reencoded_video_seeks_to_the_exact_requested_time(): void
    {
        $seek = $this->remuxWithKeyframe()->resolveSeek('movie.mkv', 1200.0, false, 'media', 1);

        $this->assertSame(['-ss', '1200'], $seek['seek_args']);
        $this->assertSame(1200.0, $seek['start']);
    }

    public function test_starting_from_the_beginning_needs_no_seek(): void
    {
        $seek = $this->remuxWithKeyframe()->resolveSeek('movie.mkv', 0.0, true, 'media', 1);

        $this->assertSame(['seek_args' => [], 'start' => 0.0], $seek);
    }

    public function test_keyframe_api_returns_the_same_start_the_stream_will_use(): void
    {
        $this->remuxWithKeyframe();
        $path = storage_path('framework/testing/seek_'.uniqid().'.mkv');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'video');
        $movie = MediaItem::create(['title' => 'Furiosa', 'file_path' => $path]);

        $this->getJson(route('api.media.seek-keyframe', ['type' => 'movie', 'id' => $movie->id, 'time' => 1200]))
            ->assertOk()
            ->assertJsonPath('keyframe', self::KEYFRAME);

        File::delete($path);
    }

    public function test_items_without_codec_info_are_probed_before_streaming(): void
    {
        $this->mock(MediaProbeService::class, fn ($mock) => $mock->shouldReceive('probe')->once()->andReturn([
            'video_codec' => 'H.264 / AVC',
            'audio_codec' => 'Dolby Digital',
            'video_profile' => 'High',
        ]));
        $path = storage_path('framework/testing/probe_'.uniqid().'.mkv');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'video');
        $episodeOwner = MediaItem::create(['title' => 'No Codec Info', 'file_path' => $path]);

        $this->get(route('stream.remux.movie', $episodeOwner->id))->assertOk();

        $this->assertSame('H.264 / AVC', $episodeOwner->fresh()->video_codec);
        $this->assertSame('Dolby Digital', $episodeOwner->fresh()->audio_codec);
        File::delete($path);
    }

    public function test_mse_stream_uses_the_keyframe_exact_seek_and_reports_the_real_start(): void
    {
        $this->remuxWithKeyframe();
        $request = Request::create('/stream/mse/movie/1', 'GET', ['start' => 1200]);

        $built = app(StreamMseService::class)->buildFfmpegCommand('movie.mkv', $request, 'H.264 / AVC', 'Dolby Digital', 'media', 1);

        $ss = array_search('-ss', $built['command'], true);
        $this->assertSame('-noaccurate_seek', $built['command'][$ss - 1]);
        $this->assertSame('1199.695', $built['command'][$ss + 1]);
        $this->assertSame(self::KEYFRAME, $built['start_seconds']);
        $this->assertContains('aresample=async=1', $built['command']);
    }
}
