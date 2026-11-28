<?php

namespace App\Http\Controllers;

use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Person;
use App\Models\UserFavorite;
use App\Services\Metadata\ArtworkDownloadService;
use App\Services\Metadata\MetadataAggregator;
use App\Services\ParentalControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class MediaController extends Controller
{
    public function __construct(
        protected MetadataAggregator $metadata,
        protected ArtworkDownloadService $artwork,
        protected ParentalControlService $parentalControl,
    ) {}

    public function index(Request $request)
    {
        $query = MediaItem::query()->with(['genres', 'directors', 'subtitles']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('title_ar', 'like', "%{$search}%")
                    ->orWhere('collection_name', 'like', "%{$search}%")
                    ->orWhere('overview', 'like', "%{$search}%")
                    ->orWhereHas('people', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        if ($genre = $request->input('genre')) {
            $query->byGenre($genre);
        }

        if ($resolution = $request->input('resolution')) {
            $query->byResolution($resolution);
        }

        if ($fromYear = $request->input('from_year')) {
            $toYear = $request->input('to_year', date('Y') + 1);
            $query->byYearRange((int) $fromYear, (int) $toYear);
        }

        if ($request->boolean('favorite_only')) {
            $user = $request->user();
            if ($user) {
                $query->whereHas('userFavorites', fn ($q) => $q->where('user_id', $user->id));
            } else {
                $query->favorites();
            }
        }

        if ($vibe = $request->input('vibe')) {
            $query->where('mood_tags', 'like', "%{$vibe}%");
        }

        if ($origin = $request->input('origin')) {
            match ($origin) {
                'arabic' => $query->where(function ($q) {
                    $q->where('original_language', 'ar')
                        ->orWhere('file_path', 'like', '%/Arabic/%')
                        ->orWhere('file_path', 'like', '%\Arabic\%')
                        ->orWhere(function ($sub) {
                            $sub->whereIn('origin_country', ['EG', 'SA', 'SY', 'LB', 'AE', 'KW', 'JO', 'MA', 'IQ', 'TN', 'DZ', 'SD', 'YE', 'OM', 'QA', 'BH', 'PS', 'LY', 'MR', 'SO', 'DJ', 'KM'])
                                ->where('original_language', '!=', 'en');
                        })
                        ->orWhere('title', 'like', '%فيلم%')
                        ->orWhere('title', 'like', '%مسلسل%');
                }),
                'indian' => $query->where(function ($q) {
                    $q->whereIn('original_language', ['hi', 'te', 'ta', 'ml', 'kn', 'mr', 'bn', 'pa', 'ur'])
                        ->orWhere(function ($sub) {
                            $sub->where('origin_country', 'IN')
                                ->whereNotIn('original_language', ['es', 'fr', 'de', 'it', 'ja', 'ko', 'ru', 'pt']);
                        })
                        ->orWhere('file_path', 'like', '%/Indian/%')
                        ->orWhere('file_path', 'like', '%\Indian\%');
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

        $sort = $request->input('sort', 'rating');
        $rawDirection = strtolower((string) $request->input('direction', 'desc'));
        $direction = in_array($rawDirection, ['asc', 'desc'], true) ? $rawDirection : 'desc';

        match ($sort) {
            'year' => $query->orderBy('release_year', $direction),
            'title' => $query->orderBy('title', $direction === 'desc' ? 'desc' : 'asc'),
            'runtime' => $query->orderBy('runtime_minutes', $direction),
            'date_added' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('rating', 'desc'),
        };

        $movies = $query->paginate(24)->withQueryString();
        $genres = Genre::orderBy('name_en')->get();

        // Spotlight / Hero items (Latest added & top rated movies for slides carousel cached for 30m as plain array)
        $heroItems = Cache::remember('movies.hero_items.v4.'.$this->parentalControl->cacheScopeKey($request->user()), 1800, function () {
            $items = MediaItem::with(['genres', 'directors', 'actors', 'subtitles'])
                ->where(function ($q) {
                    $q->whereNotNull('backdrop_path')->orWhereNotNull('poster_path');
                })
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();

            if ($items->isEmpty()) {
                $items = MediaItem::with(['genres', 'directors', 'actors', 'subtitles'])
                    ->orderByDesc('rating')
                    ->limit(6)
                    ->get();
            }

            return $items->toArray();
        });

        $heroItem = $heroItems[0] ?? null;

        return Inertia::render('Movies/Index', [
            'movies' => $movies,
            'genres' => $genres,
            'heroItem' => $heroItem,
            'heroItems' => $heroItems,
            'filters' => $request->only(['search', 'genre', 'origin', 'resolution', 'from_year', 'to_year', 'sort', 'direction', 'favorite_only', 'vibe']),
        ]);
    }

    public function show(Request $request, MediaItem $mediaItem)
    {
        $mediaItem->load(['genres', 'people', 'directors', 'actors', 'subtitles', 'watchHistories' => fn ($query) => $query->where('user_id', auth()->id())]);

        if ($request->wantsJson()) {
            return response()->json($mediaItem);
        }

        $query = MediaItem::query()->with(['genres', 'subtitles']);
        $movies = $query->paginate(24)->withQueryString();
        $genres = Genre::orderBy('name_en')->get();

        return Inertia::render('Movies/Index', [
            'movies' => $movies,
            'genres' => $genres,
            'filters' => [],
            'activeMovie' => $mediaItem,
            'autoPlay' => $request->boolean('play'),
        ]);
    }

    public function toggleFavorite(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $fav = UserFavorite::where('user_id', $user->id)
                ->where('favoritable_type', MediaItem::class)
                ->where('favoritable_id', $mediaItem->id)
                ->first();

            if ($fav) {
                $fav->delete();
                $isFav = false;
            } else {
                UserFavorite::create([
                    'user_id' => $user->id,
                    'favoritable_type' => MediaItem::class,
                    'favoritable_id' => $mediaItem->id,
                ]);
                $isFav = true;
            }
        } else {
            $mediaItem->update(['is_favorite' => ! $mediaItem->is_favorite]);
            $isFav = (bool) $mediaItem->is_favorite;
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
            $results = $this->metadata->searchMovie($cleanQuery, $year);
            if (empty($results) && $cleanQuery !== $query) {
                $results = $this->metadata->searchMovie($query, $year);
            }

            return response()->json(['results' => $results]);
        } catch (\Throwable $e) {
            Log::warning('searchMetadata error: '.$e->getMessage());

            return response()->json(['results' => []]);
        }
    }

    public function fixMatch(Request $request, MediaItem $mediaItem): JsonResponse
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
            'runtime_minutes' => 'nullable|numeric',
        ]);

        $providerKey = strtolower($validated['provider'] ?? 'tmdb');
        $providerId = $validated['id'] ?? null;
        $titleAr = $validated['title_ar'] ?? null;
        $overviewAr = $validated['overview_ar'] ?? null;
        $tmdbId = $mediaItem->tmdb_id;
        $imdbId = $mediaItem->imdb_id;

        if ($providerId) {
            $details = $this->metadata->getMovieDetails($providerId, $providerKey);
            if ($details) {
                $titleAr = $titleAr ?: ($details['title_ar'] ?? null);
                $overviewAr = $overviewAr ?: ($details['overview_ar'] ?? null);
                $tmdbId = $details['tmdb_id'] ?? $tmdbId;
                $imdbId = $details['imdb_id'] ?? $imdbId;
            }
        }

        // Preserve existing valid Arabic metadata if provider search result has none
        $titleAr = $titleAr ?: $mediaItem->title_ar;
        $overviewAr = $overviewAr ?: $mediaItem->overview_ar;

        $metaDataPayload = [
            'title' => $validated['title'],
            'title_ar' => $titleAr,
            'overview' => $validated['overview'] ?? $mediaItem->overview,
            'overview_ar' => $overviewAr,
        ];
        $this->metadata->ensureArabicMetadata($metaDataPayload, 'movie');
        $titleAr = $metaDataPayload['title_ar'] ?? $titleAr;
        $overviewAr = $metaDataPayload['overview_ar'] ?? $overviewAr;

        $posterUrl = $this->artwork->downloadPoster($validated['poster_path'] ?? null);
        $backdropUrl = $this->artwork->downloadBackdrop($validated['backdrop_path'] ?? null);

        $mediaItem->update([
            'title' => $validated['title'],
            'title_ar' => $titleAr ?? $mediaItem->title_ar,
            'release_year' => $validated['year'] ?? $mediaItem->release_year,
            'overview' => $validated['overview'] ?? $mediaItem->overview,
            'overview_ar' => $overviewAr ?? $mediaItem->overview_ar,
            'tmdb_id' => $tmdbId,
            'imdb_id' => $imdbId,
            'poster_path' => $posterUrl ?? $mediaItem->poster_path,
            'backdrop_path' => $backdropUrl ?? $mediaItem->backdrop_path,
            'rating' => $validated['rating'] ?? $mediaItem->rating,
            'runtime_minutes' => $validated['runtime_minutes'] ?? $mediaItem->runtime_minutes,
        ]);

        $mediaItem->load(['genres', 'subtitles']);

        Cache::forget('movies.hero_items.v4');
        Cache::forget('movies.hero_items.v3');
        Cache::forget('movies.hero_items.v2');

        return response()->json([
            'success' => true,
            'message' => 'Metadata successfully matched and saved with bilingual details!',
            'media' => $mediaItem,
        ]);
    }

    public function updateMetadata(Request $request, MediaItem $mediaItem): JsonResponse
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

        $mediaItem->update($validated);
        $mediaItem->load(['genres', 'subtitles']);

        Cache::forget('movies.hero_items.v4');
        Cache::forget('movies.hero_items.v3');
        Cache::forget('movies.hero_items.v2');

        return response()->json([
            'success' => true,
            'message' => 'Movie metadata manually updated.',
            'media' => $mediaItem,
        ]);
    }

    public function getVibes()
    {
        $allMoods = MediaItem::whereNotNull('mood_tags')->pluck('mood_tags')->flatten()->unique()->values();

        return response()->json($allMoods);
    }

    public function getCastExplorer(Person $person)
    {
        $person->load(['mediaItems.genres', 'series.genres']);

        return response()->json([
            'person' => $person,
            'movies' => $person->mediaItems,
            'series' => $person->series,
        ]);
    }

    public function showBySlug(Request $request, string $slug)
    {
        $movie = is_numeric($slug)
            ? MediaItem::with(['genres', 'subtitles', 'people'])->find($slug)
            : MediaItem::with(['genres', 'subtitles', 'people'])->where('slug', $slug)->first();

        if (! $movie) {
            $movie = MediaItem::with(['genres', 'subtitles', 'people'])->where('title', str_replace('-', ' ', $slug))->firstOrFail();
        }

        $query = MediaItem::query()->with(['genres', 'subtitles']);
        $movies = $query->paginate(24)->withQueryString();
        $genres = Genre::orderBy('name_en')->get();

        $collectionMovies = [];
        if (! empty($movie->collection_name)) {
            $collectionMovies = MediaItem::where('collection_name', $movie->collection_name)
                ->where('id', '!=', $movie->id)
                ->orderBy('release_year')
                ->get();
        }

        return Inertia::render('Movies/Index', [
            'movies' => $movies,
            'genres' => $genres,
            'filters' => [],
            'activeMovie' => $movie,
            'collectionMovies' => $collectionMovies,
            'autoPlay' => $request->boolean('play'),
        ]);
    }
}
