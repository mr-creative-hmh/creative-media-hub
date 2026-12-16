<?php

namespace App\Services\Subtitles;

/**
 * Single canonical registry of subtitle language codes, ISO-639-2/BCP-47 aliases,
 * localized display metadata, and strict filename/track-title matching rules.
 */
class SubtitleLanguageRegistry
{
    /**
     * Canonical ISO-639-1 language metadata keyed by code.
     *
     * @var array<string, array{code: string, name_en: string, name_ar: string, flag: string, ext: string}>
     */
    protected const LANGUAGES = [
        'ar' => ['code' => 'ar', 'name_en' => 'Arabic', 'name_ar' => 'العربية', 'flag' => '🇸🇦', 'ext' => 'ar.srt'],
        'en' => ['code' => 'en', 'name_en' => 'English', 'name_ar' => 'الإنجليزية', 'flag' => '🇬🇧', 'ext' => 'en.srt'],
        'fr' => ['code' => 'fr', 'name_en' => 'French', 'name_ar' => 'الفرنسية', 'flag' => '🇫🇷', 'ext' => 'fr.srt'],
        'es' => ['code' => 'es', 'name_en' => 'Spanish', 'name_ar' => 'الإسبانية', 'flag' => '🇪🇸', 'ext' => 'es.srt'],
        'de' => ['code' => 'de', 'name_en' => 'German', 'name_ar' => 'الألمانية', 'flag' => '🇩🇪', 'ext' => 'de.srt'],
        'it' => ['code' => 'it', 'name_en' => 'Italian', 'name_ar' => 'الإيطالية', 'flag' => '🇮🇹', 'ext' => 'it.srt'],
        'pt' => ['code' => 'pt', 'name_en' => 'Portuguese', 'name_ar' => 'البرتغالية', 'flag' => '🇵🇹', 'ext' => 'pt.srt'],
        'ru' => ['code' => 'ru', 'name_en' => 'Russian', 'name_ar' => 'الروسية', 'flag' => '🇷🇺', 'ext' => 'ru.srt'],
        'tr' => ['code' => 'tr', 'name_en' => 'Turkish', 'name_ar' => 'التركية', 'flag' => '🇹🇷', 'ext' => 'tr.srt'],
        'fa' => ['code' => 'fa', 'name_en' => 'Persian', 'name_ar' => 'الفارسية', 'flag' => '🇮🇷', 'ext' => 'fa.srt'],
        'nl' => ['code' => 'nl', 'name_en' => 'Dutch', 'name_ar' => 'الهولندية', 'flag' => '🇳🇱', 'ext' => 'nl.srt'],
        'ja' => ['code' => 'ja', 'name_en' => 'Japanese', 'name_ar' => 'اليابانية', 'flag' => '🇯🇵', 'ext' => 'ja.srt'],
        'ko' => ['code' => 'ko', 'name_en' => 'Korean', 'name_ar' => 'الكورية', 'flag' => '🇰🇷', 'ext' => 'ko.srt'],
        'zh' => ['code' => 'zh', 'name_en' => 'Chinese', 'name_ar' => 'الصينية', 'flag' => '🇨🇳', 'ext' => 'zh.srt'],
        'hi' => ['code' => 'hi', 'name_en' => 'Hindi', 'name_ar' => 'الهندية', 'flag' => '🇮🇳', 'ext' => 'hi.srt'],
        'ta' => ['code' => 'ta', 'name_en' => 'Tamil', 'name_ar' => 'التاميلية', 'flag' => '🇮🇳', 'ext' => 'ta.srt'],
        'te' => ['code' => 'te', 'name_en' => 'Telugu', 'name_ar' => 'التيلوغوية', 'flag' => '🇮🇳', 'ext' => 'te.srt'],
        'kn' => ['code' => 'kn', 'name_en' => 'Kannada', 'name_ar' => 'الكانادا', 'flag' => '🇮🇳', 'ext' => 'kn.srt'],
        'ml' => ['code' => 'ml', 'name_en' => 'Malayalam', 'name_ar' => 'الماليالامية', 'flag' => '🇮🇳', 'ext' => 'ml.srt'],
        'bn' => ['code' => 'bn', 'name_en' => 'Bengali', 'name_ar' => 'البنغالية', 'flag' => '🇧🇩', 'ext' => 'bn.srt'],
        'mr' => ['code' => 'mr', 'name_en' => 'Marathi', 'name_ar' => 'الماراثية', 'flag' => '🇮🇳', 'ext' => 'mr.srt'],
        'pa' => ['code' => 'pa', 'name_en' => 'Punjabi', 'name_ar' => 'البنجابية', 'flag' => '🇮🇳', 'ext' => 'pa.srt'],
        'gu' => ['code' => 'gu', 'name_en' => 'Gujarati', 'name_ar' => 'الغوجاراتية', 'flag' => '🇮🇳', 'ext' => 'gu.srt'],
        'ur' => ['code' => 'ur', 'name_en' => 'Urdu', 'name_ar' => 'الأردية', 'flag' => '🇵🇰', 'ext' => 'ur.srt'],
        'he' => ['code' => 'he', 'name_en' => 'Hebrew', 'name_ar' => 'العبرية', 'flag' => '🇮🇱', 'ext' => 'he.srt'],
        'el' => ['code' => 'el', 'name_en' => 'Greek', 'name_ar' => 'اليونانية', 'flag' => '🇬🇷', 'ext' => 'el.srt'],
        'pl' => ['code' => 'pl', 'name_en' => 'Polish', 'name_ar' => 'البولندية', 'flag' => '🇵🇱', 'ext' => 'pl.srt'],
        'ro' => ['code' => 'ro', 'name_en' => 'Romanian', 'name_ar' => 'الرومانية', 'flag' => '🇷🇴', 'ext' => 'ro.srt'],
        'sv' => ['code' => 'sv', 'name_en' => 'Swedish', 'name_ar' => 'السويدية', 'flag' => '🇸🇪', 'ext' => 'sv.srt'],
        'da' => ['code' => 'da', 'name_en' => 'Danish', 'name_ar' => 'الدانماركية', 'flag' => '🇩🇰', 'ext' => 'da.srt'],
        'no' => ['code' => 'no', 'name_en' => 'Norwegian', 'name_ar' => 'النرويجية', 'flag' => '🇳🇴', 'ext' => 'no.srt'],
        'fi' => ['code' => 'fi', 'name_en' => 'Finnish', 'name_ar' => 'الفنلندية', 'flag' => '🇫🇮', 'ext' => 'fi.srt'],
        'cs' => ['code' => 'cs', 'name_en' => 'Czech', 'name_ar' => 'التشيكية', 'flag' => '🇨🇿', 'ext' => 'cs.srt'],
        'hu' => ['code' => 'hu', 'name_en' => 'Hungarian', 'name_ar' => 'المجرية', 'flag' => '🇭🇺', 'ext' => 'hu.srt'],
        'hr' => ['code' => 'hr', 'name_en' => 'Croatian', 'name_ar' => 'الكرواتية', 'flag' => '🇭🇷', 'ext' => 'hr.srt'],
        'uk' => ['code' => 'uk', 'name_en' => 'Ukrainian', 'name_ar' => 'الأوكرانية', 'flag' => '🇺🇦', 'ext' => 'uk.srt'],
        'id' => ['code' => 'id', 'name_en' => 'Indonesian', 'name_ar' => 'الإندونيسية', 'flag' => '🇮🇩', 'ext' => 'id.srt'],
        'ms' => ['code' => 'ms', 'name_en' => 'Malay', 'name_ar' => 'الماليزية', 'flag' => '🇲🇾', 'ext' => 'ms.srt'],
        'tl' => ['code' => 'tl', 'name_en' => 'Filipino', 'name_ar' => 'الفلبينية', 'flag' => '🇵🇭', 'ext' => 'tl.srt'],
        'th' => ['code' => 'th', 'name_en' => 'Thai', 'name_ar' => 'التايلاندية', 'flag' => '🇹🇭', 'ext' => 'th.srt'],
        'vi' => ['code' => 'vi', 'name_en' => 'Vietnamese', 'name_ar' => 'الفيتنامية', 'flag' => '🇻🇳', 'ext' => 'vi.srt'],
        'bg' => ['code' => 'bg', 'name_en' => 'Bulgarian', 'name_ar' => 'البلغارية', 'flag' => '🇧🇬', 'ext' => 'bg.srt'],
        'ca' => ['code' => 'ca', 'name_en' => 'Catalan', 'name_ar' => 'الكتالونية', 'flag' => '🇪🇸', 'ext' => 'ca.srt'],
        'et' => ['code' => 'et', 'name_en' => 'Estonian', 'name_ar' => 'الإستونية', 'flag' => '🇪🇪', 'ext' => 'et.srt'],
        'is' => ['code' => 'is', 'name_en' => 'Icelandic', 'name_ar' => 'الأيسلندية', 'flag' => '🇮🇸', 'ext' => 'is.srt'],
        'lt' => ['code' => 'lt', 'name_en' => 'Lithuanian', 'name_ar' => 'الليتوانية', 'flag' => '🇱🇹', 'ext' => 'lt.srt'],
        'lv' => ['code' => 'lv', 'name_en' => 'Latvian', 'name_ar' => 'اللاتفية', 'flag' => '🇱🇻', 'ext' => 'lv.srt'],
        'mk' => ['code' => 'mk', 'name_en' => 'Macedonian', 'name_ar' => 'المقدونية', 'flag' => '🇲🇰', 'ext' => 'mk.srt'],
        'sk' => ['code' => 'sk', 'name_en' => 'Slovak', 'name_ar' => 'السلوفاكية', 'flag' => '🇸🇰', 'ext' => 'sk.srt'],
        'sl' => ['code' => 'sl', 'name_en' => 'Slovenian', 'name_ar' => 'السلوفينية', 'flag' => '🇸🇮', 'ext' => 'sl.srt'],
        'sr' => ['code' => 'sr', 'name_en' => 'Serbian', 'name_ar' => 'الصربية', 'flag' => '🇷🇸', 'ext' => 'sr.srt'],
        'az' => ['code' => 'az', 'name_en' => 'Azerbaijani', 'name_ar' => 'الأذربيجانية', 'flag' => '🇦🇿', 'ext' => 'az.srt'],
        'sq' => ['code' => 'sq', 'name_en' => 'Albanian', 'name_ar' => 'الألبانية', 'flag' => '🇦🇱', 'ext' => 'sq.srt'],
        'bs' => ['code' => 'bs', 'name_en' => 'Bosnian', 'name_ar' => 'البوسنية', 'flag' => '🇧🇦', 'ext' => 'bs.srt'],
        'eu' => ['code' => 'eu', 'name_en' => 'Basque', 'name_ar' => 'الباسكية', 'flag' => '🇪🇸', 'ext' => 'eu.srt'],
        'gl' => ['code' => 'gl', 'name_en' => 'Galician', 'name_ar' => 'الجاليكية', 'flag' => '🇪🇸', 'ext' => 'gl.srt'],
        'ka' => ['code' => 'ka', 'name_en' => 'Georgian', 'name_ar' => 'الجورجية', 'flag' => '🇬🇪', 'ext' => 'ka.srt'],
        'mn' => ['code' => 'mn', 'name_en' => 'Mongolian', 'name_ar' => 'المنغولية', 'flag' => '🇲🇳', 'ext' => 'mn.srt'],
        'kk' => ['code' => 'kk', 'name_en' => 'Kazakh', 'name_ar' => 'الكازاخستانية', 'flag' => '🇰🇿', 'ext' => 'kk.srt'],
        'uz' => ['code' => 'uz', 'name_en' => 'Uzbek', 'name_ar' => 'الأوزبكية', 'flag' => '🇺🇿', 'ext' => 'uz.srt'],
        'hy' => ['code' => 'hy', 'name_en' => 'Armenian', 'name_ar' => 'الأرمنية', 'flag' => '🇦🇲', 'ext' => 'hy.srt'],
        'ne' => ['code' => 'ne', 'name_en' => 'Nepali', 'name_ar' => 'النيبالية', 'flag' => '🇳🇵', 'ext' => 'ne.srt'],
        'si' => ['code' => 'si', 'name_en' => 'Sinhala', 'name_ar' => 'السنهالية', 'flag' => '🇱🇰', 'ext' => 'si.srt'],
        'my' => ['code' => 'my', 'name_en' => 'Burmese', 'name_ar' => 'البورمية', 'flag' => '🇲🇲', 'ext' => 'my.srt'],
        'km' => ['code' => 'km', 'name_en' => 'Khmer', 'name_ar' => 'الخميرية', 'flag' => '🇰🇭', 'ext' => 'km.srt'],
        'sw' => ['code' => 'sw', 'name_en' => 'Swahili', 'name_ar' => 'السواحيلية', 'flag' => '🇰🇪', 'ext' => 'sw.srt'],
        'und' => ['code' => 'und', 'name_en' => 'Undetermined', 'name_ar' => 'غير محدد', 'flag' => '🌐', 'ext' => 'srt'],
    ];

