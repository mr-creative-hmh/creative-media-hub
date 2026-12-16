<?php

namespace App\Http\Controllers;

use App\Models\DownloadItem;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Series;
use App\Models\User;
use App\Services\Media\ProfileRecommendationService;
use App\Services\ParentalControlService;
use App\Support\ByteFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Movie columns the dashboard cards, hero banner and detail modal read.
     *
     * @var list<string>
     */
    private const MOVIE_COLUMNS = [
        'id', 'title', 'title_ar', 'slug', 'release_year', 'overview', 'overview_ar',
        'poster_path', 'backdrop_path', 'rating', 'runtime_minutes', 'resolution',
        'video_codec', 'audio_codec', 'file_path', 'folder_path', 'is_favorite',
        'collection_id', 'collection_id_source', 'collection_name', 'trailer_url', 'created_at',
    ];

    /**
     * Series columns the dashboard cards and hero banner read.
     *
     * @var list<string>
     */
    private const SERIES_COLUMNS = [
        'id', 'title', 'title_ar', 'slug', 'release_year', 'overview', 'overview_ar',
        'poster_path', 'backdrop_path', 'rating', 'is_favorite',
    ];

    /**
     * Columns of a vibe match card (movie or series).
     *
     * @var list<string>
     */
    private const VIBE_MATCH_COLUMNS = ['id', 'title', 'title_ar', 'slug', 'poster_path', 'release_year', 'rating'];

    private const GENRES_RELATION = 'genres:genres.id,genres.name_en,genres.name_ar,genres.slug';

    private const SUBTITLES_RELATION = 'subtitles:id,subtitlable_type,subtitlable_id,language';

    private const VIBES_CACHE_FRESH_SECONDS = 180;

    private const VIBES_CACHE_STALE_SECONDS = 600;

    public function index(Request $request): Response
    {
        // 1. Featured Spotlight Media for Hero Banner (Movies + Series with backdrop/poster)
        $featuredMovies = MediaItem::query()
            ->select(self::MOVIE_COLUMNS)
            ->with([self::GENRES_RELATION, self::SUBTITLES_RELATION])
            ->where(function ($q) {
                $q->whereNotNull('backdrop_path')
                    ->orWhereNotNull('poster_path');
            })
            ->orderByDesc('rating')
            ->limit(4)
            ->get()
            ->map(function ($movie) {
                $arr = $movie->toArray();
                $arr['type'] = 'movie';
                $arr['watchable_type'] = 'media_item';
                $arr['watchable_id'] = $movie->id;

                return $arr;
            });

        $featuredSeries = Series::query()
            ->select(self::SERIES_COLUMNS)
            ->withTypicalResolution()
            ->with([
                self::GENRES_RELATION,
                'seasons' => fn ($q) => $q->select(['id', 'series_id', 'season_number'])->where('season_number', 1)->with([
                    'episodes' => fn ($eq) => $eq
                        ->select(['id', 'series_id', 'season_id', 'episode_number', 'title', 'title_ar', 'prefers_english_title', 'still_path', 'runtime_minutes'])
                        ->where('episode_number', 1)
                        ->with(self::SUBTITLES_RELATION),
                ]),
            ])
            ->where(function ($q) {
                $q->whereNotNull('backdrop_path')
                    ->orWhereNotNull('poster_path');
            })
            ->orderByDesc('rating')
            ->limit(3)
            ->get()
            ->map(function ($series) {
                $firstSeason = $series->seasons->first();
                $firstEpisode = $firstSeason?->episodes->first();
                $arr = $series->toArray();
                $arr['type'] = 'series';
                $arr['first_episode'] = $firstEpisode ? $firstEpisode->toArray() : null;

                return $arr;
            });

        $featuredMedia = $featuredMovies->concat($featuredSeries)
            ->sortByDesc(fn ($item) => (float) ($item['rating'] ?? 0))
            ->values();

        // 2. Recently Added Movies
        $recentlyAddedMovies = MediaItem::query()
            ->select(self::MOVIE_COLUMNS)
            ->with([self::GENRES_RELATION, self::SUBTITLES_RELATION])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        // 3. Popular Series (the page only shows the season count)
        $popularSeries = Series::query()
            ->select(self::SERIES_COLUMNS)
            ->withTypicalResolution()
            ->with([self::GENRES_RELATION, 'seasons:id,series_id,season_number'])
            ->orderByDesc('rating')
            ->limit(8)
            ->get();

        // 5. Quick Stats (stale-while-revalidate: 30s fresh, 120s max stale)
        // Counts respect the profile's parental scope, so cache one copy per tier.
        $statsKey = 'dashboard.quick_stats.'.app(ParentalControlService::class)->cacheScopeKey($request->user());
        $stats = Cache::flexible($statsKey, [30, 120], function (): array {
            $totalBytes = (int) MediaItem::sum('file_size_bytes') + (int) Episode::sum('file_size_bytes');
            $missingSubsCount = MediaItem::whereDoesntHave('subtitles', fn ($q) => $q->where('language', 'ar'))->count();
            $activeDownloadsCount = DownloadItem::whereIn('status', ['downloading', 'queued', 'extracting'])->count();

            return [
                'total_movies' => MediaItem::count(),
                'total_series' => Series::count(),
                'total_episodes' => Episode::count(),
                'storage_formatted' => ByteFormatter::format($totalBytes),
                'missing_subtitles_count' => $missingSubsCount,
                'active_downloads_count' => $activeDownloadsCount,
            ];
        });

        // 6. Curated AI Mood Vibes with pre-fetched matches
        $vibesList = [
            [
                'id' => 'mind-bending',
                'label_en' => 'Mind-Bending Sci-Fi',
                'label_ar' => 'خيال علمي مشوق',
                'icon' => 'Sparkles',
                'genre' => 'Sci-Fi',
                'description_en' => 'Deep concept stories, time paradoxes, and futuristic twists.',
                'description_ar' => 'قصص فلسفية معقدة، عوالم مستقبلية، وحبكات ذكية تأسر العقل.',
            ],
            [
                'id' => 'adrenaline',
                'label_en' => 'Adrenaline Rush',
                'label_ar' => 'أكشن وإثارة قصوى',
                'icon' => 'Zap',
                'genre' => 'Action',
                'description_en' => 'High-octane action, thrilling car chases, and non-stop pace.',
                'description_ar' => 'مطاردات سريعة، أكشن ممتع وقتال عالي الطاقة بلا توقف.',
            ],
            [
                'id' => 'thriller-noir',
                'label_en' => 'Late-Night Noir & Crime',
                'label_ar' => 'غموض وجريمة ليلية',
                'icon' => 'Eye',
                'genre' => 'Crime',
                'description_en' => 'Dark mysteries, gritty investigations, and atmospheric tension.',
                'description_ar' => 'أسرار مظلمة، تحقيقات غامضة، وأجواء ليلية مليئة بالتوتر.',
            ],
            [
                'id' => 'drama-deep',
                'label_en' => 'Emotional Resonance',
                'label_ar' => 'دراما إنسانية مؤثرة',
                'icon' => 'Heart',
                'genre' => 'Drama',
                'description_en' => 'Heartfelt human stories, deep character studies, and touching moments.',
                'description_ar' => 'قصص إنسانية عميقة تلامس المشاعر وتبقى في الذاكرة.',
            ],
            [
                'id' => 'fantasy-epic',
                'label_en' => 'Epic Worlds & Fantasy',
                'label_ar' => 'عوالم ومغامرات أسطورية',
                'icon' => 'Compass',
                'genre' => 'Adventure',
                'description_en' => 'Breathtaking fantasy realms, majestic quests, and grand journeys.',
                'description_ar' => 'عوالم خيالية شاسعة، رحلات ملحمية، وأساطير خارقة للعادة.',
            ],
        ];

        // Vibe rows use stale-while-revalidate per parental-control tier so reads stay instant.
        $scopeKey = app(ParentalControlService::class)->cacheScopeKey($request->user());
        $vibes = Cache::flexible(
            "dashboard.vibes.{$scopeKey}",
            [self::VIBES_CACHE_FRESH_SECONDS, self::VIBES_CACHE_STALE_SECONDS],
            fn (): array => $this->attachVibeMatches($vibesList),
        );

        return Inertia::render('Dashboard/Index', [
            'featuredMedia' => $featuredMedia,
            'recentlyAddedMovies' => $recentlyAddedMovies,
            'popularSeries' => $popularSeries,
            'stats' => $stats,
            'vibes' => $vibes,
            'recommendations' => Inertia::defer(
                fn (): array => $request->user() instanceof User
                    ? app(ProfileRecommendationService::class)->rowsFor($request->user())
                    : ['because' => null, 'top_picks' => []],
            ),
        ]);
    }

    /**
     * Attach the top matching movies and series to each vibe using a single preloaded genre lookup.
     *
     * @param  list<array{id: string, label_en: string, label_ar: string, icon: string, genre: string, description_en: string, description_ar: string}>  $vibesList
     * @return list<array<string, mixed>>
     */
    private function attachVibeMatches(array $vibesList): array
    {
        $allGenres = Genre::all(['id', 'slug', 'name_en']);

        return array_map(function (array $vibe) use ($allGenres): array {
            $genreSlug = strtolower($vibe['genre']);
            $matchedGenreIds = $allGenres
                ->filter(fn (Genre $g) => str_contains(strtolower((string) $g->slug), $genreSlug) || stripos((string) $g->name_en, $vibe['genre']) !== false)
                ->pluck('id')
                ->all();

            if (empty($matchedGenreIds)) {
                $vibe['matches'] = [];
                $vibe['match_count'] = 0;

                return $vibe;
            }

            $movies = MediaItem::query()
                ->select([...self::VIBE_MATCH_COLUMNS, 'resolution'])
                ->whereHas('genres', fn ($q) => $q->whereIn('genres.id', $matchedGenreIds))
                ->orderByDesc('rating')
                ->limit(6)
                ->get()
                ->map(fn ($m) => array_merge($m->toArray(), ['type' => 'movie']));

            $series = Series::query()
                ->select(self::VIBE_MATCH_COLUMNS)
                ->withTypicalResolution()
                ->whereHas('genres', fn ($q) => $q->whereIn('genres.id', $matchedGenreIds))
                ->orderByDesc('rating')
                ->limit(4)
                ->get()
                ->map(fn ($s) => array_merge($s->toArray(), ['type' => 'series']));

            $vibe['matches'] = $movies->concat($series)->shuffle()->values()->all();
            $vibe['match_count'] = count($vibe['matches']);

            return $vibe;
        }, $vibesList);
    }
}
