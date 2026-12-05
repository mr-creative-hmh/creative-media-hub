<script setup lang="ts">
import { ref, nextTick, watch } from 'vue';
import {
    Play,
    Pause,
    SkipBack,
    SkipForward,
    RotateCcw,
    RotateCw,
    Volume2,
    Volume1,
    VolumeX,
    MessageSquare,
    Sliders,
    Layers,
    Activity,
    Keyboard,
    Maximize2,
    Minimize2,
    Check,
} from '@lucide/vue';
import PlayerIconButton from '@/components/player/PlayerIconButton.vue';
import { usePlayerPopover } from '@/composables/player/usePlayerPopover';
import { useI18n } from '@/i18n/useI18n';
import { menuFocusIndex } from '@/lib/player/menuKeys';

const props = withDefaults(
    defineProps<{
        isPlaying: boolean;
        isMuted: boolean;
        volume: number;
        currentTime: number;
        duration: number;
        formatTime: (sec: number) => string;
        hasNext: boolean;
        hasPrevious: boolean;
        isControlsVisible: boolean;
        hasSubtitles: boolean;
        isFullscreen: boolean;
        hasPlaylist?: boolean;
        playbackRate?: number;
    }>(),
    {
        playbackRate: 1.0,
    },
);

const emit = defineEmits<{
    (e: 'play-pause'): void;
    (e: 'next'): void;
    (e: 'prev'): void;
    (e: 'seek-relative', sec: number): void;
    (e: 'toggle-mute'): void;
    (e: 'volume-change', val: number): void;
    (e: 'toggle-subtitles'): void;
    (e: 'toggle-equalizer'): void;
    (e: 'toggle-playlist'): void;
    (e: 'toggle-diagnostics'): void;
    (e: 'toggle-help'): void;
    (e: 'toggle-fullscreen'): void;
    (e: 'set-speed', rate: number): void;
}>();

const { t } = useI18n();

const SPEED_OPTIONS = [0.5, 0.75, 1.0, 1.25, 1.5, 2.0];
const speedRootRef = ref<HTMLElement | null>(null);
const speedTriggerRef = ref<InstanceType<typeof PlayerIconButton> | null>(null);
const speedMenuRef = ref<HTMLElement | null>(null);
const speedMenu = usePlayerPopover(
    speedRootRef,
    () => (speedTriggerRef.value?.$el as HTMLElement | undefined) ?? null,
);

const speedItems = (): HTMLElement[] =>
    Array.from(
        speedMenuRef.value?.querySelectorAll<HTMLElement>(
            '[role="menuitemradio"]',
        ) ?? [],
    );

// Opening the menu moves focus to the checked speed, as a menu should.
watch(speedMenu.isOpen, async (open) => {
    if (!open) {
        return;
    }

    await nextTick();
    const items = speedItems();
    const checked = SPEED_OPTIONS.indexOf(props.playbackRate);
    items[checked >= 0 ? checked : 0]?.focus();
});

// The bar fades out with the controls; a menu left open would float on its own.
watch(
    () => props.isControlsVisible,
    (visible) => {
        if (!visible) {
            speedMenu.close();
        }
    },
);

/**
 * Arrow keys move between speeds instead of changing the volume; Tab leaves the menu.
 */
const handleSpeedMenuKeydown = (e: KeyboardEvent) => {
    if (e.key === 'Tab') {
        speedMenu.close();
        return;
    }

    const items = speedItems();
    const next = menuFocusIndex(
        e.key,
        items.indexOf(document.activeElement as HTMLElement),
        items.length,
    );

    if (next === null) {
        return;
    }

    e.preventDefault();
    e.stopPropagation();
    items[next]?.focus();
};

const selectSpeed = (rate: number) => {
    emit('set-speed', rate);
    speedMenu.close(true);
};

const handleVolumeInput = (e: Event) => {
    const val = parseFloat((e.target as HTMLInputElement).value);
    emit('volume-change', val);
};
</script>

