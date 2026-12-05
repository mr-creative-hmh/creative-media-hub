<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import CinemaSubtitleOverlay from '@/components/player/CinemaSubtitleOverlay.vue';
import { useCinemaSubtitles } from '@/composables/player/useCinemaSubtitles';
import { useCinemaAudioPipeline } from '@/composables/player/useCinemaAudioPipeline';
import { useCinemaKeyboardShortcuts } from '@/composables/player/useCinemaKeyboardShortcuts';
import { useAssRenderer } from '@/composables/player/useAssRenderer';
import { useInteractiveBranches } from '@/composables/player/useInteractiveBranches';
import type { ChoiceLanguage } from '@/composables/player/useInteractiveBranches';
import {
    Play,
    Pause,
    RotateCcw,
    Maximize2,
    Minimize2,
    ArrowLeft,
    X,
    Volume2,
    VolumeX,
    Sliders,
    MessageSquare,
    SkipBack,
    SkipForward,
    AlertTriangle,
    RefreshCw,
    Check,
} from '@lucide/vue';

const props = withDefaults(
    defineProps<{
        episode?: any;
        episodeId?: number;
    }>(),
    {
        episodeId: 5764,
    },
);

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { isRTL, t } = useI18n();
const toast = useToast();

const containerRef = ref<HTMLDivElement | null>(null);
const videoRef = ref<HTMLVideoElement | null>(null);

const isLoadingAssets = ref(true);
const isBuffering = ref(false);
const isPlaying = ref(false);
const isFullscreen = ref(false);
const showControls = ref(true);
const showSettings = ref(false);
const showSubtitlesMenu = ref(false);
const videoError = ref<string | null>(null);
const volume = ref(1.0);
const isMuted = ref(false);
const durationMsDisplay = ref(18734000); // 5h 12m exact
let controlsTimer: ReturnType<typeof setTimeout> | undefined;

const activeEpisodeId = computed(
    () =>
        props.episode?.id ||
        props.episode?.watchable_id ||
        props.episodeId ||
        5764,
);
const streamUrl = computed(() => `/stream/episode/${activeEpisodeId.value}`);

// Choice texts follow the app language.
const choiceLang = computed<ChoiceLanguage>(() => (isRTL.value ? 'ar' : 'en'));

// Subtitles (shared with the main player: encoding, ASS styling, size and delay).
const subtitles = useCinemaSubtitles({
    onToast: (msg) => toast.info(msg),
    onAssScript: (script) =>
        script === null
            ? assRenderer.hide().then(() => false)
            : assRenderer.show(script),
});
const assRenderer = useAssRenderer(videoRef, subtitles.subtitleDelay);
const {
    availableSubtitles,
    selectedSubtitleId,
    subtitleDelay,
    subtitleFont,
    subtitleFontSize,
    setSubtitleFont,
    setSubtitleFontSize,
    adjustSubtitleDelay,
    resetSubtitleDelay,
    loadSubtitleTrack,
} = subtitles;

// Audio delay through the shared Web Audio pipeline, created on first use.
const audioPipeline = useCinemaAudioPipeline();
const audioDelayMs = audioPipeline.audioDelayMs;
const updateAudioDelay = (val: number) => {
    audioPipeline.initAudioPipeline(videoRef.value);
    audioPipeline.setAudioDelay(val);
};

const branches = useInteractiveBranches({
    videoRef,
    choiceLang,
    onSeek: (seconds) => subtitles.updateActiveCue(seconds),
});
const {
    currentChoiceMoment,
    choiceCaption,
    choiceProgress,
    highlightedChoiceIndex,
    isChoiceSelected,
    selectedDigits,
    currentChapterName,
    currentMs,
    isPhoneScene,
    handleChoice,
    selectDigit,
    backspaceDigit,
    jumpForward,
    jumpBack,
} = branches;

const playVideo = () => {
    videoRef.value
        ?.play()
        .then(() => {
            isPlaying.value = true;
        })
        .catch(() => {
            isPlaying.value = false;
        });
};

const initEngine = async () => {
    isLoadingAssets.value = true;
    videoError.value = null;

    try {
        await branches.start();
        await subtitles.fetchSubtitlesForMedia(
            'episode',
            activeEpisodeId.value,
        );
        isLoadingAssets.value = false;
        branches.restorePlace();
        playVideo();
    } catch (err: any) {
        console.error('Failed to init Bandersnatch engine:', err);
        videoError.value =
            err.message ||
            'Failed to initialize Bandersnatch interactive engine';
        isLoadingAssets.value = false;
    }
};

