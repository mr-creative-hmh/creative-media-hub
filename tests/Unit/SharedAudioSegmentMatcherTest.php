<?php

namespace Tests\Unit;

use App\Services\Media\SharedAudioSegmentMatcher;
use PHPUnit\Framework\TestCase;

class SharedAudioSegmentMatcherTest extends TestCase
{
    /**
     * @return list<int>
     */
    private function randomPoints(int $count, int $seed): array
    {
        mt_srand($seed);

        return array_map(fn (): int => mt_rand(0, 0xFFFFFFFF), range(1, $count));
    }

    /**
     * @param  list<int>  $points
     * @return list<int>
     */
    private function withNoise(array $points, int $seed): array
    {
        mt_srand($seed);

        return array_map(fn (int $value): int => $value ^ (1 << mt_rand(0, 31)) ^ (1 << mt_rand(0, 31)), $points);
    }

    public function test_it_finds_the_shared_theme_at_different_positions(): void
    {
        $theme = $this->randomPoints(400, 1); // ~49.5 s
        $first = [...$this->randomPoints(200, 2), ...$theme, ...$this->randomPoints(300, 3)];
        $second = [...$this->randomPoints(50, 4), ...$this->withNoise($theme, 5), ...$this->randomPoints(500, 6)];

        $segment = (new SharedAudioSegmentMatcher)->findLongestSharedSegment($first, $second);

        $this->assertNotNull($segment);
        $this->assertEqualsWithDelta(200 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $segment['first_start'], 0.2);
        $this->assertEqualsWithDelta(600 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $segment['first_end'], 0.2);
        $this->assertEqualsWithDelta(50 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $segment['second_start'], 0.2);
        $this->assertEqualsWithDelta(450 * SharedAudioSegmentMatcher::SECONDS_PER_POINT, $segment['second_end'], 0.2);
        $this->assertGreaterThan(0.95, $segment['confidence']);
    }

    public function test_it_returns_null_when_the_shared_part_is_too_short(): void
    {
        $shared = $this->randomPoints(60, 7); // ~7.4 s, under the 15 s minimum
        $first = [...$this->randomPoints(100, 8), ...$shared, ...$this->randomPoints(100, 9)];
        $second = [...$shared, ...$this->randomPoints(200, 10)];

        $this->assertNull((new SharedAudioSegmentMatcher)->findLongestSharedSegment($first, $second));
    }

    public function test_shared_silence_is_not_an_intro(): void
    {
        $silence = array_fill(0, 300, 12345);
        $first = [...$silence, ...$this->randomPoints(200, 11)];
        $second = [...$silence, ...$this->randomPoints(200, 12)];

        $this->assertNull((new SharedAudioSegmentMatcher)->findLongestSharedSegment($first, $second));
    }

    public function test_unrelated_audio_has_no_shared_segment(): void
    {
        $this->assertNull((new SharedAudioSegmentMatcher)->findLongestSharedSegment(
            $this->randomPoints(800, 13),
            $this->randomPoints(800, 14),
        ));
    }
}
