import { ref, computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { api, isHttpError } from '@/lib/http';
import {
    forMedia,
    shift as shiftSubtitleRoute,
    translateArabic,
} from '@/routes/api/subtitles';
import { sanitizeCueLine } from '@/lib/player/subtitleText';

export interface SubtitleItem {
    id: number | string;
    language: string;
    language_name: string;
    format: string;
    is_embedded?: boolean;
    file_path?: string;
    is_default?: boolean | number;
    source_type?: 'external' | 'ai_translated' | 'embedded';
    url?: string;
}

export interface CueItem {
    start: number;
    end: number;
    text: string;
}

export interface UseCinemaSubtitlesOptions {
    onToast?: (message: string) => void;
    /**
     * Styled (ASS/SSA) script for the selected track, or null to stop styled rendering.
     * Resolves true when the script is being rendered; false falls back to plain text.
     */
    onAssScript?: (script: string | null) => Promise<boolean> | boolean;
}

const STYLED_FORMATS = ['ass', 'ssa'];

/** Override tags the plain overlay cannot show: positioning, karaoke, motion and drawing. */
const RICH_ASS_TAGS =
    /\{[^}]*\\(pos|move|an\d|a\d|k|kf|ko|fad|fade|clip|iclip|org|t\(|frz?|fr[xy]|p\d)/i;

/**
 * True when an ASS script carries real styling (several styles, or positioned/karaoke/animated
 * lines in at least 5% of the dialogue). Everything else, including tracks with only a stray
 * coloured line, uses the regular overlay so it looks like SRT and follows the user's settings.
 */
export function hasRichAssStyling(script: string): boolean {
    const lines = script.split('\n');
    if (lines.filter((line) => line.startsWith('Style:')).length > 1) {
        return true;
    }

    const dialogue = lines.filter((line) => line.startsWith('Dialogue:'));
    const rich = dialogue.filter((line) => RICH_ASS_TAGS.test(line)).length;

    return dialogue.length > 0 && rich / dialogue.length >= 0.05;
}

interface SubtitlesForMediaResponse {
    subtitles?: SubtitleItem[];
}

interface TranslateArabicResponse {
    status?: string;
    message?: string;
    subtitle?: SubtitleItem;
}

type SubtitleFontSize = 'sm' | 'md' | 'lg' | 'xl';
type SubtitleFont = 'cairo' | 'jakarta' | 'system';

export function useCinemaSubtitles(options?: UseCinemaSubtitlesOptions) {
    const { t } = useI18n();
    const availableSubtitles = ref<SubtitleItem[]>([]);
    const selectedSubtitleId = ref<number | string>('off');
    const subtitleDelay = ref<number>(0);
    const parsedCues = ref<CueItem[]>([]);
    const activeCueText = ref<string>('');
    const isFetchingSubtitle = ref<boolean>(false);
    const isTranslatingSubtitle = ref<boolean>(false);
    const isSavingSubtitleDelay = ref<boolean>(false);
    let lastKnownTime = 0;

    const subtitleFontSize = ref<SubtitleFontSize>(
        (localStorage.getItem('cinema_subtitle_size') as SubtitleFontSize) ||
            'md',
    );
    const subtitleFont = ref<SubtitleFont>(
        (localStorage.getItem('cinema_subtitle_font') as SubtitleFont) ||
            'cairo',
    );

    const subtitleFontFamily = computed(() => {
        switch (subtitleFont.value) {
            case 'cairo':
                return "'Cairo', system-ui, sans-serif";
            case 'jakarta':
                return "'Plus Jakarta Sans', system-ui, sans-serif";
            case 'system':
            default:
                return "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
        }
    });

    const setSubtitleFont = (fontKey: 'cairo' | 'jakarta' | 'system') => {
        subtitleFont.value = fontKey;
        try {
            localStorage.setItem('cinema_subtitle_font', fontKey);
        } catch {}
    };

    const setSubtitleFontSize = (sizeKey: 'sm' | 'md' | 'lg' | 'xl') => {
        subtitleFontSize.value = sizeKey;
        try {
            localStorage.setItem('cinema_subtitle_size', sizeKey);
        } catch {}
    };

    const parseTimestampToSeconds = (ts: string): number => {
        const parts = ts.trim().replace(',', '.').split(':');
        if (parts.length === 3) {
            return (
                parseFloat(parts[0]) * 3600 +
                parseFloat(parts[1]) * 60 +
                parseFloat(parts[2])
            );
        } else if (parts.length === 2) {
            return parseFloat(parts[0]) * 60 + parseFloat(parts[1]);
        }
        return 0;
    };

    const parseWebVTTContent = (content: string): CueItem[] => {
        const lines = content
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .split('\n');
        const cues: CueItem[] = [];
        let currentStart = -1;
        let currentEnd = -1;
        let currentTextLines: string[] = [];

        const timeRegex =
            /((?:\d{1,2}:)?\d{2}:\d{2}[.,]\d{2,3})\s*-->\s*((?:\d{1,2}:)?\d{2}:\d{2}[.,]\d{2,3})/;

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i].trim();
            if (!line || line.startsWith('WEBVTT') || line.startsWith('NOTE')) {
                if (currentStart >= 0 && currentTextLines.length > 0) {
                    cues.push({
                        start: currentStart,
                        end: currentEnd,
                        text: currentTextLines.join('<br>'),
                    });
                    currentStart = -1;
                    currentEnd = -1;
                    currentTextLines = [];
                }
                continue;
            }

            const timeMatch = line.match(timeRegex);
            if (timeMatch) {
                if (currentStart >= 0 && currentTextLines.length > 0) {
                    cues.push({
                        start: currentStart,
                        end: currentEnd,
                        text: currentTextLines.join('<br>'),
                    });
                    currentTextLines = [];
                }
                currentStart = parseTimestampToSeconds(timeMatch[1]);
                currentEnd = parseTimestampToSeconds(timeMatch[2]);
            } else if (currentStart >= 0 && !line.match(/^\d+$/)) {
                currentTextLines.push(sanitizeCueLine(line));
            }
        }

        if (currentStart >= 0 && currentTextLines.length > 0) {
            cues.push({
                start: currentStart,
                end: currentEnd,
                text: currentTextLines.join('<br>'),
            });
        }

        return cues;
    };

    const updateActiveCue = (timeSec: number) => {
        lastKnownTime = timeSec;
        if (selectedSubtitleId.value === 'off' || !parsedCues.value.length) {
            activeCueText.value = '';
            return;
        }

        // Subtitle delay is applied to the time search
        const adjustedTime = timeSec + subtitleDelay.value;
        const active = parsedCues.value.find(
            (c) => adjustedTime >= c.start && adjustedTime <= c.end,
        );
        activeCueText.value = active ? active.text : '';
    };

    const loadSubtitleTrack = async (
        subId: number | string,
        isManualSelection: boolean = true,
    ) => {
        if (subId === 'off') {
            selectedSubtitleId.value = 'off';
            parsedCues.value = [];
            activeCueText.value = '';
            void options?.onAssScript?.(null);
            if (isManualSelection) {
                try {
                    localStorage.setItem('cinema_subtitle_pref', 'off');
                } catch {}
            }
            return;
        }

        selectedSubtitleId.value = subId;
        isFetchingSubtitle.value = true;
        try {
            // Styled tracks keep their colours, fonts and positions when the renderer can run.
            const track = availableSubtitles.value.find(
                (s) => String(s.id) === String(subId),
            );
            if (
                options?.onAssScript &&
                STYLED_FORMATS.includes(String(track?.format).toLowerCase())
            ) {
                const assRes = await fetch(`/stream/subtitles/${subId}/ass`, {
                    cache: 'no-cache',
                });
                const script = assRes.ok ? await assRes.text() : '';
                if (
                    hasRichAssStyling(script) &&
                    (await options.onAssScript(script))
                ) {
                    parsedCues.value = [];
                    activeCueText.value = '';
                    if (isManualSelection) {
                        try {
                            localStorage.setItem(
                                'cinema_subtitle_pref',
                                'auto',
                            );
                        } catch {}
                    }
                    return;
                }
            }
            void options?.onAssScript?.(null);

            const res = await fetch(`/stream/subtitles/${subId}`);
            const content = await res.text();
            parsedCues.value = parseWebVTTContent(content);
            updateActiveCue(lastKnownTime);
            // Clear explicit 'off' preference only on manual selection; never pollute with English fallback
            if (isManualSelection) {
                try {
                    localStorage.setItem('cinema_subtitle_pref', 'auto');
                } catch {}
            }
        } catch (e) {
            console.error('Failed to load subtitle track:', e);
        } finally {
            isFetchingSubtitle.value = false;
        }
    };

    const adjustSubtitleDelay = (delta: number) => {
        subtitleDelay.value = parseFloat(
            (subtitleDelay.value + delta).toFixed(2),
        );
        updateActiveCue(lastKnownTime);
    };

    const resetSubtitleDelay = () => {
        subtitleDelay.value = 0;
        updateActiveCue(lastKnownTime);
    };

    const isArabicSubtitle = (s: SubtitleItem): boolean => {
        const lang = (s.language || '').toLowerCase().trim();
        const langName = (s.language_name || '').toLowerCase();
        return (
            lang === 'ar' ||
            lang === 'ara' ||
            lang === 'arabic' ||
            langName.includes('arab') ||
            langName.includes('عرب')
        );
    };

    const isEnglishSubtitle = (s: SubtitleItem): boolean => {
        const lang = (s.language || '').toLowerCase().trim();
        const langName = (s.language_name || '').toLowerCase();
        return (
            lang === 'en' ||
            lang === 'eng' ||
            lang === 'english' ||
            langName.includes('eng')
        );
    };

    const findBestSubtitle = (tracks: SubtitleItem[]): SubtitleItem | null => {
        if (!tracks || tracks.length === 0) return null;

        let savedPref: string | null = null;
        try {
            savedPref = localStorage.getItem('cinema_subtitle_pref');
        } catch {}

        // Only stay silent if the user explicitly turned subtitles Off
        if (savedPref === 'off') {
            return null;
        }

        // 1. Strict Arabic priority (prefer external/downloaded or AI-translated Arabic first)
        const arabicExternal = tracks.find(
            (s) => isArabicSubtitle(s) && !s.is_embedded,
        );
        if (arabicExternal) return arabicExternal;

        const arabicTrack = tracks.find((s) => isArabicSubtitle(s));
        if (arabicTrack) return arabicTrack;

        // 2. English fallback priority when Arabic is unavailable
        const englishExternal = tracks.find(
            (s) => isEnglishSubtitle(s) && !s.is_embedded,
        );
        if (englishExternal) return englishExternal;

        const englishTrack = tracks.find((s) => isEnglishSubtitle(s));
        if (englishTrack) return englishTrack;

        // 3. Default flag or first track
        const defaultTrack = tracks.find((s) => s.is_default);
        if (defaultTrack) return defaultTrack;

        return tracks[0];
    };

    const autoSelectAndLoadSubtitle = async (tracks: SubtitleItem[]) => {
        const best = findBestSubtitle(tracks);
        if (best) {
            await loadSubtitleTrack(best.id, false);
        } else {
            selectedSubtitleId.value = 'off';
            parsedCues.value = [];
            activeCueText.value = '';
        }
    };

    const fetchSubtitlesForMedia = async (
        type: 'movie' | 'episode',
        id: number | string,
        forceSelectId?: number | string,
    ) => {
        try {
            const data = await api.get<SubtitlesForMediaResponse>(
                forMedia({ query: { type, id } }),
            );
            if (data.subtitles && Array.isArray(data.subtitles)) {
                availableSubtitles.value = data.subtitles;

                // Auto-select newly downloaded or translated subtitle immediately
                if (
                    forceSelectId !== undefined &&
                    forceSelectId !== null &&
                    forceSelectId !== ''
                ) {
                    const matched = data.subtitles.find(
                        (s: SubtitleItem) =>
                            String(s.id) === String(forceSelectId),
                    );
                    await loadSubtitleTrack(
                        matched ? matched.id : forceSelectId,
                        true,
                    );
                    return;
                }

                if (selectedSubtitleId.value !== 'off') {
                    const stillExists = data.subtitles.some(
                        (s: SubtitleItem) =>
                            String(s.id) === String(selectedSubtitleId.value),
                    );
                    if (!stillExists) {
                        await autoSelectAndLoadSubtitle(data.subtitles);
                    }
                } else {
                    let savedPref: string | null = null;
                    try {
                        savedPref = localStorage.getItem(
                            'cinema_subtitle_pref',
                        );
                    } catch {}
                    if (savedPref !== 'off') {
                        await autoSelectAndLoadSubtitle(data.subtitles);
                    }
                }
            }
        } catch (e) {
            console.warn('Failed to fetch subtitles:', e);
        }
    };

    const translateSubtitleToArabic = async (
        mediaItem: { id?: number; watchable_id?: number } | null,
        isEpisode: boolean,
        sourceSubId?: number | string,
    ): Promise<boolean> => {
        if (!mediaItem || isTranslatingSubtitle.value) return false;

        isTranslatingSubtitle.value = true;
        const mediaId = mediaItem?.watchable_id || mediaItem?.id;
        const mediaType = isEpisode ? 'episode' : 'movie';

        if (options?.onToast) {
            options.onToast(t('player.subtitle_translating_arabic'));
        }

        try {
            const payload: Record<string, string | number | undefined> = {
                media_id: mediaId,
                media_type: mediaType,
            };
            if (sourceSubId && sourceSubId !== 'off') {
                payload.subtitle_id = sourceSubId;
            }

            const data = await api.post<TranslateArabicResponse>(
                translateArabic(),
                payload,
            );
            if (data.status === 'error') {
                throw new Error(
                    data.message || t('player.arabic_translation_failed'),
                );
            }

            if (data.subtitle) {
                const newSub = data.subtitle;
                const existingIdx = availableSubtitles.value.findIndex(
                    (s) => String(s.id) === String(newSub.id),
                );
                if (existingIdx >= 0) {
                    availableSubtitles.value[existingIdx] = newSub;
                } else {
                    availableSubtitles.value.push(newSub);
                }

                // Immediately activate the newly translated Arabic track
                await loadSubtitleTrack(newSub.id);

                if (options?.onToast) {
                    options.onToast(t('player.arabic_subtitle_generated'));
                }
                return true;
            }
            return false;
        } catch (e) {
            const errMsg =
                (isHttpError(e) && e.data?.message) ||
                (e instanceof Error && e.message) ||
                t('player.arabic_translation_failed');
            if (options?.onToast) {
                options.onToast(errMsg);
            }
            return false;
        } finally {
            isTranslatingSubtitle.value = false;
        }
    };

    const saveSubtitleDelayToFile = async (): Promise<boolean> => {
        if (
            selectedSubtitleId.value === 'off' ||
            subtitleDelay.value === 0 ||
            isSavingSubtitleDelay.value
        ) {
            return false;
        }

        const sub = availableSubtitles.value.find(
            (s) => String(s.id) === String(selectedSubtitleId.value),
        );
        if (
            !sub ||
            sub.is_embedded ||
            sub.source_type === 'embedded' ||
            !Number.isFinite(Number(sub.id))
        ) {
            return false;
        }

        isSavingSubtitleDelay.value = true;
        try {
            await api.post(shiftSubtitleRoute(Number(sub.id)), {
                offset_seconds: subtitleDelay.value,
            });
            subtitleDelay.value = 0;
            await loadSubtitleTrack(sub.id, false);
            options?.onToast?.(t('player.delay_saved_to_file'));

            return true;
        } catch (e) {
            const msg =
                (isHttpError(e) && e.data?.message) ||
                t('player.delay_save_failed');
            options?.onToast?.(msg);

            return false;
        } finally {
            isSavingSubtitleDelay.value = false;
        }
    };

    return {
        availableSubtitles,
        selectedSubtitleId,
        subtitleDelay,
        parsedCues,
        activeCueText,
        isFetchingSubtitle,
        isTranslatingSubtitle,
        isSavingSubtitleDelay,
        subtitleFontSize,
        subtitleFont,
        subtitleFontFamily,
        setSubtitleFont,
        setSubtitleFontSize,
        loadSubtitleTrack,
        updateActiveCue,
        adjustSubtitleDelay,
        resetSubtitleDelay,
        autoSelectAndLoadSubtitle,
        fetchSubtitlesForMedia,
        translateSubtitleToArabic,
        saveSubtitleDelayToFile,
    };
}