const resetStory = () => {
    branches.resetStory();
    playVideo();
    toast.success(t('player.bandersnatch.reset_success'));
};

const handleTimeUpdate = () => {
    if (videoRef.value) {
        subtitles.updateActiveCue(videoRef.value.currentTime);
    }
    branches.onTimeUpdate();
};

const onLoadedMetadata = () => {
    if (videoRef.value?.duration) {
        durationMsDisplay.value = Math.round(videoRef.value.duration * 1000);
    }
};

const onPlay = () => {
    isPlaying.value = true;
    isBuffering.value = false;
    audioPipeline.resumeAudioContext();
};

const onVideoError = () => {
    isBuffering.value = false;
    const err = videoRef.value?.error;
    console.error('Video error:', err);
    videoError.value = err
        ? `Error (${err.code}): ${err.message || 'Stream disconnected'}`
        : t('player.unable_to_play_video');
};

const togglePlay = () => {
    const video = videoRef.value;
    if (!video) {
        return;
    }
    if (video.paused) {
        video
            .play()
            .then(() => {
                isPlaying.value = true;
                showControls.value = false;
            })
            .catch((err) => {
                console.error('Playback failed:', err);
                toast.error(
                    err.message || t('player.unable_to_start_playback'),
                );
            });
    } else {
        video.pause();
        isPlaying.value = false;
        showControls.value = true;
    }
};

const seekRelative = (seconds: number) => {
    if (videoRef.value) {
        videoRef.value.currentTime = Math.max(
            0,
            videoRef.value.currentTime + seconds,
        );
    }
};

const toggleMute = () => {
    if (!videoRef.value) {
        return;
    }
    isMuted.value = !isMuted.value;
    videoRef.value.muted = isMuted.value;
};

const onVolumeChange = (newVal: number) => {
    volume.value = Math.max(0, Math.min(1, newVal));
    if (videoRef.value) {
        videoRef.value.volume = volume.value;
        if (volume.value > 0) {
            isMuted.value = false;
            videoRef.value.muted = false;
        }
    }
};

const toggleFullscreen = () => {
    if (!containerRef.value) {
        return;
    }
    if (!document.fullscreenElement) {
        containerRef.value.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.().catch(() => {});
    }
};

const onFullscreenChange = () => {
    isFullscreen.value = Boolean(document.fullscreenElement);
};

const onMouseMove = () => {
    showControls.value = true;
    clearTimeout(controlsTimer);
    controlsTimer = setTimeout(() => {
        if (
            isPlaying.value &&
            !currentChoiceMoment.value &&
            !showSubtitlesMenu.value &&
            !showSettings.value
        ) {
            showControls.value = false;
        }
    }, 3500);
};

// Subtitle shortcuts: G/H shift timing, -/+ step through the sizes (same as the main player).
const SUBTITLE_SIZES = ['sm', 'md', 'lg', 'xl'] as const;
const handleSubtitleSize = (direction: 1 | -1) => {
    const current = SUBTITLE_SIZES.indexOf(subtitleFontSize.value);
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
    setSubtitleFontSize(next);
    toast.info(t('player.subtitle_size_toast', { size: next.toUpperCase() }));
};

const toggleSubtitlesMenu = () => {
    showSubtitlesMenu.value = !showSubtitlesMenu.value;
};

useCinemaKeyboardShortcuts({
    // Interactive keys: arrows pick a choice or jump scenes, R replays the scene, C opens subtitles.
    onBeforeKey: (e) => {
        if (e.code === 'ArrowLeft' || e.code === 'ArrowRight') {
            e.preventDefault();
            branches.handleArrow(e.code === 'ArrowLeft' ? -1 : 1);

            return true;
        }
        if (e.code === 'KeyR') {
            branches.replaySegment();

            return true;
        }

        return false;
    },
    onTogglePlay: togglePlay,
    onSeekRelative: seekRelative,
    onVolumeUp: () => onVolumeChange(volume.value + 0.05),
    onVolumeDown: () => onVolumeChange(volume.value - 0.05),
    onToggleMute: toggleMute,
    onToggleFullscreen: toggleFullscreen,
    onToggleSubtitles: toggleSubtitlesMenu,
    onToggleEqualizer: toggleSubtitlesMenu,
    onToggleDiagnostics: () => {},
    onSubtitleDelay: (delta) => {
        adjustSubtitleDelay(delta);
        toast.info(t('player.subtitle_sync_sec', { sec: subtitleDelay.value }));
    },
    onSubtitleSize: handleSubtitleSize,
    onClose: () => emit('close'),
    isModalOpen: () => showSubtitlesMenu.value || showSettings.value,
    closeTopModal: () => {
        if (showSubtitlesMenu.value) {
            showSubtitlesMenu.value = false;
        } else {
            showSettings.value = false;
        }

        return true;
    },
});

