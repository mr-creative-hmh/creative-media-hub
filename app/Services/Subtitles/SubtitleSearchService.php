<?php

namespace App\Services\Subtitles;

use App\Models\Episode;
use App\Models\MediaItem;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Support\Facades\Http;

/**
 * Searches every subtitle provider for one movie or episode, concurrently where possible,
 * and returns one normalized, language-ranked result list.
 */
class SubtitleSearchService
{
    public function __construct(
        protected OpenSubtitlesService $openSubtitles,
        protected SubDlService $subDl,
        protected SubSenseService $subSense,
        protected YtsSubsService $ytsSubs,
    ) {}

    /**
     * Search all providers.
     *
     * @param  array{query?: ?string, imdb_id?: ?string, language?: ?string, media_id?: int|string|null, media_type?: ?string, season_number?: int|string|null, episode_number?: int|string|null, year?: int|string|null}  $criteria
     * @return array{results: array<int, array<string, mixed>>, meta: array{engine_used: string, imdb_id: ?string, api_key_configured: bool, query: ?string, language: ?string, count: int}}
     */
    public function search(array $criteria): array
    {
        $lang = $criteria['language'] ?? 'ar,en';
        $mediaType = $criteria['media_type'] ?? 'movie';

        $context = $this->resolveMediaContext(
            $criteria['media_id'] ?? null,
            $mediaType,
            $criteria['query'] ?? '',
            $criteria['imdb_id'] ?? null,
            $criteria['season_number'] ?? null,
            $criteria['episode_number'] ?? null,
            $criteria['year'] ?? null,
        );

        $query = $context['query'];
        $imdbId = $context['imdb_id'];
        $season = $context['season'] ? (int) $context['season'] : null;
        $episode = $context['episode'] ? (int) $context['episode'] : null;
        $year = $context['year'];

        if (empty($imdbId) && ! empty($query)) {
            $imdbId = $this->openSubtitles->resolveImdbId($query, $mediaType, $year ? (int) $year : null);
        }

        [$allResults, $enginesUsed] = $this->searchPooledProviders($query, $imdbId, $lang, $mediaType, $season, $episode, $year ? (int) $year : null);

        // YTS-Subs Direct Engine (Movies only, HTML scrape / direct ZIPs)
        if ($mediaType === 'movie' && ($imdbId || $query)) {
            $ytsResults = $this->ytsSubs->searchSubtitles([
                'imdb_id' => $imdbId,
                'query' => $query,
                'language' => $lang,
            ]);
            if (! empty($ytsResults)) {
                $allResults = array_merge($allResults, $ytsResults);
                $enginesUsed[] = 'yts-subs';
            }
        }

        $requestedLangs = array_values(array_filter(array_map('trim', explode(',', strtolower((string) $lang)))));
        $arabicFirst = empty($requestedLangs) || in_array('ar', $requestedLangs, true) || in_array('ara', $requestedLangs, true);

        $normalizedResults = $this->sortByLanguageAndQuality(
            array_map(fn (array $item): array => $this->normalizeResult($item), $allResults),
            $arabicFirst
        );

        return [
            'results' => $normalizedResults,
            'meta' => [
                'engine_used' => empty($enginesUsed) ? 'none' : implode(', ', array_unique($enginesUsed)),
                'imdb_id' => $imdbId,
                'api_key_configured' => ! empty($this->openSubtitles->getApiKey()),
                'query' => $query,
                'language' => $lang,
                'count' => count($normalizedResults),
            ],
        ];
    }

