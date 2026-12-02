<?php

namespace App\Console\Commands;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Services\Streaming\SeekPreviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class GenerateSeekPreviewsCommand extends Command
{
    protected $signature = 'media:generate-seek-previews
                            {--limit=0 : Stop after this many files (0 = all)}';

    protected $description = 'Pre-generate seek bar preview frames for movies and episodes that do not have them yet';

    public function handle(SeekPreviewService $previews): int
    {
        // Every finished scan starts this; one run at a time is enough.
        $lock = Cache::lock('seek_previews.generate', 6 * 3600);
        if (! $lock->get()) {
            $this->info('Already running.');

            return self::SUCCESS;
        }

        try {
            $limit = (int) $this->option('limit');
            $done = 0;

            $paths = MediaItem::query()->withoutGlobalScopes()->whereNotNull('file_path')->orderByDesc('id')->pluck('file_path')
                ->merge(Episode::query()->whereNotNull('file_path')->orderByDesc('id')->pluck('file_path'));

            foreach ($paths as $path) {
                if ($limit > 0 && $done >= $limit) {
                    break;
                }

                if (! is_file($path) || $previews->hasAllFrames($path)) {
                    continue;
                }

                $frames = $previews->generateAll($path);
                $this->line("{$frames} frames: {$path}");
                $done++;
            }

            $this->info("Generated previews for {$done} files.");

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
