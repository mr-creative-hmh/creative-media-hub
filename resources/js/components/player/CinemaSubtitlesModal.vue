<script setup lang="ts">
import { computed, ref } from 'vue';
import PlayerPanel from '@/components/player/PlayerPanel.vue';
import {
    X,
    Check,
    ChevronDown,
    ChevronRight,
    Search,
    Type,
    Clock,
    RotateCcw,
    Save,
    Sparkles,
    Loader2,
    Volume2,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import type { SubtitleItem } from '@/composables/player/useCinemaSubtitles';

const props = defineProps<{
    isOpen: boolean;
    subtitles: SubtitleItem[];
    selectedId: number | string;
    delay: number;
    font: 'cairo' | 'jakarta' | 'system';
    fontSize: 'sm' | 'md' | 'lg' | 'xl';
    isTranslating?: boolean;
    canSaveDelay?: boolean;
    isSavingDelay?: boolean;
    audioTracks?: Array<{
        id: number | string;
        name: string;
        language?: string;
        isSelected?: boolean;
    }>;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'select', id: number | string): void;
    (e: 'adjust-delay', delta: number): void;
    (e: 'reset-delay'): void;
    (e: 'save-delay'): void;
    (e: 'set-font', font: 'cairo' | 'jakarta' | 'system'): void;
    (e: 'set-size', size: 'sm' | 'md' | 'lg' | 'xl'): void;
    (e: 'open-search'): void;
    (e: 'translate'): void;
    (e: 'select-audio', id: number | string): void;
}>();

const { t } = useI18n();

const showOtherLanguages = ref(false);
const otherFilter = ref('');

const isPrimaryLang = (lang?: string): boolean => {
    const code = (lang || '').toLowerCase();
    return ['ar', 'ara', 'arabic', 'en', 'eng', 'english'].includes(code);
};

const pinnedSubtitles = computed(() =>
    props.subtitles.filter(
        (sub) =>
            String(props.selectedId) === String(sub.id) ||
            isPrimaryLang(sub.language),
    ),
);

const otherSubtitles = computed(() =>
    props.subtitles.filter(
        (sub) =>
            String(props.selectedId) !== String(sub.id) &&
            !isPrimaryLang(sub.language),
    ),
);

const filteredOtherSubtitles = computed(() => {
    const q = otherFilter.value.trim().toLowerCase();
    if (q === '') {
        return otherSubtitles.value;
    }
    return otherSubtitles.value.filter(
        (sub) =>
            (sub.language_name || '').toLowerCase().includes(q) ||
            (sub.language || '').toLowerCase().includes(q),
    );
});

const selectedTrackIsExternal = computed(() => {
    if (props.selectedId === 'off') {
        return false;
    }
    const active = props.subtitles.find(
        (s) => String(s.id) === String(props.selectedId),
    );
    return Boolean(
        active && !active.is_embedded && active.source_type !== 'embedded',
    );
});
</script>

