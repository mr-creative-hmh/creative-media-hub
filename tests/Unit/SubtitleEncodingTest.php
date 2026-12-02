<?php

namespace Tests\Unit;

use App\Services\Subtitles\SubtitleLanguageDetectorService;
use PHPUnit\Framework\TestCase;

class SubtitleEncodingTest extends TestCase
{
    public function test_utf8_english_with_music_notes_is_not_turned_into_arabic(): void
    {
        $text = "♪ October is inventory time ♪\n";

        $this->assertSame($text, (new SubtitleLanguageDetectorService)->sanitizeToUtf8($text));
    }

    public function test_windows_1256_arabic_is_converted_to_utf8(): void
    {
        $arabic = str_repeat("مرحبا بكم في السينما\n", 3);
        $cp1256 = iconv('UTF-8', 'WINDOWS-1256', $arabic);

        $this->assertSame($arabic, (new SubtitleLanguageDetectorService)->sanitizeToUtf8($cp1256));
    }
}
