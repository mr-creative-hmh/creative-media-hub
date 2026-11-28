<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\ParentalControlService;
use Illuminate\Support\Facades\Cache;

/**
 * Versioned cache keys for catalog rows that are cached per parental-control tier (e.g. the
 * hero carousels). One profile tier = one cached copy; bumping the version invalidates every
 * tier at once, which a plain Cache::forget() of a single key cannot do.
 */
final class CatalogCache
{
    public const MOVIE_HERO = 'movies.hero_items';

    public const SERIES_HERO = 'series.hero_items';

    public static function key(string $name, ?User $user): string
    {
        $version = (int) Cache::get("{$name}.version", 1);

        return "{$name}.v{$version}.".app(ParentalControlService::class)->cacheScopeKey($user);
    }

    public static function flush(string $name): void
    {
        Cache::add("{$name}.version", 1);
        Cache::increment("{$name}.version");
    }
}
