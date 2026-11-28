<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\MediaItem;
use App\Models\Season;
use App\Models\Series;
use App\Models\Subtitle;
use App\Services\Metadata\ArtworkDownloadService;
use App\Services\Metadata\LibraryMasterIndexService;
use App\Services\Metadata\MetadataAggregator;
use App\Services\Metadata\TmdbProvider;
use App\Services\Organizer\SceneNameParserService;
use App\Services\Scanner\VirtualLibraryScannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Finder\Finder;

class MetadataManagementController extends Controller
{
    protected VirtualLibraryScannerService $scannerService;

    protected MetadataAggregator $metadata;

    protected ArtworkDownloadService $artwork;

    protected SceneNameParserService $parser;

    public function __construct(
        VirtualLibraryScannerService $scannerService,
        MetadataAggregator $metadata,
        ArtworkDownloadService $artwork,
        SceneNameParserService $parser
    ) {
        $this->scannerService = $scannerService;
        $this->metadata = $metadata;
        $this->artwork = $artwork;
        $this->parser = $parser;
    }

    public function index(Request $request): Response
    {
        $filter = $request->input('filter', 'all'); // all, unmatched, missing_posters, missing_arabic, movies, series
        $search = $request->input('search');
        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(100, max(12, (int) $request->input('per_page', 24)));

        $moviesQuery = MediaItem::query()->withCount('subtitles');
        $seriesQuery = Series::query()->withCount(['seasons', 'episodes']);

        if ($search) {
            $moviesQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('title_ar', 'like', "%{$search}%")
                    ->orWhere('file_path', 'like', "%{$search}%");
            });
            $seriesQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('title_ar', 'like', "%{$search}%")
                    ->orWhere('folder_path', 'like', "%{$search}%");
            });
        }

        $missingArabic = fn ($q) => $q->whereNull('overview_ar')->orWhereNull('title_ar');

        match ($filter) {
            'unmatched' => [
                $moviesQuery->where(function ($q) {
                    $q->whereNull('tmdb_id')
                        ->orWhereNull('poster_path')
                        ->orWhere('overview', 'like', 'Enjoy watching%');
                }),
                $seriesQuery->where(function ($q) {
                    $q->whereNull('tmdb_id')
                        ->orWhereNull('poster_path')
                        ->orWhere('overview', 'like', 'Experience the complete series%');
                }),
            ],
            'missing_posters' => [
                $moviesQuery->whereNull('poster_path'),
                $seriesQuery->whereNull('poster_path'),
            ],
            'missing_arabic' => [
                $moviesQuery->where($missingArabic),
                $seriesQuery->where($missingArabic),
            ],
            'movies' => [
                $seriesQuery->whereRaw('1 = 0'),
            ],
            'series' => [
                $moviesQuery->whereRaw('1 = 0'),
            ],
            default => null,
        };

        $movies = $moviesQuery->orderByDesc('created_at')->get()->map(function ($m) {
            return [
                'id' => $m->id,
                'title' => $m->title,
                'title_ar' => $m->title_ar,
                'original_title' => $m->original_title,
                'type' => 'movie',
                'release_year' => $m->release_year,
                'rating' => $m->rating,
                'collection_name' => $m->collection_name,
                'poster_path' => $m->poster_path,
                'backdrop_path' => $m->backdrop_path,
                'overview' => $m->overview,
                'overview_ar' => $m->overview_ar,
                'tmdb_id' => $m->tmdb_id,
                'imdb_id' => $m->imdb_id,
                'has_poster' => ! empty($m->poster_path),
                'has_arabic' => ! empty($m->title_ar) || ! empty($m->overview_ar),
                'is_matched' => ! empty($m->tmdb_id),
                'subtitles_count' => (int) ($m->subtitles_count ?? 0),
                'file_path' => $m->file_path,
                'created_at_ts' => $m->created_at?->timestamp ?? 0,
            ];
        });

        $seriesList = $seriesQuery->orderByDesc('created_at')->get()->map(function ($s) {
            return [
                'id' => $s->id,
                'title' => $s->title,
                'title_ar' => $s->title_ar,
                'original_title' => $s->original_title,
                'type' => 'series',
                'release_year' => $s->release_year,
                'rating' => $s->rating,
                'poster_path' => $s->poster_path,
                'backdrop_path' => $s->backdrop_path,
                'overview' => $s->overview,
                'overview_ar' => $s->overview_ar,
                'tmdb_id' => $s->tmdb_id,
                'imdb_id' => $s->imdb_id,
                'has_poster' => ! empty($s->poster_path),
                'has_arabic' => ! empty($s->title_ar) || ! empty($s->overview_ar),
                'is_matched' => ! empty($s->tmdb_id),
                'seasons_count' => (int) ($s->seasons_count ?? 0),
                'episodes_count' => (int) ($s->episodes_count ?? 0),
                'file_path' => $s->folder_path,
                'created_at_ts' => $s->created_at?->timestamp ?? 0,
            ];
        });

        $combined = $movies
            ->concat($seriesList)
            ->sortByDesc('created_at_ts')
            ->values();

        $totalCombined = $combined->count();
        $lastPage = max(1, (int) ceil($totalCombined / $perPage));
        $page = min($page, $lastPage);
        $items = $combined->slice(($page - 1) * $perPage, $perPage)->values()->all();

        $moviesCount = MediaItem::count();
        $seriesCount = Series::count();

        $stats = [
            'total_items' => $moviesCount + $seriesCount,
            'unmatched_count' => MediaItem::whereNull('tmdb_id')->count() + Series::whereNull('tmdb_id')->count(),
            'missing_posters_count' => MediaItem::whereNull('poster_path')->count() + Series::whereNull('poster_path')->count(),
            'missing_arabic_count' => MediaItem::where($missingArabic)->count() + Series::where($missingArabic)->count(),
            'movies_count' => $moviesCount,
            'series_count' => $seriesCount,
        ];

        return Inertia::render('Metadata/Index', [
            'items' => $items,
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalCombined,
                'from' => $totalCombined > 0 ? (($page - 1) * $perPage) + 1 : 0,
                'to' => min($page * $perPage, $totalCombined),
            ],
            'stats' => $stats,
            'filters' => [
                'filter' => $filter,
                'search' => $search,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Direct ID Lookup & Apply for Fix Match Studio.
     * Supports TMDb numeric ID (e.g. 27205), IMDb ID (e.g. tt1375666), or TMDb/IMDb URLs.
     */
    public function lookupId(Request $request): JsonResponse
    {
        $type = strtolower((string) $request->input('type', 'movie'));
        $dbId = $request->input('id') ?: $request->input('media_id');
        $externalId = trim((string) ($request->input('external_id') ?: $request->input('direct_id') ?: $request->input('query')));

        // If external_id wasn't provided, check if id itself is the external_id string
        if (empty($externalId) && ! empty($request->input('id')) && ! is_numeric($request->input('id'))) {
            $externalId = trim((string) $request->input('id'));
            $dbId = null;
        }

        if (empty($externalId)) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide a TMDb ID (e.g. 27205) or IMDb ID (e.g. tt1375666).',
            ], 422);
        }

        // Fetch rich metadata via our unified lookup
        $mediaType = ($type === 'series' || $type === 'tv') ? 'series' : 'movie';
        $details = $this->metadata->lookupByExternalId($externalId, $mediaType);

        if (! $details) {
            return response()->json([
                'success' => false,
                'message' => "Could not find any metadata for '{$externalId}' on TMDb or OMDb. Please verify the ID or URL.",
            ], 404);
        }

        // If no database ID was passed, just return the preview details
        if (empty($dbId)) {
            return response()->json([
                'success' => true,
                'details' => $details,
            ]);
        }

        // Apply metadata to the existing database record
        if ($mediaType === 'movie') {
            $movie = MediaItem::find($dbId);
            if (! $movie) {
                return response()->json([
                    'success' => false,
                    'message' => "Movie with database ID #{$dbId} not found.",
                ], 404);
            }

            $cleanTitle = $details['title'] ?? $movie->title;
            $year = $details['release_year'] ?? ($details['year'] ?? $movie->release_year);

            $movie->update([
                'title' => $cleanTitle,
                'original_title' => $details['original_title'] ?? $movie->original_title,
                'title_ar' => $details['title_ar'] ?? $movie->title_ar,
                'release_year' => $year,
                'overview' => $details['overview'] ?? $movie->overview,
                'overview_ar' => $details['overview_ar'] ?? $movie->overview_ar,
                'tmdb_id' => $details['tmdb_id'] ?? $movie->tmdb_id,
                'imdb_id' => $details['imdb_id'] ?? $movie->imdb_id,
                'poster_path' => $details['poster_path'] ?? $movie->poster_path,
                'backdrop_path' => $details['backdrop_path'] ?? $movie->backdrop_path,
                'collection_name' => $details['collection_name'] ?? TmdbProvider::inferCollectionFromTitle($cleanTitle),
                'rating' => $details['rating'] ?? $movie->rating,
                'runtime_minutes' => $details['runtime_minutes'] ?? $movie->runtime_minutes,
                'original_language' => $details['original_language'] ?? $movie->original_language,
                'origin_country' => $details['origin_country'] ?? $movie->origin_country,
            ]);

            // Sync Genres
            if (! empty($details['genres']) && is_array($details['genres'])) {
                $genreIds = [];
                foreach ($details['genres'] as $gName) {
                    if (! empty($gName) && is_string($gName)) {
                        $genre = Genre::firstOrCreate(
                            ['slug' => Str::slug($gName)],
                            ['name_en' => $gName, 'name_ar' => $gName]
                        );
                        $genreIds[] = $genre->id;
                    }
                }
                $movie->genres()->sync($genreIds);
            }

            $movie->refresh();
            $movie->load(['genres', 'subtitles']);

            return response()->json([
                'success' => true,
                'message' => "Movie metadata successfully updated for '{$movie->title}'!",
                'media' => $movie,
                'details' => $details,
            ]);
        } else {
            $series = Series::find($dbId);
            if (! $series) {
                return response()->json([
                    'success' => false,
                    'message' => "Series with database ID #{$dbId} not found.",
                ], 404);
            }

            $cleanTitle = $details['title'] ?? $series->title;
            $year = $details['release_year'] ?? ($details['year'] ?? $series->release_year);

            $series->update([
                'title' => $cleanTitle,
                'original_title' => $details['original_title'] ?? $series->original_title,
                'title_ar' => $details['title_ar'] ?? $series->title_ar,
                'release_year' => $year,
                'overview' => $details['overview'] ?? $series->overview,
                'overview_ar' => $details['overview_ar'] ?? $series->overview_ar,
                'tmdb_id' => $details['tmdb_id'] ?? $series->tmdb_id,
                'imdb_id' => $details['imdb_id'] ?? $series->imdb_id,
                'poster_path' => $details['poster_path'] ?? $series->poster_path,
                'backdrop_path' => $details['backdrop_path'] ?? $series->backdrop_path,
                'rating' => $details['rating'] ?? $series->rating,
                'status' => $details['status'] ?? $series->status,
                'network' => $details['network'] ?? $series->network,
            ]);

            // Sync Genres
            if (! empty($details['genres']) && is_array($details['genres'])) {
                $genreIds = [];
                foreach ($details['genres'] as $gName) {
                    if (! empty($gName) && is_string($gName)) {
                        $genre = Genre::firstOrCreate(
                            ['slug' => Str::slug($gName)],
                            ['name_en' => $gName, 'name_ar' => $gName]
                        );
                        $genreIds[] = $genre->id;
                    }
                }
                $series->genres()->sync($genreIds);
            }

            // Sync Seasons if available from details
            if (! empty($details['seasons']) && is_array($details['seasons'])) {
                foreach ($details['seasons'] as $s) {
                    if (isset($s['season_number']) && $s['season_number'] > 0) {
                        Season::firstOrCreate(
                            [
                                'series_id' => $series->id,
                                'season_number' => $s['season_number'],
                            ],
                            [
                                'title' => $s['title'] ?? "Season {$s['season_number']}",
                                'overview' => $s['overview'] ?? null,
                                'poster_path' => $s['poster_path'] ?? null,
                            ]
                        );
                    }
                }
            }

            $series->refresh();
            $series->load(['genres', 'seasons.episodes']);

            return response()->json([
                'success' => true,
                'message' => "Series metadata successfully updated for '{$series->title}'!",
                'media' => $series,
                'series' => $series,
                'details' => $details,
            ]);
        }
    }

    public function reparseItem(Request $request, string $type, int $id): JsonResponse
    {
        if ($type === 'movie') {
            $item = MediaItem::findOrFail($id);
            $parsed = $this->parser->parse($item->file_path ?? $item->title);
            $cleanTitle = $parsed['clean_title'] ?? $parsed['title'];
            $year = $parsed['year'] ?? $item->release_year;

            $meta = $this->metadata->aggregateMovieMetadata($cleanTitle, $year);

            $item->update([
                'title' => $meta['title'] ?? $cleanTitle,
                'title_ar' => $meta['title_ar'] ?? $item->title_ar,
                'release_year' => $meta['release_year'] ?? $year,
                'overview' => $meta['overview'] ?? $item->overview,
                'overview_ar' => $meta['overview_ar'] ?? $item->overview_ar,
                'tmdb_id' => $meta['tmdb_id'] ?? $item->tmdb_id,
                'imdb_id' => $meta['imdb_id'] ?? $item->imdb_id,
                'poster_path' => $meta['poster_path'] ?? $item->poster_path,
                'backdrop_path' => $meta['backdrop_path'] ?? $item->backdrop_path,
                'collection_name' => $meta['collection_name'] ?? TmdbProvider::inferCollectionFromTitle($cleanTitle),
                'rating' => $meta['rating'] ?? $item->rating,
                'runtime_minutes' => $meta['runtime_minutes'] ?? $item->runtime_minutes,
            ]);

            return response()->json(['success' => true, 'message' => "Reparsed as: {$cleanTitle} ({$year})", 'item' => $item]);
        } else {
            $item = Series::findOrFail($id);
            $parsed = $this->parser->parse($item->title);
            $cleanTitle = $parsed['series_title'] ?? ($parsed['clean_title'] ?? $item->title);
            $year = $parsed['year'] ?? $item->release_year;

            $meta = $this->metadata->aggregateSeriesMetadata($cleanTitle, $year);

            $item->update([
                'title' => $meta['title'] ?? $cleanTitle,
                'title_ar' => $meta['title_ar'] ?? $item->title_ar,
                'release_year' => $meta['release_year'] ?? $year,
                'overview' => $meta['overview'] ?? $item->overview,
                'overview_ar' => $meta['overview_ar'] ?? $item->overview_ar,
                'tmdb_id' => $meta['tmdb_id'] ?? $item->tmdb_id,
                'imdb_id' => $meta['imdb_id'] ?? $item->imdb_id,
                'poster_path' => $meta['poster_path'] ?? $item->poster_path,
                'backdrop_path' => $meta['backdrop_path'] ?? $item->backdrop_path,
                'rating' => $meta['rating'] ?? $item->rating,
            ]);

            return response()->json(['success' => true, 'message' => "Reparsed as: {$cleanTitle} ({$year})", 'item' => $item]);
        }
    }

    public function convertType(Request $request, string $type, int $id): JsonResponse
    {
        if ($type === 'movie') {
            // Convert Movie to Series
            $movie = MediaItem::findOrFail($id);
            $filePath = $movie->file_path;
            $title = $movie->title;

            $series = Series::create([
                'title' => $title,
                'title_ar' => $movie->title_ar,
                'release_year' => $movie->release_year,
                'overview' => $movie->overview,
                'overview_ar' => $movie->overview_ar,
                'rating' => $movie->rating,
                'poster_path' => $movie->poster_path,
                'backdrop_path' => $movie->backdrop_path,
                'status' => 'Continuing',
            ]);

            $season = Season::create([
                'series_id' => $series->id,
                'season_number' => 1,
                'title' => 'Season 1',
            ]);

            Episode::create([
                'series_id' => $series->id,
                'season_id' => $season->id,
                'episode_number' => 1,
                'title' => $title,
                'file_path' => $filePath,
                'resolution' => $movie->resolution,
                'video_codec' => $movie->video_codec,
                'audio_codec' => $movie->audio_codec,
                'runtime_minutes' => $movie->runtime_minutes,
            ]);

            $movie->delete();

            return response()->json([
                'success' => true,
                'message' => "Converted '{$title}' to Series.",
                'new_type' => 'series',
                'new_id' => $series->id,
            ]);
        } else {
            // Convert Series to Movie
            $series = Series::with('episodes')->findOrFail($id);
            $firstEp = $series->episodes->first();
            $filePath = $firstEp?->file_path ?? '';

            $movie = MediaItem::create([
                'title' => $series->title,
                'title_ar' => $series->title_ar,
                'release_year' => $series->release_year,
                'overview' => $series->overview,
                'overview_ar' => $series->overview_ar,
                'rating' => $series->rating,
                'poster_path' => $series->poster_path,
                'backdrop_path' => $series->backdrop_path,
                'file_path' => $filePath,
                'resolution' => $firstEp?->resolution ?? '1080p FHD',
                'video_codec' => $firstEp?->video_codec ?? 'H.264',
                'audio_codec' => $firstEp?->audio_codec ?? 'AAC',
                'runtime_minutes' => $firstEp?->runtime_minutes ?? 110,
            ]);

            $series->delete();

            return response()->json([
                'success' => true,
                'message' => "Converted '{$series->title}' to Movie.",
                'new_type' => 'movie',
                'new_id' => $movie->id,
            ]);
        }
    }

    public function renameFile(Request $request, string $type, int $id): JsonResponse
    {
        if ($type === 'movie') {
            $item = MediaItem::find($id);
            if (! $item) {
                return response()->json(['success' => false, 'message' => 'Movie not found.'], 404);
            }

            $oldPath = str_replace('\\', '/', $item->file_path);
            if (! file_exists($oldPath)) {
                return response()->json([
                    'success' => false,
                    'message' => "Physical file does not exist on disk: {$oldPath}",
                ], 404);
            }

            $dir = dirname($oldPath);
            $ext = pathinfo($oldPath, PATHINFO_EXTENSION);

            $cleanTitle = trim(preg_replace('~[\\/:*?"<>|]~', ' ', $item->title));
            $cleanTitle = preg_replace('/\s+/', ' ', $cleanTitle);

            $newFilename = $cleanTitle;
            if ($item->release_year) {
                $newFilename .= " ({$item->release_year})";
            }
            $newFilename .= ".{$ext}";
            $newFilePath = str_replace('\\', '/', $dir.'/'.$newFilename);

            // 1. Rename the movie file if needed
            if ($oldPath !== $newFilePath) {
                if (file_exists($newFilePath)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Target file already exists: {$newFilename}",
                    ], 400);
                }

                if (! @rename($oldPath, $newFilePath)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to rename physical file on disk. Check filesystem permissions.',
                    ], 500);
                }

                // Also rename associated subtitle files with matching basename
                $oldBase = pathinfo($oldPath, PATHINFO_FILENAME);
                $newBase = pathinfo($newFilePath, PATHINFO_FILENAME);
                foreach (['srt', 'vtt', 'sub', 'ass'] as $subExt) {
                    $oldSub = $dir.'/'."{$oldBase}.{$subExt}";
                    $newSub = $dir.'/'."{$newBase}.{$subExt}";
                    if (file_exists($oldSub) && ! file_exists($newSub)) {
                        @rename($oldSub, $newSub);
                    }
                }

                $item->update([
                    'file_path' => $newFilePath,
                    'folder_path' => $dir,
                ]);

                // Update subtitle database records
                foreach ($item->subtitles as $sub) {
                    if (! $sub->file_path) {
                        continue;
                    }

                    $subPath = str_replace('\\', '/', $sub->file_path);
                    $subName = basename($subPath);
                    if (! str_starts_with($subName, $oldBase.'.')) {
                        continue;
                    }

                    $updatedSubPath = dirname($subPath).'/'.$newBase.substr($subName, strlen($oldBase));
                    if (file_exists($subPath) && ! file_exists($updatedSubPath)) {
                        @rename($subPath, $updatedSubPath);
                    }
                    if (file_exists($updatedSubPath)) {
                        $sub->update(['file_path' => $updatedSubPath]);
                    }
                }
            }

            // 2. Check if movie is inside a dedicated movie folder (not monitored root and not containing other media)
            $currentFolder = str_replace('\\', '/', dirname($item->file_path));
            $folderRenamed = false;
            if ($this->isDedicatedMovieFolder($currentFolder, $item->id)) {
                $parentDir = dirname($currentFolder);
                $cleanFolderTarget = $cleanTitle;
                if ($item->release_year) {
                    $cleanFolderTarget .= " ({$item->release_year})";
                }
                $newFolder = str_replace('\\', '/', $parentDir.'/'.$cleanFolderTarget);

                if ($currentFolder !== $newFolder && ! file_exists($newFolder)) {
                    if (@rename($currentFolder, $newFolder)) {
                        $folderRenamed = true;
                        $newFilePathInRenamedFolder = str_replace($currentFolder, $newFolder, $item->file_path);
                        $item->update([
                            'folder_path' => $newFolder,
                            'file_path' => $newFilePathInRenamedFolder,
                        ]);

                        foreach ($item->subtitles as $sub) {
                            if ($sub->file_path && str_contains($sub->file_path, $currentFolder)) {
                                $sub->update([
                                    'file_path' => str_replace($currentFolder, $newFolder, $sub->file_path),
                                ]);
                            }
                        }
                    }
                }
            }

            $item->refresh();
            $item->load(['genres', 'subtitles']);

            return response()->json([
                'success' => true,
                'message' => $folderRenamed
                    ? 'Movie file and folder successfully renamed!'
                    : "Physical file successfully renamed to '{$newFilename}'!",
                'old_path' => $oldPath,
                'new_path' => $item->file_path,
                'media' => $item,
            ]);
        } else {
            $series = Series::with('seasons.episodes.subtitles')->find($id);
            if (! $series) {
                return response()->json(['success' => false, 'message' => 'Series not found.'], 404);
            }

            $seriesFolder = $this->resolveSeriesFolder($series);
            if (! $seriesFolder || ! is_dir($seriesFolder)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Series folder could not be resolved or does not exist on disk.',
                ], 404);
            }

            $seriesFolderNorm = str_replace('\\', '/', $seriesFolder);
            $parentDir = dirname($seriesFolderNorm);

            $cleanSeriesTitle = trim(preg_replace('~[\\/:*?"<>|]~', ' ', $series->title));
            $cleanSeriesTitle = preg_replace('/\s+/', ' ', $cleanSeriesTitle);

            $newFolderName = $cleanSeriesTitle;
            if ($series->release_year) {
                $newFolderName .= " ({$series->release_year})";
            }
            $newFolder = str_replace('\\', '/', $parentDir.'/'.$newFolderName);

            // 1. Rename series folder if name changed
            if ($seriesFolderNorm !== $newFolder) {
                if (file_exists($newFolder)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Target series folder already exists: {$newFolderName}",
                    ], 400);
                }

                if (! @rename($seriesFolderNorm, $newFolder)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to rename series folder. Check permissions.',
                    ], 500);
                }

                $series->update(['folder_path' => $newFolder]);

                // Update all episodes file_path in DB before renaming files
                foreach ($series->seasons as $season) {
                    foreach ($season->episodes as $episode) {
                        if ($episode->file_path) {
                            $updatedEpPath = str_replace($seriesFolderNorm, $newFolder, str_replace('\\', '/', $episode->file_path));
                            $episode->update(['file_path' => $updatedEpPath]);
                            foreach ($episode->subtitles as $sub) {
                                if ($sub->file_path) {
                                    $sub->update([
                                        'file_path' => str_replace($seriesFolderNorm, $newFolder, str_replace('\\', '/', $sub->file_path)),
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            // 2. Rename physical episode files & subtitles across all seasons
            $renamedEpisodesCount = 0;
            foreach ($series->seasons as $season) {
                $sNum = str_pad((string) ($season->season_number ?? 1), 2, '0', STR_PAD_LEFT);

                foreach ($season->episodes as $episode) {
                    if (! $episode->file_path) {
                        continue;
                    }

                    $currentEpPath = str_replace('\\', '/', $episode->file_path);
                    if (! file_exists($currentEpPath)) {
                        continue;
                    }

                    $epDir = dirname($currentEpPath);
                    $ext = pathinfo($currentEpPath, PATHINFO_EXTENSION);
                    $eNum = str_pad((string) ($episode->episode_number ?? 1), 2, '0', STR_PAD_LEFT);

                    $epName = "{$cleanSeriesTitle} - S{$sNum}E{$eNum}";
                    if (! empty($episode->title) && ! preg_match('/^Episode \d+$/i', $episode->title)) {
                        $cleanEpTitle = trim(preg_replace('~[\\/:*?"<>|]~', ' ', $episode->title));
                        $cleanEpTitle = preg_replace('/\s+/', ' ', $cleanEpTitle);
                        if ($cleanEpTitle) {
                            $epName .= " - {$cleanEpTitle}";
                        }
                    }
                    $newEpFilename = "{$epName}.{$ext}";
                    $newEpPath = str_replace('\\', '/', "{$epDir}/{$newEpFilename}");

                    if ($currentEpPath !== $newEpPath) {
                        if (! file_exists($newEpPath)) {
                            if (@rename($currentEpPath, $newEpPath)) {
                                $renamedEpisodesCount++;

                                // Rename associated subtitles
                                $oldEpBase = pathinfo($currentEpPath, PATHINFO_FILENAME);
                                $newEpBase = pathinfo($newEpPath, PATHINFO_FILENAME);
                                foreach (['srt', 'vtt', 'sub', 'ass'] as $subExt) {
                                    $oldSub = "{$epDir}/{$oldEpBase}.{$subExt}";
                                    $newSub = "{$epDir}/{$newEpBase}.{$subExt}";
                                    if (file_exists($oldSub) && ! file_exists($newSub)) {
                                        @rename($oldSub, $newSub);
                                    }
                                }

                                $episode->update(['file_path' => $newEpPath]);

                                foreach ($episode->subtitles as $sub) {
                                    if ($sub->file_path && str_contains($sub->file_path, $oldEpBase)) {
                                        $sub->update([
                                            'file_path' => str_replace($oldEpBase, $newEpBase, $sub->file_path),
                                        ]);
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $series->refresh();
            $series->load(['genres', 'seasons.episodes']);

            return response()->json([
                'success' => true,
                'message' => "Series folder and {$renamedEpisodesCount} episode files successfully renamed!",
                'old_path' => $seriesFolderNorm,
                'new_path' => $series->folder_path,
                'renamed_episodes_count' => $renamedEpisodesCount,
                'series' => $series,
            ]);
        }
    }

    protected function isDedicatedMovieFolder(string $dir, int $movieId): bool
    {
        $dirNorm = str_replace('\\', '/', realpath($dir) ?: $dir);

        // Monitored library root directories should never be renamed
        $monitoredJson = AppSetting::where('key', 'scanner_monitored_directories')->first()?->value;
        $monitored = $monitoredJson ? json_decode($monitoredJson, true) : [];
        if (is_array($monitored)) {
            foreach ($monitored as $mDir) {
                $mPath = is_array($mDir) ? ($mDir['path'] ?? null) : $mDir;
                if (! is_string($mPath) || $mPath === '') {
                    continue;
                }
                $mNorm = str_replace('\\', '/', realpath($mPath) ?: $mPath);
                if (strcasecmp($dirNorm, $mNorm) === 0) {
                    return false;
                }
            }
        }

        // Check if other MediaItems have files inside this directory
        $otherMediaCount = MediaItem::where('id', '!=', $movieId)
            ->where(function ($q) use ($dirNorm) {
                $q->where('folder_path', $dirNorm)
                    ->orWhere('file_path', 'like', $dirNorm.'/%');
            })->count();

        if ($otherMediaCount > 0) {
            return false;
        }

        // Check if directory contains series episodes
        $episodeCount = Episode::where('file_path', 'like', $dirNorm.'/%')->count();
        if ($episodeCount > 0) {
            return false;
        }

        return true;
    }

    protected function resolveSeriesFolder(Series $series): ?string
    {
        if (! empty($series->folder_path) && is_dir($series->folder_path)) {
            return str_replace('\\', '/', $series->folder_path);
        }

        $firstEp = Episode::where('series_id', $series->id)->whereNotNull('file_path')->first();
        if (! $firstEp || ! file_exists($firstEp->file_path)) {
            return null;
        }

        $epPath = str_replace('\\', '/', $firstEp->file_path);
        $epDir = dirname($epPath);
        $epDirBase = strtolower(basename($epDir));

        if (preg_match('/^(season\s*\d+|s\d+|specials?)$/i', $epDirBase)) {
            $candidate = dirname($epDir);
        } else {
            $candidate = $epDir;
        }

        if (is_dir($candidate)) {
            $series->folder_path = $candidate;
            $series->save();

            return $candidate;
        }

        return null;
    }

    public function deleteItem(Request $request, string $type, int $id): JsonResponse
    {
        if ($type === 'movie') {
            $item = MediaItem::find($id);
            if (! $item) {
                return response()->json(['success' => false, 'message' => 'Movie not found.'], 404);
            }

            $title = $item->title;
            // Delete associated subtitles and watch history
            $item->subtitles()->delete();
            $item->watchHistories()->delete();
            $item->delete();

            return response()->json([
                'success' => true,
                'message' => "Movie '{$title}' removed from library index.",
            ]);
        } else {
            $series = Series::with(['seasons.episodes.subtitles'])->find($id);
            if (! $series) {
                return response()->json(['success' => false, 'message' => 'Series not found.'], 404);
            }

            $title = $series->title;
            foreach ($series->seasons as $season) {
                foreach ($season->episodes as $episode) {
                    $episode->subtitles()->delete();
                    $episode->watchHistories()->delete();
                    $episode->delete();
                }
                $season->delete();
            }
            $series->delete();

            return response()->json([
                'success' => true,
                'message' => "Series '{$title}' and its episodes removed from library index.",
            ]);
        }
    }

    public function batchEnrich(Request $request): JsonResponse
    {
        $limit = max(10, min(100, (int) $request->input('limit', 50)));
        $result = $this->scannerService->enrichMissingMetadata($limit);

        return response()->json([
            'success' => true,
            'message' => "Successfully enriched {$result['enriched_count']} items with bilingual metadata, collections, and artwork.",
            'result' => $result,
        ]);
    }

    public function verifyFile(Request $request, string $type, int $id): JsonResponse
    {
        if ($type === 'movie') {
            $item = MediaItem::find($id);
            if (! $item) {
                return response()->json(['success' => false, 'message' => 'Movie not found.'], 404);
            }

            $filePath = str_replace('\\', '/', $item->file_path ?? '');
            $exists = ! empty($filePath) && file_exists($filePath);

            $candidatePath = null;
            if (! $exists) {
                $candidatePath = $this->findCandidateMoviePath($item);
            }

            return response()->json([
                'success' => true,
                'exists' => $exists,
                'current_path' => $filePath,
                'file_size' => $exists ? filesize($filePath) : null,
                'size_formatted' => $exists ? $this->formatBytes(filesize($filePath)) : null,
                'candidate_path' => $candidatePath,
            ]);
        } else {
            $series = Series::with(['seasons.episodes'])->find($id);
            if (! $series) {
                return response()->json(['success' => false, 'message' => 'Series not found.'], 404);
            }

            $folderPath = str_replace('\\', '/', $series->folder_path ?? '');
            $folderExists = ! empty($folderPath) && is_dir($folderPath);

            $totalEpisodes = 0;
            $existingEpisodes = 0;
            foreach ($series->seasons as $season) {
                foreach ($season->episodes as $ep) {
                    $totalEpisodes++;
                    if ($ep->file_path && file_exists($ep->file_path)) {
                        $existingEpisodes++;
                    }
                }
            }

            $candidatePath = null;
            if (! $folderExists) {
                $candidatePath = $this->findCandidateSeriesPath($series);
            }

            return response()->json([
                'success' => true,
                'exists' => $folderExists,
                'current_path' => $folderPath,
                'total_episodes' => $totalEpisodes,
                'existing_episodes' => $existingEpisodes,
                'candidate_path' => $candidatePath,
            ]);
        }
    }

    public function relocateFile(Request $request, string $type, int $id): JsonResponse
    {
        $newPath = str_replace('\\', '/', trim($request->input('new_path', '')));
        if (empty($newPath)) {
            return response()->json(['success' => false, 'message' => 'New path is required.'], 422);
        }

        if ($type === 'movie') {
            if (! file_exists($newPath) || is_dir($newPath)) {
                return response()->json(['success' => false, 'message' => 'Specified file does not exist on disk.'], 404);
            }

            $item = MediaItem::find($id);
            if (! $item) {
                return response()->json(['success' => false, 'message' => 'Movie not found.'], 404);
            }

            $item->update([
                'file_path' => $newPath,
                'folder_path' => dirname($newPath),
                'file_size_bytes' => filesize($newPath),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Movie file path updated successfully!',
                'item' => $item,
            ]);
        } else {
            if (! is_dir($newPath)) {
                return response()->json(['success' => false, 'message' => 'Specified series folder does not exist on disk.'], 404);
            }

            $series = Series::with(['seasons.episodes'])->find($id);
            if (! $series) {
                return response()->json(['success' => false, 'message' => 'Series not found.'], 404);
            }

            $series->update(['folder_path' => $newPath]);

            $relinkedCount = 0;
            foreach ($series->seasons as $season) {
                foreach ($season->episodes as $ep) {
                    if ($ep->file_path && ! file_exists($ep->file_path)) {
                        $epFilename = basename($ep->file_path);
                        $finder = new Finder;
                        try {
                            $finder->files()->in($newPath)->name($epFilename);
                            foreach ($finder as $file) {
                                $ep->update(['file_path' => str_replace('\\', '/', $file->getRealPath())]);
                                $relinkedCount++;
                                break;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => "Series folder updated successfully! (Relinked {$relinkedCount} episodes)",
                'series' => $series,
            ]);
        }
    }

    protected function findCandidateMoviePath(MediaItem $item): ?string
    {
        $searchDirs = [];

        $monitoredJson = AppSetting::where('key', 'scanner_monitored_directories')->first()?->value;
        if ($monitoredJson) {
            $monitored = json_decode($monitoredJson, true);
            if (is_array($monitored)) {
                foreach ($monitored as $mDir) {
                    $mPath = is_array($mDir) ? ($mDir['path'] ?? null) : $mDir;
                    if (is_string($mPath) && $mPath !== '') {
                        $searchDirs[] = $mPath;
                    }
                }
            }
        }

        $searchDirs = array_values(array_unique(array_merge($searchDirs, [
            'H:/Entertainment/Movies',
            'D:/Downloads',
        ])));

        $cleanTitle = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $item->title ?? ''));
        $cleanTitle = preg_replace('/\s+/', ' ', $cleanTitle);
        $cleanTitleLower = strtolower($cleanTitle);

        foreach ($searchDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            try {
                $finder = new Finder;
                $finder->files()->in($dir)->depth('< 4')->name('/\.(mp4|mkv|avi|mov|m4v)$/i');
                foreach ($finder as $file) {
                    $filename = $file->getFilename();
                    $filenameLower = strtolower($filename);
                    if ($cleanTitleLower && str_contains($filenameLower, $cleanTitleLower)) {
                        if ($item->release_year && str_contains($filenameLower, (string) $item->release_year)) {
                            return str_replace('\\', '/', $file->getRealPath());
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return null;
    }

    protected function findCandidateSeriesPath(Series $series): ?string
    {
        $searchDirs = [
            'H:/Entertainment/TV Shows',
            'D:/Downloads',
        ];

        $cleanTitle = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $series->title ?? ''));
        $cleanTitle = preg_replace('/\s+/', ' ', $cleanTitle);
        $cleanTitleLower = strtolower($cleanTitle);

        foreach ($searchDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            try {
                $finder = new Finder;
                $finder->directories()->in($dir)->depth('< 3');
                foreach ($finder as $directory) {
                    $dirNameLower = strtolower($directory->getFilename());
                    if ($cleanTitleLower && str_contains($dirNameLower, $cleanTitleLower)) {
                        return str_replace('\\', '/', $directory->getRealPath());
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return null;
    }

    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        return Number::fileSize($bytes, precision: $precision);
    }

    public function listCollections(): JsonResponse
    {
        $collections = MediaItem::whereNotNull('collection_name')
            ->where('collection_name', '!=', '')
            ->selectRaw('collection_name, MAX(collection_id) as collection_id, MAX(collection_id_source) as collection_id_source, COUNT(*) as items_count')
            ->groupBy('collection_name')
            ->orderBy('collection_name')
            ->get()
            ->map(fn ($c) => [
                'name' => $c->collection_name,
                'id' => $c->collection_id,
                'source' => $c->collection_id_source ?: 'tmdb',
                'count' => (int) ($c->getAttribute('items_count') ?? 0),
            ]);

        return response()->json($collections);
    }

    public function updateMovieCollection(Request $request, int $id): JsonResponse
    {
        $movie = MediaItem::findOrFail($id);
        $validated = $request->validate([
            'collection_name' => 'nullable|string|max:255',
            'collection_id' => 'nullable|string|max:100',
            'collection_id_source' => 'nullable|string|in:tmdb,imdb,anilist,tvdb,custom',
            'reorganize_folder' => 'nullable|boolean',
        ]);

        $newColName = trim($validated['collection_name'] ?? '');
        $newColId = $validated['collection_id'] ?? null;
        $newSource = $validated['collection_id_source'] ?? ($newColId ? 'tmdb' : 'custom');
        $shouldReorganize = (bool) ($validated['reorganize_folder'] ?? true);

        $oldFilePath = $movie->file_path;
        $oldDir = dirname($oldFilePath);

        // Update model fields
        $movie->collection_name = $newColName ?: null;
        $movie->collection_id = $newColName ? ($newColId ?: null) : null;
        $movie->collection_id_source = $newColName ? $newSource : null;

        // Physical folder relocation if requested and file exists
        if ($shouldReorganize && file_exists($oldFilePath)) {
            $movieDirName = basename($oldDir);
            $parentDir = dirname($oldDir);

            // If oldDir was inside a collection folder e.g. /Action/My Spy Collection/My Spy (2020)
            // parentDir is /Action/My Spy Collection, so genreDir is /Action
            $genreDir = str_ends_with(basename($parentDir), ' Collection') ? dirname($parentDir) : $parentDir;

            if (! empty($newColName)) {
                // Move into {Genre}/{Collection Name} Collection/{Movie (Year)}/
                $targetParent = $genreDir.'/'.$newColName.' Collection';
                $targetDir = $targetParent.'/'.$movieDirName;

                if ($oldDir !== $targetDir) {
                    if (! is_dir($targetParent)) {
                        @mkdir($targetParent, 0777, true);
                    }
                    if (@rename($oldDir, $targetDir)) {
                        $fileName = basename($oldFilePath);
                        $movie->file_path = $targetDir.'/'.$fileName;
                        $movie->folder_path = $targetDir;

                        // Update subtitle paths
                        $subs = Subtitle::where('file_path', 'like', $oldDir.'%')->get();
                        foreach ($subs as $sub) {
                            $sub->update(['file_path' => str_replace($oldDir, $targetDir, $sub->file_path)]);
                        }

                        // Clean up old collection folder if empty
                        if (str_ends_with(basename($parentDir), ' Collection')) {
                            $remaining = glob($parentDir.'/*');
                            if (empty($remaining)) {
                                @rmdir($parentDir);
                            }
                        }
                    }
                }
            } else {
                // Unlink: Move out to {Genre}/{Movie (Year)}/
                $targetDir = $genreDir.'/'.$movieDirName;
                if ($oldDir !== $targetDir) {
                    if (@rename($oldDir, $targetDir)) {
                        $fileName = basename($oldFilePath);
                        $movie->file_path = $targetDir.'/'.$fileName;
                        $movie->folder_path = $targetDir;

                        $subs = Subtitle::where('file_path', 'like', $oldDir.'%')->get();
                        foreach ($subs as $sub) {
                            $sub->update(['file_path' => str_replace($oldDir, $targetDir, $sub->file_path)]);
                        }

                        if (str_ends_with(basename($parentDir), ' Collection')) {
                            $remaining = glob($parentDir.'/*');
                            if (empty($remaining)) {
                                @rmdir($parentDir);
                            }
                        }
                    }
                }
            }
        }

        $movie->save();

        Cache::forget('collections.index.data.v3');

        try {
            app(LibraryMasterIndexService::class)->buildMasterIndex(false, false);
        } catch (\Throwable $e) {
            Log::warning('Failed to rebuild master index after movie collection update: '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'movie' => $movie->fresh(),
            'message' => ! empty($newColName)
                ? "Movie successfully linked to {$newColName}!"
                : 'Movie successfully detached from collection!',
        ]);
    }
}
