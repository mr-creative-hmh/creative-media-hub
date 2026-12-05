<script setup lang="ts">
import { ref } from 'vue';
import {
    Layers,
    ArrowUp,
    ArrowDown,
    RefreshCw,
    Zap,
    Check,
    X,
} from '@lucide/vue';
import { useI18n } from '@/i18n/useI18n';
import type { ProviderTestResult } from '@/components/settings/types';

defineProps<{
    testResults: Record<string, ProviderTestResult>;
    testingProviderId: string | null;
}>();

const emit = defineEmits<{
    (e: 'test', providerId: string): void;
}>();

/** Provider ids in priority order; saved with the settings form. */
const preferredOrder = defineModel<string[]>('preferredOrder', {
    required: true,
});

const { t, isRTL } = useI18n();

// All available metadata providers with keyless vs keyed metadata
const allProviders = ref([
    {
        id: 'tvmaze',
        name: 'TVMaze Free API',
        type: 'keyless',
        desc: 'TV shows, seasons, episode summaries, air dates & posters. No rate-limit issues.',
        descAr: 'مسلسلات ومواسم وحلقات وأغلفة بدون أي مفتاح API وبدون قيود.',
        badge: '100% Free / Keyless',
        badgeColor: 'emerald',
    },
    {
        id: 'anilist',
        name: 'AniList GraphQL',
        type: 'keyless',
        desc: 'Comprehensive Anime & Asian drama metadata, titles, and posters.',
        descAr: 'قاعدة بيانات الأنمي والدراما الآسيوية والبوسترات المباشرة مجاناً.',
        badge: '100% Free / Keyless',
        badgeColor: 'emerald',
    },
    {
        id: 'wikipedia',
        name: 'Wikipedia / Wikidata API',
        type: 'keyless',
        desc: 'Plot summaries, direct Arabic translations & open artwork thumbnails.',
        descAr: 'ترجمات عربية للقصة والعناوين والبوسترات الحرة من ويكيبيديا.',
        badge: '100% Free / Keyless',
        badgeColor: 'emerald',
    },
    {
        id: 'local_nfo',
        name: 'Local NFO & Folder Art',
        type: 'keyless',
        desc: 'Reads local poster.jpg, fanart.jpg and .nfo files directly from hard drive.',
        descAr: 'قراءة ملفات البوستر والصور وملفات NFO المحلية من مجلد الوسائط مباشرة.',
        badge: 'Offline / Local Disk',
        badgeColor: 'cyan',
    },
    {
        id: 'tmdb',
        name: 'The Movie Database (TMDb)',
        type: 'keyed',
        desc: 'Cinema standard database with 4K backdrops, cast info & multi-language data.',
        descAr: 'قاعدة بيانات الأفلام العالمية مع خلفيات 4K وتفاصيل الممثلين والتقييمات.',
        badge: 'API Key Required',
        badgeColor: 'amber',
    },
    {
        id: 'omdb',
        name: 'Open Movie Database (OMDb)',
        type: 'keyed',
        desc: 'IMDb ratings, Rotten Tomatoes scores & Metacritic values.',
        descAr: 'تقييمات IMDb و Rotten Tomatoes و Metacritic الرسمية.',
        badge: 'API Key Required',
        badgeColor: 'amber',
    },
]);

// Sorted by user priority
const sortedProviders = ref(
    [...allProviders.value].sort((a, b) => {
        const idxA = preferredOrder.value.indexOf(a.id);
        const idxB = preferredOrder.value.indexOf(b.id);
        return (idxA === -1 ? 99 : idxA) - (idxB === -1 ? 99 : idxB);
    }),
);

const moveUp = (index: number) => {
    if (index <= 0) return;
    const item = sortedProviders.value.splice(index, 1)[0];
    sortedProviders.value.splice(index - 1, 0, item);
    preferredOrder.value = sortedProviders.value.map((p) => p.id);
};

const moveDown = (index: number) => {
    if (index >= sortedProviders.value.length - 1) return;
    const item = sortedProviders.value.splice(index, 1)[0];
    sortedProviders.value.splice(index + 1, 0, item);
    preferredOrder.value = sortedProviders.value.map((p) => p.id);
};
</script>

