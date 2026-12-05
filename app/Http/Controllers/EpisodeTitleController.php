<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateEpisodeTitleLanguageRequest;
use App\Http\Requests\UpdateEpisodeTitlesRequest;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Services\Metadata\EpisodeTitleLanguageService;
use Illuminate\Http\JsonResponse;

/**
 * Fix Match's "Episodes" tab: which language a series' episode titles show in, per series
 * and per season, and hand-editing one episode's titles.
 */
class EpisodeTitleController extends Controller
{
    public function __construct(private EpisodeTitleLanguageService $titleLanguage) {}

    public function index(Series $series): JsonResponse
    {
        $seasons = $series->seasons()
            ->orderBy('season_number')
            ->with(['episodes' => fn ($query) => $query->orderBy('episode_number')])
            ->get();

        return response()->json([
            'language' => $series->episode_title_language ?? EpisodeTitleLanguageService::Auto,
            'seasons' => $seasons->map(fn (Season $season): array => [
                'id' => $season->id,
                'season_number' => $season->season_number,
                'language' => $season->episode_title_language,
                'shows_english' => (bool) $season->episodes->first()?->prefers_english_title,
                'arabic_count' => $season->episodes->filter(fn (Episode $episode): bool => filled($episode->storedArabicTitle()))->count(),
                'episodes' => $season->episodes->map(fn (Episode $episode): array => [
                    'id' => $episode->id,
                    'episode_number' => $episode->episode_number,
                    'title' => $episode->title,
                    'title_ar' => $episode->storedArabicTitle(),
                ])->values(),
            ])->values(),
        ]);
    }

    public function updateSeriesLanguage(UpdateEpisodeTitleLanguageRequest $request, Series $series): JsonResponse
    {
        $series->update(['episode_title_language' => $request->validated('language') ?? EpisodeTitleLanguageService::Auto]);
        $this->titleLanguage->refreshSeries($series);

        return $this->index($series);
    }

    public function updateSeasonLanguage(UpdateEpisodeTitleLanguageRequest $request, Season $season): JsonResponse
    {
        $season->update(['episode_title_language' => $request->validated('language')]);
        $this->titleLanguage->refreshSeason($season);

        return $this->index($season->series);
    }

    public function updateTitles(UpdateEpisodeTitlesRequest $request, Episode $episode): JsonResponse
    {
        $episode->update([
            'title' => $request->validated('title'),
            'title_ar' => $request->validated('title_ar') ?: null,
        ]);

        return $this->index($episode->series);
    }
}
