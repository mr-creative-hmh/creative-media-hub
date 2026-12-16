<script setup lang="ts">
import {
    ref,
    computed,
    onMounted,
    onBeforeUnmount,
    watch,
    nextTick,
} from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { playerItemTitle } from '@/lib/mediaTitle';
import { useToast } from '@/composables/useToast';
import CinemaLoader from '@/components/player/CinemaLoader.vue';
import CinemaHeader from '@/components/player/CinemaHeader.vue';
import CinemaScrubber from '@/components/player/CinemaScrubber.vue';
import type { SeekSpriteManifest } from '@/lib/player/seekSprite';
import CinemaControlsBar from '@/components/player/CinemaControlsBar.vue';
import CinemaSubtitleOverlay from '@/components/player/CinemaSubtitleOverlay.vue';
import CinemaSubtitlesModal from '@/components/player/CinemaSubtitlesModal.vue';
import CinemaSubtitleSearchModal from '@/components/player/CinemaSubtitleSearchModal.vue';
import CinemaEqualizerModal from '@/components/player/CinemaEqualizerModal.vue';
import CinemaPlaylistDrawer from '@/components/player/CinemaPlaylistDrawer.vue';
import CinemaDiagnosticsHud from '@/components/player/CinemaDiagnosticsHud.vue';
import CinemaShortcutsOverlay from '@/components/player/CinemaShortcutsOverlay.vue';
import CinemaSkipIntroButton from '@/components/player/CinemaSkipIntroButton.vue';
import CinemaUpNextCard from '@/components/player/CinemaUpNextCard.vue';
import {
    episode as previewEpisodeFrame,
    movie as previewMovieFrame,
} from '@/routes/stream/preview';
import {
    sprite as previewMovieSpriteImage,
    spriteManifest as previewMovieSpriteManifest,
} from '@/routes/stream/preview/movie';
import {
    sprite as previewEpisodeSpriteImage,
    spriteManifest as previewEpisodeSpriteManifest,
} from '@/routes/stream/preview/episode';

import { useCinemaPlayback } from '@/composables/player/useCinemaPlayback';
import { useSkipIntro } from '@/composables/player/useSkipIntro';
import { useUpNextCountdown } from '@/composables/player/useUpNextCountdown';
import { useCinemaAudioPipeline } from '@/composables/player/useCinemaAudioPipeline';
import { useCinemaSubtitles } from '@/composables/player/useCinemaSubtitles';
import { useCinemaKeyboardShortcuts } from '@/composables/player/useCinemaKeyboardShortcuts';
import { useAssRenderer } from '@/composables/player/useAssRenderer';
import { createPausableCountdown } from '@/lib/player/pausableCountdown';
import {
    SHADER_LABEL_KEYS,
    isShaderPreset,
    nextShaderPreset,
} from '@/lib/player/shaderPresets';
import type { ShaderPreset } from '@/lib/player/shaderPresets';

const props = defineProps<{
    item: any;
    initialProgress?: number;
    playlist?: any[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'update:progress', val: number): void;
    (e: 'change-item', item: any): void;
    (e: 'time-limit-reached'): void;
}>();

const { isRTL, t } = useI18n();
const toast = useToast();
const page = usePage();
const isAdminUser = computed(() =>
    Boolean(
        (page.props.auth as { user?: { is_admin?: boolean } } | undefined)?.user
            ?.is_admin,
    ),
);

// Modal visibility flags
const showSubtitlesModal = ref(false);
const showSubtitleSearchModal = ref(false);
const showEqualizerModal = ref(false);
const showPlaylistDrawer = ref(false);
const showDiagnosticsHud = ref(false);
const showShortcutsOverlay = ref(false);

// Template refs
const videoRef = ref<HTMLVideoElement | null>(null);
const playerContainerRef = ref<HTMLDivElement | null>(null);

// Interactive visual feedback states
const touchFeedback = ref<'forward' | 'backward' | null>(null);
let touchFeedbackTimer: ReturnType<typeof setTimeout> | undefined;
const triggerTouchFeedback = (dir: 'forward' | 'backward') => {
    touchFeedback.value = dir;
    clearTimeout(touchFeedbackTimer);
    touchFeedbackTimer = setTimeout(() => {
        touchFeedback.value = null;
    }, 800);
};

const showCenterPlayIndicator = ref(false);
let centerPlayTimer: ReturnType<typeof setTimeout> | undefined;
const triggerCenterPlayIndicator = () => {
    showCenterPlayIndicator.value = true;
    clearTimeout(centerPlayTimer);
    centerPlayTimer = setTimeout(() => {
        showCenterPlayIndicator.value = false;
    }, 600);
};

