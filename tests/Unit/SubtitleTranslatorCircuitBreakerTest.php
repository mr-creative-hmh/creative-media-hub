<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use App\Services\Subtitles\SubtitleManagerService;
use App\Services\Subtitles\SubtitleTranslatorService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SubtitleTranslatorCircuitBreakerTest extends TestCase
{
    public function test_translator_aborts_early_and_returns_empty_string_when_network_is_unreachable(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts): never {
            $attempts++;
            throw new ConnectionException('cURL error 60: unable to get local issuer certificate');
        });

        // Build 140 cues (4 chunks of 35) to verify we do NOT execute 140*2 = 280 failing HTTP calls.
        $srtBlocks = [];
        for ($i = 1; $i <= 140; $i++) {
            $start = gmdate('H:i:s', $i * 2).',000';
            $end = gmdate('H:i:s', ($i * 2) + 1).',000';
            $srtBlocks[] = "{$i}\n{$start} --> {$end}\nLine number {$i} dialogue.";
        }

        $translator = new SubtitleTranslatorService(
            Mockery::mock(SubtitleManagerService::class),
            Mockery::mock(EmbeddedSubtitleDetectorService::class),
        );
        $output = $translator->translateSrtContent(implode("\n\n", $srtBlocks));

        $this->assertSame('', $output);
        // 3 failed chunks * (1 batch attempt + 1 primary single probe + 1 MyMemory fallback) = 9 total HTTP calls.
        $this->assertLessThanOrEqual(9, $attempts);
    }
}
