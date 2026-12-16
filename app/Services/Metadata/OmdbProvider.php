<?php

namespace App\Services\Metadata;

use App\Models\AppSetting;
use App\Services\Metadata\Contracts\MetadataProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OmdbProvider implements MetadataProviderInterface
{
    protected string $baseUrl = 'https://www.omdbapi.com';

    protected ?string $apiKey;

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey;
    }

    protected function getApiKey(): ?string
    {
        return $this->apiKey ?: AppSetting::get('omdb_api_key', config('services.omdb.key', 'trilogy'));
    }

    public function getName(): string
    {
        return 'OMDb / IMDb API';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey ?: AppSetting::get('omdb_api_key', config('services.omdb.key')));
    }

    /**
     * @return array<mixed>
     */
    public function searchMovie(string $title, ?int $year = null, string $lang = 'en'): array
    {
        $key = $this->getApiKey();
        if (empty($key)) {
            return [];
        }

        try {
            $response = Http::timeout(6)->get($this->baseUrl, [
                'apikey' => $key,
                's' => $title,
                'y' => $year,
                'type' => 'movie',
            ]);

            if ($response->successful() && ($response['Response'] ?? '') === 'True') {
                return array_map(function ($item) {
                    return [
                        'provider' => 'OMDb',
                        'id' => $item['imdbID'],
                        'imdb_id' => $item['imdbID'],
                        'title' => $item['Title'] ?? '',
                        'release_year' => isset($item['Year']) ? (int) substr($item['Year'], 0, 4) : null,
                        'poster_path' => ($item['Poster'] ?? 'N/A') !== 'N/A' ? $item['Poster'] : null,
                    ];
                }, $response['Search'] ?? []);
            }
        } catch (\Exception $e) {
            Log::warning('OMDb searchMovie failed: '.$e->getMessage());
        }

        return [];
    }

    /**
     * @return array<mixed>
     */
    public function searchSeries(string $title, ?int $year = null, string $lang = 'en'): array
    {
        $key = $this->getApiKey();
        if (empty($key)) {
            return [];
        }

        try {
            $response = Http::timeout(6)->get($this->baseUrl, [
                'apikey' => $key,
                's' => $title,
                'y' => $year,
                'type' => 'series',
            ]);

            if ($response->successful() && ($response['Response'] ?? '') === 'True') {
                return array_map(function ($item) {
                    return [
                        'provider' => 'OMDb',
                        'id' => $item['imdbID'],
                        'imdb_id' => $item['imdbID'],
                        'title' => $item['Title'] ?? '',
                        'release_year' => isset($item['Year']) ? (int) substr($item['Year'], 0, 4) : null,
                        'poster_path' => ($item['Poster'] ?? 'N/A') !== 'N/A' ? $item['Poster'] : null,
                    ];
                }, $response['Search'] ?? []);
            }
        } catch (\Exception $e) {
            Log::warning('OMDb searchSeries failed: '.$e->getMessage());
        }

        return [];
    }

    /**
     * @return array<mixed>
     */
    public function getMovieDetails(string|int $id, string $lang = 'en'): ?array
    {
        $key = $this->getApiKey();
        if (empty($key)) {
            return null;
        }

        try {
            $response = Http::timeout(6)->get($this->baseUrl, [
                'apikey' => $key,
                'i' => $id,
                'plot' => 'full',
            ]);

            if ($response->successful() && ($response['Response'] ?? '') === 'True') {
                $data = $response->json();
                $rawYear = (string) ($data['Year'] ?? '');
                $endYear = null;
                if (preg_match('/^(\d{4})\s*[\x{2013}\x{2014}-]\s*(\d{4})/u', $rawYear, $yearMatch)) {
                    $endYear = (int) $yearMatch[2];
                }

                $rawGenres = isset($data['Genre']) && $data['Genre'] !== 'N/A'
                    ? array_values(array_filter(array_map('trim', explode(',', (string) $data['Genre'])), fn (string $g): bool => $g !== '' && strtoupper($g) !== 'N/A'))
                    : [];

                return [
                    'provider' => 'OMDb',
                    'imdb_id' => $data['imdbID'] ?? null,
                    'title' => $data['Title'] ?? '',
                    'release_year' => $rawYear !== '' ? (int) substr($rawYear, 0, 4) : null,
                    'end_year' => $endYear,
                    'original_language' => $this->mapLanguageNameToIso($data['Language'] ?? null),
                    'origin_country' => $this->mapCountryNameToIso($data['Country'] ?? null),
                    'rating' => isset($data['imdbRating']) && is_numeric($data['imdbRating']) ? (float) $data['imdbRating'] : 7.0,
                    'vote_count' => isset($data['imdbVotes']) ? (int) str_replace(',', '', $data['imdbVotes']) : 0,
                    'runtime_minutes' => isset($data['Runtime']) ? (int) filter_var($data['Runtime'], FILTER_SANITIZE_NUMBER_INT) : null,
                    'overview' => ($data['Plot'] ?? 'N/A') !== 'N/A' ? $data['Plot'] : '',
                    'poster_path' => ($data['Poster'] ?? 'N/A') !== 'N/A' ? $data['Poster'] : null,
                    'genres' => $rawGenres,
                    'director' => ($data['Director'] ?? 'N/A') !== 'N/A' ? $data['Director'] : null,
                    'actors' => isset($data['Actors']) ? array_map('trim', explode(',', $data['Actors'])) : [],
                ];
            }
        } catch (\Exception $e) {
            Log::warning('OMDb getMovieDetails failed: '.$e->getMessage());
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    public function getSeriesDetails(string|int $id, string $lang = 'en'): ?array
    {
        return $this->getMovieDetails($id, $lang);
    }

    /**
     * @return array<mixed>
     */
    public function getSeasonEpisodes(string|int $seriesId, int $seasonNumber, string $lang = 'en'): array
    {
        $key = $this->getApiKey();
        if (empty($key)) {
            return [];
        }

        try {
            $response = Http::timeout(6)->get($this->baseUrl, [
                'apikey' => $key,
                'i' => $seriesId,
                'Season' => $seasonNumber,
            ]);

            if ($response->successful() && ($response['Response'] ?? '') === 'True') {
                return array_map(function ($ep) {
                    return [
                        'episode_number' => (int) ($ep['Episode'] ?? 1),
                        'title' => $ep['Title'] ?? "Episode {$ep['Episode']}",
                        'air_date' => ($ep['Released'] ?? 'N/A') !== 'N/A' ? $ep['Released'] : null,
                        'rating' => isset($ep['imdbRating']) && is_numeric($ep['imdbRating']) ? (float) $ep['imdbRating'] : 7.5,
                    ];
                }, $response['Episodes'] ?? []);
            }
        } catch (\Exception $e) {
            Log::warning('OMDb getSeasonEpisodes failed: '.$e->getMessage());
        }

        return [];
    }

    protected function mapLanguageNameToIso(?string $languages): ?string
    {
        if (empty($languages) || strtoupper(trim($languages)) === 'N/A') {
            return null;
        }

        $primary = strtolower(trim(explode(',', $languages)[0]));

        $map = [
            'arabic' => 'ar',
            'hindi' => 'hi',
            'tamil' => 'ta',
            'telugu' => 'te',
            'malayalam' => 'ml',
            'kannada' => 'kn',
            'bengali' => 'bn',
            'marathi' => 'mr',
            'gujarati' => 'gu',
            'punjabi' => 'pa',
            'urdu' => 'ur',
            'english' => 'en',
            'french' => 'fr',
            'spanish' => 'es',
            'japanese' => 'ja',
            'korean' => 'ko',
            'german' => 'de',
            'italian' => 'it',
            'turkish' => 'tr',
            'chinese' => 'zh',
            'mandarin' => 'zh',
            'cantonese' => 'zh',
            'russian' => 'ru',
            'portuguese' => 'pt',
            'persian' => 'fa',
            'farsi' => 'fa',
            'dutch' => 'nl',
            'swedish' => 'sv',
            'norwegian' => 'no',
            'danish' => 'da',
            'polish' => 'pl',
        ];

        return $map[$primary] ?? null;
    }

    protected function mapCountryNameToIso(?string $countries): ?string
    {
        if (empty($countries) || strtoupper(trim($countries)) === 'N/A') {
            return null;
        }

        $primary = trim(explode(',', $countries)[0]);
        if (strlen($primary) === 2 && ctype_alpha($primary)) {
            return strtoupper($primary);
        }

        $map = [
            'egypt' => 'EG',
            'saudi arabia' => 'SA',
            'lebanon' => 'LB',
            'syria' => 'SY',
            'united arab emirates' => 'AE',
            'uae' => 'AE',
            'kuwait' => 'KW',
            'jordan' => 'JO',
            'morocco' => 'MA',
            'tunisia' => 'TN',
            'algeria' => 'DZ',
            'iraq' => 'IQ',
            'india' => 'IN',
            'united states' => 'US',
            'usa' => 'US',
            'united kingdom' => 'GB',
            'uk' => 'GB',
            'canada' => 'CA',
            'australia' => 'AU',
            'japan' => 'JP',
            'south korea' => 'KR',
            'france' => 'FR',
            'germany' => 'DE',
            'spain' => 'ES',
            'italy' => 'IT',
            'turkey' => 'TR',
            'china' => 'CN',
            'russia' => 'RU',
            'brazil' => 'BR',
            'mexico' => 'MX',
        ];

        return $map[strtolower($primary)] ?? null;
    }
}