<template>
    <PlayerPanel
        :open="isOpen"
        :label="t('player.subtitles_settings')"
        panel-class="w-full max-w-md space-y-6 rounded-3xl p-6"
        @close="emit('close')"
    >
        <!-- Header -->
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div
                    class="border-accent-500/30 bg-accent-500/20 text-accent-400 flex h-8 w-8 items-center justify-center rounded-xl border"
                >
                    <Type class="h-4 w-4" />
                </div>
                <h3 dir="auto" class="text-base font-bold text-white">
                    {{ t('player.subtitles_settings') }}
                </h3>
            </div>
            <button
                :aria-label="t('common.close')"
                @click="emit('close')"
                class="text-muted-foreground rounded-xl p-2 transition hover:bg-white/10 hover:text-white"
            >
                <X class="h-5 w-5" />
            </button>
        </div>

        <!-- Track Selection List -->
        <div class="space-y-2">
            <label
                dir="auto"
                class="text-muted-foreground block text-xs font-semibold tracking-wider uppercase"
            >
                {{ t('player.select_track') }}
            </label>
            <div class="max-h-44 space-y-1.5 overflow-y-auto pe-1">
                <!-- Off Option -->
                <button
                    @click="emit('select', 'off')"
                    class="flex w-full items-center justify-between rounded-xl border px-3.5 py-2.5 text-start text-xs font-bold transition"
                    :class="
                        selectedId === 'off'
                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <span dir="auto">{{ t('player.subtitles_off') }}</span>
                    <Check
                        v-if="selectedId === 'off'"
                        class="text-accent-400 h-4 w-4"
                    />
                </button>

                <!-- Pinned Tracks (Active, Arabic, English) -->
                <button
                    v-for="sub in pinnedSubtitles"
                    :key="sub.id"
                    @click="emit('select', sub.id)"
                    class="flex w-full items-center justify-between rounded-xl border px-3.5 py-2.5 text-start text-xs font-bold transition"
                    :class="
                        String(selectedId) === String(sub.id)
                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <div class="flex items-center gap-2 truncate">
                        <span
                            class="text-2xs shrink-0 rounded border px-1.5 py-0.5 font-bold uppercase"
                            :class="
                                ['ar', 'ara', 'arabic'].includes(
                                    (sub.language || '').toLowerCase(),
                                )
                                    ? 'border-success-500/30 bg-success-500/20 text-success-300'
                                    : 'border-info-500/30 bg-info-500/20 text-info-300'
                            "
                        >
                            {{ sub.language || 'sub' }}
                        </span>
                        <span dir="auto" class="truncate">{{
                            sub.language_name ||
                            sub.language ||
                            t('player.subtitle_fallback_name')
                        }}</span>
                        <span
                            v-if="sub.source_type === 'ai_translated'"
                            class="border-success-500/30 bg-success-500/20 text-success-300 text-2xs shrink-0 rounded border px-1.5 py-0.5"
                        >
                            {{ t('player.ai_arabic') }}
                        </span>
                        <span
                            v-else-if="
                                sub.is_embedded ||
                                sub.source_type === 'embedded'
                            "
                            class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs shrink-0 rounded border px-1.5 py-0.5"
                        >
                            {{ t('player.embedded') }}
                        </span>
                        <span
                            v-else
                            class="border-accent-500/30 bg-accent-500/15 text-accent-300 text-2xs shrink-0 rounded border px-1.5 py-0.5"
                        >
                            {{ t('player.downloaded') }}
                        </span>
                        <span
                            v-if="sub.format"
                            class="text-ink-soft text-2xs shrink-0 rounded bg-white/10 px-1.5 py-0.5 uppercase"
                        >
                            {{ sub.format }}
                        </span>
                        <span
                            v-if="sub.is_bitmap"
                            class="border-warning-500/30 bg-warning-500/15 text-warning-300 text-2xs shrink-0 rounded border px-1.5 py-0.5"
                        >
                            {{ t('player.bitmap_badge') }}
                        </span>
                    </div>
                    <Check
                        v-if="String(selectedId) === String(sub.id)"
                        class="text-accent-400 h-4 w-4 shrink-0"
                    />
                </button>

                <!-- Collapsible Other Languages Group -->
                <div v-if="otherSubtitles.length > 0" class="space-y-1.5 pt-1">
                    <button
                        type="button"
                        @click="showOtherLanguages = !showOtherLanguages"
                        class="text-muted-foreground flex w-full items-center justify-between rounded-xl border border-white/10 bg-white/5 px-3.5 py-2 text-start text-xs font-bold transition hover:bg-white/10 hover:text-white"
                    >
                        <span dir="auto">{{
                            t('player.other_languages', {
                                count: otherSubtitles.length,
                            })
                        }}</span>
                        <ChevronDown
                            v-if="showOtherLanguages"
                            class="h-4 w-4 shrink-0"
                        />
                        <ChevronRight v-else class="h-4 w-4 shrink-0" />
                    </button>

                    <div v-if="showOtherLanguages" class="space-y-1.5 ps-1">
                        <input
                            v-if="otherSubtitles.length > 8"
                            v-model="otherFilter"
                            type="text"
                            :placeholder="t('player.filter_languages')"
                            class="w-full rounded-lg border border-white/10 bg-black/40 px-2.5 py-1.5 text-xs text-white placeholder:text-white/40"
                        />

                        <button
                            v-for="sub in filteredOtherSubtitles"
                            :key="sub.id"
                            @click="emit('select', sub.id)"
                            class="text-ink-soft flex w-full items-center justify-between rounded-xl border border-white/5 bg-white/5 px-3.5 py-2 text-start text-xs font-bold transition hover:bg-white/10"
                        >
                            <div class="flex items-center gap-2 truncate">
                                <span
                                    class="text-2xs border-info-500/30 bg-info-500/20 text-info-300 shrink-0 rounded border px-1.5 py-0.5 font-bold uppercase"
                                >
                                    {{ sub.language || 'sub' }}
                                </span>
                                <span dir="auto" class="truncate">{{
                                    sub.language_name ||
                                    sub.language ||
                                    t('player.subtitle_fallback_name')
                                }}</span>
                                <span
                                    v-if="sub.format"
                                    class="text-ink-soft text-2xs shrink-0 rounded bg-white/10 px-1.5 py-0.5 uppercase"
                                >
                                    {{ sub.format }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subtitle Delay Sync -->
        <div class="space-y-2 border-t border-white/10 pt-2">
            <div class="flex items-center justify-between text-xs">
                <span
                    class="text-muted-foreground flex items-center gap-1.5 font-semibold tracking-wider uppercase"
                >
                    <Clock class="text-accent-400 h-3.5 w-3.5" />
                    {{ t('player.subtitle_delay') }}
                </span>
                <span
                    class="font-mono font-bold"
                    :class="
                        delay === 0
                            ? 'text-muted-foreground'
                            : 'text-accent-400'
                    "
                >
                    {{ delay > 0 ? `+${delay}s` : `${delay}s` }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <button
                    @click="emit('adjust-delay', -0.5)"
                    class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                >
                    -0.5s
                </button>
                <button
                    @click="emit('adjust-delay', -0.1)"
                    class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                >
                    -0.1s
                </button>
                <button
                    @click="emit('reset-delay')"
                    class="text-muted-foreground flex flex-1 items-center justify-center gap-1 rounded-xl border border-white/10 bg-white/5 py-1.5 text-xs font-bold transition hover:bg-white/10 hover:text-white"
                >
                    <RotateCcw class="h-3 w-3" />
                    {{ t('player.reset') }}
                </button>
                <button
                    @click="emit('adjust-delay', 0.1)"
                    class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                >
                    +0.1s
                </button>
                <button
                    @click="emit('adjust-delay', 0.5)"
                    class="rounded-xl border border-white/10 bg-white/5 px-2.5 py-1.5 text-xs font-bold text-white transition hover:bg-white/10"
                >
                    +0.5s
                </button>
            </div>
            <button
                v-if="canSaveDelay && delay !== 0 && selectedTrackIsExternal"
                type="button"
                :disabled="isSavingDelay"
                @click="emit('save-delay')"
                class="border-accent-500/40 bg-accent-500/15 text-accent-300 hover:bg-accent-500/25 flex w-full items-center justify-center gap-1.5 rounded-xl border py-1.5 text-xs font-bold transition disabled:opacity-50"
            >
                <Loader2
                    v-if="isSavingDelay"
                    class="h-3.5 w-3.5 animate-spin"
                />
                <Save v-else class="h-3.5 w-3.5" />
                <span>{{ t('player.save_delay_to_file') }}</span>
            </button>
        </div>

        <!-- Typography & Sizing -->
        <div class="grid grid-cols-2 gap-4 border-t border-white/10 pt-2">
            <!-- Font Family -->
            <div class="space-y-2">
                <label
                    dir="auto"
                    class="text-muted-foreground block text-xs font-semibold tracking-wider uppercase"
                >
                    {{ t('player.font_family') }}
                </label>
                <div class="grid grid-cols-3 gap-1.5">
                    <button
                        v-for="f in ['cairo', 'jakarta', 'system'] as const"
                        :key="f"
                        @click="emit('set-font', f)"
                        class="rounded-lg border py-1.5 text-xs font-bold capitalize transition"
                        :class="
                            font === f
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-white/5 bg-white/5 hover:bg-white/10'
                        "
                    >
                        {{
                            f === 'cairo'
                                ? 'Cairo'
                                : f === 'jakarta'
                                  ? 'Jakarta'
                                  : t('player.font_system')
                        }}
                    </button>
                </div>
            </div>

            <!-- Font Size -->
            <div class="space-y-2">
                <label
                    dir="auto"
                    class="text-muted-foreground block text-xs font-semibold tracking-wider uppercase"
                >
                    {{ t('player.font_size') }}
                </label>
                <div class="grid grid-cols-4 gap-1">
                    <button
                        v-for="s in ['sm', 'md', 'lg', 'xl'] as const"
                        :key="s"
                        @click="emit('set-size', s)"
                        class="rounded-lg border py-1.5 text-xs font-bold uppercase transition"
                        :class="
                            fontSize === s
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-white/5 bg-white/5 hover:bg-white/10'
                        "
                    >
                        {{ s }}
                    </button>
                </div>
            </div>
        </div>

        <!-- AI Arabic Translator & Online Search Triggers -->
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <button
                type="button"
                @click="emit('translate')"
                :disabled="props.isTranslating"
                class="border-success-500/40 bg-success-600/20 text-success-300 hover:bg-success-600/30 flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-bold transition disabled:opacity-50"
            >
                <Loader2
                    v-if="props.isTranslating"
                    class="text-success-400 h-4 w-4 animate-spin"
                />
                <Sparkles v-else class="text-success-400 h-4 w-4" />
                <span>{{
                    props.isTranslating
                        ? t('player.translating')
                        : t('player.translate_now')
                }}</span>
            </button>

            <button
                @click="emit('open-search')"
                class="border-accent-500/30 bg-accent-500/10 text-accent-300 hover:bg-accent-500/20 flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-bold transition"
            >
                <Search class="h-4 w-4" />
                {{ t('player.search_online_subtitles') }}
            </button>
        </div>

        <!-- Optional Audio Tracks Selection -->
        <div
            v-if="audioTracks && audioTracks.length > 1"
            class="space-y-2 border-t border-white/10 pt-2"
        >
            <label
                class="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold tracking-wider uppercase"
            >
                <Volume2 class="text-accent-400 h-3.5 w-3.5" />
                {{ t('player.audio_track') }}
            </label>
            <div class="max-h-28 space-y-1 overflow-y-auto pe-1">
                <button
                    v-for="track in audioTracks"
                    :key="track.id"
                    @click="emit('select-audio', track.id)"
                    class="flex w-full items-center justify-between rounded-lg border px-3 py-1.5 text-start text-xs font-bold transition"
                    :class="
                        track.isSelected
                            ? 'border-accent-500/40 bg-accent-500/20 text-accent-300'
                            : 'text-ink-soft border-white/5 bg-white/5 hover:bg-white/10'
                    "
                >
                    <span dir="auto">{{ track.name }}</span>
                    <Check
                        v-if="track.isSelected"
                        class="text-accent-400 h-3.5 w-3.5"
                    />
                </button>
            </div>
        </div>
    </PlayerPanel>
</template>
