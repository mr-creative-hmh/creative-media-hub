<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubtitleDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_engine_returns_real_subtitles_from_providers(): void
    {
        Http::fake([
            'https://v3-cinemeta.strem.io/*' => Http::response([
                'metas' => [
                    ['id' => 'tt0401079', 'imdb_id' => 'tt0401079', 'name' => 'Wicked Science', 'year' => '2004'],
                ],
            ], 200),
            'https://subsense.nepiraw.com/*' => Http::response([
                'subtitles' => [
                    [
                        'id' => 'subsense-1',
                        'url' => 'https://subs.test/file/subsense-1.srt',
                        'lang' => 'eng',
                        'source' => 'opensubtitles',
                        'fileName' => 'Wicked Science S01E04 DVDRIP.srt',
                        'releaseName' => 'Wicked Science S01E04',
                    ],
                ],
            ], 200),
            'https://opensubtitles-v3.strem.io/*' => Http::response([
                'subtitles' => [],
            ], 200),
        ]);

        $series = Series::create([
            'title' => 'Wicked Science',
            'release_year' => 2004,
        ]);

        $season = Season::create([
            'series_id' => $series->id,
            'season_number' => 1,
        ]);

        $episode = Episode::create([
            'series_id' => $series->id,
            'season_id' => $season->id,
            'episode_number' => 4,
            'title' => 'Episode 4',
            'file_path' => storage_path('framework/testing/wicked_s01e04.mkv'),
        ]);

        $response = $this->postJson('/api/subtitles/verify-engine', [
            'media_id' => $episode->id,
            'media_type' => 'episode',
            'language' => 'en',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $results = $response->json('results');
        $this->assertNotEmpty($results);
        $this->assertStringContainsString('OpenSubtitles', $results[0]['provider']);
        $this->assertEquals('en', $results[0]['language']);
        $this->assertEquals('https://subs.test/file/subsense-1.srt', $results[0]['download_url']);
    }

    public function test_download_for_media_downloads_actual_remote_srt_content(): void
    {
        $realSrtContent = "1\n00:00:01,000 --> 00:00:03,000\nHello from Toby.";

        Http::fake([
            'https://subs.test/download.srt' => Http::response($realSrtContent, 200),
        ]);

        $movie = MediaItem::create([
            'title' => 'Inception Test Isolated',
            'release_year' => 2010,
            'file_path' => storage_path('framework/testing/InceptionTestIsolated.mkv'),
        ]);

        $response = $this->postJson('/api/subtitles/download', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'language' => 'en',
            'download_url' => 'https://subs.test/download.srt',
            'file_name' => 'InceptionTestIsolated.en.srt',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'success');
        $subId = $response->json('subtitle.id');
        $this->assertNotNull($subId);

        $sub = Subtitle::find($subId);
        $this->assertNotNull($sub);
        $this->assertFileExists($sub->file_path);
        $this->assertEquals($realSrtContent, trim(File::get($sub->file_path)));

        @unlink($sub->file_path);
    }

    public function test_download_for_media_rejects_wildcard_or_path_language_codes(): void
    {
        Http::fake();
        $movie = MediaItem::create(['title' => 'Dune', 'file_path' => storage_path('framework/testing/Dune.mkv')]);

        foreach (['*', '../../a', 'en*'] as $language) {
            $this->postJson('/api/subtitles/download', [
                'media_id' => $movie->id,
                'media_type' => 'movie',
                'language' => $language,
                'download_url' => 'https://subs.test/download.srt',
            ])->assertUnprocessable()->assertJsonValidationErrors('language');
        }

        Http::assertNothingSent();
    }

    public function test_download_auto_converts_windows1256_arabic_to_utf8(): void
    {
        $arabicText = 'مرحباً بكم في العالم السحري';
        $windows1256Srt = "1\r\n00:00:01,000 --> 00:00:04,000\r\n".iconv('UTF-8', 'Windows-1256//IGNORE', $arabicText);

        Http::fake([
            'https://subs.test/arabic_win1256.srt' => Http::response($windows1256Srt, 200),
        ]);

        $movie = MediaItem::create([
            'title' => 'Test Isolated Magic World',
            'release_year' => 2001,
            'file_path' => storage_path('framework/testing/TestIsolatedMagicWorld.mkv'),
        ]);

        $response = $this->postJson('/api/subtitles/download', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'language' => 'ar',
            'download_url' => 'https://subs.test/arabic_win1256.srt',
            'file_name' => 'TestIsolatedMagicWorld.ar.srt',
        ]);

        $response->assertStatus(200);
        $subId = $response->json('subtitle.id');
        $this->assertNotNull($subId);
        $sub = Subtitle::find($subId);

        $savedContent = File::get($sub->file_path);
        $this->assertTrue(mb_check_encoding($savedContent, 'UTF-8'));
        $this->assertStringContainsString($arabicText, $savedContent);

        @unlink($sub->file_path);
    }

    public function test_generate_arabic_endpoint_translates_from_english_subtitle(): void
    {
        $testDir = storage_path('framework/testing/sub_feature_test');
        if (! File::isDirectory($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }

        $mediaPath = "{$testDir}/FeatureMovie.mkv";
        $enSrtPath = "{$testDir}/FeatureMovie.en.srt";
        File::put($mediaPath, 'dummy media');
        File::put($enSrtPath, "1\n00:00:01,500 --> 00:00:04,500\nHello world from feature test.\n");

        $movie = MediaItem::create([
            'title' => 'Feature Movie Test',
            'release_year' => 2024,
            'file_path' => $mediaPath,
        ]);

        Subtitle::create([
            'subtitlable_id' => $movie->id,
            'subtitlable_type' => MediaItem::class,
            'language' => 'en',
            'language_name' => 'English',
            'format' => 'srt',
            'file_path' => $enSrtPath,
            'is_default' => false,
        ]);

        Http::fake([
            'https://clients5.google.com/*' => Http::response([
                '[[[0]]] أهلاً بالعالم من اختبار الميزة.',
            ], 200),
        ]);

        $response = $this->postJson('/api/subtitles/generate-arabic', [
            'media_id' => $movie->id,
            'media_type' => 'movie',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'success');
        $subId = $response->json('subtitle.id');
        $this->assertNotNull($subId);

        $arabicSub = Subtitle::find($subId);
        $this->assertNotNull($arabicSub);
        $this->assertEquals('ar', $arabicSub->language);
        $this->assertTrue($arabicSub->is_default);
        $this->assertFileExists($arabicSub->file_path);

        File::deleteDirectory($testDir);
    }

    public function test_search_merges_provider_results_and_ranks_arabic_first(): void
    {
        Http::fake([
            'https://subsense.nepiraw.com/*' => Http::response([
                'subtitles' => [
                    ['id' => 'sub-en', 'url' => 'https://subs.test/en.srt', 'lang' => 'eng', 'source' => 'opensubtitles', 'fileName' => 'Dune.2021.en.srt', 'releaseName' => 'Dune.2021.1080p', 'downloads' => 9000],
                    ['id' => 'sub-ar', 'url' => 'https://subs.test/ar.srt', 'lang' => 'ara', 'source' => 'subdl', 'fileName' => 'Dune.2021.ar.srt', 'releaseName' => 'Dune.2021.1080p', 'downloads' => 10],
                ],
            ], 200),
            'https://opensubtitles-v3.strem.io/*' => Http::response(['subtitles' => []], 200),
            'https://yts-subs.com/*' => Http::response('', 404),
        ]);

        $movie = MediaItem::create(['title' => 'Dune', 'release_year' => 2021, 'imdb_id' => 'tt1160419']);

        $response = $this->getJson('/api/subtitles/search?'.http_build_query([
            'media_id' => $movie->id,
            'media_type' => 'movie',
            'language' => 'ar,en',
        ]));

        $response->assertOk()
            ->assertJsonPath('meta.engine_used', 'subsense')
            ->assertJsonPath('meta.imdb_id', 'tt1160419')
            ->assertJsonPath('meta.query', 'Dune')
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('results.0.language', 'ar')
            ->assertJsonPath('results.0.subtitle_id', 'sub-ar')
            ->assertJsonPath('results.0.release_name', 'Dune.2021.1080p')
            ->assertJsonPath('results.1.language', 'en')
            ->assertJsonPath('results.1.download_url', 'https://subs.test/en.srt');
    }

    public function test_search_filtered_to_english_ranks_english_first(): void
    {
        Http::fake([
            'https://subsense.nepiraw.com/*' => Http::response([
                'subtitles' => [
                    ['id' => 'sub-ar', 'url' => 'https://subs.test/ar.srt', 'lang' => 'ara', 'source' => 'subdl', 'fileName' => 'Dune.ar.srt'],
                    ['id' => 'sub-en', 'url' => 'https://subs.test/en.srt', 'lang' => 'eng', 'source' => 'opensubtitles', 'fileName' => 'Dune.en.srt'],
                ],
            ], 200),
            'https://opensubtitles-v3.strem.io/*' => Http::response(['subtitles' => []], 200),
            'https://yts-subs.com/*' => Http::response('', 404),
        ]);

        $response = $this->getJson('/api/subtitles/search?'.http_build_query([
            'query' => 'Dune',
            'imdb_id' => 'tt1160419',
            'media_type' => 'movie',
            'language' => 'en',
        ]));

        $response->assertOk()
            ->assertJsonPath('results.0.language', 'en')
            ->assertJsonPath('results.1.language', 'ar');
    }

    public function test_search_returns_an_empty_list_when_every_provider_fails(): void
    {
        Http::fake([
            '*' => Http::response('', 500),
        ]);

        $response = $this->getJson('/api/subtitles/search?'.http_build_query([
            'query' => 'Dune',
            'imdb_id' => 'tt1160419',
            'media_type' => 'movie',
        ]));

        $response->assertOk()
            ->assertJsonPath('results', [])
            ->assertJsonPath('meta.engine_used', 'none')
            ->assertJsonPath('meta.count', 0);
    }

    public function test_for_media_registers_sidecar_subtitles_and_lists_arabic_first(): void
    {
        $this->mock(EmbeddedSubtitleDetectorService::class)
            ->shouldReceive('detectEmbeddedSubtitles')
            ->andReturn([]);

        $dir = storage_path('framework/testing/for_media_sidecars');
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/Arrival.2016.mkv", 'video');
        File::put("{$dir}/Arrival.2016.en.srt", "1\n00:00:01,000 --> 00:00:02,000\nHello");
        File::put("{$dir}/Arrival.2016.ar.srt", "1\n00:00:01,000 --> 00:00:02,000\nمرحبا");

        $movie = MediaItem::create(['title' => 'Arrival', 'file_path' => "{$dir}/Arrival.2016.mkv"]);

        try {
            $response = $this->getJson("/api/subtitles/for-media?type=movie&id={$movie->id}");
        } finally {
            File::deleteDirectory($dir);
        }

        $response->assertOk()
            ->assertJsonCount(2, 'subtitles')
            ->assertJsonPath('subtitles.0.language', 'ar')
            ->assertJsonPath('subtitles.0.source_type', 'external')
            ->assertJsonPath('subtitles.0.is_default', true)
            ->assertJsonPath('subtitles.1.language', 'en');
        $this->assertSame(2, Subtitle::where('subtitlable_id', $movie->id)->count());
    }

    public function test_for_media_returns_no_subtitles_for_an_unknown_item(): void
    {
        $this->getJson('/api/subtitles/for-media?type=episode&id=999999')
            ->assertOk()
            ->assertExactJson(['subtitles' => []]);
    }
}