    /**
     * Aliases (ISO-639-1/2/3, BCP-47 region tags, and localized language names) mapped to canonical ISO-639-1.
     *
     * @var array<string, list<string>>
     */
    protected const ALIASES = [
        'ar' => ['ar', 'ara', 'arb', 'arabic', 'arabi', '3arabi', 'عربي', 'العربية', 'مترجم'],
        'en' => ['en', 'eng', 'english'],
        'fr' => ['fr', 'fre', 'fra', 'french', 'français', 'francais'],
        'es' => ['es', 'spa', 'spanish', 'latino', 'castellano', 'español', 'espanol', 'latinoamérica', 'latinoamerica'],
        'de' => ['de', 'ger', 'deu', 'german', 'deutsch'],
        'it' => ['it', 'ita', 'italian', 'italiano'],
        'pt' => ['pt', 'por', 'pob', 'pt-br', 'pt_br', 'portuguese', 'português', 'portugues', 'brazil', 'brazilian', 'brasileiro', 'portugal', 'europeu'],
        'ru' => ['ru', 'rus', 'russian', 'русский'],
        'tr' => ['tr', 'tur', 'turkish', 'türkçe', 'turkce'],
        'fa' => ['fa', 'fas', 'per', 'persian', 'farsi', 'فارسی', 'فارسي'],
        'nl' => ['nl', 'dut', 'nld', 'dutch', 'nederlands'],
        'ja' => ['ja', 'jpn', 'japanese', '日本語'],
        'ko' => ['ko', 'kor', 'korean', '한국어'],
        'zh' => ['zh', 'chi', 'zho', 'zh-cn', 'zh-tw', 'zh-hans', 'zh-hant', 'chinese', 'chs', 'cht', 'mandarin', 'cantonese', '中文', '简体', '繁體', '简体中文', '繁體中文'],
        'hi' => ['hi', 'hin', 'hindi', 'हिन्दी'],
        'ta' => ['ta', 'tam', 'tamil', 'தமிழ்'],
        'te' => ['te', 'tel', 'telugu', 'తెలుగు'],
        'kn' => ['kn', 'kan', 'kannada', 'ಕನ್ನಡ'],
        'ml' => ['ml', 'mal', 'malayalam', 'മലയാളം'],
        'bn' => ['bn', 'ben', 'bengali', 'bangla', 'বাংলা'],
        'mr' => ['mr', 'mar', 'marathi', 'मराठी'],
        'pa' => ['pa', 'pan', 'punjabi', 'ਪੰਜਾਬੀ'],
        'gu' => ['gu', 'guj', 'gujarati', 'ગુજરાતી'],
        'ur' => ['ur', 'urd', 'urdu', 'اردو'],
        'he' => ['he', 'heb', 'iw', 'hebrew', 'עברית', 'עבריت'],
        'el' => ['el', 'gre', 'ell', 'greek', 'ελληνικά'],
        'pl' => ['pl', 'pol', 'polish', 'polski'],
        'ro' => ['ro', 'rum', 'ron', 'romanian', 'română', 'romana'],
        'sv' => ['sv', 'swe', 'swedish', 'svenska'],
        'da' => ['da', 'dan', 'danish', 'dansk'],
        'no' => ['no', 'nor', 'nob', 'nno', 'nb', 'nn', 'norwegian', 'norsk', 'bokmål', 'bokmal'],
        'fi' => ['fi', 'fin', 'finnish', 'suomi'],
        'cs' => ['cs', 'cze', 'ces', 'czech', 'cesky', 'česky', 'čeština'],
        'hu' => ['hu', 'hun', 'hungarian', 'magyar'],
        'hr' => ['hr', 'hrv', 'croatian', 'hrvatski'],
        'uk' => ['uk', 'ukr', 'ukrainian', 'українська'],
        'id' => ['id', 'ind', 'indonesian', 'bahasa indonesia'],
        'ms' => ['ms', 'may', 'msa', 'zsm', 'malay', 'melayu', 'bahasa melayu'],
        'tl' => ['tl', 'fil', 'tgl', 'filipino', 'tagalog'],
        'th' => ['th', 'tha', 'thai', 'ไทย'],
        'vi' => ['vi', 'vie', 'vietnamese', 'tiếng việt', 'tieng viet'],
        'bg' => ['bg', 'bul', 'bulgarian', 'български'],
        'ca' => ['ca', 'cat', 'catalan', 'català', 'catala'],
        'et' => ['et', 'est', 'ekk', 'estonian', 'eesti'],
        'is' => ['is', 'ice', 'isl', 'icelandic', 'íslenska', 'islenska'],
        'lt' => ['lt', 'lit', 'lithuanian', 'lietuvių', 'lietuviu'],
        'lv' => ['lv', 'lav', 'lvs', 'latvian', 'latviešu', 'latviesu'],
        'mk' => ['mk', 'mac', 'mkd', 'macedonian', 'македонски'],
        'sk' => ['sk', 'slo', 'slk', 'slovak', 'slovenčina', 'slovencina'],
        'sl' => ['sl', 'slv', 'slovenian', 'slovenščina', 'slovenscina'],
        'sr' => ['sr', 'srp', 'scc', 'serbian', 'srpski'],
        'az' => ['az', 'aze', 'azerbaijani', 'azəri', 'azeri'],
        'sq' => ['sq', 'sqi', 'alb', 'albanian', 'shqip'],
        'bs' => ['bs', 'bos', 'bosnian', 'bosanski'],
        'eu' => ['eu', 'eus', 'baq', 'basque', 'euskara'],
        'gl' => ['gl', 'glg', 'galician', 'galego'],
        'ka' => ['ka', 'kat', 'geo', 'georgian', 'ქართული'],
        'mn' => ['mn', 'mon', 'khk', 'mongolian'],
        'kk' => ['kk', 'kaz', 'kazakh'],
        'uz' => ['uz', 'uzb', 'uzbek'],
        'hy' => ['hy', 'hye', 'arm', 'armenian'],
        'ne' => ['ne', 'nep', 'nepali'],
        'si' => ['si', 'sin', 'sinhala'],
        'my' => ['my', 'mya', 'bur', 'burmese'],
        'km' => ['km', 'khm', 'khmer'],
        'sw' => ['sw', 'swa', 'swahili'],
    ];

