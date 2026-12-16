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
    is_bitmap?: boolean;
    is_cached?: boolean;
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
    getCurrentTime?: () => number;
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
    let activeController: AbortController | null = null;
    let loadGeneration = 0;
    let partialUpgradeTimer: ReturnType<typeof setTimeout> | undefined;
    let seekWindowDebounceTimer: ReturnType<typeof setTimeout> | undefined;
    let partialState: {
        subId: number | string;
        start: number;
        end: number;
    } | null = null;

    const clearAsyncTimers = (): void => {
        if (partialUpgradeTimer) {
            clearTimeout(partialUpgradeTimer);
            partialUpgradeTimer = undefined;
        }
        if (seekWindowDebounceTimer) {
            clearTimeout(seekWindowDebounceTimer);
            seekWindowDebounceTimer = undefined;
        }
    };

    const cleanup = (): void => {
        loadGeneration++;
        activeController?.abort();
        activeController = null;
        partialState = null;
        clearAsyncTimers();
    };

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
        const activeCues = parsedCues.value.filter(
            (c) => adjustedTime >= c.start && adjustedTime <= c.end,
        );
        activeCueText.value = activeCues
            .map((c) => c.text)
            .filter(Boolean)
            .join('<br>');

        // If viewing a temporary windowed slice before full background extraction completes,
        // automatically fetch a centered window when the user seeks outside the buffered range.
        if (
            partialState &&
            String(partialState.subId) === String(selectedSubtitleId.value) &&
            (timeSec < partialState.start + 2 ||
                timeSec > partialState.end - 15)
        ) {
            const targetSubId = partialState.subId;
            if (!seekWindowDebounceTimer) {
                seekWindowDebounceTimer = setTimeout(() => {
                    seekWindowDebounceTimer = undefined;
                    if (
                        String(selectedSubtitleId.value) === String(targetSubId)
                    ) {
                        void loadSubtitleTrack(targetSubId, false, {
                            silent: true,
                            atSeconds: lastKnownTime,
                        });
                    }
                }, 350);
            }
        }
    };

    const schedulePartialUpgradePoll = (
        subId: number | string,
        gen: number,
        attempt: number = 0,
    ): void => {
        if (
            attempt >= 30 ||
            gen !== loadGeneration ||
            String(selectedSubtitleId.value) !== String(subId)
        ) {
            return;
        }

        partialUpgradeTimer = setTimeout(async () => {
            if (
                gen !== loadGeneration ||
                String(selectedSubtitleId.value) !== String(subId)
            ) {
                return;
            }

            try {
                const res = await fetch(
                    `/stream/subtitles/${subId}?only_if_cached=1`,
                    { signal: activeController?.signal },
                );
                if (
                    gen !== loadGeneration ||
                    String(selectedSubtitleId.value) !== String(subId)
                ) {
                    return;
                }

                if (
                    res.status === 200 &&
                    res.headers.get('X-Subtitle-Partial') === '0'
                ) {
                    const content = await res.text();
                    if (gen !== loadGeneration) {
                        return;
                    }
                    parsedCues.value = parseWebVTTContent(content);
                    partialState = null;
                    const track = availableSubtitles.value.find(
                        (s) => String(s.id) === String(subId),
                    );
                    if (track) {
                        track.is_cached = true;
                    }
                    updateActiveCue(
                        options?.getCurrentTime?.() ?? lastKnownTime,
                    );
                    return;
                }
            } catch (e) {
                if ((e as { name?: string })?.name === 'AbortError') {
                    return;
                }
            }

            schedulePartialUpgradePoll(subId, gen, attempt + 1);
        }, 4000);
    };

    const loadSubtitleTrack = async (
        subId: number | string,
        isManualSelection: boolean = true,
        loadOpts?: { silent?: boolean; atSeconds?: number },
    ) => {
        const silent = Boolean(loadOpts?.silent);
        const gen = ++loadGeneration;
        activeController?.abort();
        activeController = null;
        clearAsyncTimers();

        if (subId === 'off') {
            selectedSubtitleId.value = 'off';
            parsedCues.value = [];
            activeCueText.value = '';
            partialState = null;
            void options?.onAssScript?.(null);
            if (isManualSelection) {
                try {
                    localStorage.setItem('cinema_subtitle_pref', 'off');
                } catch {}
            }
            return;
        }

        const track = availableSubtitles.value.find(
            (s) => String(s.id) === String(subId),
        );

        if (track?.is_bitmap) {
            parsedCues.value = [];
            activeCueText.value = '';
            partialState = null;
            void options?.onAssScript?.(null);
            if (!silent) {
                options?.onToast?.(t('player.subtitle_bitmap_unsupported'));
            }
            return;
        }

        const controller = new AbortController();
        activeController = controller;

        selectedSubtitleId.value = subId;
        if (!silent) {
            isFetchingSubtitle.value = true;
        }

        try {
            // Styled tracks keep their colours, fonts and positions when the renderer can run.
            if (
                options?.onAssScript &&
                STYLED_FORMATS.includes(String(track?.format).toLowerCase())
            ) {
                const assRes = await fetch(`/stream/subtitles/${subId}/ass`, {
                    cache: 'no-cache',
                    signal: controller.signal,
                });
                if (gen !== loadGeneration || controller.signal.aborted) {
                    return;
                }
                const script = assRes.ok ? await assRes.text() : '';
                if (
                    hasRichAssStyling(script) &&
                    (await options.onAssScript(script))
                ) {
                    if (gen !== loadGeneration) {
                        return;
                    }
                    parsedCues.value = [];
                    activeCueText.value = '';
                    partialState = null;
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

            const useWindow = Boolean(track?.is_embedded && !track?.is_cached);
            const atSeconds =
                loadOpts?.atSeconds ??
                options?.getCurrentTime?.() ??
                lastKnownTime;
            const url = useWindow
                ? `/stream/subtitles/${subId}?window=1&at=${Math.max(0, Math.floor(atSeconds))}`
                : `/stream/subtitles/${subId}`;

            const res = await fetch(url, { signal: controller.signal });
            if (gen !== loadGeneration || controller.signal.aborted) {
                return;
            }

            if (!res.ok) {
                const reason = res.headers.get('X-Subtitle-Reason');
                parsedCues.value = [];
                activeCueText.value = '';
                partialState = null;
                if (!silent) {
                    options?.onToast?.(
                        reason === 'bitmap_unsupported'
                            ? t('player.subtitle_bitmap_unsupported')
                            : t('player.subtitle_load_failed'),
                    );
                }
                return;
            }

            const content = await res.text();
            if (gen !== loadGeneration || controller.signal.aborted) {
                return;
            }

            parsedCues.value = parseWebVTTContent(content);
            updateActiveCue(options?.getCurrentTime?.() ?? lastKnownTime);

            if (res.headers.get('X-Subtitle-Partial') === '1') {
                partialState = {
                    subId,
                    start: Number(
                        res.headers.get('X-Subtitle-Window-Start') ?? 0,
                    ),
                    end: Number(
                        res.headers.get('X-Subtitle-Window-End') ?? 420,
                    ),
                };
                schedulePartialUpgradePoll(subId, gen);
            } else {
                partialState = null;
                if (track) {
                    track.is_cached = true;
                }
            }

            // Clear explicit 'off' preference only on manual selection; never pollute with English fallback
            if (isManualSelection) {
                try {
                    localStorage.setItem('cinema_subtitle_pref', 'auto');
                } catch {}
            }
        } catch (e) {
            if ((e as { name?: string })?.name === 'AbortError') {
                return;
            }
            console.error('Failed to load subtitle track:', e);
            if (!silent) {
                options?.onToast?.(t('player.subtitle_load_failed'));
            }
        } finally {
            if (gen === loadGeneration) {
                isFetchingSubtitle.value = false;
            }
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

        const playableTracks = tracks.filter((s) => !s.is_bitmap);
        if (playableTracks.length === 0) {
            return null;
        }

        // 1. Strict Arabic priority (prefer external/downloaded or AI-translated Arabic first)
        const arabicExternal = playableTracks.find(
            (s) => isArabicSubtitle(s) && !s.is_embedded,
        );
        if (arabicExternal) return arabicExternal;

        const arabicTrack = playableTracks.find((s) => isArabicSubtitle(s));
        if (arabicTrack) return arabicTrack;

        // 2. English fallback priority when Arabic is unavailable
        const englishExternal = playableTracks.find(
            (s) => isEnglishSubtitle(s) && !s.is_embedded,
        );
        if (englishExternal) return englishExternal;

        const englishTrack = playableTracks.find((s) => isEnglishSubtitle(s));
        if (englishTrack) return englishTrack;

        // 3. Default flag or first playable track
        const defaultTrack = playableTracks.find((s) => s.is_default);
        if (defaultTrack) return defaultTrack;

        return playableTracks[0];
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
        cleanup,
    };
}
