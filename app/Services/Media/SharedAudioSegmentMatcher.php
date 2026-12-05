<?php

declare(strict_types=1);

namespace App\Services\Media;

/**
 * Finds the longest stretch of audio two episodes share, from their Chromaprint fingerprints.
 *
 * A fingerprint is a list of 32-bit values, one per ~0.124 s of audio. Two points "match" when
 * their values differ in only a few bits. Candidate alignments come from exact value matches
 * (an inverted index), so the cost stays close to linear instead of comparing every shift.
 */
class SharedAudioSegmentMatcher
{
    /** Seconds of audio one fingerprint value covers (Chromaprint default algorithm). */
    public const SECONDS_PER_POINT = 0.1238;

    /** Values differing in at most this many bits count as the same sound. */
    protected const MAX_BIT_DIFFERENCE = 6;

    /** A run may bridge non-matching gaps up to this many points (~3.5 s). */
    protected const MAX_GAP_POINTS = 28;

    /**
     * Values seen more often than this in one fingerprint (silence, a constant hum) say nothing
     * about alignment, and voting on them would cost every pair of their positions.
     */
    protected const MAX_VALUE_REPEATS = 16;

    /** How many of the most-voted alignments are scanned for runs. */
    protected const CANDIDATE_SHIFTS = 6;

    /** @var array<int, int> bit counts for every 16-bit value */
    protected static array $bitCounts = [];

    /**
     * @param  list<int>  $first
     * @param  list<int>  $second
     * @return array{first_start: float, first_end: float, second_start: float, second_end: float, confidence: float}|null
     *                                                                                                                     times in seconds from the start of each fingerprint; null when nothing long enough is shared
     */
    public function findLongestSharedSegment(array $first, array $second, float $minimumSeconds = 15.0): ?array
    {
        if ($first === [] || $second === []) {
            return null;
        }

        // Silence matches silence; counting it would carry a run past the end of the music.
        $silent = array_filter(array_count_values($first), fn (int $count): bool => $count > self::MAX_VALUE_REPEATS);

        $best = null;
        foreach ($this->candidateShifts($first, $second) as $shift) {
            $run = $this->longestRunAtShift($first, $second, $shift, $silent);
            if ($run !== null && $this->isSilence($first, $run)) {
                continue;
            }
            if ($run !== null && ($best === null || $run['length'] > $best['length'])) {
                $best = $run;
            }
        }

        $minimumPoints = (int) ceil($minimumSeconds / self::SECONDS_PER_POINT);
        if ($best === null || $best['length'] < $minimumPoints) {
            return null;
        }

        $start = $best['start'];
        $end = $start + $best['length'];

        return [
            'first_start' => round($start * self::SECONDS_PER_POINT, 2),
            'first_end' => round($end * self::SECONDS_PER_POINT, 2),
            'second_start' => round(($start - $best['shift']) * self::SECONDS_PER_POINT, 2),
            'second_end' => round(($end - $best['shift']) * self::SECONDS_PER_POINT, 2),
            'confidence' => round($best['matched'] / $best['length'], 3),
        ];
    }

    /**
     * Shifts (index in first − index in second) that line up the most identical values.
     *
     * @param  list<int>  $first
     * @param  list<int>  $second
     * @return list<int>
     */
    protected function candidateShifts(array $first, array $second): array
    {
        $positions = [];
        foreach ($second as $index => $value) {
            $positions[$value][] = $index;
        }

        $positions = array_filter($positions, fn (array $indexes): bool => count($indexes) <= self::MAX_VALUE_REPEATS);

        $votes = [];
        foreach ($first as $index => $value) {
            foreach ($positions[$value] ?? [] as $otherIndex) {
                $shift = $index - $otherIndex;
                $votes[$shift] = ($votes[$shift] ?? 0) + 1;
            }
        }

        arsort($votes);

        return array_slice(array_keys($votes), 0, self::CANDIDATE_SHIFTS);
    }

    /**
     * @param  list<int>  $first
     * @param  list<int>  $second
     * @param  array<int, int>  $silent  values that never count as a match
     * @return array{start: int, length: int, matched: int, shift: int}|null
     */
    protected function longestRunAtShift(array $first, array $second, int $shift, array $silent = []): ?array
    {
        $from = max(0, $shift);
        $to = min(count($first), count($second) + $shift);

        $best = null;
        $runStart = null;
        $lastMatch = null;
        $matched = 0;

        for ($i = $from; $i < $to; $i++) {
            if (isset($silent[$first[$i]]) || $this->bitDifference($first[$i], $second[$i - $shift]) > self::MAX_BIT_DIFFERENCE) {
                continue;
            }

            if ($runStart === null || $i - $lastMatch > self::MAX_GAP_POINTS) {
                $runStart = $i;
                $matched = 0;
            }
            $lastMatch = $i;
            $matched++;

            $length = $i - $runStart + 1;
            if ($best === null || $length > $best['length']) {
                $best = ['start' => $runStart, 'length' => $length, 'matched' => $matched, 'shift' => $shift];
            }
        }

        return $best;
    }

    /**
     * Silence (or a constant tone) gives the same few values over and over and matches
     * everywhere; real audio rarely repeats a value.
     *
     * @param  list<int>  $first
     * @param  array{start: int, length: int, matched: int, shift: int}  $run
     */
    protected function isSilence(array $first, array $run): bool
    {
        $values = array_slice($first, $run['start'], $run['length']);

        return count(array_unique($values)) < 0.3 * count($values);
    }

    protected function bitDifference(int $a, int $b): int
    {
        if (self::$bitCounts === []) {
            for ($value = 0; $value < 65536; $value++) {
                self::$bitCounts[$value] = substr_count(decbin($value), '1');
            }
        }

        $xor = ($a ^ $b) & 0xFFFFFFFF;

        return self::$bitCounts[$xor & 0xFFFF] + self::$bitCounts[$xor >> 16];
    }
}
