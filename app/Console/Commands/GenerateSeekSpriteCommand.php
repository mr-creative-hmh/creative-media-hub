<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Services\Streaming\SeekPreviewService;
use Illuminate\Console\Command;

class GenerateSeekSpriteCommand extends Command
{
    protected $signature = 'media:generate-seek-sprite
                            {--path= : Absolute media file path}
                            {--movie= : Movie ID to generate sprite for}
                            {--episode= : Episode ID to generate sprite for}';

    protected $description = 'Generate a single seek preview sprite sheet and manifest for one video file';

    public function handle(SeekPreviewService $previews): int
    {
        $path = $this->option('path');

        if ((! is_string($path) || $path === '') && $this->option('movie')) {
            $movie = MediaItem::query()->withoutGlobalScopes()->find((int) $this->option('movie'));
            $path = $movie?->file_path;
        }

        if ((! is_string($path) || $path === '') && $this->option('episode')) {
            $episode = Episode::query()->find((int) $this->option('episode'));
            $path = $episode?->file_path;
        }

        if (! is_string($path) || $path === '' || ! is_file($path)) {
            $this->error('Target media file was not found.');

            return self::FAILURE;
        }

        $manifest = $previews->generateSprite($path);
        if ($manifest === null) {
            $this->warn("Could not generate seek sprite for {$path}");

            return self::FAILURE;
        }

        $this->info("Generated {$manifest['count']} tiles ({$manifest['columns']}x{$manifest['rows']}) for {$path}");

        return self::SUCCESS;
    }
}