const isAnyModalOpen = () => {
    return (
        showShortcutsOverlay.value ||
        showSubtitlesModal.value ||
        showSubtitleSearchModal.value ||
        showEqualizerModal.value ||
        showPlaylistDrawer.value ||
        showDiagnosticsHud.value
    );
};

const closeTopModal = () => {
    if (showShortcutsOverlay.value) {
        showShortcutsOverlay.value = false;
        return true;
    }
    if (showSubtitleSearchModal.value) {
        showSubtitleSearchModal.value = false;
        return true;
    }
    if (showSubtitlesModal.value) {
        showSubtitlesModal.value = false;
        return true;
    }
    if (showEqualizerModal.value) {
        showEqualizerModal.value = false;
        return true;
    }
    if (showPlaylistDrawer.value) {
        showPlaylistDrawer.value = false;
        return true;
    }
    if (showDiagnosticsHud.value) {
        showDiagnosticsHud.value = false;
        return true;
    }
    return false;
};

// Controls visibility timer: any pointer, key or focus activity shows the controls again.
const CONTROLS_AUTO_HIDE_MS = 5000;
let controlsTimeout: ReturnType<typeof setTimeout> | undefined;
const showControlsTemporarily = () => {
    playback.isControlsVisible.value = true;
    clearTimeout(controlsTimeout);
    if (playback.isPlaying.value) {
        controlsTimeout = setTimeout(() => {
            if (!isAnyModalOpen()) {
                playback.isControlsVisible.value = false;
            }
        }, CONTROLS_AUTO_HIDE_MS);
    }
};

// Playback Composable
const playback = useCinemaPlayback({
    item: computed(() => props.item),
    initialProgress: props.initialProgress,
    videoRef,
    playerContainerRef,
    onTimeUpdateCallback: (time) => {
        subtitles.updateActiveCue(time);
        emit('update:progress', time);
    },
    onToast: (msg) => toast.info(msg),
    t,
});

// Audio Pipeline Composable (Web Audio API single-source delay & boosts)
// Negative audio delay reloads the server stream, so wait until nudging settles.
let negativeDelayTimer: ReturnType<typeof setTimeout> | undefined;
const audioPipeline = useCinemaAudioPipeline({
    itemKey: playback.itemKey,
    onToast: (msg) => toast.info(msg),
    onNegativeDelayChange: (negativeMs) => {
        clearTimeout(negativeDelayTimer);
        negativeDelayTimer = setTimeout(() => {
            void playback.setServerAudioDelay(negativeMs);
        }, 700);
    },
});

// Subtitles Composable
const subtitles = useCinemaSubtitles({
    onToast: (msg) => toast.info(msg),
    getCurrentTime: () => playback.currentTime.value,
    onAssScript: (script) =>
        script === null
            ? assRenderer.hide().then(() => false)
            : assRenderer.show(script),
});

// Styled (ASS/SSA) subtitles: same clock as the text overlay (stream start offset + delay).
const assTimeOffset = computed(() => {
    const streamOffset =
        (playback.isRemuxStream.value || playback.engineMode.value === 'web') &&
        playback.remuxStartOffset.value > 0
            ? playback.remuxStartOffset.value
            : 0;

    return streamOffset + subtitles.subtitleDelay.value;
});
const assRenderer = useAssRenderer(videoRef, assTimeOffset);

// K-Lite MPC-HC Shader Presets
const initialShader = ((): ShaderPreset => {
    try {
        const saved = localStorage.getItem('cinema_shader_preset');
        if (isShaderPreset(saved)) return saved;
    } catch {}
    return 'standard';
})();
const shaderPreset = ref<ShaderPreset>(initialShader);

const cycleShaderPreset = () => {
    const next = nextShaderPreset(shaderPreset.value);
    shaderPreset.value = next;
    try {
        localStorage.setItem('cinema_shader_preset', next);
    } catch {}
    toast.info(t('player.shader_toast', { name: t(SHADER_LABEL_KEYS[next]) }));
};

const videoShaderStyle = computed(() => {
    switch (shaderPreset.value) {
        case 'clarity':
            return {
                filter: 'url(#klite-luma-sharpen) contrast(1.04) saturate(1.05)',
            };
        case 'vivid':
            return { filter: 'contrast(1.12) saturate(1.18) brightness(1.03)' };
        case 'night':
            return { filter: 'brightness(1.18) contrast(1.08) saturate(1.04)' };
        default:
            return undefined;
    }
});

const handleTogglePlay = () => {
    playback.togglePlay();
    triggerCenterPlayIndicator();
};

const handleSeekRelative = (seconds: number) => {
    playback.seekRelative(seconds);
    if (seconds > 0) {
        triggerTouchFeedback('forward');
    } else {
        triggerTouchFeedback('backward');
    }
};

// Playlist navigation
const currentPlaylist = computed(() => {
    return props.playlist && props.playlist.length > 0 ? props.playlist : [];
});

