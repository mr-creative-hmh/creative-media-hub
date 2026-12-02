<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Series show the quality most of their episodes have, instead of a made-up badge.
 */
class SeriesResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_series_list_carries_the_resolution_most_episodes_have(): void
    {
        $this->seriesWithEpisodes('Mostly HD', ['720p HD', '720p HD', '1080p FHD']);
        $this->seriesWithEpisodes('Tie Goes Higher', ['480p SD', '1080p FHD']);
        $this->seriesWithEpisodes('Unknown Quality', [null, 'Unknown']);

        $this->get(route('series.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('seriesList.data', function ($rows): bool {
                $byTitle = collect($rows)->pluck('resolution', 'title');

                return $byTitle['Mostly HD'] === '720p HD'
                    && $byTitle['Tie Goes Higher'] === '1080p FHD'
                    && $byTitle['Unknown Quality'] === null;
            }));
    }

    public function test_dashboard_popular_series_carry_their_resolution(): void
    {
        $this->seriesWithEpisodes('Dashboard Show', ['1080p FHD', '1080p FHD']);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('popularSeries.0.resolution', '1080p FHD'));
    }

    /**
     * @param  list<string|null>  $resolutions
     */
    private function seriesWithEpisodes(string $title, array $resolutions): Series
    {
        $series = Series::create(['title' => $title, 'rating' => 8.0]);
        $season = Season::create(['series_id' => $series->id, 'season_number' => 1]);

        foreach ($resolutions as $index => $resolution) {
            Episode::create([
                'series_id' => $series->id,
                'season_id' => $season->id,
                'episode_number' => $index + 1,
                'title' => "Episode {$index}",
                'resolution' => $resolution,
            ]);
        }

        return $series;
    }
}
