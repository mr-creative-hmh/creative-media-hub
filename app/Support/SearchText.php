<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Folds titles and queries into one comparable form, so a search matches regardless of case,
 * punctuation, Arabic letter variants (أ/إ/آ → ا, ة → ه, ى → ي, ؤ → و, ئ → ي) or diacritics.
 */
final class SearchText
{
    public static function normalize(?string $text): string
    {
        $text = mb_strtolower((string) $text);

        // Arabic diacritics (tashkeel), superscript alef and tatweel.
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);

        // Anything that is not a letter or digit separates words.
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim($text);
    }

    /**
     * The normalised text plus a copy without spaces, so "spiderman" finds "Spider-Man".
     */
    public static function forIndex(?string ...$parts): string
    {
        $normalized = self::normalize(implode(' ', array_filter($parts)));

        return $normalized === '' ? '' : $normalized.' | '.str_replace(' ', '', $normalized);
    }

    /**
     * Edit distance counted in characters (PHP's levenshtein() counts bytes, which doubles Arabic).
     */
    public static function distance(string $a, string $b): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];
            foreach ($b as $j => $charB) {
                $current[] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($charA === $charB ? 0 : 1),
                );
            }
            $previous = $current;
        }

        return $previous[count($b)];
    }
}