const currentIndex = computed(() => {
    return currentPlaylist.value.findIndex(
        (p: any) => String(p.id) === String(playback.activeItem.value?.id),
    );
});

const hasNext = computed(() => {
    return (
        currentIndex.value >= 0 &&
        currentIndex.value < currentPlaylist.value.length - 1
    );
});

const hasPrevious = computed(() => {
    return currentIndex.value > 0;
});

const playNext = () => {
    if (!hasNext.value) return;
    const nextItem = currentPlaylist.value[currentIndex.value + 1];
    if (nextItem) changeActiveMedia(nextItem);
};

const playPrevious = () => {
    if (!hasPrevious.value) return;
    const prevItem = currentPlaylist.value[currentIndex.value - 1];
    if (prevItem) changeActiveMedia(prevItem);
};

const changeActiveMedia = (newItem: any) => {
    dismissResumeBanner();
    emit('change-item', newItem);
    playback.savePlaybackProgress();
    playback.destroyWebEngine();
    playback.activeItem.value = newItem;
    playback.resetPlaybackRecovery();
    playback.currentTime.value = 0;
    playback.remuxStartOffset.value = 0;
    // The next item starts from the beginning, never at the resume point of the previous one.
    playback.pendingInitialSeek.value = 0;
    const exactDur = Number(newItem?.duration_seconds) || 0;
    const fallbackDur = Number(newItem?.runtime_minutes)
        ? Number(newItem.runtime_minutes) * 60
        : 0;
    playback.duration.value = exactDur > 0 ? exactDur : fallbackDur;
    playback.isDurationLocked.value = exactDur > 0;
    const nextMode = playback.selectOptimalEngine(newItem);
    playback.engineMode.value = nextMode;
    playback.isRemuxStream.value = nextMode !== 'direct';

    subtitles.cleanup();
    subtitles.selectedSubtitleId.value = 'off';
    void assRenderer.hide();
    subtitles.parsedCues.value = [];
    subtitles.activeCueText.value = '';
    void loadSpriteManifest(
        playback.isEpisode.value ? 'episode' : 'movie',
        Number(newItem?.watchable_id || newItem?.id),
    );

    setTimeout(() => {
        const type = playback.isEpisode.value ? 'episode' : 'movie';
        subtitles.fetchSubtitlesForMedia(
            type,
            newItem.watchable_id || newItem.id,
        );
        if (playback.engineMode.value === 'web') {
            playback.initWebEngine();
        } else if (videoRef.value) {
            videoRef.value.load();
            videoRef.value.play().catch(() => {});
        }
    }, 50);
};

// Seek bar preview frames (one per 10 s, with one sprite sheet preferred when ready).
const PREVIEW_BUCKET_SECONDS = 10;
const spriteManifest = ref<SeekSpriteManifest | null>(null);
let spriteAbortController: AbortController | null = null;
let spriteRefreshTimer: ReturnType<typeof setTimeout> | undefined;

const clearSpriteLoader = () => {
    clearTimeout(spriteRefreshTimer);
    spriteAbortController?.abort();
    spriteAbortController = null;
};

