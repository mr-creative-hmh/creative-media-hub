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
            '-f', 'chromaprint',
            '-fp_format', 'raw',
            '-',
        ]);

        $raw = $result->successful() ? $result->output() : '';
        if ($raw === '' || strlen($raw) % 4 !== 0) {
            return [];
        }

        $values = unpack('V*', $raw);

        return $values === false ? [] : array_values(array_map('intval', $values));
    }
}
