<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Seek bar preview frames: extracted once per 10 s bucket, cached, and behind the same access rules
 * as the stream itself.
 */
class SeekPreviewTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    private string $videoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_seek_preview_'.uniqid());
        File::makeDirectory($this->sandbox.'/storage/app', 0755, true);
        $this->app->useStoragePath($this->sandbox.'/storage');

        $this->videoPath = $this->sandbox.'/Movie.2020.mkv';
        File::put($this->videoPath, 'video bytes');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_a_frame_is_extracted_once_per_ten_second_bucket_and_then_served_from_cache(): void
    {
        $this->fakeFfmpegWritingFrames();
        $movie = MediaItem::create(['title' => 'Preview Movie', 'file_path' => $this->videoPath]);

        $this->get(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 123.4]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 128]))->assertOk();

        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('120', $process->command, true), 1);
    }

    public function test_no_frame_is_a_not_found_response(): void
    {
        Process::fake();
        $movie = MediaItem::create(['title' => 'Short Movie', 'file_path' => $this->videoPath]);

        $this->get(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 99999]))->assertNotFound();
    }

    public function test_a_missing_video_file_is_not_found_without_running_ffmpeg(): void
    {
        Process::fake();
        $movie = MediaItem::create(['title' => 'Gone Movie', 'file_path' => $this->sandbox.'/missing.mkv']);

        $this->get(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 10]))->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_the_position_is_required(): void
    {
        $movie = MediaItem::create(['title' => 'Preview Movie', 'file_path' => $this->videoPath]);

        $this->getJson(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 'soon']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('t');
    }

    public function test_kids_profile_gets_no_preview_of_a_restricted_movie(): void
    {
        $this->fakeFfmpegWritingFrames();
        $restricted = MediaItem::create(['title' => 'Restricted', 'content_rating' => 'R', 'file_path' => $this->videoPath]);
        $this->actingAs(User::factory()->kids()->create());

        $this->assertContains(
            $this->get(route('stream.preview.movie', ['mediaItem' => $restricted->id, 't' => 10]))->status(),
            [403, 404],
        );
    }

    public function test_the_background_command_pre_generates_frames_so_seeking_needs_no_ffmpeg(): void
    {
        // Stand-in for the one-pass ffmpeg run: writes frames 1..3 (buckets 0, 10, 20) into the %d pattern's folder.
        Process::fake(function (PendingProcess $process) {
            $pattern = (string) end($process->command);
            foreach ([1, 2, 3] as $n) {
                File::put(str_replace('%d', (string) $n, $pattern), 'jpeg bytes');
            }

            return Process::result();
        });
        $movie = MediaItem::create(['title' => 'Preview Movie', 'file_path' => $this->videoPath]);

        $this->artisan('media:generate-seek-previews')->assertSuccessful();
        $this->artisan('media:generate-seek-previews')->assertSuccessful();
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('nokey', $process->command, true), 1);

        $this->get(route('stream.preview.movie', ['mediaItem' => $movie->id, 't' => 25]))->assertOk();
        Process::assertRanTimes(fn (): bool => true, 1);
    }

    /**
     * Stand-in for ffmpeg: writes a small file to the output path (the last argument).
     */
    private function fakeFfmpegWritingFrames(): void
    {
        Process::fake(function (PendingProcess $process) {
            File::put((string) end($process->command), 'jpeg bytes');

            return Process::result();
        });
    }
}