const formatTime = (ms: number) => {
    const totalSec = Math.floor(ms / 1000);
    const h = Math.floor(totalSec / 3600);
    const m = Math.floor((totalSec % 3600) / 60);
    const s = totalSec % 60;
    if (h > 0) {
        return `${h}:${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
    }

    return `${m}:${s.toString().padStart(2, '0')}`;
};

onMounted(() => {
    void initEngine();
    document.addEventListener('fullscreenchange', onFullscreenChange);
});

onBeforeUnmount(() => {
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    clearTimeout(controlsTimer);
});
</script>

<template>
    <!-- Always LTR layout matching CinemaPlayer, even when Arabic locale is active -->
    <div
        ref="containerRef"
        dir="ltr"
        @mousemove="onMouseMove"
        class="fixed inset-0 z-[100] flex flex-col overflow-hidden bg-black font-sans text-white select-none"
    >
        <!-- LOADING SPINNER -->
        <div
            v-if="isLoadingAssets"
            class="absolute inset-0 z-50 flex flex-col items-center justify-center bg-black/95 backdrop-blur-md"
        >
            <div class="relative mb-4 h-16 w-16">
                <div
                    class="border-danger-500/20 absolute inset-0 animate-ping rounded-full border-4"
                ></div>
                <div
                    class="border-t-danger-500 h-16 w-16 animate-spin rounded-full border-4 border-r-transparent border-b-white/20 border-l-transparent"
                ></div>
            </div>
            <h3
                class="text-danger-500 font-mono text-lg font-black tracking-widest uppercase"
            >
                {{ t('player.bandersnatch.loading_interactive') }}
            </h3>
            <p class="text-muted-foreground mt-1 text-xs">
                Black Mirror: Bandersnatch
            </p>
        </div>

        <!-- ERROR STATE -->
        <div
            v-if="videoError"
            class="absolute inset-0 z-50 flex flex-col items-center justify-center bg-black/95 p-6 text-center"
        >
            <div
                class="border-danger-500/30 bg-danger-600/20 text-danger-500 mb-4 flex h-16 w-16 items-center justify-center rounded-full border"
            >
                <AlertTriangle class="h-8 w-8" />
            </div>
            <h3 class="mb-2 text-lg font-bold text-white">
                {{ t('player.bandersnatch.playback_failed') }}
            </h3>
            <p class="text-muted-foreground mb-6 max-w-md text-xs">
                {{ videoError }}
            </p>
            <div class="flex items-center gap-3">
                <button
                    @click="initEngine"
                    class="bg-danger-600 shadow-danger-600/40 hover:bg-danger-500 flex cursor-pointer items-center gap-2 rounded-xl px-5 py-2.5 text-xs font-bold text-white shadow-lg"
                >
                    <RefreshCw class="h-4 w-4" />
                    <span>{{ t('player.bandersnatch.retry') }}</span>
                </button>
                <button
                    @click="emit('close')"
                    class="text-ink-soft cursor-pointer rounded-xl bg-white/10 px-5 py-2.5 text-xs font-bold hover:bg-white/20"
                >
                    {{ t('player.bandersnatch.close') }}
                </button>
            </div>
        </div>

        <!-- BUFFERING SPINNER -->
        <div
            v-if="isBuffering && !isLoadingAssets"
            class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center bg-black/30"
        >
            <div
                class="border-t-danger-500 h-12 w-12 animate-spin rounded-full border-3 border-white/20"
            ></div>
        </div>

        <!-- TOP BAR (AUTO-HIDES ON IDLE) - Top selector removed as requested -->
        <transition name="fade">
            <div
                v-if="showControls"
                class="pointer-events-auto absolute inset-x-0 top-0 z-40 flex items-center justify-between bg-gradient-to-b from-black/90 via-black/50 to-transparent p-4"
            >
                <div class="flex items-center gap-3">
                    <button
                        @click="emit('close')"
                        class="flex cursor-pointer items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3.5 py-2 text-xs font-bold text-white backdrop-blur-md transition hover:bg-white/20 active:scale-95"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        <span>{{
                            t('player.bandersnatch.back_to_library')
                        }}</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <span
                            class="border-danger-500/50 bg-danger-600/30 text-danger-400 text-2xs animate-pulse rounded-md border px-2 py-0.5 font-mono font-black tracking-wider uppercase"
                        >
                            INTERACTIVE
                        </span>
                        <h2
                            class="max-w-xs truncate text-sm font-extrabold tracking-wide text-white sm:max-w-md sm:text-base"
                        >
                            Black Mirror: Bandersnatch
                        </h2>
                        <span
                            class="text-ink-soft rounded border border-white/10 bg-white/10 px-2 py-0.5 font-mono text-xs"
                        >
                            Chapter {{ currentChapterName }}
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <!-- Reset Story (Instant, Reliable) -->
                    <button
                        @click="resetStory"
                        class="text-ink-soft hover:border-danger-500/40 hover:bg-danger-500/20 hover:text-danger-300 flex cursor-pointer items-center gap-1.5 rounded-xl border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-bold transition"
                        :title="t('player.bandersnatch.reset_story_title')"
                        :aria-label="t('player.bandersnatch.reset_story_title')"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        <span class="hidden sm:inline">{{
                            t('player.bandersnatch.reset_story')
                        }}</span>
                    </button>

                    <!-- Settings (Audio Sync) -->
                    <button
                        @click="
                            showSettings = !showSettings;
                            showSubtitlesMenu = false;
                        "
                        class="text-ink-soft cursor-pointer rounded-xl border border-white/15 bg-white/10 p-2 text-xs transition hover:bg-white/20 hover:text-white"
                        :class="
                            showSettings
                                ? 'border-danger-500 bg-danger-600 text-white'
                                : ''
                        "
                        :title="t('player.bandersnatch.audio_sync_delay')"
                        :aria-label="t('player.bandersnatch.audio_sync_delay')"
                    >
                        <Sliders class="h-4 w-4" />
                    </button>

                    <!-- Fullscreen -->
                    <button
                        @click="toggleFullscreen"
                        class="text-ink-soft cursor-pointer rounded-xl border border-white/15 bg-white/10 p-2 text-xs transition hover:bg-white/20 hover:text-white"
                        :title="
                            isFullscreen
                                ? t('player.exit_fullscreen')
                                : t('player.fullscreen_shortcut')
                        "
                        :aria-label="
                            isFullscreen
                                ? t('player.exit_fullscreen')
                                : t('player.fullscreen_shortcut')
                        "
                    >
                        <Minimize2 v-if="isFullscreen" class="h-4 w-4" />
                        <Maximize2 v-else class="h-4 w-4" />
                    </button>

                    <!-- Close -->
                    <button
                        @click="emit('close')"
                        class="hover:border-danger-500/50 hover:bg-danger-500/30 hover:text-danger-200 text-ink-soft cursor-pointer rounded-xl border border-white/15 bg-white/10 p-2 text-xs transition"
                        :title="t('player.close_esc')"
                        :aria-label="t('player.close_esc')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </transition>

        <!-- SETTINGS POPUP (AUDIO SYNC) -->
        <transition name="fade">
            <div
                v-if="showSettings"
                class="absolute top-16 right-4 z-50 w-72 space-y-3 rounded-2xl border border-white/20 bg-black/90 p-4 text-xs shadow-2xl backdrop-blur-xl"
            >
                <div
                    class="flex items-center justify-between border-b border-white/10 pb-2"
                >
                    <span
                        class="flex items-center gap-1.5 font-bold text-white"
                    >
                        <Sliders class="text-danger-500 h-3.5 w-3.5" />
                        <span>{{
                            t('player.bandersnatch.audio_sync_delay')
                        }}</span>
                    </span>
                    <button
                        :aria-label="t('common.close')"
                        @click="showSettings = false"
                        class="text-muted-foreground cursor-pointer hover:text-white"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div>
                    <div
                        class="text-2xs mb-1 flex items-center justify-between font-mono"
                    >
                        <span class="text-muted-foreground">{{
                            t('player.bandersnatch.audio_delay_label')
                        }}</span>
                        <span class="text-danger-400 font-bold"
                            >{{ audioDelayMs }}ms</span
                        >
                    </div>
                    <input
                        type="range"
                        min="-2000"
                        max="2000"
                        step="50"
                        :value="audioDelayMs"
                        @input="
                            updateAudioDelay(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ),
                            )
                        "
                        class="accent-danger-500 w-full cursor-pointer"
                    />
                </div>

                <div class="flex items-center justify-between pt-1">
                    <button
                        @click="updateAudioDelay(0)"
                        class="text-ink-soft text-2xs cursor-pointer rounded bg-white/10 px-2 py-1 hover:bg-white/20"
                    >
                        {{ t('player.bandersnatch.reset_delay') }}
                    </button>
                    <span class="text-ink-muted text-2xs font-mono"
                        >Direct Range Streaming</span
                    >
                </div>
            </div>
        </transition>

        <!-- SUBTITLE POPUP MENU (matching CinemaPlayer) -->
        <transition name="fade">
            <div
                v-if="showSubtitlesMenu"
                class="custom-scrollbar bg-surface/95 absolute right-4 bottom-16 z-50 flex max-h-[80vh] w-84 max-w-[90vw] flex-col gap-3 overflow-y-auto rounded-2xl border border-white/15 p-3.5 text-start shadow-2xl backdrop-blur-xl"
            >
                <div
                    class="flex items-center justify-between border-b border-white/10 pb-2"
                >
                    <span
                        class="flex items-center gap-1.5 text-xs font-bold text-white"
                    >
                        <MessageSquare class="text-accent-400 h-3.5 w-3.5" />
                        {{ t('player.subtitle_tracks') }}
                    </span>
                    <div class="flex items-center gap-2">
                        <span class="text-muted-foreground text-2xs"
                            >{{ availableSubtitles.length }}
                            {{ t('player.bandersnatch.available') }}</span
                        >
                        <button
                            :aria-label="t('common.close')"
                            @click="showSubtitlesMenu = false"
                            class="text-muted-foreground cursor-pointer hover:text-white"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Tracks List -->
                <div
                    class="custom-scrollbar flex max-h-40 flex-col gap-1 overflow-y-auto"
                >
                    <button
                        @click="loadSubtitleTrack('off')"
                        class="flex cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition"
                        :class="
                            selectedSubtitleId === 'off'
                                ? 'bg-accent-600 text-white'
                                : 'text-ink-soft hover:bg-white/10'
                        "
                    >
                        <span>{{ t('player.off') }}</span>
                        <Check
                            v-if="selectedSubtitleId === 'off'"
                            class="h-3.5 w-3.5"
                        />
                    </button>

                    <button
                        v-for="sub in availableSubtitles"
                        :key="sub.id"
                        @click="loadSubtitleTrack(sub.id)"
                        class="flex cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition"
                        :class="
                            selectedSubtitleId === sub.id
                                ? 'bg-accent-600 text-white'
                                : 'text-ink-soft hover:bg-white/10'
                        "
                    >
                        <div class="flex items-center gap-1.5 truncate">
                            <span
                                class="text-2xs rounded bg-black/40 px-1 py-0.5 uppercase"
                                >{{ sub.language || 'CC' }}</span
                            >
                            <span class="truncate">{{
                                sub.language_name || t('player.subtitles')
                            }}</span>
                            <span
                                v-if="sub.is_default"
                                class="text-ink-soft text-2xs rounded bg-white/15 px-1.5 py-0.5 font-mono"
                                >{{ t('player.default_track') }}</span
                            >
                        </div>
                        <Check
                            v-if="selectedSubtitleId === sub.id"
                            class="h-3.5 w-3.5 shrink-0"
                        />
                    </button>
                </div>

                <!-- Subtitle Size, Font & Sync Options (matching CinemaPlayer) -->
                <div
                    v-if="selectedSubtitleId !== 'off'"
                    class="flex flex-col gap-2.5 border-t border-white/10 pt-2.5"
                >
                    <!-- Font Size -->
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground text-2xs">{{
                            t('player.font_size')
                        }}</span>
                        <div
                            class="flex items-center gap-1 rounded-lg border border-white/10 bg-white/5 p-0.5"
                        >
                            <button
                                v-for="size in [
                                    'sm',
                                    'md',
                                    'lg',
                                    'xl',
                                ] as const"
                                :key="size"
                                @click="setSubtitleFontSize(size)"
                                class="text-2xs cursor-pointer rounded px-2 py-0.5 font-bold uppercase transition"
                                :class="
                                    subtitleFontSize === size
                                        ? 'bg-accent-600 text-white'
                                        : 'text-muted-foreground hover:text-white'
                                "
                            >
                                {{ size }}
                            </button>
                        </div>
                    </div>

                    <!-- Font Family / Style (Cairo, Jakarta, System) -->
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground text-2xs">{{
                            t('player.font_style')
                        }}</span>
                        <div
                            class="flex items-center gap-1 rounded-lg border border-white/10 bg-white/5 p-0.5"
                        >
                            <button
                                v-for="font in [
                                    { id: 'cairo', label: 'Cairo' },
                                    { id: 'jakarta', label: 'Jakarta' },
                                    {
                                        id: 'system',
                                        label: t('player.font_system'),
                                    },
                                ] as const"
                                :key="font.id"
                                @click="setSubtitleFont(font.id)"
                                class="text-2xs cursor-pointer rounded px-2 py-0.5 font-bold transition"
                                :class="
                                    subtitleFont === font.id
                                        ? 'bg-accent-600 text-white'
                                        : 'text-muted-foreground hover:text-white'
                                "
                            >
                                {{ font.label }}
                            </button>
                        </div>
                    </div>

                    <!-- Subtitle Delay Sync -->
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground text-2xs">{{
                            t('player.timing_sync')
                        }}</span>
                        <div class="flex items-center gap-1.5 font-mono">
                            <button
                                @click="adjustSubtitleDelay(-0.5)"
                                class="flex h-6 w-6 cursor-pointer items-center justify-center rounded-lg bg-white/10 text-xs font-bold text-white hover:bg-white/20"
                                title="-0.5s"
                            >
                                -
                            </button>
                            <span class="text-accent-400 px-1 text-xs font-bold"
                                >{{
                                    subtitleDelay >= 0
                                        ? `+${subtitleDelay}`
                                        : subtitleDelay
                                }}s</span
                            >
                            <button
                                @click="adjustSubtitleDelay(0.5)"
                                class="flex h-6 w-6 cursor-pointer items-center justify-center rounded-lg bg-white/10 text-xs font-bold text-white hover:bg-white/20"
                                title="+0.5s"
                            >
                                +
                            </button>
                            <button
                                v-if="subtitleDelay !== 0"
                                @click="resetSubtitleDelay"
                                class="text-muted-foreground text-2xs ms-1 cursor-pointer hover:text-white"
                            >
                                {{ t('player.bandersnatch.reset') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <!-- VIDEO CONTAINER -->
        <div
            class="relative flex h-full w-full flex-1 items-center justify-center overflow-hidden bg-black"
        >
            <video
                ref="videoRef"
                :src="streamUrl"
                class="h-full w-full cursor-pointer object-contain"
                @timeupdate="handleTimeUpdate"
                @loadedmetadata="onLoadedMetadata"
                @canplay="isBuffering = false"
                @play="onPlay"
                @pause="isPlaying = false"
                @waiting="isBuffering = true"
                @playing="isBuffering = false"
                @error="onVideoError"
                @click="togglePlay"
                @dblclick="toggleFullscreen"
                crossorigin="anonymous"
                playsinline
                preload="auto"
            ></video>

            <!-- SUBTITLE OVERLAY (shared with the main player, lifted above the choice panel) -->
            <CinemaSubtitleOverlay
                :active-cue-text="subtitles.activeCueText.value"
                :font-family="subtitles.subtitleFontFamily.value"
                :font-size="subtitleFontSize"
                :is-controls-visible="showControls"
                :bottom="
                    currentChoiceMoment
                        ? '10.5rem'
                        : showControls
                          ? '7.5rem'
                          : '3.5rem'
                "
            />
            <!-- PLAY / PAUSE LARGE ICON OVERLAY ON PAUSE -->
            <transition name="fade">
                <div
                    v-if="!isPlaying && !isLoadingAssets && !videoError"
                    @click="togglePlay"
                    class="absolute inset-0 z-20 flex cursor-pointer flex-col items-center justify-center bg-black/40 backdrop-blur-xs"
                >
                    <div
                        class="bg-danger-600/90 shadow-danger-600/50 flex h-22 w-22 items-center justify-center rounded-full text-white shadow-2xl transition hover:scale-110 active:scale-95"
                    >
                        <Play class="ms-1 h-10 w-10 fill-current" />
                    </div>
                    <span
                        class="text-ink mt-4 rounded-full border border-white/10 bg-black/70 px-4 py-1.5 font-mono text-xs font-bold"
                    >
                        {{ t('player.bandersnatch.click_to_play') }}
                    </span>
                </div>
            </transition>

            <!-- INTERACTIVE CHOICE HUD OVERLAY -->
            <transition name="fade">
                <div
                    v-if="
                        currentChoiceMoment &&
                        currentChoiceMoment.choices &&
                        currentChoiceMoment.choices.length > 0
                    "
                    class="pointer-events-auto absolute inset-x-0 bottom-16 z-30 flex flex-col items-center px-4"
                >
                    <!-- Choice Caption Question -->
                    <div v-if="choiceCaption" class="mb-4">
                        <span
                            class="text-ink rounded-full border border-white/30 bg-black/90 px-5 py-2 text-xs font-black tracking-widest uppercase shadow-2xl backdrop-blur-md sm:text-sm"
                        >
                            {{ choiceCaption }}
                        </span>
                    </div>

                    <!-- STANDARD 2-CHOICE BRANCH -->
                    <div
                        v-if="!isPhoneScene"
                        class="mb-4 flex w-full max-w-2xl items-center justify-center gap-6 sm:gap-12"
                    >
                        <button
                            v-for="(c, idx) in currentChoiceMoment.choices"
                            :key="c.id || idx"
                            @click.stop="handleChoice(Number(idx))"
                            :disabled="isChoiceSelected"
                            class="flex flex-1 cursor-pointer items-center justify-center rounded-2xl px-6 py-3.5 text-center text-sm font-extrabold tracking-wider uppercase shadow-2xl backdrop-blur-md transition duration-200 active:scale-95 sm:px-8 sm:py-5 sm:text-lg"
                            :class="[
                                highlightedChoiceIndex === Number(idx)
                                    ? 'bg-danger-600 shadow-danger-600/60 ring-danger-500 scale-105 border-2 border-white text-white ring-4'
                                    : isChoiceSelected
                                      ? 'text-ink-muted cursor-not-allowed border border-white/10 bg-black/40 opacity-50'
                                      : 'hover:border-danger-500 hover:bg-danger-600 border-2 border-white/30 bg-black/80 text-white hover:scale-105',
                            ]"
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    v-if="
                                        highlightedChoiceIndex === Number(idx)
                                    "
                                    class="h-2.5 w-2.5 animate-ping rounded-full bg-white"
                                ></span>
                                {{ c.text || c.id }}
                            </span>
                        </button>
                    </div>

                    <!-- PHONE SCENE 5-DIGIT KEYPAD -->
                    <div
                        v-else
                        class="mb-4 flex w-full max-w-sm flex-col items-center rounded-3xl border border-white/20 bg-black/90 p-6 shadow-2xl backdrop-blur-xl"
                    >
                        <div
                            class="text-ink-soft mb-3 font-mono text-xs font-bold"
                        >
                            {{ t('player.bandersnatch.enter_code') }}
                        </div>
                        <div
                            class="mb-4 flex items-center gap-3 font-mono text-2xl font-bold"
                        >
                            <span
                                v-for="i in 5"
                                :key="i"
                                class="flex h-12 w-9 items-center justify-center rounded-xl border border-white/20 bg-white/10 text-white"
                            >
                                {{ selectedDigits[i - 1] || '-' }}
                            </span>
                        </div>
                        <div class="grid w-full grid-cols-5 gap-2">
                            <button
                                v-for="d in [
                                    '1',
                                    '2',
                                    '3',
                                    '4',
                                    '5',
                                    '6',
                                    '7',
                                    '8',
                                    '9',
                                    '0',
                                ]"
                                :key="d"
                                @click.stop="selectDigit(d)"
                                :disabled="isChoiceSelected"
                                class="hover:border-danger-500 hover:bg-danger-600 flex h-10 cursor-pointer items-center justify-center rounded-xl border border-white/15 bg-white/10 font-mono text-base font-bold transition active:scale-90"
                            >
                                {{ d }}
                            </button>
                        </div>
                        <button
                            @click.stop="backspaceDigit"
                            class="text-muted-foreground text-2xs mt-3 cursor-pointer hover:text-white"
                        >
                            {{ t('player.bandersnatch.backspace') }}
                        </button>
                    </div>

                    <!-- COUNTDOWN TIMER PROGRESS BAR (NETFLIX STYLE) -->
                    <div
                        class="h-2 w-full max-w-xl overflow-hidden rounded-full bg-white/20 backdrop-blur-sm"
                    >
                        <div
                            class="via-danger-500 from-danger-600 h-full rounded-full bg-gradient-to-r to-white transition-all duration-100 ease-linear"
                            :style="{ width: `${choiceProgress}%` }"
                        ></div>
                    </div>
                </div>
            </transition>
        </div>

        <!-- BOTTOM CONTROLS BAR (AUTO-HIDES ON IDLE) -->
        <transition name="fade">
            <div
                v-if="showControls"
                class="pointer-events-auto absolute inset-x-0 bottom-0 z-40 flex items-center justify-between bg-gradient-to-t from-black/95 via-black/60 to-transparent p-4"
            >
                <div class="flex items-center gap-3">
                    <!-- Play / Pause -->
                    <button
                        :aria-label="
                            isPlaying ? t('player.pause') : t('player.play')
                        "
                        @click="togglePlay"
                        class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-white/20 active:scale-90"
                    >
                        <Pause v-if="isPlaying" class="h-5 w-5 fill-current" />
                        <Play v-else class="ms-0.5 h-5 w-5 fill-current" />
                    </button>

                    <!-- Jump Back (Previous Scene) -->
                    <button
                        @click="jumpBack"
                        class="text-ink-soft cursor-pointer rounded-xl bg-white/10 p-2.5 transition hover:bg-white/20 hover:text-white active:scale-90"
                        :title="t('player.bandersnatch.prev_scene')"
                        :aria-label="t('player.bandersnatch.prev_scene')"
                    >
                        <SkipBack class="h-4 w-4" />
                    </button>

                    <!-- Jump Forward (Next Scene) -->
                    <button
                        @click="jumpForward"
                        class="text-ink-soft cursor-pointer rounded-xl bg-white/10 p-2.5 transition hover:bg-white/20 hover:text-white active:scale-90"
                        :title="t('player.bandersnatch.next_scene')"
                        :aria-label="t('player.bandersnatch.next_scene')"
                    >
                        <SkipForward class="h-4 w-4" />
                    </button>

                    <!-- Volume Control -->
                    <div class="ms-2 flex items-center gap-2">
                        <button
                            :aria-label="
                                isMuted || volume === 0
                                    ? t('player.unmute')
                                    : t('player.mute')
                            "
                            @click="toggleMute"
                            class="text-ink-soft cursor-pointer p-2 hover:text-white"
                        >
                            <VolumeX
                                v-if="isMuted || volume === 0"
                                class="h-5 w-5"
                            />
                            <Volume2 v-else class="h-5 w-5" />
                        </button>
                        <input
                            type="range"
                            min="0"
                            max="1"
                            step="0.05"
                            :value="isMuted ? 0 : volume"
                            @input="
                                onVolumeChange(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ),
                                )
                            "
                            class="accent-danger-500 hidden w-20 cursor-pointer sm:block"
                        />
                    </div>

                    <!-- Time Display -->
                    <div class="text-ink-soft ms-2 font-mono text-xs">
                        <span>{{ formatTime(currentMs) }}</span>
                        <span class="text-ink-muted mx-1">/</span>
                        <span class="text-ink-muted">{{
                            formatTime(durationMsDisplay)
                        }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Subtitles Menu Button (matching CinemaPlayer) -->
                    <div class="relative">
                        <button
                            @click="
                                showSubtitlesMenu = !showSubtitlesMenu;
                                showSettings = false;
                            "
                            class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                            :class="
                                selectedSubtitleId !== 'off'
                                    ? 'border-accent-500 bg-accent-600/30 text-accent-200 shadow-accent-600/20 shadow-lg'
                                    : 'text-muted-foreground border-white/15 bg-white/10 hover:text-white'
                            "
                            :title="t('player.subtitles_audio_shortcut')"
                        >
                            <MessageSquare class="h-3.5 w-3.5" />
                            <span>CC</span>
                        </button>
                    </div>

                    <!-- Fullscreen -->
                    <button
                        @click="toggleFullscreen"
                        class="text-ink-soft cursor-pointer rounded-xl bg-white/10 p-2 hover:bg-white/20 hover:text-white active:scale-90"
                        :title="
                            isFullscreen
                                ? t('player.exit_fullscreen')
                                : t('player.fullscreen_shortcut')
                        "
                        :aria-label="
                            isFullscreen
                                ? t('player.exit_fullscreen')
                                : t('player.fullscreen_shortcut')
                        "
                    >
                        <Minimize2 v-if="isFullscreen" class="h-4 w-4" />
                        <Maximize2 v-else class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </transition>
    </div>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.05);
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.2);
    border-radius: 4px;
}

video::cue {
    display: none;
}
</style>
