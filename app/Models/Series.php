<?php

namespace App\Models;

use App\Models\Concerns\HasSearchText;
use App\Models\Scopes\ParentalControlScope;
use App\Support\CatalogCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $title
 * @property ?string $original_title
 * @property ?string $title_ar
 * @property ?string $slug
 * @property ?int $release_year
 * @property ?int $end_year
 * @property ?string $tmdb_id
 * @property ?string $tvmaze_id
 * @property ?string $imdb_id
 * @property ?string $overview
 * @property ?string $overview_ar
 * @property ?string $poster_path
 * @property ?string $backdrop_path
 * @property ?string $trailer_url
 * @property ?string $search_text
 * @property float $rating
 * @property string $status
 * @property ?string $network
 * @property ?string $folder_path
 * @property ?array<int, string> $mood_tags
 * @property bool $is_favorite
 * @property ?string $original_language
 * @property ?string $origin_country
 * @property ?string $content_rating
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 * @property-read Collection<int, Season> $seasons
 * @property-read Collection<int, Episode> $episodes
 * @property-read Collection<int, Genre> $genres
 * @property-read Collection<int, Person> $people
 * @property-read Collection<int, Person> $actors
 * @property-read Collection<int, UserFavorite> $userFavorites
 */
#[ScopedBy([ParentalControlScope::class])]
class Series extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasSearchText;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            if (empty($model->slug) && ! empty($model->title)) {
                $base = Str::slug($model->title.($model->release_year ? " {$model->release_year}" : ''));
                $model->slug = $base ?: 'series-'.uniqid();
            }
        });

        static::saved(function (): void {
            CatalogCache::flush(CatalogCache::SERIES_HERO);
        });

        static::deleted(function (): void {
            CatalogCache::flush(CatalogCache::SERIES_HERO);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'release_year' => 'integer',
            'end_year' => 'integer',
            'rating' => 'float',
            'mood_tags' => 'array',
            'is_favorite' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Season, $this>
     */
    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class)->orderBy('season_number');
    }

    /**
     * @return HasMany<Episode, $this>
     */
    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class)->orderBy('season_id')->orderBy('episode_number');
    }

    /**
     * @return MorphToMany<Genre, $this>
     */
    public function genres(): MorphToMany
    {
        return $this->morphToMany(Genre::class, 'genreable');
    }

    /**
     * @return MorphToMany<Person, $this>
     */
    public function people(): MorphToMany
    {
        return $this->morphToMany(Person::class, 'personable')
            ->withPivot(['role', 'character_name', 'order'])
            ->orderBy('order');
    }

    /**
     * @return MorphToMany<Person, $this>
     */
    public function actors(): MorphToMany
    {
        return $this->people()->wherePivot('role', 'actor');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFavorites(Builder $query): Builder
    {
        return $query->where('is_favorite', true);
    }

    /**
     * Adds `resolution`: the resolution most of the series' episodes have (the higher one on a
     * tie), so series show their real quality badge like movies do. Null when no episode has one.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithTypicalResolution(Builder $query): Builder
    {
        return $query->addSelect([
            'resolution' => Episode::withoutGlobalScopes()
                ->select('resolution')
                ->whereColumn('episodes.series_id', 'series.id')
                ->whereNotNull('resolution')
                ->where('resolution', '!=', '')
                ->where('resolution', '!=', 'Unknown')
                ->groupBy('resolution')
                ->orderByRaw('COUNT(*) DESC')
                ->orderByRaw('CAST(resolution AS INTEGER) DESC')
                ->limit(1),
        ]);
    }

    /**
     * @return MorphMany<UserFavorite, $this>
     */
    public function userFavorites(): MorphMany
    {
        return $this->morphMany(UserFavorite::class, 'favoritable');
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if (is_numeric($value)) {
            $item = $this->where('id', $value)->first();
            if ($item) {
                return $item;
            }
        }

        $item = $this->where('slug', $value)->first();
        if ($item) {
            return $item;
        }

        return $this->where('title', str_replace('-', ' ', $value))->firstOrFail();
    }
}
