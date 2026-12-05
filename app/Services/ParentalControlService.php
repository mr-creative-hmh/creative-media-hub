<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Series;
use App\Models\Subtitle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ParentalControlService
{
    /**
     * Map of content ratings to cumulative hierarchy.
     *
     * @var array<string, list<string>>
     */
    protected static array $ratingTiers = [
        'G' => ['G', 'TV-Y', 'TV-G'],
        'PG' => ['G', 'TV-Y', 'TV-G', 'PG', 'TV-PG'],
        'PG-13' => ['G', 'TV-Y', 'TV-G', 'PG', 'TV-PG', 'PG-13', 'TV-14'],
        'R' => ['G', 'TV-Y', 'TV-G', 'PG', 'TV-PG', 'PG-13', 'TV-14', 'R', 'NC-17', 'TV-MA'],
    ];

    /**
     * Get allowed content rating tiers for a given rating cap.
     *
     * @return list<string>|null
     */
    public function getAllowedRatings(string $cap): ?array
    {
        $cap = strtoupper($cap);
        if ($cap === 'ALL') {
            return null;
        }

        return self::$ratingTiers[$cap] ?? self::$ratingTiers['PG-13'];
    }

    /**
     * Apply both rating and genre restrictions to a query.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyScope(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->isAdmin()) {
            return $query;
        }

        $query = $this->applyRatingScope($query, $user);

        return $this->applyGenreScope($query, $user);
    }

    /**
     * Filter query by user maturity rating cap.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyRatingScope(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->isAdmin()) {
            return $query;
        }

        $cap = strtoupper($user->max_content_rating ?: 'ALL');

        if ($user->is_kids) {
            $cap = 'PG';
        }

        if ($cap === 'ALL') {
            return $query;
        }

        $allowedRatings = self::$ratingTiers[$cap] ?? self::$ratingTiers['PG-13'];

        $column = $query->qualifyColumn('content_rating');

        return $query->where(function (Builder $q) use ($allowedRatings, $user, $column): void {
            $q->whereIn($column, $allowedRatings);
            if (! $user->is_kids) {
                $q->orWhereNull($column)->orWhere($column, '');
            }
        });
    }

    /**
     * Filter query by user blocked genres.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyGenreScope(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->isAdmin()) {
            return $query;
        }

        $blocked = $user->blocked_genres ?? [];
        if (empty($blocked)) {
            return $query;
        }

        return $query->whereDoesntHave('genres', function (Builder $g) use ($blocked): void {
            $g->whereIn('name_en', $blocked)
                ->orWhereIn('name_ar', $blocked)
                ->orWhereIn('slug', array_map('strtolower', $blocked));
        });
    }

    /**
     * Cache-key fragment shared by every profile that sees exactly the same catalog.
     */
    public function cacheScopeKey(?User $user): string
    {
        if (! $user || $user->isAdmin()) {
            return 'all';
        }

        $cap = $user->is_kids ? 'KIDS' : strtoupper($user->max_content_rating ?: 'ALL');
        $blocked = $user->blocked_genres ?? [];
        sort($blocked);

        return $cap === 'ALL' && $blocked === [] ? 'all' : md5($cap.'|'.implode(',', $blocked));
    }

    /**
     * Check if a specific title (movie, series, episode or subtitle) can be viewed by the user.
     */
    public function canAccess(User $user, MediaItem|Series|Episode|Subtitle|null $mediaItem): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($mediaItem instanceof Subtitle) {
            $owner = $mediaItem->subtitlable()->withoutGlobalScopes()->first();

            return $owner instanceof MediaItem || $owner instanceof Episode ? $this->canAccess($user, $owner) : false;
        }

        if ($mediaItem instanceof Episode) {
            $mediaItem = $mediaItem->series()->withoutGlobalScopes()->first();
        }

        if ($mediaItem === null) {
            return false;
        }

        $cap = strtoupper($user->max_content_rating ?: 'ALL');
        if ($user->is_kids) {
            $cap = 'PG';
        }

        if ($cap !== 'ALL') {
            $allowedRatings = self::$ratingTiers[$cap] ?? self::$ratingTiers['PG-13'];
            $rating = strtoupper($mediaItem->content_rating ?? '');
            if (! empty($rating) && ! in_array($rating, $allowedRatings, true)) {
                return false;
            }
            if (empty($rating) && $user->is_kids) {
                return false;
            }
        }

        $blocked = $user->blocked_genres ?? [];
        if (! empty($blocked)) {
            // Route-bound models arrive without relations (and lazy loading is disabled outside production).
            $genres = $mediaItem->loadMissing('genres')->genres;
            foreach ($genres as $genre) {
                if (in_array($genre->name_en, $blocked, true) ||
                    in_array($genre->name_ar, $blocked, true) ||
                    in_array(strtolower((string) $genre->slug), array_map('strtolower', $blocked), true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
