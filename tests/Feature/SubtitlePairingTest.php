<?php

namespace Tests\Feature;

use App\Services\Organizer\FilesystemScannerService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SubtitlePairingTest extends TestCase
{
    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_sub_pairing_'.uniqid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_subtitles_pair_only_with_videos_in_their_own_folder_or_its_subs_folder(): void
    {
        $movieDir = "{$this->sandbox}/Inception (2010)";
        $otherDir = "{$this->sandbox}/Heat (1995)";
        File::makeDirectory("{$movieDir}/Subs", 0755, true);
        File::makeDirectory($otherDir, 0755, true);

        File::put("{$movieDir}/Inception.2010.1080p.mkv", 'video');
        File::put("{$movieDir}/Inception.2010.1080p.ar.srt", 'sub');
        File::put("{$movieDir}/Subs/2_English.srt", 'sub');
        File::put("{$otherDir}/Heat.1995.1080p.mkv", 'video');
        File::put("{$otherDir}/Inception.2010.1080p.en.srt", 'sub');

        $videos = collect(app(FilesystemScannerService::class)->scanDirectory($this->sandbox))->keyBy('filename');

        $this->assertEqualsCanonicalizing(
            ['Inception.2010.1080p.ar.srt', '2_English.srt'],
            array_column($videos['Inception.2010.1080p.mkv']['subtitles'], 'filename'),
        );
        $this->assertSame([], $videos['Heat.1995.1080p.mkv']['subtitles']);
    }

    public function test_multi_episode_season_folder_does_not_cross_pair_generic_subs_files(): void
    {
        $seasonDir = "{$this->sandbox}/Reacher/Season 1";
        File::makeDirectory("{$seasonDir}/Subs", 0755, true);

        File::put("{$seasonDir}/Reacher.S01E01.720p.mkv", 'video');
        File::put("{$seasonDir}/Reacher.S01E02.720p.mkv", 'video');
        File::put("{$seasonDir}/Subs/Reacher.S01E01.ar.srt", 'sub1');
        File::put("{$seasonDir}/Subs/2_English.srt", 'generic_unmatched');

        $videos = collect(app(FilesystemScannerService::class)->scanDirectory($this->sandbox))->keyBy('filename');

        $this->assertSame(
            ['Reacher.S01E01.ar.srt'],
            array_column($videos['Reacher.S01E01.720p.mkv']['subtitles'], 'filename'),
        );
        $this->assertSame([], $videos['Reacher.S01E02.720p.mkv']['subtitles']);
    }
}
