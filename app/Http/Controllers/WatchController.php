<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\User;
use App\Models\WatchHistory;
use App\Services\Streaming\WatchHistoryService;
use App\Services\Streaming\WatchTimeLimitService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Full-screen watch pages (`/watch/movie/{id}`, `/watch/episode/{id}`).
 *
 * The server prepares everything the player needs in one place: the title, its playlist (next
 * episodes / the rest of a collection), where to resume, and where "close" should return to.
 * Restricted titles 404 through the parental-control scope on route model binding.
 */
class WatchController extends Controller
{
    public function __construct(protected WatchHistoryService $watchHistory) {}

    public function movie(Request $request, MediaItem $mediaItem): Response
    {
        $mediaItem->load('subtitles');

        $item = $mediaItem->toArray() + [
            'type' => 'movie',
            'watchable_type' => 'movie',
            'watchable_id' => $mediaItem->id,
        ];

        return $this->render($request, $mediaItem, $item, route('movies.show', $mediaItem));
    }

    public function episode(Request $request, Episode $episode): Response
    {
        $episode->load(['subtitles', 'series', 'season', 'segments']);
        $series = $episode->series;

        $item = array_merge($episode->toArray(), [
            'type' => 'episode',
            'watchable_type' => 'episode',
            'watchable_id' => $episode->id,
            'title' => $episode->formatted_title,
            'title_ar' => $episode->formatted_title_ar,
            'episode_title' => $episode->clean_episode_title,
            'series_title' => $series?->title,
            'series_title_ar' => $series?->title_ar ?: $series?->title,
            'season_number' => $episode->season_number,
            'poster_path' => $episode->still_path ?: $series?->poster_path,
            'backdrop_path' => $series?->backdrop_path,
            'segments' => $episode->segmentsForPlayer(),
        ]);

        $fallback = $series ? route('series.show', $series) : route('series.index');

        return $this->render($request, $episode, $item, $fallback);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function render(Request $request, MediaItem|Episode $watchable, array $item, string $fallbackUrl): Response
    {
        $progress = $request->has('t')
            ? max(0, (int) $request->query('t'))
            : (int) (WatchHistory::query()
                ->where('user_id', $request->user()?->id)
                ->where('watchable_type', $watchable::class)
                ->where('watchable_id', $watchable->id)
                ->where('is_completed', false)
                ->value('progress_seconds') ?? 0);

        return Inertia::render('Watch/Show', [
            'item' => $item + ['progress_seconds' => $progress],
            'playlist' => $this->watchHistory->buildPlaylistForWatchable($watchable),
            'initialProgress' => $progress,
            'backUrl' => $this->safeReturnPath($request->query('from')) ?? $fallbackUrl,
            'watchTimeLimit' => $request->user() instanceof User
                ? app(WatchTimeLimitService::class)->status($request->user())
                : null,
        ]);
    }

    /**
     * Only same-site, non-player paths may be used as the "close" destination.
     */
    protected function safeReturnPath(mixed $from): ?string
    {
        if (! is_string($from) || $from === '' || strlen($from) > 2048) {
            return null;
        }

        $isRelativePath = str_starts_with($from, '/')
            && ! str_starts_with($from, '//')
            && ! str_starts_with($from, '/\\');

        return $isRelativePath && ! str_starts_with($from, '/watch/') ? $from : null;
    }
}