const loadSpriteManifest = async (
    type: 'movie' | 'episode',
    id: number,
    allowRetry = true,
) => {
    clearSpriteLoader();
    spriteManifest.value = null;
    if (!id) {
        return;
    }

    const controller = new AbortController();
    spriteAbortController = controller;
    const manifestUrl =
        type === 'episode'
            ? previewEpisodeSpriteManifest.url(id)
            : previewMovieSpriteManifest.url(id);
    const imageUrl =
        type === 'episode'
            ? previewEpisodeSpriteImage.url(id)
            : previewMovieSpriteImage.url(id);

    try {
        const res = await fetch(manifestUrl, {
            signal: controller.signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (!res.ok || controller.signal.aborted) {
            return;
        }

        const data = (await res.json()) as Partial<SeekSpriteManifest>;
        if (controller.signal.aborted) {
            return;
        }

        if (data.ready && (data.count ?? 0) > 0) {
            spriteManifest.value = {
                ready: true,
                interval: Number(data.interval) || PREVIEW_BUCKET_SECONDS,
                width: Number(data.width) || 160,
                height: Number(data.height) || 90,
                columns: Number(data.columns) || 10,
                rows: Number(data.rows) || 1,
                count: Number(data.count),
                sprite_width: Number(data.sprite_width) || 1600,
                sprite_height: Number(data.sprite_height) || 90,
                image_url: imageUrl,
            };
        } else if (allowRetry) {
            // Re-check once after background FFmpeg build has had a chance to finish.
            spriteRefreshTimer = setTimeout(() => {
                void loadSpriteManifest(type, id, false);
            }, 8000);
        }
    } catch {
        // Silent: single-frame fallback remains active.
    }
};

const previewUrl = (seconds: number): string | null => {
    const item = playback.activeItem.value;
    const id = Number(item?.watchable_id || item?.id);
    if (!id) {
        return null;
    }

    const t =
        Math.floor(Math.max(0, seconds) / PREVIEW_BUCKET_SECONDS) *
        PREVIEW_BUCKET_SECONDS;
    const options = { query: { t } };

    return playback.isEpisode.value
        ? previewEpisodeFrame.url(id, options)
        : previewMovieFrame.url(id, options);
};

// Subtitle shortcuts: G/H shift timing, -/+ step through the sizes.
const SUBTITLE_SIZES = ['sm', 'md', 'lg', 'xl'] as const;
const handleSubtitleDelay = (deltaSeconds: number) => {
    subtitles.adjustSubtitleDelay(deltaSeconds);
    toast.info(
        t('player.subtitle_sync_sec', { sec: subtitles.subtitleDelay.value }),
    );
};
const handleSubtitleSize = (direction: 1 | -1) => {
    const current = SUBTITLE_SIZES.indexOf(
        subtitles.subtitleFontSize.value as (typeof SUBTITLE_SIZES)[number],
    );
    const next =
        SUBTITLE_SIZES[
            Math.max(
                0,
                Math.min(
                    SUBTITLE_SIZES.length - 1,
                    (current < 0 ? 1 : current) + direction,
                ),
            )
        ];
    subtitles.setSubtitleFontSize(next);
    toast.info(t('player.subtitle_size_toast', { size: next.toUpperCase() }));
};

// "Resumed at …" banner with a Start over action, shown briefly when playback resumes.
const RESUME_BANNER_MIN_SECONDS = 30;
const resumedAt = ref(
    playback.currentTime.value >= RESUME_BANNER_MIN_SECONDS
        ? playback.currentTime.value
        : 0,
);
const showResumeBanner = ref(resumedAt.value > 0);
const RESUME_BANNER_MS = 10000;
const resumeBannerCountdown = createPausableCountdown(RESUME_BANNER_MS, () =>
    dismissResumeBanner(),
);
const dismissResumeBanner = () => {
    showResumeBanner.value = false;
    resumeBannerCountdown.cancel();
};

// The banner waits while it is hovered or holds focus, then finishes its countdown.
let isResumeBannerHovered = false;
let isResumeBannerFocused = false;
const syncResumeBannerCountdown = () => {
    if (isResumeBannerHovered || isResumeBannerFocused) {
        resumeBannerCountdown.pause();
    } else {
        resumeBannerCountdown.resume();
    }
};
const setResumeBannerHovered = (hovered: boolean) => {
    isResumeBannerHovered = hovered;
    syncResumeBannerCountdown();
};
const handleResumeBannerFocusIn = () => {
    isResumeBannerFocused = true;
    syncResumeBannerCountdown();
};
const handleResumeBannerFocusOut = (e: FocusEvent) => {
    const banner = e.currentTarget as HTMLElement | null;
    isResumeBannerFocused = !!banner?.contains(e.relatedTarget as Node | null);
    syncResumeBannerCountdown();
};
const startOver = () => {
    dismissResumeBanner();
    handleSeek(0);
};

// Keyboard Shortcuts Composable
useCinemaKeyboardShortcuts({
    onNext: () => playNext(),
    onPrevious: () => playPrevious(),
    onSubtitleDelay: handleSubtitleDelay,
    onSubtitleSize: handleSubtitleSize,
    onSkipIntro: () => skipIntro.skipIntro(),
    onToggleHelp: () => {
        showShortcutsOverlay.value = !showShortcutsOverlay.value;
    },
    onTogglePlay: () => handleTogglePlay(),
    onSeekRelative: (sec) => handleSeekRelative(sec),
    onVolumeUp: () => playback.setVolume(playback.volume.value + 0.05),
    onVolumeDown: () => playback.setVolume(playback.volume.value - 0.05),
    onToggleMute: () => playback.toggleMute(),
    onToggleFullscreen: () => playback.toggleFullscreen(),
    onToggleSubtitles: () => {
        showSubtitlesModal.value = !showSubtitlesModal.value;
    },
    onToggleEqualizer: () => {
        showEqualizerModal.value = !showEqualizerModal.value;
    },
    onToggleDiagnostics: () => {
        showDiagnosticsHud.value = !showDiagnosticsHud.value;
    },
    onClose: () => emit('close'),
    isModalOpen: isAnyModalOpen,
    closeTopModal: closeTopModal,
});

// Video Element Handlers
const handlePlay = () => {
    playback.isPlaying.value = true;
    try {
        if (videoRef.value) {
            audioPipeline.initAudioPipeline(videoRef.value);
            audioPipeline.resumeAudioContext();
        }
    } catch (e) {
        console.warn('Audio pipeline init deferred:', e);
    }
    showControlsTemporarily();
};

const handlePause = () => {
    playback.isPlaying.value = false;
    playback.savePlaybackProgress();
    playback.isControlsVisible.value = true;
};

const handleVolumeChange = (val: number) => {
    playback.setVolume(val);
    audioPipeline.setVolumeGain(val);
};

const handleTranslate = async () => {
    await subtitles.translateSubtitleToArabic(
        playback.activeItem.value,
        playback.isEpisode.value,
        subtitles.selectedSubtitleId.value,
    );
};

const handleSeek = (seconds: number) => {
    playback.executeSeek(seconds);
};

const skipIntro = useSkipIntro({
    currentTime: playback.currentTime,
    segments: computed(() => playback.activeItem.value?.segments),
    onSeek: handleSeek,
});

const upNext = useUpNextCountdown({
    currentTime: playback.currentTime,
    duration: playback.duration,
    hasNext,
    itemKey: computed(() => playback.activeItem.value?.id),
    creditsStart: skipIntro.creditsStart,
    onPlayNext: () => playNext(),
});

watch(playback.timeLimitReached, (reached) => {
    if (reached) {
        playback.videoRef.value?.pause();
        emit('time-limit-reached');
    }
});

const nextItemTitle = computed(() =>
    playerItemTitle(currentPlaylist.value[currentIndex.value + 1], isRTL.value),
);

const disableUpNext = () => {
    upNext.setEnabled(false);
    toast.info(t('player.up_next_turned_off'));
};

const handleVideoEnded = () => {
    playback.savePlaybackProgress(true);
    if (!hasNext.value) {
        toast.info(t('player.playback_completed'));
        return;
    }
    if (upNext.isEnabled.value) {
        upNext.markEnded();
    }
};

// Lifecycle
let progressInterval: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    subtitles.updateActiveCue(playback.currentTime.value);
    const type = playback.isEpisode.value ? 'episode' : 'movie';
    const id =
        playback.activeItem.value?.watchable_id ||
        playback.activeItem.value?.id;
    if (id) {
        subtitles.fetchSubtitlesForMedia(type, id);
        void loadSpriteManifest(type, Number(id));
    }

    if (playback.itemKey.value) {
        const savedSync = localStorage.getItem(
            `audio_sync_${playback.itemKey.value}`,
        );
        if (savedSync) {
            audioPipeline.setAudioDelay(parseInt(savedSync, 10));
        }
    }

    progressInterval = setInterval(() => {
        if (playback.isPlaying.value) {
            playback.savePlaybackProgress();
        }
    }, 15000);

    if (playback.engineMode.value === 'web') {
        playback.initWebEngine();
    }

    if (showResumeBanner.value) {
        resumeBannerCountdown.start();
    }

    window.addEventListener('keydown', showControlsTemporarily);
});

