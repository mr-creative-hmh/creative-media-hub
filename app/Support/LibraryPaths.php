<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AppSetting;

/**
 * Single source for library / download locations (see config/media.php).
 * In-app settings win over config so users can move drives without editing files.
 */
final class LibraryPaths
{
    public static function root(): string
    {
        $configured = AppSetting::get('organizer_default_target_root');

        return self::normalize(is_string($configured) && $configured !== '' ? $configured : (string) config('media.library_root'));
    }

    public static function movies(): string
    {
        return self::root().'/'.config('media.movies_folder');
    }

    public static function series(): string
    {
        return self::root().'/'.config('media.series_folder');
    }

    public static function downloads(): string
    {
        return self::normalize((string) config('media.downloads_dir'));
    }

    public static function fallbackMovies(): string
    {
        return self::normalize((string) config('media.fallback_movies_dir'));
    }

    public static function fallbackSeries(): string
    {
        return self::normalize((string) config('media.fallback_series_dir'));
    }

    /**
     * Where new movies/series go: the library folder when its drive is connected, else the fallback.
     */
    public static function destinationFor(string $mediaType): string
    {
        return $mediaType === 'series'
            ? (is_dir(self::series()) ? self::series() : self::fallbackSeries())
            : (is_dir(self::movies()) ? self::movies() : self::fallbackMovies());
    }

    public static function isShortsAnthologyCollection(int|string|null $collectionId): bool
    {
        return $collectionId !== null
            && in_array((int) $collectionId, array_map('intval', (array) config('media.shorts_anthology_collection_ids')), true);
    }

    /**
     * The current user's home directory (Windows USERPROFILE / Unix HOME), forward-slashed.
     */
    public static function userHome(): ?string
    {
        $home = getenv('USERPROFILE') ?: getenv('HOME');

        return is_string($home) && $home !== '' ? self::normalize($home) : null;
    }

    private static function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