    /**
     * Modifiers that can follow a trailing language token before the file extension.
     *
     * @var list<string>
     */
    protected const TRAILING_MODIFIERS = [
        'forced', 'force', 'sdh', 'cc', 'hi', 'default', 'ai_ar', 'ai', 'translated', 'sub', 'subs',
    ];

    /**
     * Common 2-letter English words that match ISO-639-1 codes and must NEVER be inferred from titles.
     *
     * @var list<string>
     */
    protected const AMBIGUOUS_TWO_LETTER_CODES = [
        'as', 'at', 'be', 'by', 'de', 'do', 'et', 'he', 'hi', 'id', 'in', 'is', 'it',
        'la', 'me', 'my', 'no', 'of', 'on', 'or', 'pa', 'si', 'so', 'ta', 'te', 'to',
    ];

    /**
     * Reverse alias lookup table cached per PHP worker.
     *
     * @var array<string, string>|null
     */
    protected static ?array $reverseLookup = null;

    /**
     * Normalize any ISO-639-1, ISO-639-2/3, BCP-47 tag, or localized language name to ISO-639-1.
     */
    public static function normalize(string $code): string
    {
        $clean = mb_strtolower(trim($code), 'UTF-8');
        if ($clean === '' || $clean === 'und' || $clean === 'unknown' || $clean === 'undetermined') {
            return 'und';
        }

        $lookup = self::reverseLookup();
        if (isset($lookup[$clean])) {
            return $lookup[$clean];
        }

        // Handle BCP-47 region/script subtags (e.g. en-US -> en, zh-Hans-CN -> zh)
        $normalizedBcp = str_replace('_', '-', $clean);
        if (isset($lookup[$normalizedBcp])) {
            return $lookup[$normalizedBcp];
        }

        if (str_contains($normalizedBcp, '-')) {
            $primary = explode('-', $normalizedBcp)[0];
            if (isset($lookup[$primary])) {
                return $lookup[$primary];
            }
        }

        return 'und';
    }

