<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    ArrowLeft,
    X,
    Sparkles,
    Tv,
    Film,
    Wand2,
    Gauge,
    Settings,
} from '@lucide/vue';
import PlayerIconButton from '@/components/player/PlayerIconButton.vue';
import { usePlayerPopover } from '@/composables/player/usePlayerPopover';
import { useI18n } from '@/i18n/useI18n';
import { formatEpisodeTitle } from '@/lib/mediaTitle';
import { SHADER_LABEL_KEYS } from '@/lib/player/shaderPresets';
import type { ShaderPreset } from '@/lib/player/shaderPresets';

const props = defineProps<{
    item: any;
    isEpisode: boolean;
    isRemuxStream: boolean;
    engineMode?: 'web' | 'remux' | 'direct';
    shaderPreset?: ShaderPreset;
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

const isShaderActive = computed(
    () => !!props.shaderPreset && props.shaderPreset !== 'standard',
);
const shaderLabel = computed(() =>
    t(SHADER_LABEL_KEYS[props.shaderPreset ?? 'standard']),
);

const activeEngine = computed<'web' | 'remux' | 'direct'>(() => {
    if (props.engineMode === 'web') {
        return 'web';
    }

    return props.isRemuxStream ? 'remux' : 'direct';
});
const engineLabel = computed(() => t(`player.engine_${activeEngine.value}`));
const engineHint = computed(() =>
    t(`player.engine_${activeEngine.value}_hint`),
);
const engineClasses = computed(() => {
    if (activeEngine.value === 'remux') {
        return 'border-warning-500/40 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30';
    }

    if (activeEngine.value === 'direct') {
        return 'border-success-500/40 bg-success-500/20 text-success-300 hover:bg-success-500/30';
    }

    return 'border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30';
});

const settingsRootRef = ref<HTMLElement | null>(null);
const settingsTriggerRef = ref<InstanceType<typeof PlayerIconButton> | null>(
    null,
);
const settings = usePlayerPopover(
    settingsRootRef,
    () => (settingsTriggerRef.value?.$el as HTMLElement | undefined) ?? null,
);

// The header fades out with the controls; a popover left open would float on its own.
watch(
    () => props.isControlsVisible,
    (visible) => {
        if (!visible) {
            settings.close();
        }
    },
);

const pillClass =
    'flex min-h-11 w-full cursor-pointer items-center gap-2.5 rounded-xl border px-3 text-start text-xs font-bold transition focus-visible:ring-accent-400 focus-visible:ring-2 focus-visible:outline-none';
</script>

<template>
    <div
        class="pointer-events-auto absolute inset-x-0 top-0 z-30 flex items-center justify-between gap-2 bg-gradient-to-b from-black/90 via-black/50 to-transparent p-4 transition duration-300 motion-reduce:transition-none sm:p-6"
        :class="{
            'pointer-events-none -translate-y-4 opacity-0': !isControlsVisible,
        }"
    >
        <!-- Left: Back Button & Title -->
        <div class="flex min-w-0 items-center gap-3 sm:gap-4">
            <PlayerIconButton
                variant="glass"
                :label="t('common.back')"
                @click="emit('close')"
            >
                <ArrowLeft class="h-5 w-5" />
            </PlayerIconButton>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span
                        v-if="isEpisode"
                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs flex items-center gap-1 rounded-md border px-2 py-0.5 font-bold"
                    >
                        <Tv class="h-2.5 w-2.5" />
                        <span dir="auto">{{ t('media.tv_show') }}</span>
                    </span>
                    <span
                        v-else
                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs flex items-center gap-1 rounded-md border px-2 py-0.5 font-bold"
                    >
                        <Film class="h-2.5 w-2.5" />
                        <span dir="auto">{{ t('media.movie') }}</span>
                    </span>
                    <span
                        v-if="displayYear"
                        class="text-muted-foreground text-xs font-semibold"
                        >{{ displayYear }}</span
                    >
                </div>
                <h1
                    dir="auto"
                    class="max-w-xs truncate text-sm font-bold text-white sm:max-w-xl sm:text-lg"
                    :title="playerHeaderTitle"
                >
                    {{ playerHeaderTitle }}
                </h1>
            </div>
        </div>

        <!-- Right: Resolution, Settings, Close -->
        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <!-- Resolution Badge -->
            <span
                v-if="liveResolution || displayResolution"
                class="border-accent-500/30 bg-accent-500/10 text-accent-400 text-2xs rounded-lg border px-2 py-1 font-bold shadow-sm sm:text-xs"
            >
                {{ liveResolution || displayResolution }}
            </span>

            <!-- Settings popover: shader, data saver, stream engine -->
            <div ref="settingsRootRef" class="relative">
                <PlayerIconButton
                    ref="settingsTriggerRef"
                    variant="glass"
                    :label="t('player.settings_menu')"
                    aria-haspopup="true"
                    aria-controls="cinema-player-settings"
                    :aria-expanded="settings.isOpen.value ? 'true' : 'false'"
                    :class="settings.isOpen.value ? 'bg-white/20' : undefined"
                    @click="settings.toggle()"
                >
                    <Settings class="h-5 w-5" />
                    <span
                        v-if="isShaderActive || dataSaver"
                        class="bg-accent-400 absolute top-2 right-2 h-1.5 w-1.5 rounded-full"
                        aria-hidden="true"
                    />
                </PlayerIconButton>

                <Transition
                    enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
                    enter-from-class="opacity-0 -translate-y-1"
                    leave-active-class="transition duration-100 ease-in motion-reduce:transition-none"
                    leave-to-class="opacity-0 -translate-y-1"
                >
                    <div
                        v-if="settings.isOpen.value"
                        id="cinema-player-settings"
                        role="group"
                        :aria-label="t('player.settings_menu')"
                        class="bg-surface/95 absolute top-full right-0 z-50 mt-2 flex w-64 max-w-[calc(100vw-2rem)] flex-col gap-1.5 rounded-2xl border border-white/10 p-2 shadow-2xl backdrop-blur-xl"
                    >
                        <!-- K-Lite Shader Preset (cycles) -->
                        <button
                            type="button"
                            :class="[
                                pillClass,
                                isShaderActive
                                    ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30'
                                    : 'text-ink-soft border-white/15 bg-white/10 hover:bg-white/20',
                            ]"
                            :title="t('player.shader_preset_cycle')"
                            :aria-label="`${t('player.shader')}: ${shaderLabel}`"
                            @click="emit('toggle-shader')"
                        >
                            <Wand2 class="h-4 w-4 shrink-0" />
                            <span dir="auto" class="flex-1">{{
                                t('player.shader')
                            }}</span>
                            <span dir="auto" class="opacity-80">{{
                                shaderLabel
                            }}</span>
                        </button>

                        <!-- Data saver: light 720p stream for weak devices / slow Wi-Fi -->
                        <button
                            type="button"
                            :class="[
                                pillClass,
                                dataSaver
                                    ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30'
                                    : 'border-white/15 bg-white/10 text-white/70 hover:bg-white/15',
                            ]"
                            :aria-pressed="dataSaver ? 'true' : 'false'"
                            :title="t('player.data_saver_hint')"
                            @click="emit('toggle-data-saver')"
                        >
                            <Gauge class="h-4 w-4 shrink-0" />
                            <span dir="auto" class="flex-1">{{
                                t('player.data_saver')
                            }}</span>
                        </button>

                        <!-- Stream Engine Mode (cycles) -->
                        <button
                            type="button"
                            :class="[pillClass, engineClasses]"
                            :title="engineHint"
                            :aria-label="`${t('player.engine')}: ${engineLabel}`"
                            @click="emit('toggle-stream')"
                        >
                            <Sparkles class="h-4 w-4 shrink-0" />
                            <span dir="auto" class="flex-1">{{
                                t('player.engine')
                            }}</span>
                            <span dir="auto" class="opacity-80">{{
                                engineLabel
                            }}</span>
                        </button>
                    </div>
                </Transition>
            </div>

            <!-- Close Button -->
            <PlayerIconButton
                variant="glass"
                class="hover:bg-danger-500/20 hover:text-danger-400"
                :label="t('common.close')"
                @click="emit('close')"
            >
                <X class="h-5 w-5" />
            </PlayerIconButton>
        </div>
    </div>
</template>