<template>
    <div
        class="cf-glass border-border/80 space-y-6 rounded-3xl border p-6 sm:p-8"
    >
        <div
            class="border-border/70 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
        >
            <div class="flex items-center gap-2.5">
                <Layers class="text-primary size-5" />
                <div>
                    <h3 class="text-foreground text-base font-bold">
                        {{ t('settings_view.providers_title') }}
                    </h3>
                    <p class="text-muted-foreground text-xs">
                        {{ t('settings_view.providers_description') }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Provider Priority Cards -->
        <div class="space-y-3">
            <div
                v-for="(prov, pIdx) in sortedProviders"
                :key="prov.id"
                class="border-border/80 bg-card/50 hover:border-primary/45 group flex flex-col justify-between gap-4 rounded-2xl border p-4 transition sm:flex-row sm:items-center"
            >
                <div class="flex min-w-0 items-center gap-3.5">
                    <!-- Priority Rank Badge -->
                    <div
                        class="border-primary/30 bg-primary/10 text-primary flex size-7 shrink-0 items-center justify-center rounded-xl border text-xs font-black tabular-nums"
                    >
                        #{{ pIdx + 1 }}
                    </div>

                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-foreground text-xs font-black">
                                {{ prov.name }}
                            </h4>
                            <span
                                class="cinema-badge text-[11px] font-bold"
                                :class="
                                    prov.badgeColor === 'emerald'
                                        ? 'border-success-500/30 bg-success-500/20 text-success-300'
                                        : prov.badgeColor === 'cyan'
                                          ? 'border-primary/30 bg-primary/15 text-primary'
                                          : 'border-warning-500/30 bg-warning-500/20 text-warning-300'
                                "
                            >
                                {{ prov.badge }}
                            </span>

                            <!-- Test Feedback Status Badge -->
                            <span
                                v-if="testResults[prov.id]"
                                class="cinema-badge flex items-center gap-1 font-mono text-[11px] font-bold tabular-nums"
                                :class="
                                    testResults[prov.id].success
                                        ? 'border-success-500/30 bg-success-500/20 text-success-300'
                                        : 'border-destructive/30 bg-destructive/20 text-destructive'
                                "
                            >
                                <Check
                                    v-if="testResults[prov.id].success"
                                    class="size-3"
                                />
                                <X v-else class="size-3" />
                                <span>{{ testResults[prov.id].message }}</span>
                            </span>
                        </div>
                        <p class="text-muted-foreground line-clamp-1 text-xs">
                            {{ isRTL ? prov.descAr : prov.desc }}
                        </p>
                    </div>
                </div>

                <!-- Action & Move Buttons -->
                <div
                    class="flex shrink-0 items-center gap-2 self-end sm:self-center"
                >
                    <button
                        v-if="prov.id !== 'local_nfo'"
                        type="button"
                        @click="emit('test', prov.id)"
                        :disabled="testingProviderId === prov.id"
                        class="tap-area-y border-border/80 bg-card/70 text-foreground/85 hover:border-primary/40 hover:text-primary flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                    >
                        <RefreshCw
                            v-if="testingProviderId === prov.id"
                            class="text-primary size-3 animate-spin"
                        />
                        <Zap v-else class="text-primary size-3" />
                        <span>{{ t('settings_view.test_connection') }}</span>
                    </button>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            @click="moveUp(pIdx)"
                            :disabled="pIdx === 0"
                            class="bg-card/70 text-muted-foreground hover:bg-muted hover:text-foreground cursor-pointer rounded-xl p-2 transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                            :title="t('settings_view.move_up')"
                            :aria-label="t('settings_view.move_up')"
                        >
                            <ArrowUp class="size-4" />
                        </button>
                        <button
                            type="button"
                            @click="moveDown(pIdx)"
                            :disabled="pIdx === sortedProviders.length - 1"
                            class="bg-card/70 text-muted-foreground hover:bg-muted hover:text-foreground cursor-pointer rounded-xl p-2 transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                            :title="t('settings_view.move_down')"
                            :aria-label="t('settings_view.move_down')"
                        >
                            <ArrowDown class="size-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
