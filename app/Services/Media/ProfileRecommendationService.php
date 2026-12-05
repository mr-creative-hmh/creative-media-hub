<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Series;
use App\Models\User;
use App\Models\WatchHistory;
use App\Services\ParentalControlService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Per-profile Home rows from the local library only: "Because you watched X" (titles sharing
 * genres or a collection with the last thing watched) and "Top picks for you" (titles matching
 * the genres of recent watches). Parental limits apply through the models' global scope.
 */
class ProfileRecommendationService
{
    public const ROW_SIZE = 12;

    protected const HISTORY_SIZE = 30;

    protected const CACHE_SECONDS = 3600;

    protected const CARD_COLUMNS = ['id', 'title', 'title_ar', 'slug', 'poster_path', 'release_year', 'rating'];

    public function __construct(protected ParentalControlService $parental) {}

    /**
     * @return array{because: array{source: array{type: string, id: int, title: string, title_ar: ?string}, items: list<array<string, mixed>>}|null, top_picks: list<array<string, mixed>>}
     */
    public function rowsFor(User $user): array
    {
        $latestWatch = WatchHistory::where('user_id', $user->id)->max('updated_at');
        $key = 'recommendations.'.$user->id.'.'.$this->parental->cacheScopeKey($user).'.'.md5((string) $latestWatch);

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->buildRows($user));
    }

    /**
     * @return array{because: array{source: array{type: string, id: int, title: string, title_ar: ?string}, items: list<array<string, mixed>>}|null, top_picks: list<array<string, mixed>>}
     */
    protected function buildRows(User $user): array
    {
        $watched = $this->recentlyWatchedTitles($user);
        if ($watched->isEmpty()) {
            return ['because' => null, 'top_picks' => []];
        }

        $watchedKeys = $watched->map(fn (Model $title): string => $this->keyOf($title))->flip();
        $candidates = $this->candidates()->reject(fn (Model $title): bool => $watchedKeys->has($this->keyOf($title)));

        $source = $watched->first();
        $sourceGenres = $this->genreIdsOf($source);
        $sourceCollection = $source instanceof MediaItem ? $source->collection_name : null;

        $because = $this->rank($candidates, function (Model $title) use ($sourceGenres, $sourceCollection): float {
            $shared = count(array_intersect($sourceGenres, $this->genreIdsOf($title)));
            $sameCollection = $sourceCollection && $title instanceof MediaItem && $title->collection_name === $sourceCollection;

            return $shared * 2 + ($sameCollection ? 5 : 0);
        });

        // Recent watches count more: weight 1, 0.9, 0.8 … down to 0.1.
        $genreWeights = [];
        foreach ($watched->values() as $index => $title) {
            foreach ($this->genreIdsOf($title) as $genreId) {
                $genreWeights[$genreId] = ($genreWeights[$genreId] ?? 0.0) + max(0.1, 1 - $index * 0.1);
            }
        }

        $becauseKeys = [];
        foreach ($because as $card) {
            $becauseKeys[$card['type'].'-'.$card['id']] = true;
        }
        $topPicks = $this->rank(
            $candidates->reject(fn (Model $title): bool => isset($becauseKeys[$this->keyOf($title)])),
            fn (Model $title): float => array_sum(array_map(fn (int $id): float => $genreWeights[$id] ?? 0.0, $this->genreIdsOf($title))),
        );

        return [
            'because' => $because === [] ? null : [
                'source' => [
                    'type' => $source instanceof Series ? 'series' : 'movie',
                    'id' => (int) $source->getKey(),
                    'title' => (string) $source->getAttribute('title'),
                    'title_ar' => $source->getAttribute('title_ar'),
                ],
                'items' => $because,
            ],
            'top_picks' => $topPicks,
        ];
    }

    /**
     * Movies and series the profile watched, most recent first, each once.
     *
     * @return Collection<int, MediaItem|Series>
     */
    protected function recentlyWatchedTitles(User $user): Collection
    {
        return WatchHistory::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_watched_at')
            ->limit(self::HISTORY_SIZE)
            ->with(['watchable' => fn (MorphTo $morph) => $morph->morphWith([
                Episode::class => ['series.genres:genres.id'],
                MediaItem::class => ['genres:genres.id'],
            ])])
            ->get()
            ->map(function (WatchHistory $history): MediaItem|Series|null {
                $watchable = $history->watchable;
                if ($watchable instanceof Episode) {
                    return $watchable->series;
                }

                return $watchable instanceof MediaItem ? $watchable : null;
            })
            ->filter()
            ->unique(fn (Model $title): string => $this->keyOf($title))
            ->values();
    }

    /**
     * Every movie and series the profile may see (the parental scope filters them).
     *
     * @return Collection<int, MediaItem|Series>
     */
    protected function candidates(): Collection
    {
        $movies = MediaItem::query()
            ->select([...self::CARD_COLUMNS, 'collection_name'])
            ->with('genres:genres.id')
            ->get();

        $series = Series::query()
            ->select(self::CARD_COLUMNS)
            ->with('genres:genres.id')
            ->get();

        return collect([...$movies->all(), ...$series->all()]);
    }

    /**
     * Cards for the best-scoring titles (score > 0), rating breaking ties.
     *
     * @param  Collection<int, MediaItem|Series>  $titles
     * @param  callable(MediaItem|Series): float  $score
     * @return list<array<string, mixed>>
     */
    protected function rank(Collection $titles, callable $score): array
    {
        return array_values($titles
            ->map(fn (Model $title): array => [$title, $score($title)])
            ->filter(fn (array $scored): bool => $scored[1] > 0)
            ->sortByDesc(fn (array $scored): float => $scored[1] + (float) $scored[0]->getAttribute('rating') / 100)
            ->take(self::ROW_SIZE)
            ->map(fn (array $scored): array => [
                ...collect($scored[0]->only(self::CARD_COLUMNS))->all(),
                'type' => $scored[0] instanceof Series ? 'series' : 'movie',
            ])
            ->all());
    }

    /**
     * @return list<int>
     */
    protected function genreIdsOf(Model $title): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Genre> $genres */
        $genres = $title->getRelationValue('genres') ?? collect();

        return array_values($genres->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    protected function keyOf(Model $title): string
    {
        return ($title instanceof Series ? 'series' : 'movie').'-'.$title->getKey();
    }
}
