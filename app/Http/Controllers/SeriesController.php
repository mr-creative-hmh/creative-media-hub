<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\Genre;
use App\Models\Series;
use App\Models\UserFavorite;
use App\Services\Metadata\ArtworkDownloadService;
use App\Services\Metadata\MetadataAggregator;
use App\Services\ParentalControlService;
use App\Support\BackgroundArtisan;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class SeriesController extends Controller
{
    public function __construct(
        protected MetadataAggregator $metadata,
        protected ArtworkDownloadService $artwork,
        protected ParentalControlService $parentalControl,
    ) {}

    public function index(Request $request): Response
    {
        $query = Series::query()->with(['genres', 'seasons:id,series_id,season_number'])->withCount('seasons')->withTypicalResolution();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('title_ar', 'like', "%{$search}%")
                    ->orWhere('overview', 'like', "%{$search}%")
                    ->orWhereHas('people', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        if ($genre = $request->input('genre')) {
            $query->whereHas('genres', fn ($q) => $q->where('slug', $genre));
        }

        if ($origin = $request->input('origin')) {
            match ($origin) {
                'arabic' => $query->where(function ($q) {
                    $q->where('original_language', 'ar')
                        ->orWhere('folder_path', 'like', '%/Arabic/%')
                        ->orWhere('folder_path', 'like', '%\Arabic\%')
                        ->orWhere(function ($sub) {
                            $sub->whereIn('origin_country', ['EG', 'SA', 'SY', 'LB', 'AE', 'KW', 'JO', 'MA', 'IQ', 'TN', 'DZ', 'SD', 'YE', 'OM', 'QA', 'BH', 'PS', 'LY', 'MR', 'SO', 'DJ', 'KM'])
                                ->where('original_language', '!=', 'en');
                        })
                        ->orWhere('title', 'like', '%مسلسل%');
                }),
                'indian' => $query->where(function ($q) {
                    $q->whereIn('original_language', ['hi', 'te', 'ta', 'ml', 'kn', 'mr', 'bn', 'pa', 'ur'])
                        ->orWhere(function ($sub) {
                            $sub->where('origin_country', 'IN')
                                ->whereNotIn('original_language', ['es', 'fr', 'de', 'it', 'ja', 'ko', 'ru', 'pt']);
                        })
                        ->orWhere('folder_path', 'like', '%/Indian/%')
                        ->orWhere('folder_path', 'like', '%\Indian\%');
                }),
                'asian' => $query->where(function ($q) {
                    $q->whereIn('original_language', ['ja', 'ko', 'zh', 'cn', 'hk', 'tw', 'th'])
                        ->orWhereIn('origin_country', ['JP', 'KR', 'CN', 'HK', 'TW', 'TH'])
                        ->orWhereHas('genres', fn ($g) => $g->where('slug', 'like', '%anime%'));
                }),
                'turkish' => $query->where(function ($q) {
                    $q->where('original_language', 'tr')
                        ->orWhere('origin_country', 'TR');
                }),
                'hollywood' => $query->where(function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('original_language', 'en')
                            ->orWhereIn('origin_country', ['US', 'GB', 'CA', 'AU']);
                    });
                }),
                'european' => $query->where(function ($q) {
                    $q->whereIn('original_language', ['fr', 'de', 'it', 'es', 'pt', 'ru', 'sv', 'da', 'no', 'nl', 'pl'])
                        ->orWhereIn('origin_country', ['FR', 'DE', 'IT', 'ES', 'SE', 'DK', 'NO', 'NL', 'PL', 'RU']);
                }),
                default => null,
            };
        }

        if ($request->boolean('favorite_only')) {
            $user = $request->user();
            if ($user) {
                $query->whereHas('userFavorites', fn ($q) => $q->where('user_id', $user->id));
            } else {
                $query->favorites();
            }
        }

        $sort = $request->input('sort', 'rating');
        $rawDirection = strtolower((string) $request->input('direction', 'desc'));
        $direction = in_array($rawDirection, ['asc', 'desc'], true) ? $rawDirection : 'desc';

        match ($sort) {
            'year' => $query->orderBy('release_year', $direction),
            'title' => $query->orderBy('title', $direction === 'desc' ? 'desc' : 'asc'),
            default => $query->orderBy('rating', 'desc'),
        };

        $seriesList = $query->paginate(24)->withQueryString();
        $genres = Genre::orderBy('name_en')->get();

        $heroSeriesList = Cache::remember(CatalogCache::key(CatalogCache::SERIES_HERO, $request->user()), 1800, function () {
            $list = Series::with(['genres', 'actors'])->withTypicalResolution()
                ->where(function ($q) {
                    $q->whereNotNull('backdrop_path')->orWhereNotNull('poster_path');
                })
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();

            if ($list->isEmpty()) {
                $list = Series::with(['genres', 'actors'])->withTypicalResolution()
                    ->orderByDesc('rating')
                    ->limit(6)
                    ->get();
            }

            return $list->toArray();
        });

        $heroSeries = $heroSeriesList[0] ?? null;

        return Inertia::render('Series/Index', [
            'seriesList' => $seriesList,
            'genres' => $genres,
            'heroSeries' => $heroSeries,
            'heroItems' => $heroSeriesList,
            'filters' => $request->only(['search', 'genre', 'origin', 'vibe', 'sort', 'direction', 'favorite_only']),
        ]);
    }

    public function show(Series $series): Response
    {
        $series->load([
            'genres',
            'people',
            'seasons.episodes.subtitles',
            'seasons.episodes.watchHistories' => fn ($query) => $query->where('user_id', auth()->id()),
        ]);

        return Inertia::render('Series/Show', [
            'series' => $series,
        ]);
    }

    public function toggleFavorite(Request $request, Series $series): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $fav = UserFavorite::where('user_id', $user->id)
                ->where('favoritable_type', Series::class)
                ->where('favoritable_id', $series->id)
                ->first();

            if ($fav) {
                $fav->delete();
                $isFav = false;
            } else {
                UserFavorite::create([
                    'user_id' => $user->id,
                    'favoritable_type' => Series::class,
                    'favoritable_id' => $series->id,
                ]);
                $isFav = true;
            }
        } else {
            $series->update(['is_favorite' => ! $series->is_favorite]);
            $isFav = (bool) $series->is_favorite;
        }

        return response()->json([
            'status' => 'success',
            'is_favorite' => $isFav,
        ]);
    }

    public function searchMetadata(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('query', ''));
        $year = $request->input('year') ? (int) $request->input('year') : null;

        if (empty($query)) {
            return response()->json(['results' => []]);
        }

        // Clean dots and common tags for cleaner search queries
        $cleanQuery = preg_replace('/[._-]+/', ' ', $query);
        $cleanQuery = trim(preg_replace('/\s+/', ' ', $cleanQuery));

        try {
            $results = $this->metadata->searchSeries($cleanQuery, $year);
            if (empty($results) && $cleanQuery !== $query) {
                $results = $this->metadata->searchSeries($query, $year);
            }

            return response()->json(['results' => $results]);
        } catch (\Throwable $e) {
            Log::warning('searchSeries metadata error: '.$e->getMessage());

            return response()->json(['results' => []]);
        }
    }

    public function fixMatch(Request $request, Series $series): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'title_ar' => 'nullable|string',
            'provider' => 'nullable|string',
            'id' => 'nullable|string',
            'year' => 'nullable|numeric',
            'overview' => 'nullable|string',
            'overview_ar' => 'nullable|string',
            'poster_path' => 'nullable|string',
            'backdrop_path' => 'nullable|string',
            'rating' => 'nullable|numeric',
        ]);

        $providerKey = strtolower($validated['provider'] ?? 'tmdb');
        $providerId = $validated['id'] ?? null;

        $titleAr = $validated['title_ar'] ?? null;
        $overviewAr = $validated['overview_ar'] ?? null;
        $tmdbId = $series->tmdb_id;
        $imdbId = $series->imdb_id;

        if ($providerId) {
            $details = $this->metadata->getSeriesDetails($providerId, $providerKey);
            if ($details) {
                $titleAr = $titleAr ?: ($details['title_ar'] ?? null);
                $overviewAr = $overviewAr ?: ($details['overview_ar'] ?? null);
                $tmdbId = $details['tmdb_id'] ?? $tmdbId;
                $imdbId = $details['imdb_id'] ?? $imdbId;
            }
        }

        // Preserve existing valid Arabic metadata if provider search result has none
        $titleAr = $titleAr ?: $series->title_ar;
        $overviewAr = $overviewAr ?: $series->overview_ar;

        $metaDataPayload = [
            'title' => $validated['title'],
            'title_ar' => $titleAr,
            'overview' => $validated['overview'] ?? $series->overview,
            'overview_ar' => $overviewAr,
        ];
        $this->metadata->ensureArabicMetadata($metaDataPayload, 'series');
        $titleAr = $metaDataPayload['title_ar'] ?? $titleAr;
        $overviewAr = $metaDataPayload['overview_ar'] ?? $overviewAr;

        $posterUrl = $this->artwork->downloadPoster($validated['poster_path'] ?? null);
        $backdropUrl = $this->artwork->downloadBackdrop($validated['backdrop_path'] ?? null);

        $series->update([
            'title' => $validated['title'],
            'title_ar' => $titleAr ?? $series->title_ar,
            'release_year' => $validated['year'] ?? $series->release_year,
            'overview' => $validated['overview'] ?? $series->overview,
            'overview_ar' => $overviewAr ?? $series->overview_ar,
            'tmdb_id' => $tmdbId,
            'imdb_id' => $imdbId,
            'poster_path' => $posterUrl ?? $series->poster_path,
            'backdrop_path' => $backdropUrl ?? $series->backdrop_path,
            'rating' => $validated['rating'] ?? $series->rating,
        ]);

        // Fetching metadata for every episode can take minutes; run it in the background so the
        // fix-match request returns immediately (episode titles/artwork fill in as it progresses).
        if ($tmdbId) {
            app(BackgroundArtisan::class)->run('media:enrich-episodes', [
                '--series' => $series->id,
                '--force' => true,
            ]);
        }

        $series->load(['genres', 'seasons.episodes.subtitles']);

        CatalogCache::flush(CatalogCache::SERIES_HERO);

        return response()->json([
            'success' => true,
            'message' => 'Series metadata successfully matched and saved with bilingual details!',
            'series' => $series,
        ]);
    }

    public function updateMetadata(Request $request, Series $series): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'title_ar' => 'nullable|string',
            'release_year' => 'nullable|numeric',
            'rating' => 'nullable|numeric',
            'overview' => 'nullable|string',
            'overview_ar' => 'nullable|string',
            'poster_path' => 'nullable|string',
            'backdrop_path' => 'nullable|string',
        ]);

        if (! empty($validated['poster_path']) && filter_var($validated['poster_path'], FILTER_VALIDATE_URL)) {
            $validated['poster_path'] = $this->artwork->downloadPoster($validated['poster_path']);
        }
        if (! empty($validated['backdrop_path']) && filter_var($validated['backdrop_path'], FILTER_VALIDATE_URL)) {
            $validated['backdrop_path'] = $this->artwork->downloadBackdrop($validated['backdrop_path']);
        }

        $series->update($validated);
        $series->load(['genres', 'seasons.episodes.subtitles']);

        CatalogCache::flush(CatalogCache::SERIES_HERO);

        return response()->json([
            'success' => true,
            'message' => 'Series metadata manually updated.',
            'series' => $series,
        ]);
    }

    public function showSeason(Series $series, int $seasonNumber): Response
    {
        $series->load([
            'genres',
            'people',
            'seasons.episodes.subtitles',
            'seasons.episodes.watchHistories' => fn ($query) => $query->where('user_id', auth()->id()),
        ]);

        return Inertia::render('Series/Show', [
            'series' => $series,
            'initialSeasonNumber' => (int) $seasonNumber,
        ]);
    }

    public function showEpisode(Series $series, int $seasonNumber, int $episodeNumber): Response
    {
        $series->load([
            'genres',
            'people',
            'seasons.episodes.subtitles',
            'seasons.episodes.watchHistories' => fn ($query) => $query->where('user_id', auth()->id()),
        ]);

        $episode = Episode::where('series_id', $series->id)
            ->where('episode_number', $episodeNumber)
            ->whereHas('season', fn ($q) => $q->where('season_number', $seasonNumber))
            ->with(['subtitles'])
            ->first();

        return Inertia::render('Series/Show', [
            'series' => $series,
            'initialSeasonNumber' => (int) $seasonNumber,
            'initialEpisode' => $episode,
            'autoPlay' => true,
        ]);
    }
}
