<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use App\Services\Scanner\VirtualLibraryScannerService;
use App\Services\Streaming\SeekPreviewService;
use App\Support\BackgroundArtisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

class SeekSpritePreviewTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_sprite_'.uniqid());
        File::makeDirectory($this->sandbox, 0755, true);
        $this->app->useStoragePath($this->sandbox.'/storage');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_sprite_manifest_endpoint_returns_not_ready_and_queues_build_when_uncached(): void
    {
        config()->set('media.background_worker', true);

        $video = $this->sandbox.'/movie.mkv';
        file_put_contents($video, 'fake-video-content');

        $user = User::factory()->create(['role' => 'admin']);
        $movie = MediaItem::create(['title' => 'Sample Sprite Movie', 'file_path' => $video]);

        $artisan = Mockery::mock(BackgroundArtisan::class);
        $artisan->shouldReceive('runLowPriority')
            ->once()
            ->with('media:generate-seek-sprite', ['--path' => $video])
            ->andReturn(true);
        $this->app->instance(BackgroundArtisan::class, $artisan);

        $response = $this->actingAs($user)
            ->getJson("/stream/preview/movie/{$movie->id}/sprite.json");

        $response->assertOk()
            ->assertExactJson(['ready' => false]);
    }

    public function test_sprite_manifest_and_image_endpoints_serve_valid_cached_sprite(): void
    {
        $video = $this->sandbox.'/cached_movie.mkv';
        file_put_contents($video, 'cached-video-content');

        $service = app(SeekPreviewService::class);
        File::ensureDirectoryExists($service->spriteDirectory());

        $manifestPayload = [
            'interval' => 10,
            'width' => 160,
            'height' => 90,
            'columns' => 10,
            'rows' => 2,
            'count' => 15,
            'sprite_width' => 1600,
            'sprite_height' => 180,
        ];
        file_put_contents($service->spriteImagePath($video), 'fake-jpeg-sprite-bytes');
        file_put_contents($service->spriteManifestPath($video), json_encode($manifestPayload));

        $user = User::factory()->create(['role' => 'viewer']);
        $movie = MediaItem::create(['title' => 'Sample Sprite Movie', 'file_path' => $video]);

        $manifestResponse = $this->actingAs($user)
            ->getJson("/stream/preview/movie/{$movie->id}/sprite.json");

        $manifestResponse->assertOk()
            ->assertJson([
                'ready' => true,
                'interval' => 10,
                'columns' => 10,
                'rows' => 2,
                'count' => 15,
            ]);

        $imageResponse = $this->actingAs($user)
            ->get("/stream/preview/movie/{$movie->id}/sprite");

        $imageResponse->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_prune_sprites_evicts_oldest_pairs_until_within_budget(): void
    {
        $service = app(SeekPreviewService::class);
        $dir = $service->spriteDirectory();
        File::ensureDirectoryExists($dir);

        // Create two 700 KB sprites with a 1 MB budget: oldest must be evicted, newest kept.
        $oldImg = $dir.'/oldest_sprite.jpg';
        $oldJson = $dir.'/oldest_sprite.json';
        $newImg = $dir.'/newest_sprite.jpg';
        $newJson = $dir.'/newest_sprite.json';

        file_put_contents($oldImg, str_repeat('a', 700 * 1024));
        file_put_contents($oldJson, '{"count":10}');
        file_put_contents($newImg, str_repeat('b', 700 * 1024));
        file_put_contents($newJson, '{"count":12}');

        touch($oldImg, time() - 3600);
        touch($oldJson, time() - 3600);
        touch($newImg, time());
        touch($newJson, time());

        $result = $service->pruneSprites(1);

        $this->assertSame(1, $result['deleted_sprites']);
        $this->assertFileDoesNotExist($oldImg);
        $this->assertFileDoesNotExist($oldJson);
        $this->assertFileExists($newImg);
        $this->assertFileExists($newJson);
    }

    public function test_post_scan_background_workers_stay_disabled_unless_explicitly_opted_in(): void
    {
        config()->set('media.background_worker', true);
        config()->set('media.auto_generate_seek_previews', false);
        config()->set('media.auto_detect_segments', false);

        $artisan = Mockery::mock(BackgroundArtisan::class);
        $artisan->shouldNotReceive('run');
        $artisan->shouldNotReceive('runLowPriority');
        $this->app->instance(BackgroundArtisan::class, $artisan);

        /** @var VirtualLibraryScannerService $scanner */
        $scanner = app(VirtualLibraryScannerService::class);
        $method = new \ReflectionMethod($scanner, 'startSeekPreviewGeneration');
        $method->invoke($scanner);

        $this->addToAssertionCount(1);
    }
}
