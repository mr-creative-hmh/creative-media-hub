<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Models\User;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\SubtitleHealthCheckService;
use App\Services\Subtitles\SubtitleManagerService;
use App\Services\Subtitles\SubtitleTranslatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SubtitleManagementApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = str_replace('\\', '/', storage_path('framework/testing/sub_mgmt_'.uniqid()));
        File::makeDirectory($this->tempDir, 0755, true);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    protected function sampleSrt(int $cues = 6): string
    {
        $out = '';
        for ($i = 1; $i <= $cues; $i++) {
            $start = sprintf('00:00:%02d,000', $i * 3);
            $end = sprintf('00:00:%02d,500', ($i * 3) + 2);
            $out .= "{$i}\n{$start} --> {$end}\nHello dialogue line number {$i} across the room with plenty of English words.\n\n";
        }

        return $out;
    }

    protected function sampleVtt(int $cues = 6): string
    {
        $out = "WEBVTT\n\n";
        for ($i = 1; $i <= $cues; $i++) {
            $start = sprintf('00:00:%02d.000', $i * 4);
            $end = sprintf('00:00:%02d.500', ($i * 4) + 2);
            $out .= "{$start} --> {$end}\nSample WebVTT line number {$i} with enough English dialogue text.\n\n";
        }

        return $out;
    }

    protected function sampleAss(): string
    {
        $lines = "[Script Info]\nTitle: Sample\nScriptType: v4.00+\n\n[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\nStyle: Default,Arial,20,&H00FFFFFF,&H000000FF,&H00000000,&H00000000,0,0,0,0,100,100,0,0,1,2,2,2,10,10,10,1\n\n[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n";
        for ($i = 1; $i <= 6; $i++) {
            $s = sprintf('0:00:%02d.00', $i * 3);
            $e = sprintf('0:00:%02d.00', ($i * 3) + 2);
            $lines .= "Dialogue: 0,{$s},{$e},Default,,0,0,0,,Hello world this is styled ASS dialogue line {$i} with plenty of English words.\n";
        }

        return $lines;
    }

    public function test_health_check_preserves_ass_and_vtt_extensions(): void
    {
        $movieDir = $this->tempDir.'/StyledMovie';
        File::makeDirectory($movieDir, 0755, true);

        $videoPath = $movieDir.'/Styled (2024).mkv';
        File::put($videoPath, 'dummy video');

        $assPath = $movieDir.'/raw_track.ass';
        $vttPath = $movieDir.'/web_track.vtt';
        File::put($assPath, $this->sampleAss());
        File::put($vttPath, $this->sampleVtt());

        MediaItem::create([
            'title' => 'Styled',
            'release_year' => 2024,
            'file_path' => $videoPath,
        ]);

        /** @var SubtitleHealthCheckService $service */
        $service = app(SubtitleHealthCheckService::class);
        $results = $service->checkAndNormalize([
            'target_path' => $movieDir,
            'dry_run' => false,
            'auto_rename' => true,
        ]);

        $this->assertSame(2, $results['total_scanned']);
        $this->assertSame(2, $results['renamed_count']);
        $this->assertTrue(File::exists($movieDir.'/Styled (2024).en.ass'));
        $this->assertTrue(File::exists($movieDir.'/Styled (2024).en.vtt'));
        $this->assertFalse(File::exists($movieDir.'/Styled (2024).en.srt'));
    }

    public function test_health_check_skips_unsafe_auto_rename_in_multi_video_folder_without_episode_match(): void
    {
        $seasonDir = $this->tempDir.'/Show/Season 01';
        File::makeDirectory($seasonDir, 0755, true);

        File::put($seasonDir.'/Show S01E01.mkv', 'ep1');
        File::put($seasonDir.'/Show S01E02.mkv', 'ep2');
        $genericSub = $seasonDir.'/English_subs.srt';
        File::put($genericSub, $this->sampleSrt());

        /** @var SubtitleHealthCheckService $service */
        $service = app(SubtitleHealthCheckService::class);
        $results = $service->checkAndNormalize([
            'target_path' => $seasonDir,
            'dry_run' => false,
            'auto_rename' => true,
        ]);

        $this->assertSame(1, $results['unmatched_count']);
        $this->assertSame(0, $results['renamed_count']);
        $this->assertSame('unmatched_media', $results['items'][0]['action']);
        $this->assertTrue(File::exists($genericSub));
        $this->assertFalse(File::exists($seasonDir.'/Show S01E01.en.srt'));
    }

    public function test_health_check_deduplicates_collisions_by_higher_cue_count_without_creating_dot_two(): void
    {
        $movieDir = $this->tempDir.'/DedupeMovie';
        File::makeDirectory($movieDir, 0755, true);

        File::put($movieDir.'/Dedupe (2023).mkv', 'video');
        $standardPath = $movieDir.'/Dedupe (2023).en.srt';
        $extraPath = $movieDir.'/alternate_english_release.srt';

        // Standard currently has 5 cues; incoming alternate has 9 cues
        File::put($standardPath, $this->sampleSrt(5));
        File::put($extraPath, $this->sampleSrt(9));

        /** @var SubtitleHealthCheckService $service */
        $service = app(SubtitleHealthCheckService::class);
        $results = $service->checkAndNormalize([
            'target_path' => $movieDir,
            'dry_run' => false,
            'auto_rename' => true,
            'deduplicate' => true,
        ]);

        $this->assertSame(1, $results['deduplicated_count']);
        $this->assertTrue(File::exists($standardPath));
        $this->assertFalse(File::exists($extraPath));
        $this->assertFalse(File::exists($movieDir.'/Dedupe (2023).en.2.srt'));
        $this->assertStringContainsString('Hello dialogue line number 9', File::get($standardPath));
    }

    public function test_repair_library_command_prunes_orphans_normalizes_codes_and_repairs_embedded_tracks(): void
    {
        $reacherDir = $this->tempDir.'/Reacher/Season 01';
        File::makeDirectory($reacherDir, 0755, true);
        $videoPath = $reacherDir.'/Reacher - S01E05 - No Apologies [720p].mkv';
        File::put($videoPath, 'reacher ep5');

        $series = Series::create(['title' => 'Reacher']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep5 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 5,
            'title' => 'No Apologies',
            'file_path' => $videoPath,
        ]);

        // 1. Orphan external DB row missing on disk
        $orphan = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep5->id,
            'language' => 'eng',
            'language_name' => 'English',
            'format' => 'srt',
            'file_path' => $reacherDir.'/missing_file.srt',
            'is_embedded' => false,
        ]);

        // 2. Misclassified embedded tracks ("no" from "No Apologies" + "Undetermined" for Tamil)
        $emb2 = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep5->id,
            'language' => 'no',
            'language_name' => 'Norwegian',
            'format' => 'subrip',
            'file_path' => "embedded:0:{$videoPath}",
            'is_embedded' => true,
        ]);
        $emb3 = Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep5->id,
            'language' => 'und',
            'language_name' => 'Undetermined',
            'format' => 'subrip',
            'file_path' => "embedded:1:{$videoPath}",
            'is_embedded' => true,
        ]);

        $this->mock(EmbeddedSubtitleDetectorService::class, function ($mock): void {
            $mock->shouldReceive('detectEmbeddedSubtitles')->andReturn([
                [
                    'stream_index' => 0,
                    'language' => 'en',
                    'language_name' => 'English',
                    'codec' => 'subrip',
                    'is_embedded' => true,
                    'is_default' => true,
                ],
                [
                    'stream_index' => 1,
                    'language' => 'ta',
                    'language_name' => 'Tamil',
                    'codec' => 'subrip',
                    'is_embedded' => true,
                    'is_default' => false,
                ],
            ]);
        });

        // Dry run keeps orphan & old labels untouched
        $this->artisan('subtitles:repair-library --dry-run')
            ->assertExitCode(0);
        $this->assertDatabaseHas('subtitles', ['id' => $orphan->id]);
        $this->assertSame('no', $emb2->fresh()?->language);

        // Live fix repairs everything cleanly
        $this->artisan('subtitles:repair-library --fix')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('subtitles', ['id' => $orphan->id]);
        $this->assertSame('en', $emb2->fresh()?->language);
        $this->assertSame('English', $emb2->fresh()?->language_name);
        $this->assertSame('ta', $emb3->fresh()?->language);
        $this->assertSame('Tamil', $emb3->fresh()?->language_name);
    }

    public function test_stats_library_and_series_details_endpoints_return_accurate_coverage(): void
    {
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->create(['role' => 'user']);

        $movieSrt = $this->tempDir.'/MovieA.ar.srt';
        File::put($movieSrt, $this->sampleSrt());

        $movie = MediaItem::create(['title' => 'Alpha Movie', 'release_year' => 2022, 'file_path' => $this->tempDir.'/MovieA.mkv']);
        Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'srt',
            'file_path' => $movieSrt,
            'is_embedded' => false,
            'is_default' => true,
        ]);

        $series = Series::create(['title' => 'Beta Series', 'release_year' => 2024]);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'Pilot',
            'file_path' => $this->tempDir.'/Pilot.mkv',
        ]);
        Subtitle::create([
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep->id,
            'language' => 'und',
            'language_name' => 'Undetermined',
            'format' => 'subrip',
            'file_path' => '2:subrip',
            'is_embedded' => true,
        ]);

        // Viewer must receive 403
        $this->actingAs($viewer)->getJson('/api/subtitles/stats')->assertStatus(403);

        $statsRes = $this->actingAs($admin)->getJson('/api/subtitles/stats');
        $statsRes->assertStatus(200)
            ->assertJsonPath('movies_total', 1)
            ->assertJsonPath('movies_with_arabic', 1)
            ->assertJsonPath('episodes_total', 1)
            ->assertJsonPath('episodes_missing_arabic', 1)
            ->assertJsonPath('health_issues.undetermined_count', 1);

        $libRes = $this->actingAs($admin)->getJson('/api/subtitles/library?type=series&status=has_issues');
        $libRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Beta Series')
            ->assertJsonPath('data.0.issue_count', 1);

        $seriesRes = $this->actingAs($admin)->getJson("/api/subtitles/series/{$series->id}");
        $seriesRes->assertStatus(200)
            ->assertJsonPath('series.title', 'Beta Series')
            ->assertJsonPath('seasons.0.episodes.0.title', 'Pilot')
            ->assertJsonPath('seasons.0.episodes.0.subtitles.0.has_issue', true);
    }

    public function test_preview_update_upload_shift_extract_and_delete_endpoints(): void
    {
        $admin = User::factory()->admin()->create();

        $movieDir = $this->tempDir.'/MgmtMovie';
        File::makeDirectory($movieDir, 0755, true);
        $videoPath = $movieDir.'/MgmtMovie.mkv';
        File::put($videoPath, 'video');

        $movie = MediaItem::create(['title' => 'MgmtMovie', 'file_path' => $videoPath]);

        // 1. Upload valid SRT without explicit language (auto-detected)
        $validUpload = UploadedFile::fake()->createWithContent('incoming.srt', $this->sampleSrt(6));
        $uploadRes = $this->actingAs($admin)->post('/api/subtitles/upload', [
            'type' => 'movie',
            'id' => $movie->id,
            'file' => $validUpload,
        ]);
        $uploadRes->assertStatus(201)
            ->assertJsonPath('subtitle.language', 'en');
        $srtId = (int) $uploadRes->json('subtitle.id');

        // Reject corrupt stub upload
        $stubUpload = UploadedFile::fake()->createWithContent('broken.srt', '<html>404</html>');
        $this->actingAs($admin)
            ->postJson('/api/subtitles/upload', [
                'type' => 'movie',
                'id' => $movie->id,
                'file' => $stubUpload,
            ])
            ->assertStatus(422);

        // 2. Preview cues & validation
        $previewRes = $this->actingAs($admin)->getJson("/api/subtitles/{$srtId}/preview");
        $previewRes->assertStatus(200)
            ->assertJsonPath('validation.is_valid', true)
            ->assertJsonPath('cues.0.index', 1);

        // 3. Shift timing on SRT uses comma milliseconds
        $shiftSrtRes = $this->actingAs($admin)->postJson("/api/subtitles/{$srtId}/shift", [
            'offset_seconds' => 1.5,
        ]);
        $shiftSrtRes->assertStatus(200);
        $shiftedSrtContent = File::get((string) Subtitle::findOrFail($srtId)->file_path);
        $this->assertStringContainsString('00:00:04,500 --> 00:00:07,000', $shiftedSrtContent);

        // 4. Shift timing on VTT uses dot milliseconds
        $vttPath = $movieDir.'/MgmtMovie.fr.vtt';
        File::put($vttPath, $this->sampleVtt(6));
        $vttSub = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'fr',
            'language_name' => 'French',
            'format' => 'vtt',
            'file_path' => $vttPath,
            'is_embedded' => false,
        ]);
        $this->actingAs($admin)->postJson("/api/subtitles/{$vttSub->id}/shift", [
            'offset_seconds' => 2.0,
        ])->assertStatus(200);
        $this->assertStringContainsString('00:00:06.000 --> 00:00:08.500', File::get($vttPath));

        // 5. Update subtitle language & exclusive default flag
        $updateRes = $this->actingAs($admin)->patchJson("/api/subtitles/{$vttSub->id}", [
            'language' => 'spa',
            'is_default' => true,
        ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('subtitle.language', 'es')
            ->assertJsonPath('subtitle.language_name', 'Spanish')
            ->assertJsonPath('subtitle.is_default', true);
        $this->assertFalse((bool) Subtitle::findOrFail($srtId)->is_default);

        // 6. Embedded track: shift rejected (422), extract creates external SRT
        $embeddedSub = Subtitle::create([
            'subtitlable_type' => MediaItem::class,
            'subtitlable_id' => $movie->id,
            'language' => 'ar',
            'language_name' => 'Arabic',
            'format' => 'subrip',
            'file_path' => "embedded:2:{$videoPath}",
            'is_embedded' => true,
        ]);
        $this->actingAs($admin)->postJson("/api/subtitles/{$embeddedSub->id}/shift", [
            'offset_seconds' => 1.0,
        ])->assertStatus(422);

        $this->mock(EmbeddedSubtitleDetectorService::class, function ($mock): void {
            $mock->shouldReceive('extractToWebVtt')->once()->andReturn(
                "WEBVTT\n\n00:00:01.000 --> 00:00:03.000\nمرحباً بكم في الاختبار\n"
            );
        });
        $extractRes = $this->actingAs($admin)->postJson("/api/subtitles/{$embeddedSub->id}/extract");
        $extractRes->assertStatus(201)
            ->assertJsonPath('subtitle.is_embedded', false)
            ->assertJsonPath('subtitle.language', 'ar');
        $extractedPath = (string) $extractRes->json('subtitle.file_path');
        $this->assertTrue(File::exists($extractedPath));

        // Non-embedded cannot be extracted
        $this->actingAs($admin)->postJson("/api/subtitles/{$srtId}/extract")->assertStatus(422);

        // 7. Delete removes DB row & external file
        $this->actingAs($admin)->deleteJson("/api/subtitles/{$vttSub->id}")->assertStatus(200);
        $this->assertDatabaseMissing('subtitles', ['id' => $vttSub->id]);
        $this->assertFalse(File::exists($vttPath));
    }

    public function test_batch_acquire_endpoints_process_and_cancel_queue(): void
    {
        $admin = User::factory()->admin()->create();

        $series = Series::create(['title' => 'Batch Show']);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1, 'title' => 'Season 1']);
        $ep1 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 1,
            'title' => 'One',
            'file_path' => $this->tempDir.'/S01E01.mkv',
        ]);
        $ep2 = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 2,
            'title' => 'Two',
            'file_path' => $this->tempDir.'/S01E02.mkv',
        ]);

        $this->mock(SubtitleManagerService::class, function ($mock): void {
            $mock->shouldReceive('downloadAndAttachRealSubtitle')
                ->andReturnUsing(function (Episode $ep, string $lang): Subtitle {
                    return Subtitle::create([
                        'subtitlable_type' => Episode::class,
                        'subtitlable_id' => $ep->id,
                        'language' => $lang,
                        'language_name' => 'Arabic',
                        'format' => 'srt',
                        'file_path' => $this->tempDir."/S01E0{$ep->episode_number}.{$lang}.srt",
                        'is_embedded' => false,
                    ]);
                });
        });

        $this->mock(SubtitleTranslatorService::class, function ($mock): void {
            $mock->shouldReceive('generateArabicForMedia')->andReturn(null);
        });

        $startRes = $this->actingAs($admin)->postJson('/api/subtitles/batch-acquire/start', [
            'mode' => 'download',
            'target_lang' => 'ar',
            'series_id' => $series->id,
        ]);
        $startRes->assertStatus(200)
            ->assertJsonPath('status.status', 'running')
            ->assertJsonPath('status.total_items', 2);

        $batchRes = $this->actingAs($admin)->postJson('/api/subtitles/batch-acquire/batch', [
            'batch_size' => 1,
        ]);
        $batchRes->assertStatus(200)
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('status.processed_count', 1)
            ->assertJsonPath('status.succeeded_count', 1);

        $statusRes = $this->actingAs($admin)->getJson('/api/subtitles/batch-acquire/status');
        $statusRes->assertStatus(200)
            ->assertJsonPath('processed_count', 1);

        $cancelRes = $this->actingAs($admin)->postJson('/api/subtitles/batch-acquire/cancel');
        $cancelRes->assertStatus(200)
            ->assertJsonPath('status', 'cancelled');

        $this->assertDatabaseHas('subtitles', [
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep1->id,
            'language' => 'ar',
        ]);
        $this->assertDatabaseMissing('subtitles', [
            'subtitlable_type' => Episode::class,
            'subtitlable_id' => $ep2->id,
            'language' => 'ar',
        ]);
    }

    public function test_subtitles_studio_page_renders_with_deferred_props(): void
    {
        $admin = User::factory()->admin()->create();
        MediaItem::create(['title' => 'Deferred Test Movie', 'file_path' => $this->tempDir.'/Deferred.mkv']);

        $response = $this->actingAs($admin)->get('/subtitles');

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Subtitles/Index')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('missingSubtitles', 1)
                    ->where('initialStats.movies_total', 1)
                )
            );
    }
}
