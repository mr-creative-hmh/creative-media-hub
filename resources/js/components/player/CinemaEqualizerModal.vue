<script setup lang="ts">
import {
    X,
    Sliders,
    Sparkles,
    Volume2,
    Moon,
    Clock,
    RotateCcw,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    isOpen: boolean;
    vocalBoost: boolean;
    bassBoost: boolean;
    nightMode: boolean;
    audioDelayMs: number;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'toggle-vocal-boost'): void;
    (e: 'toggle-bass-boost'): void;
    (e: 'toggle-night-mode'): void;
    (e: 'set-audio-delay', ms: number): void;
    (e: 'nudge-audio-delay', deltaMs: number): void;
    (e: 'reset-audio-delay'): void;
}>();

const { t } = useI18n();

const handleSliderInput = (e: Event) => {
    const val = parseInt((e.target as HTMLInputElement).value, 10);
    emit('set-audio-delay', val);
};
</script>

<template>
    <div
        v-if="isOpen"
        class="animate-in fade-in absolute inset-0 z-40 flex items-center justify-center bg-black/60 p-4 backdrop-blur-md duration-200"
        @click.self="emit('close')"
    >
        <div
            class="bg-surface-raised/95 w-full max-w-md space-y-6 overflow-hidden rounded-3xl border border-white/10 p-6 shadow-2xl"
        >
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div
                        class="border-accent-500/30 bg-accent-500/20 text-accent-400 flex h-8 w-8 items-center justify-center rounded-xl border"
                    >
                        <Sliders class="h-4 w-4" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-white">
                            {{ t('player.audio_enhancements') }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{ t('player.audio_studio_desc') }}
                        </p>
                    </div>
                </div>
                <button
                    :aria-label="t('common.close')"
                    @click="emit('close')"
                    class="text-muted-foreground rounded-xl p-2 transition hover:bg-white/10 hover:text-white"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Enhancement Toggles -->
            <div class="space-y-3">
                <!-- Vocal Boost -->
                <button
                    role="switch"
                    :aria-checked="vocalBoost"
                    @click="emit('toggle-vocal-boost')"
                    class="flex w-full items-center justify-between rounded-2xl border p-3.5 text-start transition"
                    :class="
                        vocalBoost
                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-200 shadow-accent-500/10 shadow-lg'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-8 w-8 items-center justify-center rounded-xl"
                            :class="
                                vocalBoost
                                    ? 'bg-accent-500 text-surface font-bold'
                                    : 'text-muted-foreground bg-white/10'
                            "
                        >
                            <Sparkles class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">
                                {{ t('player.vocal_boost') }}
                            </div>
                            <div class="text-muted-foreground text-xs">
                                {{ t('player.vocal_boost_desc') }}
                            </div>
                        </div>
                    </div>
                    <div
                        class="relative h-5 w-10 rounded-full transition-colors"
                        :class="vocalBoost ? 'bg-accent-500' : 'bg-white/20'"
                    >
                        <div
                            class="absolute top-0.5 h-3.5 w-3.5 rounded-full bg-white transition-transform"
                            :class="vocalBoost ? 'right-1' : 'left-1'"
                        />
                    </div>
                </button>

                <!-- Bass Boost -->
                <button
                    role="switch"
                    :aria-checked="bassBoost"
                    @click="emit('toggle-bass-boost')"
                    class="flex w-full items-center justify-between rounded-2xl border p-3.5 text-start transition"
                    :class="
                        bassBoost
                            ? 'border-accent-500/40 bg-accent-500/20 shadow-accent-500/10 text-accent-200 shadow-lg'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-8 w-8 items-center justify-center rounded-xl"
                            :class="
                                bassBoost
                                    ? 'bg-accent-500 text-surface font-bold'
                                    : 'text-muted-foreground bg-white/10'
                            "
                        >
                            <Volume2 class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">
                                {{ t('player.bass_boost') }}
                            </div>
                            <div class="text-muted-foreground text-xs">
                                {{ t('player.bass_boost_desc') }}
                            </div>
                        </div>
                    </div>
                    <div
                        class="relative h-5 w-10 rounded-full transition-colors"
                        :class="bassBoost ? 'bg-accent-500' : 'bg-white/20'"
                    >
                        <div
                            class="absolute top-0.5 h-3.5 w-3.5 rounded-full bg-white transition-transform"
                            :class="bassBoost ? 'right-1' : 'left-1'"
                        />
                    </div>
                </button>

                <!-- Night Mode -->
                <button
                    role="switch"
                    :aria-checked="nightMode"
                    @click="emit('toggle-night-mode')"
                    class="flex w-full items-center justify-between rounded-2xl border p-3.5 text-start transition"
                    :class="
                        nightMode
                            ? 'border-warning-500/40 bg-warning-500/20 text-warning-200 shadow-warning-500/10 shadow-lg'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-8 w-8 items-center justify-center rounded-xl"
                            :class="
                                nightMode
                                    ? 'bg-warning-500 text-surface font-bold'
                                    : 'text-muted-foreground bg-white/10'
                            "
                        >
                            <Moon class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="text-xs font-bold text-white">
                                {{ t('player.night_mode') }}
                            </div>
                            <div class="text-muted-foreground text-xs">
                                {{ t('player.night_mode_desc') }}
                            </div>
                        </div>
                    </div>
                    <div
                        class="relative h-5 w-10 rounded-full transition-colors"
                        :class="nightMode ? 'bg-warning-500' : 'bg-white/20'"
                    >
                        <div
                            class="absolute top-0.5 h-3.5 w-3.5 rounded-full bg-white transition-transform"
                            :class="nightMode ? 'right-1' : 'left-1'"
                        />
                    </div>
                </button>
            </div>

            <!-- Audio Delay Calibration -->
            <div class="space-y-3 border-t border-white/10 pt-3">
                <div class="flex items-center justify-between text-xs">
                    <span
                        class="text-muted-foreground flex items-center gap-1.5 font-semibold tracking-wider uppercase"
                    >
                        <Clock class="text-accent-400 h-3.5 w-3.5" />
                        {{ t('player.audio_sync') }}
                    </span>
                    <span
                        class="font-mono font-bold"
                        :class="
                            audioDelayMs === 0
                                ? 'text-muted-foreground'
                                : 'text-accent-400'
                        "
                    >
                        {{
                            audioDelayMs === 0
                                ? 'In Sync (0ms)'
                                : audioDelayMs > 0
                                  ? `+${audioDelayMs}ms`
                                  : `${audioDelayMs}ms`
                        }}
                    </span>
                </div>

                <!-- Slider -->
                <input
                    type="range"
                    min="-1000"
                    max="1000"
                    step="25"
                    :value="audioDelayMs"
                    @input="handleSliderInput"
                    class="accent-accent-400 h-2 w-full cursor-pointer rounded-full bg-white/20"
                />

                <!-- Quick Nudge Buttons -->
                <div class="flex items-center gap-2">
                    <button
                        @click="emit('nudge-audio-delay', -100)"
                        class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                    >
                        -100ms
                    </button>
                    <button
                        @click="emit('nudge-audio-delay', -25)"
                        class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                    >
                        -25ms
                    </button>
                    <button
                        @click="emit('reset-audio-delay')"
                        class="text-muted-foreground flex flex-1 items-center justify-center gap-1 rounded-xl border border-white/10 bg-white/5 py-1.5 text-xs font-bold transition hover:bg-white/10 hover:text-white"
                    >
                        <RotateCcw class="h-3 w-3" />
                        {{ t('player.reset') }}
                    </button>
                    <button
                        @click="emit('nudge-audio-delay', 25)"
                        class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                    >
                        +25ms
                    </button>
                    <button
                        @click="emit('nudge-audio-delay', 100)"
                        class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                    >
                        +100ms
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
