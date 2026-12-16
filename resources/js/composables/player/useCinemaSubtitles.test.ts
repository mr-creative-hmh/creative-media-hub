import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { i18nMock } = vi.hoisted(() => ({
    i18nMock: {
        t: (key: string) => key,
    },
}));

vi.mock('@/i18n/useI18n', () => ({
    useI18n: () => i18nMock,
}));

vi.mock('@/routes/api/subtitles', () => ({
    forMedia: vi.fn(),
    shift: vi.fn(),
    translateArabic: vi.fn(),
}));

import { useCinemaSubtitles, type SubtitleItem } from './useCinemaSubtitles';

const makeResponse = (
    body: string,
    init: { status?: number; headers?: Record<string, string> } = {},
) => {
    const status = init.status ?? 200;
    const headersMap = new Map(
        Object.entries(init.headers ?? {}).map(([k, v]) => [
            k.toLowerCase(),
            v,
        ]),
    );

    return {
        ok: status >= 200 && status < 300,
        status,
        headers: {
            get: (name: string) => headersMap.get(name.toLowerCase()) ?? null,
        },
        text: async () => body,
    } as unknown as Response;
};

describe('useCinemaSubtitles', () => {
    beforeEach(() => {
        const store = new Map<string, string>();
        vi.stubGlobal('localStorage', {
            getItem: (key: string) => store.get(key) ?? null,
            setItem: (key: string, val: string) => store.set(key, String(val)),
            removeItem: (key: string) => store.delete(key),
            clear: () => store.clear(),
        });
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.clearAllMocks();
    });

    it('surfaces an error toast instead of silently parsing an HTTP 500 HTML page', async () => {
        const onToast = vi.fn();
        vi.stubGlobal(
            'fetch',
            vi
                .fn()
                .mockResolvedValue(
                    makeResponse('<html>500 Timeout</html>', { status: 500 }),
                ),
        );

        const subs = useCinemaSubtitles({ onToast });
        subs.availableSubtitles.value = [
            {
                id: 65982,
                language: 'ar',
                language_name: 'Arabic',
                format: 'subrip',
                is_embedded: true,
                is_cached: false,
            },
        ];

        await subs.loadSubtitleTrack(65982, true);

        expect(subs.parsedCues.value).toHaveLength(0);
        expect(subs.activeCueText.value).toBe('');
        expect(onToast).toHaveBeenCalledWith('player.subtitle_load_failed');
        subs.cleanup();
    });

    it('skips bitmap tracks during auto-selection and notifies when clicked manually', async () => {
        const onToast = vi.fn();
        const fetchMock = vi
            .fn()
            .mockResolvedValue(
                makeResponse(
                    'WEBVTT\n\n00:00:05.000 --> 00:00:10.000\nEnglish line\n',
                ),
            );
        vi.stubGlobal('fetch', fetchMock);

        const subs = useCinemaSubtitles({ onToast });
        const tracks: SubtitleItem[] = [
            {
                id: 1,
                language: 'ar',
                language_name: 'Arabic PGS',
                format: 'hdmv_pgs_subtitle',
                is_embedded: true,
                is_bitmap: true,
            },
            {
                id: 2,
                language: 'en',
                language_name: 'English',
                format: 'subrip',
                is_embedded: true,
                is_cached: true,
            },
        ];
        subs.availableSubtitles.value = tracks;

        await subs.autoSelectAndLoadSubtitle(tracks);
        expect(subs.selectedSubtitleId.value).toBe(2);

        await subs.loadSubtitleTrack(1, true);
        expect(onToast).toHaveBeenCalledWith(
            'player.subtitle_bitmap_unsupported',
        );
        expect(fetchMock).toHaveBeenCalledTimes(1);
        subs.cleanup();
    });

    it('aborts in-flight subtitle requests when the user switches tracks quickly', async () => {
        const signals: AbortSignal[] = [];
        let resolveSecond: ((res: Response) => void) | undefined;

        vi.stubGlobal(
            'fetch',
            vi.fn((_url: string, init?: RequestInit) => {
                if (init?.signal) {
                    signals.push(init.signal);
                }
                if (signals.length === 1) {
                    return new Promise<Response>(() => {});
                }
                return new Promise<Response>((resolve) => {
                    resolveSecond = resolve;
                });
            }),
        );

        const subs = useCinemaSubtitles();
        subs.availableSubtitles.value = [
            {
                id: 10,
                language: 'en',
                language_name: 'English',
                format: 'subrip',
                is_embedded: true,
                is_cached: true,
            },
            {
                id: 11,
                language: 'ar',
                language_name: 'Arabic',
                format: 'subrip',
                is_embedded: true,
                is_cached: true,
            },
        ];

        const p1 = subs.loadSubtitleTrack(10, true);
        const p2 = subs.loadSubtitleTrack(11, true);

        expect(signals[0]?.aborted).toBe(true);
        expect(signals[1]?.aborted).toBe(false);

        resolveSecond?.(
            makeResponse('WEBVTT\n\n00:00:01.000 --> 00:00:04.000\nمرحبا\n'),
        );
        await p2;
        void p1;

        expect(subs.selectedSubtitleId.value).toBe(11);
        expect(subs.parsedCues.value).toHaveLength(1);
        expect(subs.parsedCues.value[0].text).toBe('مرحبا');
        subs.cleanup();
    });

    it('loads partial window first for uncached embedded subtitles then upgrades to full cached track', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce(
                makeResponse(
                    'WEBVTT\n\n00:00:19.000 --> 00:00:22.000\nالترجمة الأولية\n',
                    {
                        headers: {
                            'X-Subtitle-Partial': '1',
                            'X-Subtitle-Cached': '0',
                            'X-Subtitle-Window-Start': '0',
                            'X-Subtitle-Window-End': '420',
                        },
                    },
                ),
            )
            .mockResolvedValueOnce(
                makeResponse(
                    'WEBVTT\n\n00:00:19.000 --> 00:00:22.000\nالترجمة الأولية\n\n00:45:00.000 --> 00:45:04.000\nنهاية الفيلم\n',
                    {
                        headers: {
                            'X-Subtitle-Partial': '0',
                            'X-Subtitle-Cached': '1',
                        },
                    },
                ),
            );
        vi.stubGlobal('fetch', fetchMock);

        const subs = useCinemaSubtitles({ getCurrentTime: () => 20 });
        subs.availableSubtitles.value = [
            {
                id: 65982,
                language: 'ar',
                language_name: 'Arabic',
                format: 'subrip',
                is_embedded: true,
                is_cached: false,
            },
        ];

        await subs.loadSubtitleTrack(65982, true);
        expect(fetchMock).toHaveBeenCalledWith(
            '/stream/subtitles/65982?window=1&at=20',
            expect.objectContaining({ signal: expect.any(AbortSignal) }),
        );
        expect(subs.parsedCues.value).toHaveLength(1);
        expect(subs.activeCueText.value).toBe('الترجمة الأولية');

        await vi.advanceTimersByTimeAsync(4000);

        expect(fetchMock).toHaveBeenCalledWith(
            '/stream/subtitles/65982?only_if_cached=1',
            expect.objectContaining({ signal: expect.any(AbortSignal) }),
        );
        expect(subs.parsedCues.value).toHaveLength(2);
        expect(subs.availableSubtitles.value[0].is_cached).toBe(true);
        subs.cleanup();
    });

    it('renders overlapping subtitle cues simultaneously separated by a line break', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn()
                .mockResolvedValue(
                    makeResponse(
                        [
                            'WEBVTT',
                            '',
                            '00:00:10.000 --> 00:00:15.000',
                            '[Sign: New York]',
                            '',
                            '00:00:11.000 --> 00:00:14.000',
                            'Hello officer.',
                            '',
                        ].join('\n'),
                    ),
                ),
        );

        const subs = useCinemaSubtitles();
        subs.availableSubtitles.value = [
            {
                id: 5,
                language: 'en',
                language_name: 'English',
                format: 'srt',
                is_embedded: false,
            },
        ];

        await subs.loadSubtitleTrack(5, true);
        subs.updateActiveCue(12);

        expect(subs.activeCueText.value).toBe(
            '[Sign: New York]<br>Hello officer.',
        );
        subs.cleanup();
    });
});
