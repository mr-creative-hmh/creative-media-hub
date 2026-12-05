<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Facades\Process;

/**
 * Reads a Chromaprint audio fingerprint for part of a video with ffmpeg's chromaprint muxer.
 */
class AudioFingerprintService
{
    /**
     * @return list<int> one unsigned 32-bit value per ~0.124 s; empty when ffmpeg fails
     */
    public function fingerprint(string $videoPath, float $startSeconds, float $lengthSeconds): array
    {
        $result = Process::timeout(180)->run([
            FfmpegLocatorService::getFfmpegPath() ?? 'ffmpeg',
            '-nostdin',
            '-loglevel', 'error',
            '-ss', (string) max(0, $startSeconds),
            '-t', (string) $lengthSeconds,
            '-i', $videoPath,
            '-vn', '-sn', '-dn',
            '-ac', '1',
            // Count real samples instead of trusting timestamps: some files have a broken tail
            // that packs hours of audio into the last seconds, which -t alone lets through.
            '-af', 'asetpts=N/SR/TB,atrim=duration='.$lengthSeconds,
            '-f', 'chromaprint',
            '-fp_format', 'raw',
            '-',
        ]);

        $raw = $result->successful() ? $result->output() : '';
        // Whole 32-bit values only; a trailing partial one is dropped.
        $raw = substr($raw, 0, strlen($raw) - strlen($raw) % 4);
        if ($raw === '') {
            return [];
        }

        $values = unpack('V*', $raw);
        if ($values === false) {
            return [];
        }

        // Never more points than the requested length holds.
        $maximumPoints = (int) ceil($lengthSeconds / SharedAudioSegmentMatcher::SECONDS_PER_POINT) + 8;

        return array_slice(array_values(array_map('intval', $values)), 0, $maximumPoints);
    }
}
