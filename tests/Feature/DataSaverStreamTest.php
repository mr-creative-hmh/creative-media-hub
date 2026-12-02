<?php

namespace Tests\Feature;

use App\Services\Media\FfmpegLocatorService;
use App\Services\Streaming\StreamMseService;
use App\Services\Streaming\StreamRemuxService;
use Illuminate\Http\Request;
use Tests\TestCase;

class DataSaverStreamTest extends TestCase
{
    /**
     * @param  list<string>  $command
     */
    private function valueAfter(array $command, string $flag): ?string
    {
        $index = array_search($flag, $command, true);

        return $index === false ? null : $command[$index + 1];
    }

    public function test_data_saver_re_encodes_even_copyable_video_down_to_720p_with_capped_bitrates(): void
    {
        $request = Request::create('/stream/mse/movie/1', 'GET', ['quality' => 'saver', 'cap_hevc' => '1']);

        $command = app(StreamMseService::class)->buildFfmpegCommand('movie.mkv', $request, 'h264', 'aac')['command'];

        $this->assertNotSame('copy', $this->valueAfter($command, '-c:v'));
        $this->assertSame("scale=-2:'min(720,ih)'", $this->valueAfter($command, '-vf'));
        $this->assertSame(FfmpegLocatorService::DATA_SAVER_VIDEO_BITRATE, $this->valueAfter($command, '-maxrate'));
        $this->assertSame('aac', $this->valueAfter($command, '-c:a'));
        $this->assertSame(FfmpegLocatorService::DATA_SAVER_AUDIO_BITRATE, $this->valueAfter($command, '-b:a'));
    }

    public function test_the_remux_path_uses_the_same_data_saver_encode(): void
    {
        $saver = Request::create('/stream/remux/movie/1', 'GET', ['quality' => 'saver']);
        $normal = Request::create('/stream/remux/movie/1', 'GET');
        $remux = app(StreamRemuxService::class);

        $this->assertSame(FfmpegLocatorService::getDataSaverVideoEncodeArgs(), $remux->resolveVideoEncodeArgs('h264', 'mkv', $saver));
        $this->assertSame(['-c:v', 'copy'], $remux->resolveVideoEncodeArgs('h264', 'mkv', $normal));
    }

    public function test_every_encoder_gets_a_bitrate_cap(): void
    {
        foreach (['h264_nvenc', 'h264_qsv', 'h264_mf', 'libx264'] as $encoder) {
            $args = FfmpegLocatorService::getDataSaverVideoEncodeArgs($encoder);

            $this->assertSame($encoder, $this->valueAfter($args, '-c:v'));
            $this->assertSame(FfmpegLocatorService::DATA_SAVER_VIDEO_BITRATE, $this->valueAfter($args, '-b:v'));
        }
    }
}
