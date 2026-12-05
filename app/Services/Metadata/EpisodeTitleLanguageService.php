<?php

namespace App\Services\Metadata;

use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;

/**
 * Keeps a season's episode titles in one language.
 *
 * TMDb often has Arabic names for only some episodes, so falling back episode by episode
 * gave seasons that mixed Arabic and English. The language is chosen per season and stored
 * on each episode as `prefers_english_title`, which the Arabic UI reads.
 */
class EpisodeTitleLanguageService
{
    /** Arabic when every episode of the season has an Arabic title, otherwise English. */
    public const Auto = 'auto';

    /** Arabic wherever the episode has one. */
    public const Arabic = 'ar';

    public const English = 'en';

    /** @var list<string> */
    public const Languages = [self::Auto, self::Arabic, self::English];

    /**
     * Whether the season's episodes should show their English title in the Arabic UI.
     */
    public static function prefersEnglish(?string $seasonLanguage, ?string $seriesLanguage, bool $arabicComplete): bool
    {
        $language = $seasonLanguage ?? $seriesLanguage ?? self::Auto;

        return match ($language) {
            self::English => true,
            self::Arabic => false,
            default => ! $arabicComplete,
        };
    }

    public function refreshSeason(Season $season): void
    {
        $season->loadMissing('series:id,episode_title_language');

        $missingArabic = Episode::query()
            ->where('season_id', $season->id)
            ->where(fn ($query) => $query->whereNull('title_ar')->orWhere('title_ar', ''))
            ->exists();

        Episode::query()
            ->where('season_id', $season->id)
            ->update(['prefers_english_title' => self::prefersEnglish(
                $season->episode_title_language,
                $season->series?->episode_title_language,
                ! $missingArabic,
            )]);
    }

    public function refreshSeries(Series $series): void
    {
        $series->seasons()->get()->each(function (Season $season) use ($series): void {
            $season->setRelation('series', $series);
            $this->refreshSeason($season);
        });
    }

    /**
     * Re-applies the rule to the whole library, e.g. after a backup restore.
     */
    public function refreshAll(): void
    {
        Series::query()->each(fn (Series $series) => $this->refreshSeries($series));
    }
}
