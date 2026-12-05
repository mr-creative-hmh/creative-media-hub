import { ref, computed, nextTick, type Ref } from 'vue';
import { canSeekInElement } from '@/lib/player/elementSeek';
import { createRelativeSeekQueue } from '@/lib/player/relativeSeekQueue';
import { MseBackendClient } from '@/lib/player/webEngine/mseBackendClient';
import {
    getBrowserCodecCapabilities,
    hevcSupportFor,
    selectOptimalEngineMode,
} from '@/lib/player/codecCapabilities';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';
import { seekKeyframe } from '@/routes/api/media';
import { progress as playbackProgress } from '@/routes/api/playback';
import {
    episode as directEpisodeStream,
    movie as directMovieStream,
} from '@/routes/stream';
import {
    episode as mseEpisodeStream,
    movie as mseMovieStream,
} from '@/routes/stream/mse';
import {
    episode as remuxEpisodeStream,
    movie as remuxMovieStream,
} from '@/routes/stream/remux';

export interface UseCinemaPlaybackOptions {
    item: Ref<any>;
    initialProgress?: number;
    playlist?: Ref<any[]>;
    videoRef?: Ref<HTMLVideoElement | null>;
    playerContainerRef?: Ref<HTMLDivElement | null>;
    onTimeUpdateCallback?: (currentTime: number) => void;
    onItemChange?: (item: any) => void;
    onToast?: (message: string) => void;
    t?: (key: string, params?: Record<string, string | number>) => string;
}

