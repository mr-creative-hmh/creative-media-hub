<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\Series;
use App\Support\SearchText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForgivingSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function instantTitles(string $query, string $group = 'movies'): array
    {
        return array_column($this->getJson(route('api.search.instant', ['q' => $query]))->assertOk()->json($group), 'title');
    }

    public function test_arabic_letter_variants_and_diacritics_fold_together(): void
    {
        $this->assertSame(SearchText::normalize('الإسكندرية'), SearchText::normalize('الاسكندريه'));
        $this->assertSame(SearchText::normalize('مُصْطَفَى'), SearchText::normalize('مصطفي'));
        $this->assertSame('spider man no way home', SearchText::normalize('Spider-Man: No Way Home'));
    }

    public function test_instant_search_ignores_arabic_variants_punctuation_and_spaces(): void
    {
        MediaItem::create(['title' => 'Alexandria... Why?', 'title_ar' => 'إسكندرية ليه']);
        MediaItem::create(['title' => 'Spider-Man: No Way Home']);

        $this->assertSame(['Alexandria... Why?'], $this->instantTitles('اسكندريه'));
        $this->assertSame(['Spider-Man: No Way Home'], $this->instantTitles('spiderman'));
        $this->assertSame(['Spider-Man: No Way Home'], $this->instantTitles('spider man'));
    }

    public function test_instant_search_falls_back_to_titles_within_a_typo(): void
    {
        MediaItem::create(['title' => 'Interstellar']);
        MediaItem::create(['title' => 'Inception']);
        Series::create(['title' => 'Breaking Bad', 'title_ar' => 'بريكينج باد']);

        $this->assertSame(['Interstellar'], $this->instantTitles('interstaller'));
        $this->assertSame(['Breaking Bad'], $this->instantTitles('braking bad', 'series'));
        $this->assertSame([], $this->instantTitles('zzzzzz'));
    }

    public function test_the_search_text_follows_title_changes(): void
    {
        $movie = MediaItem::create(['title' => 'Old Name']);
        $movie->update(['title_ar' => 'الأسم الجديد']);

        $this->assertStringContainsString('الاسم الجديد', (string) $movie->fresh()->search_text);
    }

    public function test_saving_a_partly_loaded_model_keeps_a_full_index(): void
    {
        $series = Series::create(['title' => 'Breaking Bad', 'title_ar' => 'بريكينج باد']);

        Series::query()->select(['id', 'trailer_url'])->findOrFail($series->id)->update(['trailer_url' => 'https://youtu.be/abc']);
        Series::query()->select(['id', 'title_ar'])->findOrFail($series->id)->update(['title_ar' => 'بريكنج باد']);

        $this->assertSame(SearchText::forIndex('Breaking Bad', null, 'بريكنج باد'), $series->fresh()->search_text);
    }

    public function test_the_movies_page_search_uses_the_forgiving_match(): void
    {
        MediaItem::create(['title' => 'Alexandria... Why?', 'title_ar' => 'إسكندرية ليه', 'file_path' => 'H:/a.mkv']);

        $this->get(route('movies.index', ['search' => 'اسكندريه']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('movies.total', 1)
                ->missing('movies.data.0.search_text'));
    }
}
