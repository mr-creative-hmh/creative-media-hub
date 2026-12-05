<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use Tests\TestCase;

/**
 * Direct streams handed to nginx (X-Accel-Redirect) after PHP has checked access, so a playing
 * video does not hold one of Herd's PHP workers.
 */
class StreamOffloadTest extends TestCase
{
    use RefreshDatabase;

    private string $videoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->videoPath = str_replace('\\', '/', storage_path('framework/testing/offload '.uniqid().' [1080p].mkv'));
        File::ensureDirectoryExists(dirname($this->videoPath));
        File::put($this->videoPath, '0123456789');
    }

    protected function tearDown(): void
    {
        File::delete($this->videoPath);

        parent::tearDown();
    }

    /** Herd's nginx location only maps drive-letter paths, which exist on Windows only. */
    #[RequiresOperatingSystemFamily('Windows')]
    public function test_direct_stream_is_handed_to_nginx_when_offload_is_available(): void
    {
        config(['media.stream_offload' => 'auto', 'media.stream_offload_prefix' => 'herd-internal']);
        $movie = MediaItem::create(['title' => 'Offloaded', 'file_path' => $this->videoPath]);

        $response = $this->get(route('stream.movie', $movie), ['Range' => 'bytes=2-4']);

        $response->assertOk();
        $response->assertHeader('X-Accel-Redirect', '/herd-internal/'.$this->videoPath);
        $response->assertHeader('Content-Type', 'video/mp4');
        $this->assertSame('', $response->getContent());
    }

    public function test_direct_stream_goes_through_php_when_offload_is_off(): void
    {
        config(['media.stream_offload' => 'off', 'media.stream_offload_prefix' => 'herd-internal']);
        $movie = MediaItem::create(['title' => 'Streamed', 'file_path' => $this->videoPath]);

        $response = $this->get(route('stream.movie', $movie), ['Range' => 'bytes=2-4']);

        $response->assertStatus(206);
        $response->assertHeaderMissing('X-Accel-Redirect');
        $this->assertSame('234', $response->streamedContent());
    }

    public function test_direct_stream_goes_through_php_outside_herd(): void
    {
        config(['media.stream_offload' => 'auto', 'media.stream_offload_prefix' => null]);
        $movie = MediaItem::create(['title' => 'No Herd', 'file_path' => $this->videoPath]);

        $response = $this->get(route('stream.movie', $movie), ['Range' => 'bytes=0-1']);

        $response->assertStatus(206);
        $response->assertHeaderMissing('X-Accel-Redirect');
    }

    public function test_access_rules_apply_before_offloading(): void
    {
        config(['media.stream_offload' => 'auto', 'media.stream_offload_prefix' => 'herd-internal']);
        $restricted = MediaItem::create(['title' => 'Restricted', 'content_rating' => 'R', 'file_path' => $this->videoPath]);
        $this->actingAs(User::factory()->kids()->create());

        $response = $this->get(route('stream.movie', $restricted));

        $this->assertContains($response->status(), [403, 404]);
        $response->assertHeaderMissing('X-Accel-Redirect');
    }

    public function test_missing_file_is_not_offloaded(): void
    {
        config(['media.stream_offload' => 'auto', 'media.stream_offload_prefix' => 'herd-internal']);
        $movie = MediaItem::create(['title' => 'Gone', 'file_path' => dirname($this->videoPath).'/missing.mkv']);

        $this->get(route('stream.movie', $movie))
            ->assertNotFound()
            ->assertHeaderMissing('X-Accel-Redirect');
    }
}