    /**
     * Return full descriptor metadata for a language code or alias.
     *
     * @return array{code: string, name_en: string, name_ar: string, flag: string, ext: string}
     */
    public static function info(string $code): array
    {
        $normalized = self::normalize($code);

        return self::LANGUAGES[$normalized] ?? self::LANGUAGES['und'];
    }

    public static function nameEn(string $code): string
    {
        return self::info($code)['name_en'];
    }

    public static function nameAr(string $code): string
    {
        return self::info($code)['name_ar'];
    }

    public static function flag(string $code): string
    {
        return self::info($code)['flag'];
    }

    /**
     * @return array<string, array{code: string, name_en: string, name_ar: string, flag: string, ext: string}>
     */
    public static function all(): array
    {
        return self::LANGUAGES;
    }

    /**
     * Strict language extraction from a subtitle filename.
     * Checks ONLY trailing language suffix segments (e.g. `.en.sdh.srt`, `.pt-BR.forced.srt`, `2_English.srt`)
     * and stops immediately once non-modifier / non-language title words are reached.
     */
    public static function extractFromSubtitleFilename(string $filename): string
    {
        $base = pathinfo(basename($filename), PATHINFO_FILENAME);
        if ($base === '') {
            return 'und';
        }

        // Remove duplicate copy counter suffix such as " (1)" or " (2)"
        $base = preg_replace('/\s*\(\d+\)\s*$/', '', $base) ?? $base;
        $dotParts = array_values(array_filter(explode('.', trim($base)), static fn (string $p): bool => $p !== ''));

        // Case 1: Multi-segment dotted filename (e.g. "Reacher - S01E05 - No Apologies.ar.srt", "Film.en-US.forced.srt")
        if (count($dotParts) >= 2) {
            for ($i = count($dotParts) - 1; $i >= 1; $i--) {
                $seg = mb_strtolower(trim($dotParts[$i]), 'UTF-8');

                if ($seg === '' || ctype_digit($seg) || in_array($seg, self::TRAILING_MODIFIERS, true)) {
                    continue;
                }

                // Skip trailing release/source bracket tags such as ".[YTS].srt" or ".[SubScene].srt"
                if (str_starts_with($seg, '[') && str_ends_with($seg, ']')) {
                    $innerNorm = self::normalize(trim($seg, '[]'));
                    if ($innerNorm !== 'und') {
                        return $innerNorm;
                    }

                    continue;
                }

                // Trailing tag chunk may combine sub-tokens like "en-us" or "en_forced"
                $norm = self::normalize($seg);
                if ($norm !== 'und') {
                    return $norm;
                }

                // Handle underscore-joined tag+modifier in the trailing dot segment (e.g. "ai_ar" -> already modifier, or "en_sdh")
                if (str_contains($seg, '_')) {
                    $sub = array_values(array_filter(explode('_', $seg)));
                    for ($j = count($sub) - 1; $j >= 0; $j--) {
                        if (in_array($sub[$j], self::TRAILING_MODIFIERS, true) || ctype_digit($sub[$j])) {
                            continue;
                        }
                        $subNorm = self::normalize($sub[$j]);
                        if ($subNorm !== 'und') {
                            return $subNorm;
                        }
                        break;
                    }
                }

                // First non-modifier segment wasn't a language: stop before scanning title words!
                return 'und';
            }
        }

        // Case 2: Standalone / Subs-folder style filename without dot tag (e.g. "Arabic.srt", "2_English.srt", "Portuguese (Brazil).srt")
        $cleanStandalone = mb_strtolower(trim($base), 'UTF-8');
        // Strip leading numeric prefix ("2_English", "03 - Arabic")
        $cleanStandalone = preg_replace('/^\d+\s*[_\-\s]+/', '', $cleanStandalone) ?? $cleanStandalone;
        // Strip parenthesized regional qualifier only for matching while retaining qualifier tokens
        $parenReplaced = trim((string) preg_replace('/[\(\)\[\]_\-]+/', ' ', $cleanStandalone));
        $spaceTokens = array_values(array_filter(preg_split('/\s+/', $parenReplaced) ?: []));

        if ($spaceTokens === []) {
            return 'und';
        }

        // Strip trailing modifiers/digits from standalone token list
        while ($spaceTokens !== []) {
            $last = $spaceTokens[count($spaceTokens) - 1];
            if (ctype_digit($last) || in_array($last, self::TRAILING_MODIFIERS, true)) {
                array_pop($spaceTokens);

                continue;
            }
            break;
        }

        // Only match when the remaining standalone string is purely a language name (1-2 words, e.g. "english", "portuguese brazil")
        if (count($spaceTokens) >= 1 && count($spaceTokens) <= 2) {
            $candidatePhrase = implode(' ', $spaceTokens);
            $firstWord = $spaceTokens[0];

            // Reject 2-letter ambiguous standalone words like "No.srt" or "It.srt" unless exact ar/en inside numeric prefix
            if (strlen($candidatePhrase) === 2 && in_array($candidatePhrase, self::AMBIGUOUS_TWO_LETTER_CODES, true)) {
                return 'und';
            }

            $direct = self::normalize($candidatePhrase);
            if ($direct !== 'und') {
                return $direct;
            }

            if (count($spaceTokens) === 2 && strlen($firstWord) >= 4) {
                $firstNorm = self::normalize($firstWord);
                if ($firstNorm !== 'und') {
                    return $firstNorm;
                }
            }
        }

        // Also support explicit `_ar` / `_en` / `-ar` / `-en` / `-ara` / `_eng` at the very end after a separator when unambiguous
        if (preg_match('/(?:_|-)([a-z]{2,3})(?:_(?:forced|sdh|cc))?$/i', trim($base), $m)) {
            $suffix = mb_strtolower($m[1], 'UTF-8');
            if (! in_array($suffix, self::AMBIGUOUS_TWO_LETTER_CODES, true)) {
                $norm = self::normalize($suffix);
                if ($norm !== 'und') {
                    return $norm;
                }
            }
        }

        return 'und';
    }

