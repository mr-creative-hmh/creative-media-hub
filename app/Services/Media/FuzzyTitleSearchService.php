<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\MediaItem;
use App\Models\Series;
use App\Support\SearchText;

/**
 * Fallback for a search that found nothing: titles whose words are within a typo or two of
 * every word of the query ("interstaller" → Interstellar, "بريكنج" → بريكينج).
 */
class FuzzyTitleSearchService
{
    /**
     * @param  class-string<MediaItem|Series>  $model
     * @return list<int> best matches first
     */
    public function closestIds(string $model, string $query, int $limit): array
    {
        $queryWords = array_values(array_filter(
            explode(' ', SearchText::normalize($query)),
            fn (string $word): bool => mb_strlen($word) >= 3,
        ));
        if ($queryWords === []) {
            return [];
        }

        $scores = [];
        foreach ($model::query()->whereNotNull('search_text')->pluck('search_text', 'id') as $id => $searchText) {
            $titleWords = explode(' ', explode(' | ', (string) $searchText)[0]);
            $score = $this->score($queryWords, $titleWords);
            if ($score !== null) {
                $scores[(int) $id] = $score;
            }
        }

        asort($scores);

        return array_slice(array_keys($scores), 0, $limit);
    }

    /**
     * Sum of each query word's distance to its closest title word; null when a word is too far.
     *
     * @param  list<string>  $queryWords
     * @param  list<string>  $titleWords
     */
    protected function score(array $queryWords, array $titleWords): ?int
    {
        $total = 0;
        foreach ($queryWords as $word) {
            $allowed = mb_strlen($word) <= 4 ? 1 : 2;
            $best = PHP_INT_MAX;
            foreach ($titleWords as $titleWord) {
                if (abs(mb_strlen($titleWord) - mb_strlen($word)) > $allowed) {
                    continue;
                }
                $best = min($best, SearchText::distance($word, $titleWord));
            }
            if ($best > $allowed) {
                return null;
            }
            $total += $best;
        }

        return $total;
    }
}