<template>
    <div
        class="pointer-events-auto flex flex-wrap items-center justify-between gap-x-2 gap-y-1 sm:gap-4"
    >
        <!-- Left: Play/Pause, Next/Prev, Skip, Volume, Time -->
        <div class="flex min-w-0 flex-wrap items-center gap-1 sm:gap-3">
            <!-- Prev Episode -->
            <PlayerIconButton
                v-if="hasPlaylist"
                :disabled="!hasPrevious"
                :label="t('player.prev_episode')"
                @click="emit('prev')"
            >
                <SkipBack class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Seek -10s -->
            <PlayerIconButton
                :label="t('player.seek_back_10')"
                @click="emit('seek-relative', -10)"
            >
                <RotateCcw class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Main Play / Pause -->
            <PlayerIconButton
                variant="primary"
                :label="isPlaying ? t('player.pause') : t('player.play')"
                @click="emit('play-pause')"
            >
                <Pause
                    v-if="isPlaying"
                    class="h-5 w-5 fill-current sm:h-6 sm:w-6"
                />
                <Play
                    v-else
                    class="h-5 w-5 translate-x-0.5 fill-current sm:h-6 sm:w-6"
                />
            </PlayerIconButton>

            <!-- Seek +10s -->
            <PlayerIconButton
                :label="t('player.seek_forward_10')"
                @click="emit('seek-relative', 10)"
            >
                <RotateCw class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Next Episode -->
            <PlayerIconButton
                v-if="hasPlaylist"
                :disabled="!hasNext"
                :label="t('player.next_episode')"
                @click="emit('next')"
            >
                <SkipForward class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Volume Control Group -->
            <div class="group/volume hidden items-center gap-2 ps-1 sm:flex">
                <PlayerIconButton
                    :label="isMuted ? t('player.unmute') : t('player.mute')"
                    @click="emit('toggle-mute')"
                >
                    <VolumeX
                        v-if="isMuted || volume === 0"
                        class="text-danger-400 h-5 w-5"
                    />
                    <Volume1 v-else-if="volume < 0.5" class="h-5 w-5" />
                    <Volume2 v-else class="h-5 w-5" />
                </PlayerIconButton>
                <input
                    type="range"
                    min="0"
                    max="1"
                    step="0.05"
                    :value="isMuted ? 0 : volume"
                    :aria-label="t('player.volume')"
                    @input="handleVolumeInput"
                    class="accent-accent-400 h-1.5 w-16 cursor-pointer rounded-full bg-white/20 opacity-70 transition-opacity group-hover/volume:opacity-100 md:w-24"
                />
            </div>

            <!-- Time Display -->
            <div
                class="ps-1 font-mono text-xs font-semibold whitespace-nowrap text-white/90 select-none sm:text-sm"
            >
                <span>{{ formatTime(currentTime) }}</span>
                <span class="mx-1 text-white/40">/</span>
                <span class="text-white/60">{{ formatTime(duration) }}</span>
            </div>
        </div>

        <!-- Right: Action Buttons (Subtitles, EQ, Playlist, HUD, Fullscreen) -->
        <div class="flex items-center gap-1 sm:gap-2">
            <!-- Subtitles Button -->
            <PlayerIconButton
                :label="t('player.subtitles')"
                @click="emit('toggle-subtitles')"
            >
                <MessageSquare class="h-4 w-4 sm:h-5 sm:w-5" />
                <span
                    v-if="hasSubtitles"
                    class="bg-accent-400 absolute top-2 right-2 h-1.5 w-1.5 rounded-full shadow-sm"
                />
            </PlayerIconButton>

            <!-- Equalizer Button -->
            <PlayerIconButton
                :label="t('player.audio_enhancements')"
                @click="emit('toggle-equalizer')"
            >
                <Sliders class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Playlist Drawer Button -->
            <PlayerIconButton
                v-if="hasPlaylist"
                :label="t('player.episodes_list')"
                @click="emit('toggle-playlist')"
            >
                <Layers class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Diagnostics HUD Button -->
            <PlayerIconButton
                class="hidden md:inline-flex"
                :label="t('player.stream_diagnostics')"
                @click="emit('toggle-diagnostics')"
            >
                <Activity class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Keyboard shortcuts (only useful with a keyboard) -->
            <PlayerIconButton
                class="hidden md:inline-flex [@media(hover:none)]:hidden"
                :label="t('player.keyboard_shortcuts')"
                @click="emit('toggle-help')"
            >
                <Keyboard class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>

            <!-- Playback Speed Menu Button -->
            <div ref="speedRootRef" class="relative">
                <PlayerIconButton
                    ref="speedTriggerRef"
                    class="px-2 font-mono text-xs font-bold"
                    :class="
                        playbackRate !== 1.0
                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 border'
                            : undefined
                    "
                    :label="t('player.playback_speed')"
                    aria-haspopup="menu"
                    aria-controls="cinema-speed-menu"
                    :aria-expanded="speedMenu.isOpen.value ? 'true' : 'false'"
                    @click="speedMenu.toggle()"
                >
                    <span>{{ playbackRate }}x</span>
                </PlayerIconButton>

                <!-- Speed Menu Dropdown -->
                <transition name="fade">
                    <div
                        v-if="speedMenu.isOpen.value"
                        id="cinema-speed-menu"
                        ref="speedMenuRef"
                        role="menu"
                        :aria-label="t('player.playback_speed')"
                        class="bg-surface/95 absolute right-0 bottom-full z-50 mb-2 flex w-28 flex-col gap-0.5 rounded-2xl border border-white/10 p-1 shadow-2xl backdrop-blur-xl"
                        @keydown="handleSpeedMenuKeydown"
                    >
                        <button
                            v-for="rate in SPEED_OPTIONS"
                            :key="rate"
                            type="button"
                            role="menuitemradio"
                            :aria-checked="
                                playbackRate === rate ? 'true' : 'false'
                            "
                            tabindex="-1"
                            @click="selectSpeed(rate)"
                            class="focus-visible:ring-accent-400 flex min-h-11 items-center justify-between rounded-xl px-3 font-mono text-xs font-bold transition focus-visible:ring-2 focus-visible:outline-none"
                            :class="
                                playbackRate === rate
                                    ? 'bg-accent-500 text-surface font-black'
                                    : 'text-ink-soft hover:bg-white/10 hover:text-white'
                            "
                        >
                            <span>{{ rate }}x</span>
                            <Check
                                v-if="playbackRate === rate"
                                class="h-3.5 w-3.5"
                            />
                        </button>
                    </div>
                </transition>
            </div>

            <!-- Fullscreen Button -->
            <PlayerIconButton
                :label="
                    isFullscreen
                        ? t('player.exit_fullscreen')
                        : t('player.fullscreen')
                "
                @click="emit('toggle-fullscreen')"
            >
                <Minimize2 v-if="isFullscreen" class="h-4 w-4 sm:h-5 sm:w-5" />
                <Maximize2 v-else class="h-4 w-4 sm:h-5 sm:w-5" />
            </PlayerIconButton>
        </div>
    </div>
</template>
