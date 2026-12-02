<?php

namespace App\Services\Metadata;

use App\Services\Metadata\Contracts\MetadataProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetadataAggregator
{
    /** @var MetadataProviderInterface[] */
    protected array $providers = [];

    protected ArtworkDownloadService $artwork;

    public function __construct(
        TmdbProvider $tmdb,
        TvMazeProvider $tvmaze,
        OmdbProvider $omdb,
        AniListProvider $anilist,
        WikipediaProvider $wikipedia,
        LocalNfoProvider $local,
        ArtworkDownloadService $artwork
    ) {
        $this->providers = [
            'tmdb' => $tmdb,
            'omdb' => $omdb,
            'tvmaze' => $tvmaze,
            'anilist' => $anilist,
            'wikipedia' => $wikipedia,
            'local' => $local,
        ];
        $this->artwork = $artwork;
    }

    /**
     * @return array<mixed>
     */
    public function aggregateMovieMetadata(string $title, ?int $year = null, string $lang = 'en', bool $fastScan = false): array
    {
        $default = [
            'title' => $title,
            'original_title' => $title,
            'title_ar' => null,
            'collection_name' => null,
            'collection_id' => null,
            'collection_poster' => null,
            'original_language' => null,
            'origin_country' => null,
            'year' => $year,
            'release_year' => $year,
            'end_year' => null,
            'tmdb_id' => null,
            'imdb_id' => null,
            'overview' => "Enjoy watching {$title}.",
            'overview_ar' => null,
            'poster_path' => null,
            'backdrop_path' => null,
            'rating' => 7.5,
            'runtime_minutes' => 110,
            'genres' => ['Action', 'Drama'],
            'director' => null,
            'cast' => [],
            'trailer_url' => null,
            'available_posters' => [],
            'available_backdrops' => [],
        ];

        // 1. Search across metadata chain (TMDb, OMDb, AniList, Wikipedia, Local)
        $searchResults = $this->searchMovie($title, $year, $lang, ! $fastScan);

        if (! empty($searchResults)) {
            $first = $searchResults[0];
            $providerKey = strtolower($first['provider'] ?? 'tmdb');
            $id = $first['id'] ?? ($first['tmdb_id'] ?? null);

            $merged = array_merge($default, $first);

            if ($id) {
                $details = $this->getMovieDetails($id, $providerKey, $lang);
                if ($details) {
                    $merged = array_merge($merged, $details);
                }
            }

            if (! $fastScan) {
                // Fill missing fields from other providers in the waterfall
                $this->fillMissingFieldsFromOtherProviders($merged, $title, $year, 'movie');

                // Ensure Arabic metadata via multi-provider waterfall
                $this->ensureArabicMetadata($merged, 'movie');

                // Download & cache poster locally
                if (! empty($merged['poster_path']) && filter_var($merged['poster_path'], FILTER_VALIDATE_URL)) {
                    $merged['poster_path'] = $this->artwork->downloadPoster($merged['poster_path']);
                }
                if (! empty($merged['backdrop_path']) && filter_var($merged['backdrop_path'], FILTER_VALIDATE_URL)) {
                    $merged['backdrop_path'] = $this->artwork->downloadBackdrop($merged['backdrop_path']);
                }
            }

            $merged['year'] = $merged['release_year'] ?? ($merged['year'] ?? $year);
            $merged['release_year'] = $merged['year'];

            return $merged;
        }

        if (! $fastScan) {
            $this->ensureArabicMetadata($default, 'movie');
        }

        return $default;
    }

    /**
     * @return array<mixed>
     */
    public function aggregateSeriesMetadata(string $title, ?int $year = null, string $lang = 'en', bool $fastScan = false): array
    {
        $default = [
            'title' => $title,
            'original_title' => $title,
            'title_ar' => null,
            'collection_name' => null,
            'collection_id' => null,
            'collection_poster' => null,
            'original_language' => null,
            'origin_country' => null,
            'year' => $year,
            'release_year' => $year,
            'end_year' => null,
            'tmdb_id' => null,
            'tvmaze_id' => null,
            'imdb_id' => null,
            'overview' => "Experience the complete story of {$title}.",
            'overview_ar' => null,
            'poster_path' => null,
            'backdrop_path' => null,
            'rating' => 8.0,
            'status' => 'Returning Series',
            'genres' => ['Drama', 'Thriller'],
            'cast' => [],
            'seasons' => [],
            'available_posters' => [],
            'available_backdrops' => [],
        ];

        // 1. Search across metadata chain (TMDb, TVMaze, OMDb, AniList, Wikipedia)
        $searchResults = $this->searchSeries($title, $year, $lang, ! $fastScan);

        if (! empty($searchResults)) {
            $first = $searchResults[0];
            $providerKey = strtolower($first['provider'] ?? 'tmdb');
            $id = $first['id'] ?? ($first['tmdb_id'] ?? ($first['tvmaze_id'] ?? null));

            $merged = array_merge($default, $first);

            if ($id) {
                $details = $this->getSeriesDetails($id, $providerKey, $lang);
                if ($details) {
                    $merged = array_merge($merged, $details);
                }
            }

            if (! $fastScan) {
                // Fill missing fields from other providers in the waterfall
                $this->fillMissingFieldsFromOtherProviders($merged, $title, $year, 'series');

                // Ensure Arabic metadata via multi-provider waterfall
                $this->ensureArabicMetadata($merged, 'series');

                // Download & cache poster locally
                if (! empty($merged['poster_path']) && filter_var($merged['poster_path'], FILTER_VALIDATE_URL)) {
                    $merged['poster_path'] = $this->artwork->downloadPoster($merged['poster_path']);
                }
                if (! empty($merged['backdrop_path']) && filter_var($merged['backdrop_path'], FILTER_VALIDATE_URL)) {
                    $merged['backdrop_path'] = $this->artwork->downloadBackdrop($merged['backdrop_path']);
                }
            }

            $merged['year'] = $merged['release_year'] ?? ($merged['year'] ?? $year);
            $merged['release_year'] = $merged['year'];

            return $merged;
        }

        if (! $fastScan) {
            $this->ensureArabicMetadata($default, 'series');
        }

        return $default;
    }

    /**
     * @return array<mixed>
     */
    public function searchMovie(string $title, ?int $year = null, string $lang = 'en', bool $withArabicWaterfall = true): array
    {
        $chain = ['tmdb', 'omdb', 'anilist', 'wikipedia', 'local'];
        $results = [];

        foreach ($chain as $key) {
            $provider = $this->providers[$key] ?? null;
            if (! $provider) {
                continue;
            }

            try {
                $res = $provider->searchMovie($title, $year, $lang);
                if (! empty($res)) {
                    if ($withArabicWaterfall) {
                        foreach ($res as &$item) {
                            $this->ensureArabicMetadata($item, 'movie', false);
                        }
                    }
                    $results = array_merge($results, $res);
                    if ($key === 'tmdb' || count($results) >= 6) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Provider {$key} searchMovie failed: ".$e->getMessage());
            }
        }

        return $results;
    }

    /**
     * @return array<mixed>
     */
    public function searchSeries(string $title, ?int $year = null, string $lang = 'en', bool $withArabicWaterfall = true): array
    {
        $chain = ['tmdb', 'omdb', 'tvmaze', 'anilist', 'wikipedia', 'local'];
        $results = [];

        foreach ($chain as $key) {
            $provider = $this->providers[$key] ?? null;
            if (! $provider) {
                continue;
            }

            try {
                $res = $provider->searchSeries($title, $year, $lang);
                if (! empty($res)) {
                    if ($withArabicWaterfall) {
                        foreach ($res as &$item) {
                            $this->ensureArabicMetadata($item, 'series', false);
                        }
                    }
                    $results = array_merge($results, $res);
                    if (count($results) >= 6) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Provider {$key} searchSeries failed: ".$e->getMessage());
            }
        }

        return $results;
    }

    /**
     * @return array<mixed>
     */
    public function getMovieDetails(string|int $id, string $providerKey = 'tmdb', string $lang = 'en'): ?array
    {
        $providerKey = strtolower($providerKey);
        $data = null;
        if (isset($this->providers[$providerKey])) {
            try {
                $data = $this->providers[$providerKey]->getMovieDetails($id, $lang);
            } catch (\Throwable $e) {
                Log::warning("Provider {$providerKey} getMovieDetails failed: ".$e->getMessage());
            }
        }

        if (! $data) {
            foreach ($this->providers as $p) {
                try {
                    $data = $p->getMovieDetails($id, $lang);
                    if ($data) {
                        break;
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        if ($data) {
            $this->ensureArabicMetadata($data, 'movie');
        }

        return $data;
    }

    /**
     * @return array<mixed>
     */
    public function getSeriesDetails(string|int $id, string $providerKey = 'tmdb', string $lang = 'en'): ?array
    {
        $providerKey = strtolower($providerKey);
        $data = null;
        if (isset($this->providers[$providerKey])) {
            try {
                $data = $this->providers[$providerKey]->getSeriesDetails($id, $lang);
            } catch (\Throwable $e) {
                Log::warning("Provider {$providerKey} getSeriesDetails failed: ".$e->getMessage());
            }
        }

        if (! $data) {
            foreach ($this->providers as $p) {
                try {
                    $data = $p->getSeriesDetails($id, $lang);
                    if ($data) {
                        break;
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        if ($data) {
            $this->ensureArabicMetadata($data, 'series');
        }

        return $data;
    }

    /**
     * @return array<mixed>
     */
    public function getSeasonEpisodesBilingual(string|int $seriesId, int $seasonNumber, string $providerKey = 'tmdb'): array
    {
        if ($providerKey === 'tmdb' && isset($this->providers['tmdb']) && method_exists($this->providers['tmdb'], 'getSeasonEpisodesBilingual')) {
            return $this->providers['tmdb']->getSeasonEpisodesBilingual($seriesId, $seasonNumber);
        }

        // Fallback to regular season episodes if bilingual not available
        $eps = $this->getSeasonEpisodes($seriesId, $seasonNumber, $providerKey);
        $result = [];
        foreach ($eps as $ep) {
            $num = (int) ($ep['episode_number'] ?? 1);
            $result[$num] = $ep;
        }

        return $result;
    }

    /**
     * @return array<mixed>
     */
    public function getSeasonEpisodes(string|int $seriesId, int $seasonNumber, string $providerKey = 'tmdb', string $lang = 'en'): array
    {
        $providerKey = strtolower($providerKey);
        if (isset($this->providers[$providerKey])) {
            try {
                return $this->providers[$providerKey]->getSeasonEpisodes($seriesId, $seasonNumber, $lang);
            } catch (\Throwable $e) {
            }
        }

        foreach ($this->providers as $p) {
            try {
                $eps = $p->getSeasonEpisodes($seriesId, $seasonNumber, $lang);
                if (! empty($eps)) {
                    return $eps;
                }
            } catch (\Throwable $e) {
            }
        }

        return [];
    }

    /**
     * Multi-Provider Waterfall: Fills any missing fields (cast, ratings, poster, backdrop, overview) from secondary providers
     *
     * @param  array<mixed>  $data
     */
    protected function fillMissingFieldsFromOtherProviders(array &$data, string $title, ?int $year, string $type): void
    {
        $needsPoster = empty($data['poster_path']);
        $needsBackdrop = empty($data['backdrop_path']);
        $needsOverview = empty($data['overview']) || str_starts_with($data['overview'], 'Enjoy watching') || str_starts_with($data['overview'], 'Experience the complete');
        $needsImdb = empty($data['imdb_id']);

        if (! $needsPoster && ! $needsBackdrop && ! $needsOverview && ! $needsImdb) {
            return;
        }

        $chain = $type === 'movie' ? ['omdb', 'wikipedia', 'anilist'] : ['tvmaze', 'omdb', 'wikipedia'];
        foreach ($chain as $key) {
            $provider = $this->providers[$key] ?? null;
            if (! $provider) {
                continue;
            }

            try {
                $results = $type === 'movie'
                    ? $provider->searchMovie($title, $year)
                    : $provider->searchSeries($title, $year);

                if (! empty($results[0])) {
                    $match = $results[0];
                    if ($needsPoster && ! empty($match['poster_path'])) {
                        $data['poster_path'] = $match['poster_path'];
                        $needsPoster = false;
                    }
                    if ($needsBackdrop && ! empty($match['backdrop_path'])) {
                        $data['backdrop_path'] = $match['backdrop_path'];
                        $needsBackdrop = false;
                    }
                    if ($needsOverview && ! empty($match['overview']) && ! str_starts_with($match['overview'], 'Enjoy watching')) {
                        $data['overview'] = $match['overview'];
                        $needsOverview = false;
                    }
                    if ($needsImdb && ! empty($match['imdb_id'])) {
                        $data['imdb_id'] = $match['imdb_id'];
                        $needsImdb = false;
                    }
                }
            } catch (\Throwable $e) {
            }
        }
    }

    /**
     * Robust Multi-Provider Arabic Metadata Waterfall:
     * 1. TMDb translations
     * 2. Wikipedia / Wikidata LangLinks & Summary
     * 3. MyMemory Translated API
     *
     * @param  array<mixed>  $data
     */
    public function ensureArabicMetadata(array &$data, string $type = 'movie', bool $translateOverview = true): void
    {
        $title = $data['title'] ?? ($data['name'] ?? '');
        if (empty($title)) {
            return;
        }

        $hasArabicTitle = ! empty($data['title_ar']);
        $hasArabicOverview = ! empty($data['overview_ar']);

        if ($hasArabicTitle && ($hasArabicOverview || ! $translateOverview)) {
            return;
        }

        // 1. Check Wikipedia / Wikidata LangLinks
        try {
            $res = Http::withHeaders(['User-Agent' => 'CreativeMediaLibrary/1.0 (contact@creativemedia.test)'])
                ->timeout(3)
                ->get('https://en.wikipedia.org/w/api.php', [
                    'action' => 'query',
                    'prop' => 'langlinks',
                    'titles' => $title,
                    'lllang' => 'ar',
                    'format' => 'json',
                ]);

            if ($res->successful()) {
                $pages = $res->json('query.pages', []);
                foreach ($pages as $p) {
                    if (! empty($p['langlinks'][0]['*'])) {
                        $wikiArTitle = $p['langlinks'][0]['*'];
                        $sanitizedWikiTitle = $this->sanitizeArabicTitle($wikiArTitle, $title);
                        if (! $hasArabicTitle && $sanitizedWikiTitle) {
                            $data['title_ar'] = $sanitizedWikiTitle;
                            $hasArabicTitle = true;
                        }

                        if (! $hasArabicOverview && $translateOverview) {
                            $arSummary = Http::withHeaders(['User-Agent' => 'CreativeMediaLibrary/1.0 (contact@creativemedia.test)'])
                                ->timeout(3)
                                ->get('https://ar.wikipedia.org/api/rest_v1/page/summary/'.urlencode($wikiArTitle));
                            if ($arSummary->successful() && ! empty($arSummary->json('extract'))) {
                                $data['overview_ar'] = $arSummary->json('extract');
                                $hasArabicOverview = true;
                            }
                        }
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        // 2. MyMemory Translation for Title
        if (! $hasArabicTitle) {
            try {
                $res = Http::timeout(5)->get('https://api.mymemory.translated.net/get', [
                    'q' => $title,
                    'langpair' => 'en|ar',
                ]);
                $trans = $res->json('responseData.translatedText');
                $sanitizedTitle = $this->sanitizeArabicTitle($trans, $title);
                if ($sanitizedTitle) {
                    $data['title_ar'] = $sanitizedTitle;
                    $hasArabicTitle = true;
                }
            } catch (\Throwable $e) {
            }
        }

        // 3. MyMemory Translation for Overview
        if (! $hasArabicOverview && $translateOverview && ! empty($data['overview'])) {
            try {
                $cleanOverview = substr(strip_tags($data['overview']), 0, 450);
                if (! str_starts_with($cleanOverview, 'Enjoy watching') && ! str_starts_with($cleanOverview, 'Experience the complete')) {
                    $res = Http::timeout(5)->get('https://api.mymemory.translated.net/get', [
                        'q' => $cleanOverview,
                        'langpair' => 'en|ar',
                    ]);
                    $trans = $res->json('responseData.translatedText');
                    if ($trans && ! str_contains($trans, 'MYMEMORY WARNING')) {
                        $data['overview_ar'] = $trans;
                        $hasArabicOverview = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }
    }

    public function getArtworkService(): ArtworkDownloadService
    {
        return $this->artwork;
    }

    /**
     * @return array<mixed>
     */
    public function getProvidersList(): array
    {
        $list = [];
        foreach ($this->providers as $key => $provider) {
            $list[$key] = [
                'key' => $key,
                'name' => $provider->getName(),
            ];
        }

        return $list;
    }

    /**
     * Look up full media metadata by direct ID (TMDb numeric ID, IMDb ID tt..., or URL).
     *
     * @return array<mixed>
     */
    public function lookupByExternalId(string $externalId, string $type = 'movie'): ?array
    {
        $input = trim($externalId);
        if (empty($input)) {
            return null;
        }

        $tmdbId = null;
        $imdbId = null;

        // 1. Detect IMDb ID: tt1234567
        if (preg_match('/(tt\d+)/i', $input, $m)) {
            $imdbId = strtolower($m[1]);
        }

        // 2. Detect TMDb URL: /movie/12345 or /tv/12345
        if (preg_match('/themoviedb\.org\/(movie|tv)\/(\d+)/i', $input, $m)) {
            $type = $m[1] === 'tv' ? 'series' : 'movie';
            $tmdbId = $m[2];
        }

        // 3. Detect prefixed: tmdb:12345 or imdb:tt12345
        if (! $tmdbId && preg_match('/^tmdb[:\s\/]+(\d+)$/i', $input, $m)) {
            $tmdbId = $m[1];
        }

        // 4. Pure numeric: 27205 -> TMDb ID
        if (! $tmdbId && ! $imdbId && preg_match('/^\d+$/', $input)) {
            $tmdbId = $input;
        }

        $details = null;

        // Fetch via TMDb ID
        if ($tmdbId) {
            if ($type === 'series') {
                $details = $this->getSeriesDetails($tmdbId, 'tmdb');
                if (! $details) {
                    $details = $this->getMovieDetails($tmdbId, 'tmdb');
                }
            } else {
                $details = $this->getMovieDetails($tmdbId, 'tmdb');
                if (! $details) {
                    $details = $this->getSeriesDetails($tmdbId, 'tmdb');
                }
            }
        }

        // Fetch via IMDb ID
        if (! $details && $imdbId) {
            /** @var TmdbProvider|null $tmdb */
            $tmdb = $this->providers['tmdb'] ?? null;
            if ($tmdb && method_exists($tmdb, 'findByExternalId')) {
                $found = $tmdb->findByExternalId($imdbId, $type);
                if (! empty($found['id'])) {
                    $details = $type === 'series'
                        ? $this->getSeriesDetails($found['id'], 'tmdb')
                        : $this->getMovieDetails($found['id'], 'tmdb');
                }
            }

            // Fallback to OMDb by IMDb ID
            if (! $details) {
                /** @var OmdbProvider|null $omdb */
                $omdb = $this->providers['omdb'] ?? null;
                if ($omdb) {
                    $details = $type === 'series'
                        ? $omdb->getSeriesDetails($imdbId)
                        : $omdb->getMovieDetails($imdbId);
                }
            }
        }

        // If still not found, search by the raw input as title
        if (! $details) {
            $searchRes = $type === 'series' ? $this->searchSeries($input) : $this->searchMovie($input);
            if (! empty($searchRes[0]['id'])) {
                $first = $searchRes[0];
                $prov = strtolower($first['provider'] ?? 'tmdb');
                $details = $type === 'series'
                    ? $this->getSeriesDetails($first['id'], $prov)
                    : $this->getMovieDetails($first['id'], $prov);
            }
        }

        if ($details) {
            if ($imdbId && empty($details['imdb_id'])) {
                $details['imdb_id'] = $imdbId;
            }
            if ($tmdbId && empty($details['tmdb_id'])) {
                $details['tmdb_id'] = $tmdbId;
            }

            $this->ensureArabicMetadata($details, $type);

            if (! empty($details['poster_path']) && filter_var($details['poster_path'], FILTER_VALIDATE_URL)) {
                $details['poster_path'] = $this->artwork->downloadPoster($details['poster_path']);
            }
            if (! empty($details['backdrop_path']) && filter_var($details['backdrop_path'], FILTER_VALIDATE_URL)) {
                $details['backdrop_path'] = $this->artwork->downloadBackdrop($details['backdrop_path']);
            }

            if ($type === 'movie' && empty($details['collection_name']) && ! empty($details['title'])) {
                $details['collection_name'] = TmdbProvider::inferCollectionFromTitle($details['title']);
            }
        }

        return $details;
    }

    /**
     * Sanitize and validate Arabic title translation from machine/crowdsourced APIs.
     */
    public function sanitizeArabicTitle(?string $translation, string $originalTitle): ?string
    {
        if (empty($translation)) {
            return null;
        }

        $trans = html_entity_decode(trim($translation), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (strtolower($trans) === strtolower(trim($originalTitle)) || str_contains($trans, 'MYMEMORY WARNING')) {
            return null;
        }

        // Must contain Arabic characters
        if (! preg_match('/[\x{0600}-\x{06FF}]/u', $trans)) {
            return null;
        }

        // Strip Wikipedia disambiguation suffixes like (فيلم) or (مسلسل)
        $trans = preg_replace('/\s*\((?:فيلم|مسلسل|سلسلة أفلام)[\s\d]*\)$/u', '', $trans);

        // Strip extraneous crowdsourced commentary, definitions, or biographical footnotes:
        // E.g.: "أونابومبر (Unabomber) ,تيد كازينسكي..." -> "أونابومبر"
        if (preg_match('/^([^\(،,\n\r\t]+)/u', $trans, $matches)) {
            $candidate = trim($matches[1]);
            if (! empty($candidate) && mb_strlen($candidate) >= 2) {
                $trans = $candidate;
            }
        }

        $trans = trim(preg_replace('/\s+/u', ' ', $trans));

        // Enforce sane title length (titles are not full paragraphs)
        if (mb_strlen($trans) > 80) {
            return null;
        }

        return $trans;
    }
}