    /**
     * Fill in the search context from the library record: an episode searches by its series title
     * and IMDb ID; a movie by its own. A missing IMDb ID is resolved once and cached on the record.
     *
     * @return array{query: ?string, imdb_id: ?string, season: int|string|null, episode: int|string|null, year: int|string|null}
     */
    public function resolveMediaContext(
        int|string|null $mediaId,
        ?string $mediaType,
        ?string $query,
        ?string $imdbId = null,
        int|string|null $season = null,
        int|string|null $episode = null,
        int|string|null $year = null,
    ): array {
        if ($mediaId) {
            if ($mediaType === 'episode') {
                $ep = Episode::with('series')->find($mediaId);
                if ($ep) {
                    $cleanSeriesTitle = $ep->series?->title;
                    if ($cleanSeriesTitle) {
                        $query = $cleanSeriesTitle;
                    } else {
                        $query = preg_replace('/\s*-\s*(?:Season|الموسم|Episode|الحلقة|S\d+).*$/iu', '', (string) $query);
                    }
                    $imdbId = $imdbId ?: $ep->series?->imdb_id;
                    $season = $season ?: $ep->season_number;
                    $episode = $episode ?: $ep->episode_number;
                    $year = $year ?: $ep->series?->release_year;

                    if (empty($imdbId) && $ep->series) {
                        $imdbId = $this->openSubtitles->resolveImdbId($ep->series->title, 'series', $year ? (int) $year : null);
                        if ($imdbId) {
                            $ep->series->update(['imdb_id' => $imdbId]);
                        }
                    }
                }
            } else {
                $movie = MediaItem::find($mediaId);
                if ($movie) {
                    $query = $query ?: $movie->title;
                    $imdbId = $imdbId ?: $movie->imdb_id;
                    $year = $year ?: $movie->release_year;

                    if (empty($imdbId)) {
                        $imdbId = $this->openSubtitles->resolveImdbId($movie->title, 'movie', $year ? (int) $year : null);
                        if ($imdbId) {
                            $movie->update(['imdb_id' => $imdbId]);
                        }
                    }
                }
            }
        }

        return [
            'query' => $query,
            'imdb_id' => $imdbId ?: null,
            'season' => $season,
            'episode' => $episode,
            'year' => $year,
        ];
    }

