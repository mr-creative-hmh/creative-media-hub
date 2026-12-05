<script setup lang="ts">
import { Play, X } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    nextTitle: string;
    secondsLeft: number;
    countdownSeconds: number;
    isControlsVisible: boolean;
}>();

const emit = defineEmits<{
    playNow: [];
    cancel: [];
    disable: [];
}>();

const { t } = useI18n();

const progressPercent = computed(
    () =>
        ((props.countdownSeconds - props.secondsLeft) /
            props.countdownSeconds) *
        100,
);
</script>

<template>
    <div
        role="dialog"
        aria-live="polite"
        :aria-label="t('player.up_next')"
        class="bg-surface/90 text-ink absolute end-4 z-40 w-[min(22rem,calc(100%-2rem))] overflow-hidden rounded-2xl border border-white/10 shadow-2xl backdrop-blur-md transition-all duration-200 sm:end-8"
        :style="{ bottom: isControlsVisible ? '7rem' : '2.5rem' }"
        @click.stop
    >
        <div class="p-4">
            <p
                dir="auto"
                class="text-accent-300 text-xs font-semibold tracking-wide uppercase"
            >
                {{ t('player.up_next') }}
            </p>
            <p
                dir="auto"
                class="mt-1 line-clamp-2 text-base leading-snug font-bold"
            >
                {{ nextTitle }}
            </p>
            <p dir="auto" class="text-ink-soft mt-1 text-sm">
                {{ t('player.up_next_in', { sec: secondsLeft }) }}
            </p>

            <div class="mt-3 flex items-center gap-2">
                <button
                    type="button"
                    class="bg-accent-500 text-surface hover:bg-accent-400 focus-visible:ring-accent-300 inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold transition focus-visible:ring-2 focus-visible:outline-none"
                    @click="emit('playNow')"
                >
                    <Play class="size-4" aria-hidden="true" />
                    {{ t('player.up_next_play_now') }}
                </button>
                <button
                    type="button"
                    class="text-ink-soft hover:text-ink focus-visible:ring-accent-300 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-white/15 px-4 text-sm font-semibold transition hover:bg-white/10 focus-visible:ring-2 focus-visible:outline-none"
                    @click="emit('cancel')"
                >
                    <X class="size-4" aria-hidden="true" />
                    {{ t('player.up_next_cancel') }}
                </button>
            </div>
            <button
                type="button"
                class="text-ink-muted hover:text-ink-soft focus-visible:text-ink mt-2 min-h-11 w-full text-start text-xs underline-offset-2 hover:underline focus-visible:outline-none"
                @click="emit('disable')"
            >
                {{ t('player.up_next_turn_off') }}
            </button>
        </div>
        <div class="h-1 w-full bg-white/10" aria-hidden="true">
            <div
                class="bg-accent-400 h-full transition-[width] duration-1000 ease-linear"
                :style="{ width: `${progressPercent}%` }"
            />
        </div>
    </div>
</template>
