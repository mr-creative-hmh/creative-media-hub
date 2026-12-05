<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Episode;
use App\Models\MediaSegment;
use App\Models\Season;

/**
 * Finds each episode's intro and end credits by comparing its audio with the next (or previous)
 * episode of the same season: the theme song and the credits music are the parts they share.
 */
class IntroCreditsDetectionService
{
    /** Intros are searched in the first ten minutes (or 40% of a short episode). */
    protected const INTRO_WINDOW_SECONDS = 600;

    /** Credits are searched in the last five minutes. */
    protected const CREDITS_WINDOW_SECONDS = 300;

    /**
     * A shared stretch longer than this at the start is a recap or a reused scene, not an intro.
     * Long title songs (many Arabic series run about three minutes) must still fit.
     */
    protected const MAX_INTRO_SECONDS = 300;

    public function __construct(
        protected AudioFingerprintService $fingerprints,
        protected SharedAudioSegmentMatcher $matcher,
    ) {}

    /**
     * @param  (\Closure(int $done, int $total): bool)|null  $afterEpisode  told after each episode; returning false stops
     *                                                                      the season early, which is then left unchecked
     * @return array{episodes: int, intros: int, credits: int, stopped: bool} intros and credits count the
     *                                                                        episodes that have one after the pass,
     *                                                                        including ones found before
     */
    public function detectSeason(Season $season, bool $force = false, ?\Closure $afterEpisode = null): array
    {
        $episodes = $season->episodes()
            ->with('segments')
            ->orderBy('episode_number')
            ->get()
            ->filter(fn (Episode $episode): bool => $episode->file_path !== null
                && (int) $episode->duration_seconds > 0
                && is_file($episode->file_path))
            ->values();

        $summary = ['episodes' => $episodes->count(), 'intros' => 0, 'credits' => 0, 'stopped' => false];
        if ($episodes->count() < 2) {
            $season->forceFill(['segments_checked_at' => now()])->save();

            return $summary;
        }

        /** @var array<int, array{intro: list<int>, credits: list<int>, credits_offset: float}> $prints */
        $prints = [];
        $printsFor = function (Episode $episode) use (&$prints): array {
            if (! isset($prints[$episode->id])) {
                $duration = (float) $episode->duration_seconds;
                $introLength = min(self::INTRO_WINDOW_SECONDS, $duration * 0.4);
                $creditsOffset = max(0.0, $duration - self::CREDITS_WINDOW_SECONDS);
                $prints[$episode->id] = [
                    'intro' => $this->fingerprints->fingerprint((string) $episode->file_path, 0, $introLength),
                    'credits' => $this->fingerprints->fingerprint((string) $episode->file_path, $creditsOffset, self::CREDITS_WINDOW_SECONDS),
                    'credits_offset' => $creditsOffset,
                ];
            }

            return $prints[$episode->id];
        };

        foreach ($episodes as $index => $episode) {
            if ($afterEpisode !== null && $index > 0 && ! $afterEpisode($index, $episodes->count())) {
                $summary['stopped'] = true;

                return $summary;
            }

            $neighbours = array_filter([$episodes->get($index + 1), $episodes->get($index - 1)]);
            $existing = $episode->segments->keyBy('type');
            // Both already set (and not forced): nothing to compute for this episode.
            if (! $force && $existing->has(MediaSegment::TYPE_INTRO) && $existing->has(MediaSegment::TYPE_CREDITS)) {
                continue;
            }
            $own = $printsFor($episode);

            foreach ([MediaSegment::TYPE_INTRO, MediaSegment::TYPE_CREDITS] as $type) {
                $current = $existing->get($type);
                if ($current && ($current->source === MediaSegment::SOURCE_MANUAL || ! $force)) {
                    continue;
                }

                $found = null;
                foreach ($neighbours as $neighbour) {
                    $found = $this->matcher->findLongestSharedSegment($own[$type], $printsFor($neighbour)[$type]);
                    if ($found !== null && ($type !== MediaSegment::TYPE_INTRO || $found['first_end'] - $found['first_start'] <= self::MAX_INTRO_SECONDS)) {
                        break;
                    }
                    $found = null;
                }

                if ($found === null) {
                    continue;
                }

                $offset = $type === MediaSegment::TYPE_CREDITS ? $own['credits_offset'] : 0.0;
                MediaSegment::updateOrCreate(
                    ['episode_id' => $episode->id, 'type' => $type],
                    [
                        'start_seconds' => $offset + $found['first_start'],
                        'end_seconds' => $offset + $found['first_end'],
                        'confidence' => $found['confidence'],
                        'source' => MediaSegment::SOURCE_AUTO,
                    ],
                );
            }
        }

        $have = MediaSegment::query()
            ->whereIn('episode_id', $episodes->pluck('id'))
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');
        $summary['intros'] = (int) ($have[MediaSegment::TYPE_INTRO] ?? 0);
        $summary['credits'] = (int) ($have[MediaSegment::TYPE_CREDITS] ?? 0);

        if ($afterEpisode !== null) {
            $afterEpisode($episodes->count(), $episodes->count());
        }

        $season->forceFill(['segments_checked_at' => now()])->save();

        return $summary;
    }

    /**
     * Puts checked seasons that got no intro at all back in line, so the next library-wide run
     * looks for their intros again. Credits already found are kept; only missing ones are redone.
     *
     * @return int how many seasons were put back
     */
    public function requeueSeasonsWithoutIntros(): int
    {
        return Season::query()
            ->whereNotNull('segments_checked_at')
            ->whereDoesntHave('episodes.segments', fn ($segments) => $segments->where('type', MediaSegment::TYPE_INTRO))
            ->update(['segments_checked_at' => null]);
    }
}
