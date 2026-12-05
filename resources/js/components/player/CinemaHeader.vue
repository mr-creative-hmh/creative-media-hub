<script setup lang="ts">
import { computed } from 'vue';
import { ArrowLeft, X, Sparkles, Tv, Film, Wand2, Gauge } from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import { formatEpisodeTitle } from '@/lib/mediaTitle';

const props = defineProps<{
    item: any;
    isEpisode: boolean;
    isRemuxStream: boolean;
    engineMode?: 'web' | 'remux' | 'direct';
    shaderPreset?: 'standard' | 'clarity' | 'vivid' | 'night';
    liveResolution?: string;
    displayResolution?: string;
    displayCodec?: string;
    displayAudio?: string;
    isControlsVisible: boolean;
    dataSaver?: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'toggle-stream'): void;
    (e: 'toggle-shader'): void;
    (e: 'toggle-data-saver'): void;
}>();

const { isRTL, t } = useI18n();

const playerHeaderTitle = computed(() => {
    if (props.isEpisode) {
        return formatEpisodeTitle(props.item, {
            isRTL: isRTL.value,
            includeSeriesName: true,
        });
    }

    if (isRTL.value && props.item?.title_ar) {
        return props.item.title_ar;
    }
    return props.item?.title || 'Media';
});

const displayYear = computed(() => {
    return (
        props.item?.release_year ||
        props.item?.year ||
        (props.item?.series?.release_year ?? '')
    );
});
</script>

<template>
    <div
        class="pointer-events-auto absolute inset-x-0 top-0 z-30 flex items-center justify-between bg-gradient-to-b from-black/90 via-black/50 to-transparent p-4 transition duration-300 sm:p-6"
        :class="{
            'pointer-events-none -translate-y-4 opacity-0': !isControlsVisible,
        }"
    >
        <!-- Left: Back Button & Title -->
        <div class="flex min-w-0 items-center gap-3 sm:gap-4">
            <button
                @click="emit('close')"
                class="rounded-full bg-white/10 p-2 text-white backdrop-blur-md transition hover:bg-white/20 active:scale-95 sm:p-2.5"
                :title="t('common.back')"
                :aria-label="t('common.back')"
            >
                <ArrowLeft class="h-5 w-5" />
            </button>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span
                        v-if="isEpisode"
                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-bold"
                    >
                        <Tv class="h-2.5 w-2.5" />
                        {{ t('media.tv_show') }}
                    </span>
                    <span
                        v-else
                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-bold"
                    >
                        <Film class="h-2.5 w-2.5" />
                        {{ t('media.movie') }}
                    </span>
                    <span
                        v-if="displayYear"
                        class="text-muted-foreground text-xs font-semibold"
                        >{{ displayYear }}</span
                    >
                </div>
                <h1
                    class="max-w-xs truncate text-sm font-bold text-white sm:max-w-xl sm:text-lg"
                    :title="playerHeaderTitle"
                >
                    {{ playerHeaderTitle }}
                </h1>
            </div>
        </div>

        <!-- Right: Badges, Engine Toggle, Close -->
        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <!-- Resolution Badge -->
            <span
                v-if="liveResolution || displayResolution"
                class="border-accent-500/30 bg-accent-500/10 text-accent-400 rounded-lg border px-2 py-1 text-[11px] font-bold shadow-sm sm:text-xs"
            >
                {{ liveResolution || displayResolution }}
            </span>

            <!-- K-Lite Shader Preset Toggle -->
            <button
                @click="emit('toggle-shader')"
                class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-2 py-1 text-[11px] font-bold backdrop-blur-md transition sm:px-2.5 sm:py-1.5 sm:text-xs"
                :class="
                    shaderPreset && shaderPreset !== 'standard'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-accent-500/10 hover:bg-accent-500/30 shadow-md'
                        : 'text-ink-soft border-white/15 bg-white/10 hover:bg-white/20'
                "
                :title="t('player.shader_preset_cycle')"
                :aria-label="t('player.shader_preset_cycle')"
            >
                <Wand2 class="h-3 w-3" />
                <span class="hidden md:inline">
                    {{
                        shaderPreset === 'clarity'
                            ? 'Sharpen'
                            : shaderPreset === 'vivid'
                              ? 'HDR Vivid'
                              : shaderPreset === 'night'
                                ? 'Night'
                                : 'Shader'
                    }}
                </span>
            </button>

            <!-- Data saver: light 720p stream for weak devices / slow Wi-Fi -->
            <button
                type="button"
                @click="emit('toggle-data-saver')"
                class="flex min-h-11 cursor-pointer items-center gap-1.5 rounded-xl border px-2 py-1 text-[11px] font-bold backdrop-blur-md transition sm:px-3 sm:py-1.5 sm:text-xs"
                :class="
                    dataSaver
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30'
                        : 'border-white/15 bg-white/10 text-white/70 hover:bg-white/15'
                "
                :aria-pressed="dataSaver ? 'true' : 'false'"
                :title="t('player.data_saver_hint')"
                :aria-label="t('player.data_saver_hint')"
            >
                <Gauge class="h-3 w-3" />
                <span class="hidden sm:inline">{{
                    t('player.data_saver')
                }}</span>
            </button>

            <!-- Stream Engine Mode Toggle -->
            <button
                @click="emit('toggle-stream')"
                class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-2 py-1 text-[11px] font-bold backdrop-blur-md transition sm:px-3 sm:py-1.5 sm:text-xs"
                :class="{
                    'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-accent-500/10 hover:bg-accent-500/30 shadow-md':
                        engineMode === 'web' || (!engineMode && isRemuxStream),
                    'border-warning-500/40 bg-warning-500/20 text-warning-300 shadow-warning-500/10 hover:bg-warning-500/30 shadow-md':
                        engineMode === 'remux',
                    'border-success-500/40 bg-success-500/20 text-success-300 shadow-success-500/10 hover:bg-success-500/30 shadow-md':
                        engineMode === 'direct' ||
                        (!engineMode && !isRemuxStream),
                }"
                :title="
                    engineMode === 'web'
                        ? 'Web Media Engine active (In-Browser MSE). Click to switch.'
                        : isRemuxStream
                          ? 'Server Remux active (AAC). Click to switch.'
                          : 'Direct Native Stream (Hardware). Click to switch.'
                "
            >
                <Sparkles class="text-accent-400 h-3 w-3" />
                <span class="hidden sm:inline">
                    {{
                        engineMode === 'web'
                            ? 'WEB (MSE)'
                            : isRemuxStream
                              ? 'REMUX (AAC)'
                              : 'DIRECT (HW)'
                    }}
                </span>
                <span class="sm:hidden">
                    {{
                        engineMode === 'web'
                            ? 'MSE'
                            : isRemuxStream
                              ? 'AAC'
                              : 'HW'
                    }}
                </span>
            </button>

            <!-- Close Button -->
            <button
                @click="emit('close')"
                class="rounded-full bg-white/10 p-2 text-white backdrop-blur-md transition hover:bg-red-500/20 hover:text-red-400 active:scale-95 sm:p-2.5"
                :title="t('common.close')"
                :aria-label="t('common.close')"
            >
                <X class="h-5 w-5" />
            </button>
        </div>
    </div>
</template>
