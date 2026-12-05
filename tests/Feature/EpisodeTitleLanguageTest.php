<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Services\Metadata\EpisodeTitleLanguageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EpisodeTitleLanguageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<?string>  $arabicTitles  one entry per episode
     */
    private function season(Series $series, int $number, array $arabicTitles): Season
    {
        $season = Season::create(['series_id' => $series->id, 'season_number' => $number, 'title' => "Season {$number}"]);

        foreach ($arabicTitles as $index => $titleAr) {
            Episode::create([
                'series_id' => $series->id,
                'season_id' => $season->id,
                'episode_number' => $index + 1,
                'title' => 'Episode title '.($index + 1),
                'title_ar' => $titleAr,
            ]);
        }

        return $season;
    }

    /**
     * @return list<?string>
     */
    private function shownArabicTitles(Season $season): array
    {
        return $season->episodes()->orderBy('episode_number')->get()->map(fn (Episode $episode) => $episode->title_ar)->all();
    }

    public function test_a_season_with_some_arabic_titles_shows_all_its_episodes_in_english(): void
    {
        $series = Series::create(['title' => 'Lupin']);
        $complete = $this->season($series, 1, ['أ', 'ب']);
        $partial = $this->season($series, 2, ['ج', null]);

        $this->assertSame(['أ', 'ب'], $this->shownArabicTitles($complete));
        $this->assertSame([null, null], $this->shownArabicTitles($partial));
        $this->assertSame('ج', $partial->episodes()->where('episode_number', 1)->first()->storedArabicTitle());
    }

    public function test_filling_the_last_missing_arabic_title_switches_the_season_to_arabic(): void
    {
        $series = Series::create(['title' => 'Lupin']);
        $season = $this->season($series, 1, ['ج', null]);

        $missing = $season->episodes()->where('episode_number', 2)->first();
        $this->putJson("/api/episodes/{$missing->id}/titles", ['title' => 'The Chapter', 'title_ar' => 'الفصل'])
            ->assertOk()
            ->assertJsonPath('seasons.0.shows_english', false)
            ->assertJsonPath('seasons.0.episodes.1.title_ar', 'الفصل');

        $this->assertSame(['ج', 'الفصل'], $this->shownArabicTitles($season));
    }

    public function test_series_and_season_choices_override_the_automatic_rule(): void
    {
        $series = Series::create(['title' => 'Lupin']);
        $partial = $this->season($series, 1, ['ج', null]);
        $complete = $this->season($series, 2, ['أ', 'ب']);

        $this->putJson("/api/series/{$series->id}/episode-title-language", ['language' => 'ar'])->assertOk();
        $this->assertSame(['ج', null], $this->shownArabicTitles($partial));

        $this->putJson("/api/seasons/{$complete->id}/episode-title-language", ['language' => 'en'])
            ->assertOk()
            ->assertJsonPath('seasons.1.language', 'en');
        $this->assertSame([null, null], $this->shownArabicTitles($complete));

        // Null hands the season back to the series setting.
        $this->putJson("/api/seasons/{$complete->id}/episode-title-language", ['language' => null])->assertOk();
        $this->assertSame(['أ', 'ب'], $this->shownArabicTitles($complete));
    }

    public function test_an_arabic_title_copied_across_a_season_is_kept_only_on_the_first_episode(): void
    {
        $series = Series::create(['title' => 'Brooklyn']);
        $copied = $this->season($series, 1, ['أ', 'أ', 'أ']);
        $genuine = $this->season($series, 2, ['ب', 'ج']);

        $cleared = app(EpisodeTitleLanguageService::class)->clearCopiedArabicTitles();

        $this->assertSame(2, $cleared);
        $stored = $copied->episodes()->orderBy('episode_number')->get()->map(fn (Episode $episode) => $episode->storedArabicTitle())->all();
        $this->assertSame(['أ', null, null], $stored);
        $this->assertSame([null, null, null], $this->shownArabicTitles($copied));
        $this->assertSame(['ب', 'ج'], $this->shownArabicTitles($genuine));
    }

    public function test_the_editor_lists_stored_titles_and_rejects_unknown_languages(): void
    {
        $series = Series::create(['title' => 'Lupin']);
        $this->season($series, 1, ['ج', null]);

        $this->getJson("/api/series/{$series->id}/episode-titles")
            ->assertOk()
            ->assertJsonPath('language', 'auto')
            ->assertJsonPath('seasons.0.shows_english', true)
            ->assertJsonPath('seasons.0.arabic_count', 1)
            ->assertJsonPath('seasons.0.episodes.0.title_ar', 'ج');

        $this->putJson("/api/series/{$series->id}/episode-title-language", ['language' => 'fr'])->assertUnprocessable();
    }
}
