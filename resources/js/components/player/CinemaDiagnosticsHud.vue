<script setup lang="ts">
import { computed } from 'vue';
import { X, Activity, Server, Cpu, HardDrive } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    isOpen: boolean;
    item: any;
    isRemuxStream: boolean;
    streamUrl: string;
    currentTime: number;
    duration: number;
    bufferedPercent: number;
    liveResolution: string;
    displayCodec: string;
    displayAudio: string;
    remuxStartOffset: number;
    audioDelayMs: number;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <div
        v-if="isOpen"
        class="border-accent-500/30 text-ink-soft pointer-events-auto absolute top-20 right-4 z-40 w-80 space-y-3 rounded-2xl border bg-black/85 p-4 font-mono text-xs shadow-2xl backdrop-blur-xl sm:right-6 sm:w-96"
    >
        <!-- Header -->
        <div
            class="flex items-center justify-between border-b border-white/10 pb-2"
        >
            <div class="text-accent-400 flex items-center gap-2 font-bold">
                <Activity class="h-4 w-4" />
                <span>{{ t('player.stream_diagnostics') }}</span>
            </div>
            <button
                :aria-label="t('common.close')"
                @click="emit('close')"
                class="text-muted-foreground rounded-lg p-1 transition-colors hover:bg-white/10 hover:text-white"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <!-- Metrics Grid -->
        <div class="space-y-1.5 text-xs">
            <div class="flex justify-between">
                <span class="text-ink-muted">Pipeline Engine:</span>
                <span
                    :class="
                        isRemuxStream
                            ? 'text-warning-400 font-bold'
                            : 'text-success-400 font-bold'
                    "
                >
                    {{
                        isRemuxStream
                            ? 'FFmpeg Remux (AAC Transcode)'
                            : 'Native Direct (HTTP 206)'
                    }}
                </span>
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Resolution (Live):</span>
                <span class="font-bold text-white">{{
                    liveResolution || 'Detecting...'
                }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Video Codec:</span>
                <span class="text-white">{{ displayCodec }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Audio Codec:</span>
                <span class="text-white">{{ displayAudio }}</span>
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Timeline PTS:</span>
                <span class="text-accent-300 font-bold"
                    >{{ currentTime.toFixed(2) }}s /
                    {{ duration.toFixed(2) }}s</span
                >
            </div>

            <div v-if="isRemuxStream" class="flex justify-between">
                <span class="text-ink-muted">Remux Start Offset:</span>
                <span class="text-warning-300 font-bold"
                    >{{ remuxStartOffset.toFixed(2) }}s</span
                >
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Audio Delay (DSP):</span>
                <span
                    :class="
                        audioDelayMs === 0
                            ? 'text-muted-foreground'
                            : 'text-accent-300 font-bold'
                    "
                >
                    {{ audioDelayMs }}ms
                </span>
            </div>

            <div class="flex justify-between">
                <span class="text-ink-muted">Buffer Progress:</span>
                <span class="text-success-300"
                    >{{ bufferedPercent.toFixed(1) }}%</span
                >
            </div>

            <div
                class="text-ink-muted truncate border-t border-white/10 pt-2 text-[11px]"
                :title="streamUrl"
            >
                <span class="text-muted-foreground block font-bold"
                    >Stream Source URL:</span
                >
                {{ streamUrl }}
            </div>
        </div>
    </div>
</template>