onBeforeUnmount(() => {
    playback.destroyWebEngine();
    clearInterval(progressInterval);
    clearTimeout(controlsTimeout);
    clearTimeout(negativeDelayTimer);
    clearTimeout(touchFeedbackTimer);
    clearTimeout(centerPlayTimer);
    clearSpriteLoader();
    resumeBannerCountdown.cancel();
    subtitles.cleanup();
    window.removeEventListener('keydown', showControlsTemporarily);
    playback.savePlaybackProgress();
});
</script>

<template>
    <div
        ref="playerContainerRef"
        dir="ltr"
        @mousemove="showControlsTemporarily"
        @click="showControlsTemporarily"
        @focusin="showControlsTemporarily"
        class="group/player fixed inset-0 z-50 flex items-center justify-center overflow-hidden bg-black font-sans select-none"
        :class="{
            'cursor-none':
                !playback.isControlsVisible.value && playback.isPlaying.value,
        }"
    >
        <!--
            dir="ltr" is deliberate: the player stays LTR in every language so the timeline,
            seek arrows and controls follow the video. Arabic text inside sets its own dir="auto".
        -->

        <!-- Inline SVG K-Lite MPC-HC Luma Sharpen Shader -->
        <svg
            aria-hidden="true"
            class="pointer-events-none absolute h-0 w-0"
            focusable="false"
        >
            <defs>
                <filter id="klite-luma-sharpen">
                    <feConvolveMatrix
                        order="3"
                        kernelMatrix="0 -0.22 0 -0.22 1.88 -0.22 0 -0.22 0"
                        preserveAlpha="true"
                    />
                </filter>
            </defs>
        </svg>

        <!-- Video Viewport -->
        <video
            ref="videoRef"
            :src="playback.effectiveVideoSrc.value"
            :style="videoShaderStyle"
            class="h-full w-full cursor-pointer object-contain"
            autoplay
            playsinline
            preload="auto"
            crossorigin="anonymous"
            @loadedmetadata="playback.onLoadedMetadata"
            @play="handlePlay"
            @pause="handlePause"
            @timeupdate="playback.onTimeUpdate"
            @ended="handleVideoEnded"
            @error="playback.handleVideoError"
            @waiting="playback.isBuffering.value = true"
            @playing="
                playback.isBuffering.value = false;
                playback.updateLiveResolution();
            "
            @click="handleTogglePlay"
        />

        <!-- Center Play/Pause Animated Ripple Indicator -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-75"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-300 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-125"
        >
            <div
                v-if="showCenterPlayIndicator"
                class="pointer-events-none absolute z-30 flex h-20 w-20 items-center justify-center rounded-full border border-white/20 bg-black/60 text-white shadow-2xl backdrop-blur-md"
            >
                <svg
                    v-if="playback.isPlaying.value"
                    class="h-10 w-10"
                    fill="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path d="M8 5v14l11-7z" />
                </svg>
                <svg
                    v-else
                    class="h-10 w-10"
                    fill="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z" />
                </svg>
            </div>
        </Transition>

        <!-- Floating Seek Feedback Pills (-10s / +10s) -->
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0 -translate-x-4 scale-90"
            enter-to-class="opacity-100 translate-x-0 scale-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100 translate-x-0 scale-100"
            leave-to-class="opacity-0 -translate-x-4 scale-90"
        >
            <div
                v-if="touchFeedback === 'backward'"
                class="pointer-events-none absolute left-16 z-30 flex items-center gap-2 rounded-full border border-white/20 bg-black/70 px-5 py-2.5 text-sm font-bold tracking-wide text-white shadow-2xl backdrop-blur-md"
            >
                <svg
                    class="text-warning-400 h-5 w-5"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12.066 11.2a1 1 0 000 1.6l5.334 4A1 1 0 0019 16V8a1 1 0 00-1.6-.8l-5.334 4zM4.066 11.2a1 1 0 000 1.6l5.334 4A1 1 0 0011 16V8a1 1 0 00-1.6-.8l-5.334 4z"
                    />
                </svg>
                <span>-10s</span>
            </div>
        </Transition>

        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0 translate-x-4 scale-90"
            enter-to-class="opacity-100 translate-x-0 scale-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100 translate-x-0 scale-100"
            leave-to-class="opacity-0 translate-x-4 scale-90"
        >
            <div
                v-if="touchFeedback === 'forward'"
                class="pointer-events-none absolute right-16 z-30 flex items-center gap-2 rounded-full border border-white/20 bg-black/70 px-5 py-2.5 text-sm font-bold tracking-wide text-white shadow-2xl backdrop-blur-md"
            >
                <span>+10s</span>
                <svg
                    class="text-warning-400 h-5 w-5"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M11.933 12.8a1 1 0 000-1.6L6.6 7.2A1 1 0 005 8v8a1 1 0 001.6.8l5.333-4zM19.933 12.8a1 1 0 000-1.6l-5.333-4A1 1 0 0013 8v8a1 1 0 001.6.8l5.333-4z"
                    />
                </svg>
            </div>
        </Transition>

        <!-- Loading / Buffering Spinner Overlay -->
        <Transition name="fade">
            <div
                v-if="playback.isBuffering.value"
                class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center bg-black/45 backdrop-blur-xs transition"
            >
                <CinemaLoader
                    size="md"
                    :is-r-t-l="isRTL"
                    :status-text="t('player.buffering_stream')"
                />
            </div>
        </Transition>

        <!-- Playback error (every mode failed) -->
        <div
            v-if="playback.playbackError.value"
            role="alert"
            class="absolute inset-0 z-40 flex items-center justify-center bg-black/70 p-6"
        >
            <div
                class="cf-glass-elevated border-border/80 max-w-sm space-y-4 rounded-2xl border p-6 text-center"
            >
                <p class="text-foreground text-sm font-semibold">
                    {{ playback.playbackError.value }}
                </p>
                <button
                    type="button"
                    class="bg-primary text-primary-foreground min-h-11 rounded-xl px-5 py-2.5 text-xs font-black"
                    @click="playback.retryPlayback()"
                >
                    {{ t('player.retry') }}
                </button>
            </div>
        </div>

        <!-- Subtitle Loading Indicator -->
        <Transition name="fade">
            <div
                v-if="subtitles.isFetchingSubtitle.value"
                role="status"
                class="pointer-events-none absolute top-20 right-6 z-30 flex items-center gap-2 rounded-full border border-white/15 bg-black/70 px-3.5 py-1.5 text-xs font-semibold text-white/90 shadow-lg backdrop-blur-md"
            >
                <Loader2 class="h-3.5 w-3.5 animate-spin" />
                <span>{{ t('player.loading_subtitles') }}</span>
            </div>
        </Transition>

        <!-- Subtitle Overlay -->
        <CinemaSubtitleOverlay
            :active-cue-text="subtitles.activeCueText.value"
            :font-family="subtitles.subtitleFontFamily.value"
            :font-size="subtitles.subtitleFontSize.value"
            :is-controls-visible="playback.isControlsVisible.value"
        />

        <!-- Top Header Bar -->
        <CinemaHeader
            :item="playback.activeItem.value"
            :is-episode="playback.isEpisode.value"
            :is-remux-stream="playback.isRemuxStream.value"
            :engine-mode="playback.engineMode.value"
            :shader-preset="shaderPreset"
            :live-resolution="playback.liveResolution.value"
            :is-controls-visible="playback.isControlsVisible.value"
            @close="emit('close')"
            :data-saver="playback.dataSaver.value"
            @toggle-stream="playback.toggleStreamEngine"
            @toggle-data-saver="playback.toggleDataSaver"
            @toggle-shader="cycleShaderPreset"
        />

        <!-- Bottom Controls Dock -->
        <div
            class="pointer-events-auto absolute inset-x-0 bottom-0 z-30 space-y-2 bg-gradient-to-t from-black/95 via-black/60 to-transparent p-4 transition duration-300 sm:p-6"
            :class="{
                'pointer-events-none translate-y-4 opacity-0':
                    !playback.isControlsVisible.value,
            }"
        >
            <!-- Scrubber Timeline -->
            <CinemaScrubber
                :current-time="playback.currentTime.value"
                :duration="playback.duration.value"
                :buffered-percent="playback.bufferedPercent.value"
                :progress-percent="playback.progressPercent.value"
                :format-time="playback.formatTime"
                :preview-url="previewUrl"
                :sprite-manifest="spriteManifest"
                @seek="handleSeek"
                @seek-relative="handleSeekRelative"
            />

            <!-- Control Bar Buttons -->
            <CinemaControlsBar
                :is-playing="playback.isPlaying.value"
                :is-muted="playback.isMuted.value"
                :volume="playback.volume.value"
                :current-time="playback.currentTime.value"
                :duration="playback.duration.value"
                :format-time="playback.formatTime"
                :has-next="hasNext"
                :has-previous="hasPrevious"
                :is-controls-visible="playback.isControlsVisible.value"
                :has-subtitles="subtitles.availableSubtitles.value.length > 0"
                :has-playlist="currentPlaylist.length > 1"
                :is-fullscreen="playback.isFullscreen.value"
                :playback-rate="playback.playbackRate.value"
                @play-pause="handleTogglePlay"
                @next="playNext"
                @prev="playPrevious"
                @seek-relative="handleSeekRelative"
                @toggle-mute="playback.toggleMute"
                @volume-change="handleVolumeChange"
                @set-speed="playback.setPlaybackRate"
                @toggle-subtitles="showSubtitlesModal = !showSubtitlesModal"
                @toggle-equalizer="showEqualizerModal = !showEqualizerModal"
                @toggle-playlist="showPlaylistDrawer = !showPlaylistDrawer"
                @toggle-diagnostics="showDiagnosticsHud = !showDiagnosticsHud"
                @toggle-help="showShortcutsOverlay = !showShortcutsOverlay"
                @toggle-fullscreen="playback.toggleFullscreen"
            />
        </div>

        <!-- Resumed-at banner -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 -translate-y-2"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="opacity-0 -translate-y-2"
        >
            <div
                v-if="showResumeBanner"
                role="status"
                :dir="isRTL ? 'rtl' : 'ltr'"
                class="absolute top-20 left-1/2 z-30 flex -translate-x-1/2 items-center gap-3 rounded-full border border-white/15 bg-black/75 py-1.5 ps-4 pe-1.5 text-sm text-white shadow-2xl backdrop-blur-md"
                @mouseenter="setResumeBannerHovered(true)"
                @mouseleave="setResumeBannerHovered(false)"
                @focusin="handleResumeBannerFocusIn"
                @focusout="handleResumeBannerFocusOut"
            >
                <span class="whitespace-nowrap tabular-nums">
                    {{
                        t('player.resumed_at', {
                            time: playback.formatTime(resumedAt),
                        })
                    }}
                </span>
                <button
                    type="button"
                    class="hover:bg-accent-300 focus-visible:ring-accent-400 min-h-11 rounded-full bg-white px-3.5 text-xs font-bold whitespace-nowrap text-black transition-colors focus-visible:ring-2 focus-visible:outline-none"
                    @click.stop="startOver"
                >
                    {{ t('player.start_over') }}
                </button>
            </div>
        </Transition>

        <!-- Modals & Drawers -->
        <CinemaSubtitlesModal
            :is-open="showSubtitlesModal"
            :subtitles="subtitles.availableSubtitles.value"
            :selected-id="subtitles.selectedSubtitleId.value"
            :delay="subtitles.subtitleDelay.value"
            :font="subtitles.subtitleFont.value"
            :font-size="subtitles.subtitleFontSize.value"
            :is-translating="subtitles.isTranslatingSubtitle.value"
            :can-save-delay="isAdminUser"
            :is-saving-delay="subtitles.isSavingSubtitleDelay.value"
            @close="showSubtitlesModal = false"
            @select="subtitles.loadSubtitleTrack"
            @adjust-delay="subtitles.adjustSubtitleDelay"
            @reset-delay="subtitles.resetSubtitleDelay"
            @save-delay="subtitles.saveSubtitleDelayToFile"
            @set-font="subtitles.setSubtitleFont"
            @set-size="subtitles.setSubtitleFontSize"
            @open-search="
                showSubtitlesModal = false;
                showSubtitleSearchModal = true;
            "
            @translate="handleTranslate"
        />

        <CinemaSubtitleSearchModal
            :is-open="showSubtitleSearchModal"
            :item="playback.activeItem.value"
            :is-episode="playback.isEpisode.value"
            :is-translating="subtitles.isTranslatingSubtitle.value"
            @close="showSubtitleSearchModal = false"
            @translate="handleTranslate"
            @downloaded="
                (downloadedSub) => {
                    const type = playback.isEpisode.value ? 'episode' : 'movie';
                    const id =
                        playback.activeItem.value?.watchable_id ||
                        playback.activeItem.value?.id;
                    subtitles.fetchSubtitlesForMedia(
                        type,
                        id,
                        downloadedSub?.id,
                    );
                }
            "
        />

        <CinemaEqualizerModal
            :is-open="showEqualizerModal"
            :vocal-boost="audioPipeline.vocalBoost.value"
            :bass-boost="audioPipeline.bassBoost.value"
            :night-mode="audioPipeline.nightMode.value"
            :audio-delay-ms="audioPipeline.audioDelayMs.value"
            @close="showEqualizerModal = false"
            @toggle-vocal-boost="audioPipeline.toggleVocalBoost"
            @toggle-bass-boost="audioPipeline.toggleBassBoost"
            @toggle-night-mode="audioPipeline.toggleNightMode"
            @set-audio-delay="audioPipeline.setAudioDelay"
            @nudge-audio-delay="audioPipeline.nudgeAudioDelay"
            @reset-audio-delay="audioPipeline.resetAudioDelay"
        />

        <CinemaPlaylistDrawer
            :is-open="showPlaylistDrawer"
            :playlist="currentPlaylist"
            :current-item-id="playback.activeItem.value?.id"
            :is-episode="playback.isEpisode.value"
            @close="showPlaylistDrawer = false"
            @select="changeActiveMedia"
        />

        <CinemaDiagnosticsHud
            :is-open="showDiagnosticsHud"
            :item="playback.activeItem.value"
            :is-remux-stream="playback.isRemuxStream.value"
            :stream-url="playback.streamUrl.value"
            :current-time="playback.currentTime.value"
            :duration="playback.duration.value"
            :buffered-percent="playback.bufferedPercent.value"
            :live-resolution="playback.liveResolution.value"
            :display-codec="
                playback.activeItem.value?.video_codec ||
                playback.activeItem.value?.codec ||
                'H.264'
            "
            :display-audio="playback.activeItem.value?.audio_codec || 'AAC'"
            :remux-start-offset="playback.remuxStartOffset.value"
            :audio-delay-ms="audioPipeline.audioDelayMs.value"
            @close="showDiagnosticsHud = false"
        />

        <CinemaShortcutsOverlay
            :is-open="showShortcutsOverlay"
            :autoplay-next="upNext.isEnabled.value"
            @close="showShortcutsOverlay = false"
            @update:autoplay-next="upNext.setEnabled"
        />

        <CinemaSkipIntroButton
            v-if="skipIntro.isInIntro.value && !upNext.isVisible.value"
            :is-controls-visible="playback.isControlsVisible.value"
            @skip="skipIntro.skipIntro"
        />

        <CinemaUpNextCard
            v-if="upNext.isVisible.value"
            :next-title="nextItemTitle"
            :seconds-left="upNext.secondsLeft.value"
            :countdown-seconds="upNext.countdownSeconds"
            :is-controls-visible="playback.isControlsVisible.value"
            @play-now="upNext.playNow"
            @cancel="upNext.cancel"
            @disable="disableUpNext"
        />
    </div>
</template>
