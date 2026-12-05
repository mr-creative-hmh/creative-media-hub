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
        class="border-accent-500/30 text-ink-soft pointer-events-auto absolute top-20 right-4 z-40 max-h-[70vh] w-80 max-w-[calc(100vw-2rem)] space-y-3 overflow-auto rounded-2xl border bg-black/85 p-4 font-mono text-xs shadow-2xl backdrop-blur-xl sm:right-6 sm:w-96"
    >
        <!-- Header -->
        <div
            class="flex items-center justify-between border-b border-white/10 pb-2"
        >
            <div class="text-accent-400 flex items-center gap-2 font-bold">
                <Activity class="h-4 w-4" />
                <span dir="auto">{{ t('player.stream_diagnostics') }}</span>
            </div>
            <button
                :aria-label="t('common.close')"
                @click="emit('close')"
                class="text-muted-foreground focus-visible:ring-accent-400 rounded-lg p-1 transition-colors hover:bg-white/10 hover:text-white focus-visible:ring-2 focus-visible:outline-none"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <!-- Metrics Grid -->
        <div class="space-y-1.5 text-xs">
            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_pipeline_engine')
                }}</span>
                <span
                    :class="
                        isRemuxStream
                            ? 'text-warning-400 font-bold'
                            : 'text-success-400 font-bold'
                    "
                >
                    {{
                        isRemuxStream
                            ? t('player.hud_engine_remux')
                            : t('player.hud_engine_direct')
                    }}
                </span>
            </div>

            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_resolution_live')
                }}</span>
                <span class="font-bold text-white">{{
                    liveResolution || t('player.hud_detecting')
                }}</span>
            </div>

            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_video_codec')
                }}</span>
                <span class="text-white">{{ displayCodec }}</span>
            </div>

            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_audio_codec')
                }}</span>
                <span class="text-white">{{ displayAudio }}</span>
            </div>

            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_timeline')
                }}</span>
                <span class="text-accent-300 font-bold"
                    >{{ currentTime.toFixed(2) }}s /
                    {{ duration.toFixed(2) }}s</span
                >
            </div>

            <div v-if="isRemuxStream" class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_remux_offset')
                }}</span>
                <span class="text-warning-300 font-bold"
                    >{{ remuxStartOffset.toFixed(2) }}s</span
                >
            </div>

            <div class="flex justify-between">
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_audio_delay')
                }}</span>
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
                <span dir="auto" class="text-ink-muted">{{
                    t('player.hud_buffer')
                }}</span>
                <span class="text-success-300"
                    >{{ bufferedPercent.toFixed(1) }}%</span
                >
            </div>

            <div
                class="text-ink-muted text-2xs truncate border-t border-white/10 pt-2"
                :title="streamUrl"
            >
                <span
                    dir="auto"
                    class="text-muted-foreground block font-bold"
                    >{{ t('player.hud_stream_url') }}</span
                >
                {{ streamUrl }}
            </div>
        </div>
    </div>
</template>
