<?php

namespace App\Services\Subtitles;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SubtitleBatchAcquireService
{
    public const CACHE_KEY = 'subtitle_batch_acquire_status';

    public function __construct(
        protected SubtitleManagerService $manager,
        protected SubtitleTranslatorService $translator,
    ) {}

    /**
     * Start a background cache-tracked batch acquisition job for missing subtitles.
     *
     * @param  array{mode?: string, target_lang?: string, items?: array<int, array{type: string, id: int}>, series_id?: ?int, season_number?: ?int}  $options
     * @return array<string, mixed>
     */
    public function startBatch(array $options): array
    {
        $rawMode = $options['mode'] ?? 'auto';
        $mode = in_array($rawMode, ['download', 'translate', 'auto'], true)
            ? $rawMode
            : 'auto';
        $targetLang = strtolower(trim((string) ($options['target_lang'] ?? 'ar'))) ?: 'ar';

        $queue = $this->resolveQueue($options, $targetLang);

        $state = [
            'status' => empty($queue) ? 'completed' : 'running',
            'mode' => $mode,
            'target_lang' => $targetLang,
            'pending_queue' => $queue,
            'total_items' => count($queue),
            'processed_count' => 0,
            'succeeded_count' => 0,
            'failed_count' => 0,
            'skipped_count' => 0,
            'progress_percent' => empty($queue) ? 100 : 0,
            'current_item' => null,
            'current_action' => empty($queue) ? 'No matching missing items in queue.' : 'Queued '.count($queue).' item(s)...',
            'logs' => [
                [
                    'time' => now()->format('H:i:s'),
                    'level' => 'info',
                    'message' => 'Started batch subtitle acquisition ('.count($queue)." item(s), mode={$mode}, lang={$targetLang}).",
                ],
            ],
            'results' => [],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        Cache::put(self::CACHE_KEY, $state, now()->addHours(6));

        return $this->sanitizePublicState($state);
    }

    /**
     * Process the next chunk of queued media items safely under a cache lock.
     *
     * @return array<string, mixed>
     */
    public function processBatch(int $batchSize = 3): array
    {
        $lock = Cache::lock(self::CACHE_KEY.':lock', 300);
        if (! $lock->get()) {
            return [
                'success' => true,
                'has_more' => true,
                'status' => $this->getStatus(),
            ];
        }

        try {
            $state = Cache::get(self::CACHE_KEY);
            if (! $state || ($state['status'] ?? '') !== 'running') {
                return [
                    'success' => true,
                    'has_more' => false,
                    'status' => $this->getStatus(),
                ];
            }

            $queue = $state['pending_queue'] ?? [];
            if (empty($queue)) {
                $state['status'] = 'completed';
                $state['progress_percent'] = 100;
                $state['current_action'] = 'Batch acquisition complete.';
                $state['updated_at'] = now()->toDateTimeString();
                Cache::put(self::CACHE_KEY, $state, now()->addHours(6));

                return [
                    'success' => true,
                    'has_more' => false,
                    'status' => $this->sanitizePublicState($state),
                ];
            }

            $batch = array_splice($queue, 0, max(1, min(10, $batchSize)));
            $state['pending_queue'] = $queue;
            $mode = (string) ($state['mode'] ?? 'auto');
            $targetLang = (string) ($state['target_lang'] ?? 'ar');

            foreach ($batch as $entry) {
                $label = (string) ($entry['title'] ?? "{$entry['type']} #{$entry['id']}");
                $state['current_item'] = $label;
                $state['current_action'] = "Processing {$label}...";

                $outcome = $this->acquireSingleItem($entry, $mode, $targetLang);
                $state['processed_count']++;

                if ($outcome['status'] === 'succeeded') {
                    $state['succeeded_count']++;
                    $state['logs'][] = [
                        'time' => now()->format('H:i:s'),
                        'level' => 'success',
                        'message' => "{$label}: {$outcome['message']}",
                    ];
                } elseif ($outcome['status'] === 'skipped') {
                    $state['skipped_count']++;
                    $state['logs'][] = [
                        'time' => now()->format('H:i:s'),
                        'level' => 'info',
                        'message' => "{$label}: {$outcome['message']}",
                    ];
                } else {
                    $state['failed_count']++;
                    $state['logs'][] = [
                        'time' => now()->format('H:i:s'),
                        'level' => 'error',
                        'message' => "{$label}: {$outcome['message']}",
                    ];
                }

                $state['results'][] = [
                    'type' => $entry['type'],
                    'id' => $entry['id'],
                    'title' => $label,
                    'status' => $outcome['status'],
                    'method' => $outcome['method'],
                    'message' => $outcome['message'],
                    'subtitle_id' => $outcome['subtitle_id'] ?? null,
                ];
            }

            $total = max(1, (int) $state['total_items']);
            $processed = (int) $state['processed_count'];
            $state['progress_percent'] = min(100, (int) round(($processed / $total) * 100));

            if (count($state['logs']) > 120) {
                $state['logs'] = array_slice($state['logs'], -120);
            }
            if (count($state['results']) > 250) {
                $state['results'] = array_slice($state['results'], -250);
            }

            $isDone = empty($state['pending_queue']) || $processed >= $total;
            if ($isDone) {
                $state['status'] = 'completed';
                $state['progress_percent'] = 100;
                $state['current_item'] = null;
                $state['current_action'] = "Completed {$processed} of {$total} items.";
            }
            $state['updated_at'] = now()->toDateTimeString();

            $latest = Cache::get(self::CACHE_KEY);
            if ($latest && ($latest['status'] ?? '') === 'cancelled') {
                $state['status'] = 'cancelled';
                $state['pending_queue'] = [];
                $isDone = true;
            }

            Cache::put(self::CACHE_KEY, $state, now()->addHours(6));

            return [
                'success' => true,
                'has_more' => ! $isDone,
                'status' => $this->sanitizePublicState($state),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $state = Cache::get(self::CACHE_KEY, [
            'status' => 'idle',
            'mode' => 'auto',
            'target_lang' => 'ar',
            'total_items' => 0,
            'processed_count' => 0,
            'succeeded_count' => 0,
            'failed_count' => 0,
            'skipped_count' => 0,
            'progress_percent' => 0,
            'current_item' => null,
            'current_action' => 'Idle',
            'logs' => [],
            'results' => [],
            'started_at' => null,
            'updated_at' => null,
        ]);

        return $this->sanitizePublicState($state);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(): array
    {
        $state = Cache::get(self::CACHE_KEY);
        if ($state) {
            $state['status'] = 'cancelled';
            $state['pending_queue'] = [];
            $state['current_action'] = 'Batch acquisition cancelled by user.';
            $state['updated_at'] = now()->toDateTimeString();
            $state['logs'][] = [
                'time' => now()->format('H:i:s'),
                'level' => 'error',
                'message' => 'Batch acquisition cancelled by user.',
            ];
            Cache::put(self::CACHE_KEY, $state, now()->addHours(6));
        }

        return $this->getStatus();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<int, array{type: string, id: int, title: string}>
     */
    protected function resolveQueue(array $options, string $targetLang): array
    {
        $queue = [];
        $seen = [];

        if (! empty($options['items']) && is_array($options['items'])) {
            foreach ($options['items'] as $raw) {
                $type = ($raw['type'] ?? '') === 'episode' ? 'episode' : 'movie';
                $id = (int) ($raw['id'] ?? 0);
                if ($id <= 0 || isset($seen["{$type}:{$id}"])) {
                    continue;
                }
                $media = $type === 'episode'
                    ? Episode::with(['series:id,title', 'season:id,season_number'])->find($id)
                    : MediaItem::find($id);
                if (! $media) {
                    continue;
                }
                $seen["{$type}:{$id}"] = true;
                $queue[] = [
                    'type' => $type,
                    'id' => $id,
                    'title' => $this->formatMediaTitle($media),
                ];
            }

            return $queue;
        }

        if (! empty($options['series_id'])) {
            $seriesId = (int) $options['series_id'];
            $seasonNumber = isset($options['season_number']) && $options['season_number'] !== ''
                ? (int) $options['season_number']
                : null;

            $query = Episode::query()
                ->where('series_id', $seriesId)
                ->with(['series:id,title', 'season:id,season_number', 'subtitles:id,subtitlable_type,subtitlable_id,language'])
                ->orderBy('episode_number');

            if ($seasonNumber !== null) {
                $query->whereHas('season', fn ($q) => $q->where('season_number', $seasonNumber));
            }

            foreach ($query->get() as $episode) {
                $hasTarget = $episode->subtitles->contains(
                    fn (Subtitle $s): bool => strtolower((string) $s->language) === $targetLang
                );
                if ($hasTarget) {
                    continue;
                }
                $queue[] = [
                    'type' => 'episode',
                    'id' => $episode->id,
                    'title' => $this->formatMediaTitle($episode),
                ];
            }
        }

        return $queue;
    }

    /**
     * @param  array{type: string, id: int, title: string}  $entry
     * @return array{status: string, method: string, message: string, subtitle_id?: int}
     */
    protected function acquireSingleItem(array $entry, string $mode, string $targetLang): array
    {
        $media = $entry['type'] === 'episode'
            ? Episode::with(['series', 'season', 'subtitles'])->find($entry['id'])
            : MediaItem::with('subtitles')->find($entry['id']);

        if (! $media) {
            return [
                'status' => 'failed',
                'method' => $mode,
                'message' => 'Media record no longer exists.',
            ];
        }

        $alreadyHasTarget = $media->subtitles->contains(
            fn (Subtitle $s): bool => strtolower((string) $s->language) === $targetLang
        );

        if ($alreadyHasTarget) {
            return [
                'status' => 'skipped',
                'method' => 'none',
                'message' => "Already has '{$targetLang}' subtitle.",
            ];
        }

        try {
            if ($mode === 'download' || $mode === 'auto') {
                $downloaded = $this->manager->downloadAndAttachRealSubtitle($media, $targetLang);
                if ($downloaded !== null) {
                    return [
                        'status' => 'succeeded',
                        'method' => 'download',
                        'message' => "Downloaded {$downloaded->language_name} subtitle.",
                        'subtitle_id' => $downloaded->id,
                    ];
                }
            }

            if ($targetLang === 'ar' && ($mode === 'translate' || $mode === 'auto')) {
                $translated = $this->translator->generateArabicForMedia($media);
                if ($translated !== null) {
                    return [
                        'status' => 'succeeded',
                        'method' => 'translate',
                        'message' => 'Generated Arabic subtitle via AI translation.',
                        'subtitle_id' => $translated->id,
                    ];
                }
            }

            return [
                'status' => 'failed',
                'method' => $mode,
                'message' => $mode === 'translate'
                    ? 'Translation requires an English source subtitle.'
                    : "No matching '{$targetLang}' subtitle found from providers.",
            ];
        } catch (\Throwable $e) {
            Log::warning("Batch subtitle acquire failed for {$entry['type']} #{$entry['id']}: {$e->getMessage()}");

            return [
                'status' => 'failed',
                'method' => $mode,
                'message' => substr($e->getMessage(), 0, 120),
            ];
        }
    }

    protected function formatMediaTitle(MediaItem|Episode $media): string
    {
        if ($media instanceof Episode) {
            $seriesTitle = $media->series->title ?? 'Series';
            $s = str_pad((string) $media->season_number, 2, '0', STR_PAD_LEFT);
            $e = str_pad((string) $media->episode_number, 2, '0', STR_PAD_LEFT);

            return "{$seriesTitle} S{$s}E{$e}";
        }

        return (string) ($media->title ?? "Movie #{$media->id}");
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function sanitizePublicState(array $state): array
    {
        unset($state['pending_queue']);

        return $state;
    }
}