    /**
     * Match a human-written container subtitle track title (e.g. "English SDH", "Norsk bokmål", "தமிழ்")
     * without triggering false positives on 2-letter English stopwords.
     */
    public static function matchTrackTitle(string $title): string
    {
        $trimmed = trim($title);
        if ($trimmed === '') {
            return 'und';
        }

        // Exact match on full title first (allows short exact codes like "en" or "ar")
        $direct = self::normalize($trimmed);
        if ($direct !== 'und') {
            return $direct;
        }

        // Unicode / non-Latin native script hints inside container titles
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $trimmed)) {
            return str_contains($trimmed, 'فار') ? 'fa' : 'ar';
        }
        if (preg_match('/[\x{0B80}-\x{0BFF}]/u', $trimmed)) {
            return 'ta';
        }
        if (preg_match('/[\x{0C00}-\x{0C7F}]/u', $trimmed)) {
            return 'te';
        }
        if (preg_match('/[\x{0C80}-\x{0CFF}]/u', $trimmed)) {
            return 'kn';
        }
        if (preg_match('/[\x{0D00}-\x{0D7F}]/u', $trimmed)) {
            return 'ml';
        }
        if (preg_match('/[\x{3040}-\x{30FF}]|日本語/u', $trimmed)) {
            return 'ja';
        }
        if (preg_match('/[\x{AC00}-\x{D7AF}]|한국어/u', $trimmed)) {
            return 'ko';
        }
        if (preg_match('/[\x{4E00}-\x{9FFF}]/u', $trimmed)) {
            return 'zh';
        }
        if (preg_match('/[\x{0E00}-\x{0E7F}]/u', $trimmed)) {
            return 'th';
        }
        if (preg_match('/[\x{0590}-\x{05FF}]/u', $trimmed)) {
            return 'he';
        }
        if (preg_match('/[\x{0370}-\x{03FF}]/u', $trimmed)) {
            return 'el';
        }
        if (preg_match('/[\x{0400}-\x{04FF}]/u', $trimmed)) {
            return str_contains(mb_strtolower($trimmed, 'UTF-8'), 'укр') ? 'uk' : 'ru';
        }

        // Token match on Latin track title words using full names & 3+ char codes only
        $clean = preg_replace('/[._\-\[\]\(\),:]+/', ' ', mb_strtolower($trimmed, 'UTF-8')) ?? '';
        $words = array_values(array_filter(preg_split('/\s+/', trim($clean)) ?: []));

        foreach ($words as $word) {
            if (mb_strlen($word, 'UTF-8') < 3) {
                continue;
            }
            $norm = self::normalize($word);
            if ($norm !== 'und') {
                return $norm;
            }
        }

        return 'und';
    }

    /**
     * Build reverse map from aliases -> canonical ISO-639-1 code.
     *
     * @return array<string, string>
     */
    protected static function reverseLookup(): array
    {
        if (self::$reverseLookup !== null) {
            return self::$reverseLookup;
        }

        $map = [];
        foreach (self::LANGUAGES as $code => $meta) {
            if ($code === 'und') {
                continue;
            }
            $map[$code] = $code;
            $map[mb_strtolower($meta['name_en'], 'UTF-8')] = $code;
        }

        foreach (self::ALIASES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $map[mb_strtolower($alias, 'UTF-8')] = $canonical;
            }
        }

        self::$reverseLookup = $map;

        return $map;
    }
}
