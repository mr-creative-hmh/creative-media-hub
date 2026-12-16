<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\Subtitle;
use App\Models\User;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\MediaSubtitleSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class EmbeddedSubtitlePlaybackTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    private const SAMPLE_VTT = "WEBVTT\n\n00:00:01.000 --> 00:00:03.000\nمرحبا بكم في الفيلم.\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_emb_sub_'.uniqid());
        File::makeDirectory($this->sandbox, 0755, true);
        $this->app->useStoragePath($this->sandbox.'/storage');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_windowed_embedded_subtitle_request_uses_fast_seek_and_stream_discard_flags(): void
    {
        Process::fake(['*' => Process::result(self::SAMPLE_VTT)]);

        [$video, $subtitle] = $this->createEmbeddedSubtitle('subrip', 2, 'ar');

        $response = $this->get(route('stream.subtitle', $subtitle).'?window=1&at=1800');

        $response->assertOk();
        $response->assertHeader('X-Subtitle-Partial', '1');
        $response->assertHeader('X-Subtitle-Cached', '0');
        $response->assertHeader('X-Subtitle-Window-Start', '1790');
        $this->assertStringContainsString('مرحبا بكم', $response->getContent());

        Process::assertRan(function ($process): bool {
            $cmd = $process->command;

            return in_array('-ss', $cmd, true)
                && in_array('-t', $cmd, true)
                && in_array('-copyts', $cmd, true)
                && in_array('-vn', $cmd, true)
                && in_array('-an', $cmd, true)
                && in_array('-dn', $cmd, true)
                && in_array('0:s:2', $cmd, true);
        });
    }

    public function test_cached_embedded_subtitle_returns_immediately_without_running_ffmpeg(): void
    {
        Process::fake(['*' => Process::result(self::SAMPLE_VTT)]);

        [$video, $subtitle] = $this->createEmbeddedSubtitle('subrip', 2, 'ar');

        /** @var EmbeddedSubtitleDetectorService $detector */
        $detector = app(EmbeddedSubtitleDetectorService::class);
        $cachePath = $detector->webVttCachePath($video, 2);
        File::ensureDirectoryExists(dirname($cachePath));
        File::put($cachePath, self::SAMPLE_VTT);

        $response = $this->get(route('stream.subtitle', $subtitle).'?window=1&at=120');

        $response->assertOk();
        $response->assertHeader('X-Subtitle-Partial', '0');
        $response->assertHeader('X-Subtitle-Cached', '1');
        $this->assertStringContainsString('max-age=300', (string) $response->headers->get('Cache-Control'));
        $this->assertNotEmpty($response->headers->get('ETag'));
        Process::assertNothingRan();
    }

    public function test_only_if_cached_probe_returns_204_until_cache_is_ready(): void
    {
        Process::fake();

        [, $subtitle] = $this->createEmbeddedSubtitle('subrip', 0, 'en');

        $response = $this->get(route('stream.subtitle', $subtitle).'?only_if_cached=1');

        $response->assertNoContent();
        $response->assertHeader('X-Subtitle-Partial', '1');
        $response->assertHeader('X-Subtitle-Cached', '0');
        Process::assertNothingRan();
    }

    public function test_bitmap_embedded_subtitle_returns_422_with_reason_and_skips_ffmpeg(): void
    {
        Process::fake();

        [, $subtitle] = $this->createEmbeddedSubtitle('hdmv_pgs_subtitle', 1, 'ar');

        $response = $this->get(route('stream.subtitle', $subtitle));

        $response->assertStatus(422);
        $response->assertHeader('X-Subtitle-Reason', 'bitmap_unsupported');
        $this->get(route('stream.subtitle.ass', $subtitle))->assertNotFound();
        Process::assertNothingRan();
    }

    public function test_admin_preview_and_extract_reject_bitmap_embedded_subtitles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $subtitle] = $this->createEmbeddedSubtitle('dvd_subtitle', 1, 'ar');

        $this->actingAs($admin)
            ->getJson(route('api.subtitles.preview', $subtitle))
            ->assertStatus(422)
            ->assertJsonStructure(['message']);

        $this->actingAs($admin)
            ->postJson(route('api.subtitles.extract', $subtitle))
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_empty_ffmpeg_output_does_not_write_poison_cache_file(): void
    {
        Process::fake(['*' => Process::result('', '', 1)]);

        [$video, $subtitle] = $this->createEmbeddedSubtitle('subrip', 0, 'en');

        $this->get(route('stream.subtitle', $subtitle))->assertStatus(422)
            ->assertHeader('X-Subtitle-Reason', 'extraction_failed');

        /** @var EmbeddedSubtitleDetectorService $detector */
        $detector = app(EmbeddedSubtitleDetectorService::class);
        $this->assertFalse(File::exists($detector->webVttCachePath($video, 0)));
    }

    public function test_extract_command_with_siblings_extracts_target_and_ar_en_in_one_pass(): void
    {
        $video = $this->sandbox.'/BadDay.mkv';
        File::put($video, 'video');
        $movie = MediaItem::create(['title' => 'Bad Day', 'file_path' => $video]);

        $enSub = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'en',
            'language_name' => 'English',
            'format' => 'subrip',
            'file_path' => "embedded:0:{$video}",
            'is_embedded' => true,
        ]);
        $arSub = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'subrip',
            'file_path' => "embedded:2:{$video}",
            'is_embedded' => true,
            'is_default' => true,
        ]);
        Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic PGS',
            'format' => 'hdmv_pgs_subtitle',
            'file_path' => "embedded:3:{$video}",
            'is_embedded' => true,
        ]);

        Process::fake(function ($process) {
            foreach ($process->command as $arg) {
                if (is_string($arg) && str_contains($arg, '.tmp.')) {
                    File::put($arg, self::SAMPLE_VTT);
                }
            }

            return Process::result('');
        });

        $this->artisan('subtitles:extract-embedded', [
            'subtitle' => $arSub->id,
            '--siblings' => true,
        ])->assertSuccessful();

        /** @var EmbeddedSubtitleDetectorService $detector */
        $detector = app(EmbeddedSubtitleDetectorService::class);
        $this->assertTrue($detector->hasValidCachedWebVtt($video, 2));
        $this->assertTrue($detector->hasValidCachedWebVtt($video, 0));
        $this->assertFalse($detector->hasValidCachedWebVtt($video, 3));

        Process::assertRan(function ($process): bool {
            $cmd = $process->command;

            return in_array('0:s:2', $cmd, true)
                && in_array('0:s:0', $cmd, true)
                && ! in_array('0:s:3', $cmd, true)
                && in_array('-vn', $cmd, true)
                && in_array('-an', $cmd, true)
                && in_array('-dn', $cmd, true);
        });
    }

    public function test_media_subtitle_sync_marks_bitmap_and_cached_flags_and_ranks_text_before_bitmap(): void
    {
        $video = $this->sandbox.'/RankedMovie.mkv';
        File::put($video, 'video');
        $movie = MediaItem::create(['title' => 'Ranked Movie', 'file_path' => $video]);

        Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic PGS',
            'format' => 'hdmv_pgs_subtitle',
            'file_path' => "embedded:0:{$video}",
            'is_embedded' => true,
            'is_default' => true,
        ]);
        Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'subrip',
            'file_path' => "embedded:1:{$video}",
            'is_embedded' => true,
        ]);

        /** @var EmbeddedSubtitleDetectorService $detector */
        $detector = app(EmbeddedSubtitleDetectorService::class);
        $cachePath = $detector->webVttCachePath($video, 1);
        File::ensureDirectoryExists(dirname($cachePath));
        File::put($cachePath, self::SAMPLE_VTT);

        /** @var MediaSubtitleSyncService $sync */
        $sync = app(MediaSubtitleSyncService::class);
        $tracks = $sync->subtitlesFor($movie);

        $this->assertCount(2, $tracks);
        $this->assertFalse((bool) $tracks[0]->getAttribute('is_bitmap'));
        $this->assertTrue((bool) $tracks[0]->getAttribute('is_cached'));
        $this->assertTrue((bool) $tracks[1]->getAttribute('is_bitmap'));
        $this->assertFalse((bool) $tracks[1]->getAttribute('is_cached'));
    }

    /**
     * @return array{0: string, 1: Subtitle}
     */
    private function createEmbeddedSubtitle(string $format, int $streamIndex, string $language): array
    {
        $video = $this->sandbox.'/Movie_'.uniqid().'.mkv';
        File::put($video, 'video');
        $movie = MediaItem::create(['title' => 'Sample Movie', 'file_path' => $video]);
        $subtitle = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => $language,
            'language_name' => $language === 'ar' ? 'Arabic' : 'English',
            'format' => $format,
            'file_path' => "embedded:{$streamIndex}:{$video}",
            'is_embedded' => true,
        ]);

        return [$video, $subtitle];
    }
}