export function useCinemaPlayback(options: UseCinemaPlaybackOptions) {
    const { t } = useI18n();
    const activeItem = ref<any>(options.item.value);
    const videoRef = options.videoRef || ref<HTMLVideoElement | null>(null);
    const playerContainerRef =
        options.playerContainerRef || ref<HTMLDivElement | null>(null);

    const isPlaying = ref(false);
    const isMuted = ref(false);
    const volume = ref(1.0);

    const pendingInitialSeek = ref<number>(
        Number(options.initialProgress) ||
            Number(options.item.value?.progress_seconds) ||
            Number(options.item.value?.initial_progress) ||
            0,
    );
    const currentTime = ref(
        pendingInitialSeek.value > 0 ? pendingInitialSeek.value : 0,
    );

    const hasExactDuration = Number(options.item.value?.duration_seconds) > 0;
    const initialDuration = hasExactDuration
        ? Number(options.item.value?.duration_seconds)
        : Number(options.item.value?.runtime_minutes)
          ? Number(options.item.value.runtime_minutes) * 60
          : 0;
    const duration = ref(initialDuration > 0 ? initialDuration : 0);
    const isDurationLocked = ref(hasExactDuration);

    const bufferedPercent = ref(0);
    const isFullscreen = ref(false);
    const isControlsVisible = ref(true);
    const isBuffering = ref(false);
    const liveResolution = ref<string>('');

    const isEpisode = computed(() => {
        return !!(
            activeItem.value?.series_id ||
            activeItem.value?.season_id ||
            activeItem.value?.episode_number !== undefined ||
            activeItem.value?.type === 'episode'
        );
    });

    const itemKey = computed(() => {
        if (!activeItem.value) return 'unknown';
        const type = isEpisode.value ? 'ep' : 'mv';
        const targetId = activeItem.value?.watchable_id || activeItem.value?.id;
        return `${type}_${targetId}`;
    });

    const manualEngineOverride = ref(false);

    const selectOptimalEngine = (
        mediaItem: any,
    ): 'web' | 'remux' | 'direct' => {
        return selectOptimalEngineMode(mediaItem);
    };

    const checkNeedsRemux = (mediaItem: any): boolean => {
        return selectOptimalEngineMode(mediaItem) !== 'direct';
    };

    const savedEngineFor = (item: any): 'web' | 'remux' | 'direct' | null => {
        try {
            const type =
                item?.series_id || item?.type === 'episode'
                    ? 'episode'
                    : 'movie';
            const id = item?.watchable_id || item?.id;
            const saved = localStorage.getItem(`stream_engine_${type}_${id}`);
            return saved === 'web' || saved === 'remux' || saved === 'direct'
                ? saved
                : null;
        } catch {
            return null;
        }
    };

    /** "Data saver": a light 720p server stream for weak devices and slow Wi-Fi. */
    const dataSaver = ref(false);
    try {
        dataSaver.value = localStorage.getItem('cinema_data_saver') === 'true';
    } catch {}

    const getInitialEngineMode = (): 'web' | 'remux' | 'direct' => {
        const mode =
            savedEngineFor(options.item.value) ??
            selectOptimalEngineMode(options.item.value);

        // A direct stream sends the original file; data saver needs the server to re-encode.
        return dataSaver.value && mode === 'direct' ? 'remux' : mode;
    };

    const engineMode = ref<'web' | 'remux' | 'direct'>(getInitialEngineMode());
    const isRemuxStream = ref(engineMode.value !== 'direct');
    const playbackRate = ref<number>(1.0);
    const remuxStartOffset = ref(
        isRemuxStream.value && pendingInitialSeek.value > 0
            ? pendingInitialSeek.value
            : 0,
    );
    const webEngineInstance = ref<MseBackendClient | null>(null);
    const isSeekPending = ref(false);
    /** Server stream fell back to a full video re-encode after a copy stream failed. */
    const forceTranscode = ref(false);
    /** Shown instead of an endless spinner when no playback mode works. */
    const playbackError = ref<string | null>(null);
    /**
     * Negative audio delay (audio earlier than video). The browser's DelayNode can only delay
     * audio, so the server trims the start of the audio instead (`audio_delay` stream param).
     */
    const serverAudioDelayMs = ref(0);

    /**
     * Server remux/transcode streams start on a keyframe at or before the requested time. Ask the
     * server which one *before* building the stream URL, so the scrubber, subtitles and saved
     * progress use the stream's real start (otherwise they run 1-3 s ahead of the picture).
     */
    const resolveStreamStart = async (time: number): Promise<number> => {
        if (time <= 2) {
            return 0;
        }
        try {
            const data = await api.get<{ keyframe?: number }>(
                seekKeyframe({
                    query: {
                        type: isEpisode.value ? 'episode' : 'movie',
                        id:
                            activeItem.value?.watchable_id ||
                            activeItem.value?.id,
                        time,
                    },
                }),
            );
            if (typeof data.keyframe === 'number' && data.keyframe >= 0) {
                return data.keyframe;
            }
        } catch {}

        return time;
    };

    // A resumed remux stream must not be requested until its real start is known.
    const isStreamStartResolved = ref(
        !(
            isRemuxStream.value &&
            engineMode.value !== 'web' &&
            remuxStartOffset.value > 0
        ),
    );
    if (!isStreamStartResolved.value) {
        void resolveStreamStart(remuxStartOffset.value).then((start) => {
            remuxStartOffset.value = start;
            currentTime.value = start;
            options.onTimeUpdateCallback?.(start);
            isStreamStartResolved.value = true;
        });
    }

    let audioWatchdogTimer: ReturnType<typeof setTimeout> | undefined;
    let fallbackAttemptedForItemKey = '';
    let mseSeekDebounceTimer: ReturnType<typeof setTimeout> | undefined;
    let resolvePendingMseDebounce: (() => void) | null = null;

    const clearAudioWatchdog = () => {
        if (audioWatchdogTimer) {
            clearTimeout(audioWatchdogTimer);
            audioWatchdogTimer = undefined;
        }
    };

    const destroyWebEngine = () => {
        clearAudioWatchdog();
        if (mseSeekDebounceTimer) {
            clearTimeout(mseSeekDebounceTimer);
            mseSeekDebounceTimer = undefined;
        }
        if (resolvePendingMseDebounce) {
            resolvePendingMseDebounce();
            resolvePendingMseDebounce = null;
        }
        if (webEngineInstance.value) {
            webEngineInstance.value.destroy();
            webEngineInstance.value = null;
        }
    };

    const hotSwapEngineFallback = async (reason: string) => {
        if (engineMode.value === 'remux') return;
        const key = itemKey.value;
        if (fallbackAttemptedForItemKey === key) return;
        fallbackAttemptedForItemKey = key;

        clearAudioWatchdog();
        const resumeAt =
            engineMode.value === 'web'
                ? currentTime.value
                : videoRef.value && videoRef.value.currentTime > 0
                  ? videoRef.value.currentTime
                  : currentTime.value;

        destroyWebEngine();
        engineMode.value = 'remux';
        isRemuxStream.value = true;
        pendingInitialSeek.value = 0;
        const start = await resolveStreamStart(resumeAt);
        remuxStartOffset.value = start;
        currentTime.value = start;

        if (options.onToast) {
            options.onToast(reason);
        }

        await nextTick();
        if (videoRef.value) {
            videoRef.value.src = streamUrl.value;
            videoRef.value.load();
            videoRef.value.playbackRate = playbackRate.value;
            videoRef.value.play().catch(() => {});
        }
    };

    /**
     * Reload the server stream at the current position (start resolved to a keyframe).
     */
    const reloadServerStream = async () => {
        const start = await resolveStreamStart(currentTime.value);
        remuxStartOffset.value = start;
        currentTime.value = start;
        isSeekPending.value = true;
        await nextTick();
        if (videoRef.value) {
            videoRef.value.src = streamUrl.value;
            videoRef.value.load();
            videoRef.value.playbackRate = playbackRate.value;
            videoRef.value.play().catch(() => {});
        }
    };

    /**
     * Step down one playback mode on a media error instead of leaving an endless spinner:
     * direct -> server remux -> server re-encode -> visible error with Retry.
     */
    const handleVideoError = () => {
        const video = videoRef.value;
        const error = video?.error;
        // Ignore aborted loads and errors from a previous source: switching engines changes `src`,
        // and the cancelled request must not count as a failure of the new stream.
        if (!video || !error || error.code === MediaError.MEDIA_ERR_ABORTED) {
            return;
        }
        if (
            engineMode.value !== 'web' &&
            streamUrl.value &&
            video.currentSrc &&
            video.currentSrc !==
                new URL(streamUrl.value, window.location.origin).href
        ) {
            return;
        }

        if (engineMode.value === 'direct') {
            void hotSwapEngineFallback(t('player.fallback_klite_pipeline'));
            return;
        }
        if (engineMode.value !== 'remux') {
            return;
        }
        if (!forceTranscode.value) {
            forceTranscode.value = true;
            options.onToast?.(t('player.fallback_transcoding'));
            void reloadServerStream();
            return;
        }
        isBuffering.value = false;
        playbackError.value = t('player.stream_failed');
        void explainPlaybackFailure();
    };

    /**
     * Distinguish "file not on disk" (e.g. drive disconnected) from a busy/failed server stream.
     * The direct stream URL answers a HEAD request cheaply (no ffmpeg) with 404 for missing files.
     */
    const explainPlaybackFailure = async () => {
        const targetId = activeItem.value?.watchable_id || activeItem.value?.id;
        if (!targetId) {
            return;
        }
        try {
            const directUrl = isEpisode.value
                ? directEpisodeStream.url(targetId)
                : directMovieStream.url(targetId);
            const response = await fetch(directUrl, {
                method: 'HEAD',
                credentials: 'same-origin',
            });
            if (response.status === 404 && playbackError.value) {
                playbackError.value = t('player.file_missing');
            }
        } catch {}
    };

    /** Kept for callers using the old name. */
    const handleDirectVideoError = handleVideoError;

    const retryPlayback = () => {
        playbackError.value = null;
        isBuffering.value = true;
        void reloadServerStream();
    };

    /**
     * Apply a negative audio delay through the server stream (switching direct playback to the
     * server stream when needed). Positive delays are handled in the browser and pass 0 here.
     */
    const setServerAudioDelay = async (delayMs: number) => {
        const next = Math.min(0, Math.round(delayMs));
        if (next === serverAudioDelayMs.value) {
            return;
        }
        serverAudioDelayMs.value = next;

        if (engineMode.value === 'web') {
            await initWebEngine();
            return;
        }
        if (engineMode.value === 'direct') {
            if (next === 0) {
                return;
            }
            engineMode.value = 'remux';
            isRemuxStream.value = true;
        }
        await reloadServerStream();
    };

    /** Called when a different title starts playing in the same player. */
    const resetPlaybackRecovery = () => {
        forceTranscode.value = false;
        playbackError.value = null;
        fallbackAttemptedForItemKey = '';
    };

    const initWebEngine = async (): Promise<boolean> => {
        destroyWebEngine();
        if (!videoRef.value || !activeItem.value || engineMode.value !== 'web')
            return false;

        const targetId = activeItem.value?.watchable_id || activeItem.value?.id;
        if (!targetId) return false;

        const query: Record<string, string> = {};
        if (serverAudioDelayMs.value < 0) {
            query.audio_delay = String(serverAudioDelayMs.value);
        }
        if (forceTranscode.value) {
            query.transcode = '1';
        }
        if (dataSaver.value) {
            query.quality = 'saver';
        }
        const mseStreamUrl = isEpisode.value
            ? mseEpisodeStream.url(targetId, { query })
            : mseMovieStream.url(targetId, { query });

        isBuffering.value = true;
        const engine = new MseBackendClient({
            videoElement: videoRef.value,
            streamUrl: mseStreamUrl,
            allowHevcCopy: hevcSupportFor(activeItem.value).mse,
            onBuffering: (buffering) => {
                isBuffering.value = buffering;
            },
            onOffsetResolved: (actualStartSeconds) => {
                remuxStartOffset.value = actualStartSeconds;
                const raw = videoRef.value?.currentTime || 0;
                currentTime.value = actualStartSeconds + raw;
                if (options.onTimeUpdateCallback) {
                    options.onTimeUpdateCallback(currentTime.value);
                }
            },
            onError: (err) => {
                console.warn(
                    '[CinemaPlayback] MSE backend client error, falling back to Server Remux:',
                    err,
                );
                void hotSwapEngineFallback(
                    t('player.fallback_web_engine_interrupted'),
                );
            },
        });

        const startAt =
            pendingInitialSeek.value > 0
                ? pendingInitialSeek.value
                : currentTime.value;
        isRemuxStream.value = true;
        remuxStartOffset.value = startAt;
        currentTime.value = startAt;
        if (pendingInitialSeek.value > 0) {
            isSeekPending.value = true;
            pendingInitialSeek.value = 0;
        }

        const success = await engine.start(startAt);
        isSeekPending.value = false;
        isBuffering.value = false;

        if (success) {
            webEngineInstance.value = engine;
            if (videoRef.value && playbackRate.value !== 1.0) {
                videoRef.value.playbackRate = playbackRate.value;
            }
            return true;
        }
        if (engineMode.value === 'web') {
            await hotSwapEngineFallback(t('player.fallback_server_remux_aac'));
        }
        return false;
    };

    const setPlaybackRate = (rate: number) => {
        playbackRate.value = rate;
        if (videoRef.value) {
            videoRef.value.playbackRate = rate;
        }
        if (options.onToast) {
            options.onToast(t('player.playback_speed_toast', { rate }));
        }
    };

    // Stream URL without double-delay pollution
    const streamUrl = computed(() => {
        if (!activeItem.value) return '';

        const targetId = activeItem.value?.watchable_id || activeItem.value?.id;
        if (!targetId) return '';

        if (engineMode.value === 'web') {
            const params: string[] = [];
            if (remuxStartOffset.value > 0) {
                params.push(
                    `start=${Math.round(remuxStartOffset.value * 1000) / 1000}`,
                );
            }
            const caps = getBrowserCodecCapabilities();
            if (hevcSupportFor(activeItem.value).mse) {
                params.push('cap_hevc=1');
            }
            if (caps.nativeAv1Mp4) {
                params.push('cap_av1=1');
            }
            if (forceTranscode.value) {
                params.push('transcode=1');
            }
            if (dataSaver.value) {
                params.push('quality=saver');
            }
            const queryString = params.length > 0 ? `?${params.join('&')}` : '';
            if (isEpisode.value) {
                return `${mseEpisodeStream.url(targetId)}${queryString}`;
            }
            return `${mseMovieStream.url(targetId)}${queryString}`;
        }

        if (isRemuxStream.value) {
            const params: string[] = [];
            if (remuxStartOffset.value > 0) {
                params.push(
                    `start=${Math.round(remuxStartOffset.value * 1000) / 1000}`,
                );
            }
            const caps = getBrowserCodecCapabilities();
            if (hevcSupportFor(activeItem.value).native) {
                params.push('cap_hevc=1');
            }
            if (caps.nativeAv1Mp4) {
                params.push('cap_av1=1');
            }
            if (forceTranscode.value) {
                params.push('transcode=1');
            }
            if (serverAudioDelayMs.value < 0) {
                params.push(`audio_delay=${serverAudioDelayMs.value}`);
            }
            if (dataSaver.value) {
                params.push('quality=saver');
            }
            const queryString = params.length > 0 ? `?${params.join('&')}` : '';
            if (isEpisode.value) {
                return `${remuxEpisodeStream.url(targetId)}${queryString}`;
            }
            return `${remuxMovieStream.url(targetId)}${queryString}`;
        }

        if (isEpisode.value) {
            return directEpisodeStream.url(targetId);
        }
        return directMovieStream.url(targetId);
    });

    const effectiveVideoSrc = computed<string | undefined>(() => {
        if (engineMode.value === 'web' || !isStreamStartResolved.value) {
            return undefined;
        }
        return streamUrl.value;
    });

    const progressPercent = computed(() => {
        if (!duration.value || duration.value <= 0) return 0;
        return Math.min(
            100,
            Math.max(0, (currentTime.value / duration.value) * 100),
        );
    });

    const togglePlay = () => {
        if (!videoRef.value) return;
        if (videoRef.value.paused) {
            videoRef.value.play().catch(() => {});
        } else {
            videoRef.value.pause();
        }
    };

    const setVolume = (val: number) => {
        volume.value = Math.max(0, Math.min(1, val));
        if (videoRef.value) {
            videoRef.value.volume = volume.value;
        }
        if (volume.value > 0 && isMuted.value) {
            isMuted.value = false;
            if (videoRef.value) videoRef.value.muted = false;
        }
    };

    const toggleMute = () => {
        isMuted.value = !isMuted.value;
        if (videoRef.value) {
            videoRef.value.muted = isMuted.value;
        }
    };

    const toggleFullscreen = () => {
        const el = playerContainerRef.value;
        if (!el) return;
        if (!document.fullscreenElement) {
            el.requestFullscreen().catch(() => {});
            isFullscreen.value = true;
        } else {
            document.exitFullscreen().catch(() => {});
            isFullscreen.value = false;
        }
    };

    const toggleStreamEngine = async () => {
        manualEngineOverride.value = true;
        destroyWebEngine();

        if (engineMode.value === 'web') {
            engineMode.value = 'remux';
            isRemuxStream.value = true;
        } else if (engineMode.value === 'remux') {
            engineMode.value = 'direct';
            isRemuxStream.value = false;
            // The direct stream is the original file, so it cannot be the light one.
            if (dataSaver.value) {
                dataSaver.value = false;
                try {
                    localStorage.setItem('cinema_data_saver', 'false');
                } catch {}
            }
        } else {
            engineMode.value = 'web';
            isRemuxStream.value = true;
        }

        remuxStartOffset.value =
            engineMode.value === 'remux'
                ? await resolveStreamStart(currentTime.value)
                : currentTime.value;
        if (engineMode.value === 'remux') {
            currentTime.value = remuxStartOffset.value;
        }
        try {
            const type = isEpisode.value ? 'episode' : 'movie';
            const targetId =
                activeItem.value?.watchable_id || activeItem.value?.id;
            localStorage.setItem(
                `stream_engine_${type}_${targetId}`,
                engineMode.value,
            );
            localStorage.setItem(
                `stream_mode_${type}_${targetId}`,
                isRemuxStream.value ? 'remux' : 'direct',
            );
        } catch {}

        if (options.onToast) {
            const label =
                engineMode.value === 'web'
                    ? t('player.web_engine_active')
                    : engineMode.value === 'remux'
                      ? t('player.remux_enabled')
                      : t('player.remux_native_stream');
            options.onToast(label);
        }

        if (engineMode.value === 'web') {
            await initWebEngine();
        } else {
            await nextTick(() => {
                if (videoRef.value) {
                    videoRef.value.src = streamUrl.value;
                    videoRef.value.load();
                    videoRef.value.playbackRate = playbackRate.value;
                    videoRef.value.play().catch(() => {});
                }
            });
        }
    };

    /**
     * Switch the light 720p stream on or off and restart the stream at the current position.
     * Remembered for every title, since it describes the device and network, not the movie.
     */
    const toggleDataSaver = async () => {
        dataSaver.value = !dataSaver.value;
        try {
            localStorage.setItem('cinema_data_saver', String(dataSaver.value));
        } catch {}

        options.onToast?.(
            t(
                dataSaver.value
                    ? 'player.data_saver_on'
                    : 'player.data_saver_off',
            ),
        );

        if (engineMode.value === 'web') {
            await initWebEngine();
            return;
        }
        if (engineMode.value === 'direct') {
            if (!dataSaver.value) {
                return;
            }
            engineMode.value = 'remux';
            isRemuxStream.value = true;
        }
        await reloadServerStream();
    };

    let currentSeekToken = 0;

    /** Where the user asked to go while a server-stream seek reloads (it starts at an earlier keyframe). */
    let intendedSeekTarget: number | null = null;

    const executeSeek = async (targetSecs: number) => {
        const clamped = Math.max(
            0,
            Math.min(duration.value || 3600, targetSecs),
        );
        currentTime.value = clamped;
        if (options.onTimeUpdateCallback) {
            options.onTimeUpdateCallback(clamped);
        }

        if (engineMode.value === 'web' && webEngineInstance.value) {
            if (webEngineInstance.value.canSeekInBuffer(clamped)) {
                clearTimeout(mseSeekDebounceTimer);
                if (resolvePendingMseDebounce) {
                    resolvePendingMseDebounce();
                    resolvePendingMseDebounce = null;
                }
                try {
                    await webEngineInstance.value.seekTo(clamped);
                    if (videoRef.value) {
                        if (playbackRate.value !== 1.0) {
                            videoRef.value.playbackRate = playbackRate.value;
                        }
                        if (videoRef.value.paused) {
                            videoRef.value.play().catch(() => {});
                        }
                    }
                } catch (e) {
                    console.warn(
                        '[CinemaPlayback] In-buffer MSE seek error:',
                        e,
                    );
                }
                return;
            }

            const seekToken = ++currentSeekToken;
            isBuffering.value = true;
            isRemuxStream.value = true;
            clearTimeout(mseSeekDebounceTimer);
            if (resolvePendingMseDebounce) {
                resolvePendingMseDebounce();
                resolvePendingMseDebounce = null;
            }

            await new Promise<void>((resolve) => {
                resolvePendingMseDebounce = resolve;
                mseSeekDebounceTimer = setTimeout(async () => {
                    resolvePendingMseDebounce = null;
                    if (
                        seekToken !== currentSeekToken ||
                        !webEngineInstance.value
                    ) {
                        resolve();
                        return;
                    }
                    isSeekPending.value = true;
                    remuxStartOffset.value = clamped;
                    try {
                        await webEngineInstance.value.seekTo(clamped);
                        if (videoRef.value) {
                            if (playbackRate.value !== 1.0) {
                                videoRef.value.playbackRate =
                                    playbackRate.value;
                            }
                            if (videoRef.value.paused) {
                                videoRef.value.play().catch(() => {});
                            }
                        }
                    } catch (e) {
                        console.warn(
                            '[CinemaPlayback] MseBackendClient seek error:',
                            e,
                        );
                    } finally {
                        if (seekToken === currentSeekToken) {
                            isSeekPending.value = false;
                            isBuffering.value = false;
                        }
                        resolve();
                    }
                }, 120);
            });
            return;
        }

        if (isRemuxStream.value) {
            if (
                videoRef.value &&
                canSeekInElement(
                    videoRef.value,
                    clamped - remuxStartOffset.value,
                )
            ) {
                videoRef.value.currentTime = clamped - remuxStartOffset.value;
                videoRef.value.playbackRate = playbackRate.value;
                if (videoRef.value.paused) {
                    videoRef.value.play().catch(() => {});
                }
                return;
            }
            isBuffering.value = true;
            const seekToken = ++currentSeekToken;
            intendedSeekTarget = clamped;
            const actualTarget = await resolveStreamStart(clamped);

            if (seekToken !== currentSeekToken) return;

            isSeekPending.value = true;
            remuxStartOffset.value = actualTarget;
            currentTime.value = actualTarget;
            if (options.onTimeUpdateCallback) {
                options.onTimeUpdateCallback(actualTarget);
            }

            await nextTick();
            if (seekToken !== currentSeekToken) return;

            if (videoRef.value) {
                videoRef.value.src = streamUrl.value;
                videoRef.value.load();
                videoRef.value.playbackRate = playbackRate.value;
                videoRef.value.play().catch(() => {});
            }
        } else if (videoRef.value) {
            videoRef.value.currentTime = clamped;
            videoRef.value.playbackRate = playbackRate.value;
            if (videoRef.value.paused) {
                videoRef.value.play().catch(() => {});
            }
        }
    };

    const relativeSeeks = createRelativeSeekQueue({
        // While a server stream reloads, count from where the user asked to go, not the keyframe.
        currentTime: () => intendedSeekTarget ?? currentTime.value,
        duration: () => duration.value,
        run: (target) => void executeSeek(target),
        // Each server-stream seek restarts ffmpeg, so wait a little longer to group presses.
        delayMs: () => (isRemuxStream.value ? 450 : 150),
    });
    const seekRelative = (seconds: number) => {
        const target = relativeSeeks.add(seconds);
        currentTime.value = target;
        if (options.onTimeUpdateCallback) {
            options.onTimeUpdateCallback(target);
        }
    };

    const updateBufferProgress = () => {
        if (
            !videoRef.value ||
            !duration.value ||
            duration.value <= 0 ||
            !isFinite(duration.value)
        )
            return;
        const buf = videoRef.value.buffered;
        if (buf && buf.length > 0) {
            let maxBufferedEnd = 0;
            for (let i = 0; i < buf.length; i++) {
                const end = buf.end(i);
                if (end > maxBufferedEnd) {
                    maxBufferedEnd = end;
                }
            }
            const effectiveEnd =
                isRemuxStream.value && remuxStartOffset.value > 0
                    ? remuxStartOffset.value + maxBufferedEnd
                    : maxBufferedEnd;
            const calc = Math.min(
                100,
                Math.max(0, (effectiveEnd / duration.value) * 100),
            );
            if (calc > bufferedPercent.value) {
                bufferedPercent.value = calc;
            }
        }
    };

    const onTimeUpdate = () => {
        if (!videoRef.value) return;

        // A queued relative seek owns the displayed time until it runs.
        if (relativeSeeks.pendingTarget() !== null) {
            return;
        }

        const rawCurrent = videoRef.value.currentTime;
        if (isSeekPending.value) {
            if (rawCurrent > 1.0) {
                return;
            }
            isSeekPending.value = false;
            intendedSeekTarget = null;
        }

        if (
            (isRemuxStream.value || engineMode.value === 'web') &&
            remuxStartOffset.value > 0
        ) {
            currentTime.value = remuxStartOffset.value + rawCurrent;
        } else {
            currentTime.value = rawCurrent;
        }

        if (
            !isDurationLocked.value &&
            !isRemuxStream.value &&
            engineMode.value !== 'web'
        ) {
            const d = videoRef.value.duration;
            if (d && isFinite(d) && !isNaN(d) && d > 0) {
                duration.value = d;
            }
        }

        updateBufferProgress();
        if (options.onTimeUpdateCallback) {
            options.onTimeUpdateCallback(currentTime.value);
        }
    };

    const updateLiveResolution = () => {
        const v = videoRef.value;
        if (!v) return;
        const w = v.videoWidth;
        const h = v.videoHeight;
        if (w > 0 && h > 0) {
            if (h >= 2160 || w >= 3800) liveResolution.value = '4K UHD';
            else if (h >= 1440 || w >= 2500) liveResolution.value = '1440p 2K';
            else if (h >= 1000 || w >= 1900) liveResolution.value = '1080p FHD';
            else if (h >= 700 || w >= 1200) liveResolution.value = '720p HD';
            else if (h >= 540) liveResolution.value = '576p SD';
            else if (h >= 450) liveResolution.value = '480p SD';
            else if (h >= 340) liveResolution.value = '360p';
            else if (h >= 200) liveResolution.value = `${h}p`;
            else liveResolution.value = `${w}x${h}`;
        }
    };

    const onLoadedMetadata = () => {
        updateLiveResolution();
        if (!videoRef.value) return;

        videoRef.value.playbackRate = playbackRate.value;

        if (
            !isDurationLocked.value &&
            !isRemuxStream.value &&
            engineMode.value !== 'web'
        ) {
            const d = videoRef.value.duration;
            if (d && isFinite(d) && !isNaN(d) && d > 0) {
                duration.value = d;
            }
        }

        if (
            pendingInitialSeek.value > 0 &&
            !isRemuxStream.value &&
            engineMode.value !== 'web'
        ) {
            videoRef.value.currentTime = pendingInitialSeek.value;
        }

        clearAudioWatchdog();
        if (
            engineMode.value === 'direct' &&
            !manualEngineOverride.value &&
            fallbackAttemptedForItemKey !== itemKey.value
        ) {
            audioWatchdogTimer = setTimeout(() => {
                const v = videoRef.value as
                    | (HTMLVideoElement & {
                          webkitAudioDecodedByteCount?: number;
                      })
                    | null;
                if (
                    !v ||
                    engineMode.value !== 'direct' ||
                    manualEngineOverride.value
                )
                    return;
                if (
                    !v.paused &&
                    v.readyState >= 2 &&
                    typeof v.webkitAudioDecodedByteCount === 'number' &&
                    v.webkitAudioDecodedByteCount === 0
                ) {
                    void hotSwapEngineFallback(
                        t('player.fallback_unsupported_audio'),
                    );
                }
            }, 2200);
        }

        videoRef.value
            .play()
            .then(() => {
                isPlaying.value = true;
            })
            .catch((err) => {
                console.warn(
                    'Autoplay prevented or waiting for interaction:',
                    err,
                );
            });
    };

    /** Set when the server says this profile's daily watch time is used up. */
    const timeLimitReached = ref(false);

    const savePlaybackProgress = async (isCompleted = false) => {
        if (!activeItem.value || !duration.value || duration.value <= 0) return;
        const timeSec = Math.floor(currentTime.value);
        const durSec = Math.floor(duration.value);
        const progressPct = durSec > 0 ? (timeSec / durSec) * 100 : 0;
        const completed = isCompleted || progressPct >= 92;

        try {
            // keepalive: progress is also saved while the page/player is closing.
            const response = await api.post<{
                time_limit?: { reached: boolean } | null;
            }>(
                playbackProgress(),
                {
                    watchable_id:
                        activeItem.value.watchable_id || activeItem.value.id,
                    watchable_type: isEpisode.value ? 'episode' : 'movie',
                    progress_seconds: completed ? 0 : timeSec,
                    duration_seconds: durSec,
                    is_completed: completed,
                },
                { keepalive: true },
            );
            if (response?.time_limit?.reached) {
                timeLimitReached.value = true;
            }
        } catch {}
    };

    const formatTime = (seconds: number) => {
        if (!seconds || isNaN(seconds) || !isFinite(seconds) || seconds <= 0)
            return '00:00';
        const hrs = Math.floor(seconds / 3600);
        const mins = Math.floor((seconds % 3600) / 60);
        const secs = Math.floor(seconds % 60);

        const m = mins < 10 ? `0${mins}` : `${mins}`;
        const s = secs < 10 ? `0${secs}` : `${secs}`;

        if (hrs > 0) {
            return `${hrs}:${m}:${s}`;
        }
        return `${mins}:${s}`;
    };

    return {
        activeItem,
        videoRef,
        playerContainerRef,
        isPlaying,
        isMuted,
        volume,
        currentTime,
        duration,
        isDurationLocked,
        bufferedPercent,
        isFullscreen,
        isControlsVisible,
        isBuffering,
        liveResolution,
        isRemuxStream,
        engineMode,
        playbackRate,
        setPlaybackRate,
        remuxStartOffset,
        pendingInitialSeek,
        isEpisode,
        itemKey,
        streamUrl,
        progressPercent,
        togglePlay,
        setVolume,
        toggleMute,
        toggleFullscreen,
        toggleStreamEngine,
        dataSaver,
        toggleDataSaver,
        executeSeek,
        seekRelative,
        onTimeUpdate,
        onLoadedMetadata,
        updateLiveResolution,
        savePlaybackProgress,
        timeLimitReached,
        formatTime,
        checkNeedsRemux,
        selectOptimalEngine,
        handleDirectVideoError,
        handleVideoError,
        retryPlayback,
        resetPlaybackRecovery,
        setServerAudioDelay,
        serverAudioDelayMs,
        playbackError,
        forceTranscode,
        effectiveVideoSrc,
        initWebEngine,
        destroyWebEngine,
        webEngineInstance,
    };
}
