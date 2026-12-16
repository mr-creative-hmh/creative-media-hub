<?php

namespace Tests\Unit;

use App\Services\Organizer\FilesystemScannerService;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\SubtitleLanguageDetectorService;
use App\Services\Subtitles\SubtitleLanguageRegistry;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SubtitleLanguageDetectionTest extends TestCase
{
    public function test_registry_normalizes_iso_639_2_and_bcp47_codes(): void
    {
        $this->assertSame('ta', SubtitleLanguageRegistry::normalize('tam'));
        $this->assertSame('te', SubtitleLanguageRegistry::normalize('tel'));
        $this->assertSame('kn', SubtitleLanguageRegistry::normalize('kan'));
        $this->assertSame('ml', SubtitleLanguageRegistry::normalize('mal'));
        $this->assertSame('en', SubtitleLanguageRegistry::normalize('eng'));
        $this->assertSame('en', SubtitleLanguageRegistry::normalize('en-US'));
        $this->assertSame('pt', SubtitleLanguageRegistry::normalize('pob'));
        $this->assertSame('pt', SubtitleLanguageRegistry::normalize('pt-BR'));
        $this->assertSame('zh', SubtitleLanguageRegistry::normalize('zh-Hans'));
        $this->assertSame('fa', SubtitleLanguageRegistry::normalize('fas'));
        $this->assertSame('uk', SubtitleLanguageRegistry::normalize('ukr'));
        $this->assertSame('Tamil', SubtitleLanguageRegistry::nameEn('tam'));
        $this->assertSame('Telugu', SubtitleLanguageRegistry::nameEn('tel'));
        $this->assertSame('Kannada', SubtitleLanguageRegistry::nameEn('kan'));
        $this->assertSame('Malayalam', SubtitleLanguageRegistry::nameEn('mal'));
    }

    public function test_embedded_detector_ignores_video_filename_title_words_like_reacher_s01e05(): void
    {
        $detector = new EmbeddedSubtitleDetectorService;

        $videoPath = 'H:/Entertainment/TV Shows/Reacher/Season 1/Reacher - S01E05 - No Apologies [720p].mkv';

        $this->assertSame('en', $detector->resolveLanguageFromContext('eng', 'English SDH', $videoPath, 0));
        $this->assertSame('ro', $detector->resolveLanguageFromContext('ron', 'Romanian', $videoPath, 2));
        $this->assertSame('ta', $detector->resolveLanguageFromContext('tam', 'தமிழ்', $videoPath, 3));
        $this->assertSame('und', $detector->resolveLanguageFromContext('und', 'Forced Signs', $videoPath, 4));
        $this->assertSame('und', $detector->resolveLanguageFromContext('und', '', 'H:/Movies/What Is Love (2020)/What Is Love.mkv', 0));
        $this->assertSame('en', $detector->resolveLanguageFromContext('eng', '', 'H:/Movies/It (2017)/It (2017).mkv', 0));
    }

    public function test_strict_trailing_suffix_parser_never_misclassifies_title_words(): void
    {
        $this->assertSame('und', SubtitleLanguageRegistry::extractFromSubtitleFilename('Reacher - S01E05 - No Apologies.srt'));
        $this->assertSame('und', SubtitleLanguageRegistry::extractFromSubtitleFilename('What Is Love.srt'));
        $this->assertSame('und', SubtitleLanguageRegistry::extractFromSubtitleFilename('He Said It.srt'));
        $this->assertSame('und', SubtitleLanguageRegistry::extractFromSubtitleFilename('Movie.2024.No.Way.Home.1080p.srt'));

        $this->assertSame('ar', SubtitleLanguageRegistry::extractFromSubtitleFilename('Reacher - S01E05 - No Apologies.ar.srt'));
        $this->assertSame('en', SubtitleLanguageRegistry::extractFromSubtitleFilename('Reacher - S01E05 - No Apologies.en.sdh.srt'));
        $this->assertSame('pt', SubtitleLanguageRegistry::extractFromSubtitleFilename('Film.2024.pt-BR.forced.srt'));
        $this->assertSame('en', SubtitleLanguageRegistry::extractFromSubtitleFilename('2_English.srt'));
        $this->assertSame('ar', SubtitleLanguageRegistry::extractFromSubtitleFilename('3_Arabic.srt'));
    }

    public function test_content_detector_handles_loanwords_ass_headers_persian_ukrainian_and_indic_scripts(): void
    {
        $detector = new SubtitleLanguageDetectorService;

        // English track with loanword diacritics must remain English
        $enLoanwordSrt = <<<'SRT'
1
00:00:01,000 --> 00:00:04,000
Let us meet at the café before the movie starts.

2
00:00:05,000 --> 00:00:08,000
That sounds like a cliché, but you are right and I will be there.
SRT;
        $this->assertSame('en', $detector->detectLanguage($enLoanwordSrt)['language']);

        // ASS headers must be stripped before counting dialogue
        $assArabic = <<<'ASS'
[Script Info]
Title: Reacher Sample
ScriptType: v4.00+

[V4+ Styles]
Format: Name, Fontname, Fontsize
Style: Default,Arial,20

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
Dialogue: 0,0:00:01.00,0:00:04.00,Default,,0,0,0,,مرحبا يا صديقي كيف حالك اليوم؟
Dialogue: 0,0:00:05.00,0:00:08.00,Default,,0,0,0,,أنا ذاهب إلى المنزل الآن مع أخي.
ASS;
        $this->assertSame('ar', $detector->detectLanguage($assArabic)['language']);

        // Persian vs Arabic script disambiguation
        $persianSrt = "1\n00:00:01,000 --> 00:00:04,000\nسلام دوستان، این یک آزمایش برای زبان فارسی است و باید درست تشخیص داده شود گچپژ.\n";
        $this->assertSame('fa', $detector->detectLanguage($persianSrt)['language']);

        // Ukrainian vs Russian Cyrillic disambiguation
        $ukrainianSrt = "1\n00:00:01,000 --> 00:00:04,000\nПривіт друже, її історія є дуже цікавою та важливою для нас усіх сьогодні.\n";
        $this->assertSame('uk', $detector->detectLanguage($ukrainianSrt)['language']);

        // Tamil script
        $tamilSrt = "1\n00:00:01,000 --> 00:00:04,000\nவணக்கம் நண்பரே, நீங்கள் எப்படி இருக்கிறீர்கள்? இன்று நாம் செல்லலாம்.\n";
        $this->assertSame('ta', $detector->detectLanguage($tamilSrt)['language']);
    }

    public function test_filesystem_scanner_uses_content_over_title_words_for_untagged_sidecars(): void
    {
        $dir = str_replace('\\', '/', sys_get_temp_dir()).'/cmh_scan_lang_'.uniqid();
        File::ensureDirectoryExists($dir);

        try {
            $srtPath = "{$dir}/Reacher - S01E05 - No Apologies [720p].srt";
            File::put($srtPath, "1\n00:00:01,000 --> 00:00:04,000\nمرحبا بكم في هذا العرض الرائع، كيف حالكم اليوم؟\n");

            $meta = app(FilesystemScannerService::class)->parseSubtitleMetadata(basename($srtPath), $srtPath);

            $this->assertSame('ar', $meta['language']);
            $this->assertSame('Arabic', $meta['language_name']);
            $this->assertFalse($meta['is_sdh']);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
