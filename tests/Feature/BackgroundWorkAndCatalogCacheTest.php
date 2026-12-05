<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\Series;
use App\Models\User;
use App\Support\BackgroundArtisan;
use App\Support\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BackgroundWorkAndCatalogCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_series_fix_match_starts_episode_enrichment_in_the_background(): void
    {
        Http::fake();
        $series = Series::create(['title' => 'Dark Matter', 'tmdb_id' => '91363']);
        $this->mock(BackgroundArtisan::class, fn ($mock) => $mock->shouldReceive('run')
            ->once()
            ->with('media:enrich-episodes', ['--series' => $series->id, '--force' => true])
            ->andReturnTrue());

        $this->postJson(route('api.series.fix-match', $series), ['title' => 'Dark Matter'])->assertOk();
    }

    public function test_flushing_a_catalog_cache_invalidates_every_parental_tier(): void
    {
        $adminKey = CatalogCache::key(CatalogCache::MOVIE_HERO, auth()->user());
        $kidsKey = CatalogCache::key(CatalogCache::MOVIE_HERO, User::factory()->kids()->create());

        CatalogCache::flush(CatalogCache::MOVIE_HERO);

        $this->assertNotSame($adminKey, CatalogCache::key(CatalogCache::MOVIE_HERO, auth()->user()));
        $this->assertNotSame($kidsKey, CatalogCache::key(CatalogCache::MOVIE_HERO, User::factory()->kids()->create()));
    }

    public function test_saving_a_movie_refreshes_the_movie_hero_carousel(): void
    {
        $before = CatalogCache::key(CatalogCache::MOVIE_HERO, auth()->user());

        MediaItem::create(['title' => 'New Movie', 'file_path' => 'H:/new.mkv']);

        $this->assertNotSame($before, CatalogCache::key(CatalogCache::MOVIE_HERO, auth()->user()));
    }
}
