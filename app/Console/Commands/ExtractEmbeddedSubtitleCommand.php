<?php

namespace App\Console\Commands;

use App\Models\Subtitle;
use App\Services\Subtitles\EmbeddedSubtitleDetectorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExtractEmbeddedSubtitleCommand extends Command
{
    protected $signature = 'subtitles:extract-embedded
                            {subtitle : The ID of the embedded subtitle record to extract}
                            {--siblings : Also extract Arabic and English sibling embedded text tracks in the same pass}';

    protected $description = 'Extract an embedded subtitle stream (and optional ar/en siblings) into WebVTT cache in a single FFmpeg pass.';

    public function handle(EmbeddedSubtitleDetectorService $detector): int
    {
        $subtitle = Subtitle::with('subtitlable')->find((int) $this->argument('subtitle'));
        if (! $subtitle || ! $subtitle->is_embedded) {
            $this->warn('Subtitle record not found or is not embedded.');

            return self::FAILURE;
        }

        if (EmbeddedSubtitleDetectorService::isBitmapCodec((string) $subtitle->format)) {
            $this->warn('Bitmap subtitle streams (PGS/DVD) cannot be extracted as WebVTT text.');

            return self::SUCCESS;
        }

        $parts = explode(':', (string) $subtitle->file_path, 3);
        $targetIndex = isset($parts[1]) && is_numeric($parts[1]) ? (int) $parts[1] : null;
        $videoPath = $parts[2] ?? '';

        if ($videoPath === '' || ! File::exists($videoPath)) {
            $parentPath = (string) ($subtitle->subtitlable?->getAttribute('file_path') ?? '');
            if ($parentPath !== '' && File::exists($parentPath)) {
                $videoPath = str_replace('\\', '/', $parentPath);
            }
        }

        if ($targetIndex === null || $videoPath === '' || ! File::exists($videoPath)) {
            $this->warn('Parent video file not found for embedded subtitle.');

            return self::FAILURE;
        }

        $streamIndexes = [$targetIndex];

        if ($this->option('siblings')) {
            $siblings = Subtitle::query()
                ->where('subtitlable_type', $subtitle->subtitlable_type)
                ->where('subtitlable_id', $subtitle->subtitlable_id)
                ->where('is_embedded', true)
                ->whereIn('language', ['ar', 'en'])
                ->get(['id', 'language', 'format', 'file_path']);

            foreach ($siblings as $sib) {
                if (count($streamIndexes) >= 4) {
                    break;
                }
                if (EmbeddedSubtitleDetectorService::isBitmapCodec((string) $sib->format)) {
                    continue;
                }
                if (preg_match('/^embedded:(\d+):/i', (string) $sib->file_path, $m)) {
                    $idx = (int) $m[1];
                    if (! in_array($idx, $streamIndexes, true)) {
                        $streamIndexes[] = $idx;
                    }
                }
            }
        }

        $extracted = $detector->extractMultipleToWebVttCache($videoPath, $streamIndexes);
        $this->info("Extracted {$extracted} embedded subtitle stream(s) to cache.");

        return self::SUCCESS;
    }
}