    /**
     * Query SubSense, OpenSubtitles (REST + v3) and SubDL in one concurrent pool.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    protected function searchPooledProviders(?string $query, ?string $imdbId, string $lang, string $mediaType, ?int $season, ?int $episode, ?int $year): array
    {
        $allResults = [];
        $enginesUsed = [];

        $normalizedLang = $lang ? strtolower(trim($lang)) : null;
        $subSenseUrl = $imdbId
            ? $this->subSense->buildSearchUrl($imdbId, $mediaType, $season, $episode, $lang)
            : null;
        $osApiKey = $this->openSubtitles->getApiKey();
        $osRestParams = ! empty($osApiKey)
            ? $this->openSubtitles->buildRestQueryParams((string) $imdbId, $normalizedLang, $season, $episode, $query)
            : null;
        $osV3Url = ! empty($imdbId)
            ? $this->openSubtitles->buildV3Url($imdbId, $season, $episode)
            : null;
        $subDlParams = $this->subDl->buildSearchParams(
            (string) $query,
            $year,
            array_map('strtoupper', explode(',', $lang)),
            $mediaType,
            $season,
            $episode
        );

        try {
            $pooledResponses = Http::pool(function (Pool $pool) use ($subSenseUrl, $osApiKey, $osRestParams, $osV3Url, $subDlParams): array {
                $requests = [];

                if ($subSenseUrl !== null) {
                    $requests[] = $pool->as('subsense')
                        ->timeout(8)
                        ->withUserAgent('CreativeMediaHub/1.0 (Windows NT 10.0; Win64; x64)')
                        ->get($subSenseUrl);
                }

                if ($osRestParams !== null) {
                    $requests[] = $pool->as('os_rest')
                        ->timeout(8)
                        ->withHeaders([
                            'User-Agent' => 'CreativeMediaCinema v1.0',
                            'Api-Key' => (string) $osApiKey,
                        ])
                        ->get($this->openSubtitles->getBaseUrl().'/subtitles', $osRestParams);
                }

                if ($osV3Url !== null) {
                    $requests[] = $pool->as('os_v3')
                        ->timeout(8)
                        ->get($osV3Url);
                }

                if ($subDlParams !== null) {
                    $requests[] = $pool->as('subdl')
                        ->timeout(6)
                        ->get($this->subDl->getBaseUrl(), $subDlParams);
                }

                return $requests;
            });

            $subSenseRes = $pooledResponses['subsense'] ?? null;
            if ($subSenseRes instanceof HttpResponse) {
                $subSenseResults = $this->subSense->parseSearchResponse($subSenseRes);
                if (! empty($subSenseResults)) {
                    $allResults = array_merge($allResults, $subSenseResults);
                    $enginesUsed[] = 'subsense';
                }
            }

            $openSubResults = [];
            $osRestRes = $pooledResponses['os_rest'] ?? null;
            if ($osRestRes instanceof HttpResponse) {
                $openSubResults = array_merge($openSubResults, $this->openSubtitles->parseRestResponse($osRestRes));
            }
            $osV3Res = $pooledResponses['os_v3'] ?? null;
            if ($osV3Res instanceof HttpResponse) {
                $openSubResults = array_merge($openSubResults, $this->openSubtitles->parseV3Response($osV3Res, $normalizedLang));
            }
            if (! empty($openSubResults)) {
                $allResults = array_merge($allResults, $openSubResults);
                $enginesUsed[] = 'opensubtitles';
            }

            $subDlRes = $pooledResponses['subdl'] ?? null;
            if ($subDlRes instanceof HttpResponse) {
                $subDlResults = $this->subDl->parseSearchResponse($subDlRes);
                if (! empty($subDlResults)) {
                    $allResults = array_merge($allResults, $subDlResults);
                    $enginesUsed[] = 'subdl';
                }
            }
        } catch (\Throwable $e) {
            // Continue with remaining providers if pool fails
        }

        return [$allResults, $enginesUsed];
    }

    /**
     * Normalize fields across all subtitle providers so every modal reads consistent keys.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function normalizeResult(array $item): array
    {
        $id = (string) ($item['subtitle_id'] ?? $item['id'] ?? uniqid('sub_'));
        $provider = (string) ($item['provider'] ?? 'OpenSubtitles');
        $providerLower = strtolower($provider);
        $source = (string) ($item['source'] ?? match (true) {
            str_contains($providerLower, 'yts') => 'yts-subs',
            str_contains($providerLower, 'subdl') => 'subdl',
            default => 'opensubtitles',
        });

        $rawLang = strtolower(trim((string) ($item['language'] ?? 'en')));
        $lang2 = match ($rawLang) {
            'ara', 'arabic' => 'ar',
            'eng', 'english' => 'en',
            default => substr($rawLang, 0, 2) ?: 'en',
        };

        $release = (string) ($item['release'] ?? $item['release_name'] ?? $item['title'] ?? $item['file_name'] ?? 'Unknown Release');
        $fileName = (string) ($item['file_name'] ?? ($release.'.srt'));
        $format = strtolower((string) ($item['format'] ?? 'srt'));

        return array_merge($item, [
            'id' => $id,
            'subtitle_id' => $id,
            'provider' => $provider,
            'source' => $source,
            'language' => $lang2,
            'release' => $release,
            'release_name' => $release,
            'file_name' => $fileName,
            'format' => $format,
            'rating' => (float) ($item['rating'] ?? 0),
            'downloads' => (int) ($item['downloads'] ?? 0),
            'download_url' => $item['download_url'] ?? null,
        ]);
    }

    /**
     * Arabic first (or English first when the search was filtered without Arabic), then by rating and downloads.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return array<int, array<string, mixed>>
     */
    protected function sortByLanguageAndQuality(array $results, bool $arabicFirst): array
    {
        $rankLang = fn (string $code): int => match ($code) {
            $arabicFirst ? 'ar' : 'en' => 0,
            $arabicFirst ? 'en' : 'ar' => 1,
            default => 2,
        };

        usort($results, function (array $a, array $b) use ($rankLang): int {
            $langCmp = $rankLang($a['language']) <=> $rankLang($b['language']);
            if ($langCmp !== 0) {
                return $langCmp;
            }

            $ratingCmp = $b['rating'] <=> $a['rating'];
            if ($ratingCmp !== 0) {
                return $ratingCmp;
            }

            return $b['downloads'] <=> $a['downloads'];
        });

        return $results;
    }
}
