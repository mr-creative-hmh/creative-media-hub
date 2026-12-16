<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageBanner from '@/components/common/PageBanner.vue';
import { Button } from '@/components/ui/button';
import SubtitleCloudSearchPanel from '@/components/subtitles/SubtitleCloudSearchPanel.vue';
import SubtitleHealthPanel from '@/components/subtitles/SubtitleHealthPanel.vue';
import SubtitleInspectorDrawer from '@/components/subtitles/SubtitleInspectorDrawer.vue';
import SubtitleLibraryExplorer from '@/components/subtitles/SubtitleLibraryExplorer.vue';
import SubtitleMissingPanel from '@/components/subtitles/SubtitleMissingPanel.vue';
import { useSubtitleBatchAcquire } from '@/composables/useSubtitleBatchAcquire';
import { useToast } from '@/composables/useToast';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';
import { stats as statsRoute } from '@/routes/api/subtitles';
import type {
    MissingSubtitleItem,
    SubtitleInspectorTarget,
    SubtitleStats,
    SubtitleTrackRow,
} from '@/types/subtitles';
import {
    AlertTriangle,
    FolderSearch,
    Globe,
    Library,
    RefreshCw,
    ShieldCheck,
    Subtitles,
} from '@lucide/vue';

const SubtitlePickerModal = defineAsyncComponent(
    () => import('@/components/subtitles/SubtitlePickerModal.vue'),
);

const props = defineProps<{
    missingSubtitles?: MissingSubtitleItem[];
    initialStats?: SubtitleStats;
}>();

const { t } = useI18n();
const toast = useToast();
const { startBatchAcquire } = useSubtitleBatchAcquire();

const activeTab = ref<'explorer' | 'health' | 'missing' | 'cloud'>('explorer');
const explorerRef = ref<InstanceType<typeof SubtitleLibraryExplorer> | null>(
    null,
);

const statsData = ref<SubtitleStats | null>(props.initialStats ?? null);
const isRefreshingStats = ref(false);

watch(
    () => props.initialStats,
    (val) => {
        if (val) {
            statsData.value = val;
        }
    },
);

const refreshStats = async () => {
    isRefreshingStats.value = true;
    try {
        statsData.value = await api.get<SubtitleStats>(statsRoute());
    } finally {
        isRefreshingStats.value = false;
    }
};

const refreshAll = async () => {
    await Promise.all([
        refreshStats(),
        explorerRef.value?.refreshExplorer() ?? Promise.resolve(),
    ]);
    router.reload({ only: ['missingSubtitles', 'initialStats'] });
};

// Inspector Drawer
const isInspectorOpen = ref(false);
const inspectorTarget = ref<SubtitleInspectorTarget | null>(null);

const openInspector = (target: SubtitleInspectorTarget) => {
    inspectorTarget.value = target;
    isInspectorOpen.value = true;
};

const onInspectorUpdated = async (payload: {
    kind: 'movie' | 'episode';
    id: number;
    subtitles?: SubtitleTrackRow[];
}) => {
    if (inspectorTarget.value && payload.subtitles) {
        inspectorTarget.value = {
            ...inspectorTarget.value,
            subtitles: payload.subtitles,
        };
    }
    await refreshStats();
    await explorerRef.value?.refreshExplorer();
};

const handleBatchAcquireSeries = async (
    seriesId: number,
    seasonNumber?: number,
) => {
    try {
        await startBatchAcquire({
            mode: 'auto',
            target_lang: 'ar',
            series_id: seriesId,
            season_number: seasonNumber ?? null,
        });
        activeTab.value = 'missing';
        toast.info(t('subtitles_view.batch_acquire_started'));
    } catch {
        toast.error(t('subtitles.error'));
    }
};

// Subtitle Picker Modal (from Missing Panel)
const isPickerOpen = ref(false);
const selectedMediaForPicker = ref<MissingSubtitleItem | null>(null);
const pickerLanguage = ref<'ar' | 'en'>('ar');

const openPickerModal = (item: MissingSubtitleItem, lang: 'ar' | 'en') => {
    selectedMediaForPicker.value = item;
    pickerLanguage.value = lang;
    isPickerOpen.value = true;
};

const onSubtitleDownloaded = () => {
    if (selectedMediaForPicker.value) {
        if (pickerLanguage.value === 'ar') {
            selectedMediaForPicker.value.missing_ar = false;
        } else {
            selectedMediaForPicker.value.missing_en = false;
        }
    }
    void refreshAll();
};

const moviesCoveragePct = computed(() => {
    if (!statsData.value || statsData.value.movies_total === 0) {
        return 0;
    }
    return Math.round(
        (statsData.value.movies_with_arabic / statsData.value.movies_total) *
            100,
    );
});

const episodesCoveragePct = computed(() => {
    if (!statsData.value || statsData.value.episodes_total === 0) {
        return 0;
    }
    return Math.round(
        (statsData.value.episodes_with_arabic /
            statsData.value.episodes_total) *
            100,
    );
});
</script>

<template>
    <div class="space-y-6 pb-10">
        <Head :title="t('subtitles_view.title')" />

        <PageBanner
            :title="t('subtitles_view.title')"
            :description="t('subtitles_view.subtitle')"
            :icon="Subtitles"
        >
            <template #actions>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="isRefreshingStats"
                    @click="refreshAll"
                >
                    <RefreshCw
                        class="me-1.5 h-3.5 w-3.5"
                        :class="{ 'animate-spin': isRefreshingStats }"
                    />
                    {{ t('common.refresh') }}
                </Button>
            </template>
        </PageBanner>

        <!-- Coverage & Health Telemetry Bar -->
        <div
            v-if="!statsData"
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <div
                v-for="n in 4"
                :key="n"
                class="cf-glass border-border/70 h-24 animate-pulse rounded-2xl border p-4"
            />
        </div>

        <div
            v-else
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <div class="cf-glass border-border/70 rounded-2xl border p-4">
                <div
                    class="text-muted-foreground text-[11px] font-bold uppercase"
                >
                    {{ t('subtitles_view.stat_movies_ar') }}
                </div>
                <div class="mt-1 flex items-baseline justify-between">
                    <span class="text-2xl font-black"
                        >{{ moviesCoveragePct }}%</span
                    >
                    <span class="text-muted-foreground text-xs">
                        {{ statsData.movies_with_arabic }}/{{
                            statsData.movies_total
                        }}
                    </span>
                </div>
                <div class="bg-muted mt-2 h-1.5 overflow-hidden rounded-full">
                    <div
                        class="bg-success-400 h-full transition-all"
                        :style="{ width: `${moviesCoveragePct}%` }"
                    />
                </div>
            </div>

            <div class="cf-glass border-border/70 rounded-2xl border p-4">
                <div
                    class="text-muted-foreground text-[11px] font-bold uppercase"
                >
                    {{ t('subtitles_view.stat_episodes_ar') }}
                </div>
                <div class="mt-1 flex items-baseline justify-between">
                    <span class="text-2xl font-black"
                        >{{ episodesCoveragePct }}%</span
                    >
                    <span class="text-muted-foreground text-xs">
                        {{ statsData.episodes_with_arabic }}/{{
                            statsData.episodes_total
                        }}
                    </span>
                </div>
                <div class="bg-muted mt-2 h-1.5 overflow-hidden rounded-full">
                    <div
                        class="bg-primary h-full transition-all"
                        :style="{ width: `${episodesCoveragePct}%` }"
                    />
                </div>
            </div>

            <div class="cf-glass border-border/70 rounded-2xl border p-4">
                <div
                    class="text-muted-foreground text-[11px] font-bold uppercase"
                >
                    {{ t('subtitles_view.stat_total_tracks') }}
                </div>
                <div class="mt-1 text-2xl font-black">
                    {{ statsData.total_subtitles }}
                </div>
                <div class="text-muted-foreground mt-1 text-xs">
                    {{ statsData.external_count }}
                    {{ t('subtitles_view.external_short') }} ·
                    {{ statsData.embedded_count }}
                    {{ t('subtitles_view.embedded_short') }}
                </div>
            </div>

            <button
                type="button"
                class="cf-glass border-border/70 hover:border-warning-400/50 rounded-2xl border p-4 text-start transition"
                @click="activeTab = 'health'"
            >
                <div
                    class="text-muted-foreground flex items-center justify-between text-[11px] font-bold uppercase"
                >
                    <span>{{ t('subtitles_view.stat_health_issues') }}</span>
                    <AlertTriangle
                        v-if="statsData.health_issues.total > 0"
                        class="text-warning-400 h-4 w-4"
                    />
                </div>
                <div
                    class="mt-1 text-2xl font-black"
                    :class="
                        statsData.health_issues.total > 0
                            ? 'text-warning-400'
                            : 'text-success-400'
                    "
                >
                    {{ statsData.health_issues.total }}
                </div>
                <div class="text-muted-foreground mt-1 text-[11px]">
                    {{
                        t('subtitles_view.health_breakdown_short', {
                            und: statsData.health_issues.undetermined_count,
                            orphans:
                                statsData.health_issues.missing_on_disk_count,
                        })
                    }}
                </div>
            </button>
        </div>

        <!-- 4-Tab Studio Workspace Navigation -->
        <div
            class="cf-glass border-border/70 flex flex-wrap items-center gap-2 rounded-2xl border p-2"
        >
            <Button
                size="sm"
                :variant="activeTab === 'explorer' ? 'default' : 'ghost'"
                @click="activeTab = 'explorer'"
            >
                <Library class="me-1.5 h-4 w-4" />
                {{ t('subtitles_view.tab_explorer') }}
            </Button>

            <Button
                size="sm"
                :variant="activeTab === 'health' ? 'default' : 'ghost'"
                @click="activeTab = 'health'"
            >
                <ShieldCheck class="me-1.5 h-4 w-4" />
                {{ t('subtitles.subtitle_health_and_normalizer') }}
            </Button>

            <Button
                size="sm"
                :variant="activeTab === 'missing' ? 'default' : 'ghost'"
                @click="activeTab = 'missing'"
            >
                <FolderSearch class="me-1.5 h-4 w-4" />
                {{ t('subtitles.missing_subtitles_ingestor') }}
                <span
                    v-if="missingSubtitles && missingSubtitles.length > 0"
                    class="bg-background/30 ms-1.5 rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                >
                    {{ missingSubtitles.length }}
                </span>
            </Button>

            <Button
                size="sm"
                :variant="activeTab === 'cloud' ? 'default' : 'ghost'"
                @click="activeTab = 'cloud'"
            >
                <Globe class="me-1.5 h-4 w-4" />
                {{ t('subtitles.live_cloud_search') }}
            </Button>
        </div>

        <!-- Active Tab View -->
        <SubtitleLibraryExplorer
            v-if="activeTab === 'explorer'"
            ref="explorerRef"
            @inspect="openInspector"
            @batch-acquire-series="handleBatchAcquireSeries"
        />

        <SubtitleHealthPanel
            v-else-if="activeTab === 'health'"
            @repaired="refreshAll"
        />

        <SubtitleMissingPanel
            v-else-if="activeTab === 'missing'"
            :items="missingSubtitles"
            @open-picker="openPickerModal"
            @updated="refreshAll"
        />

        <SubtitleCloudSearchPanel
            v-else-if="activeTab === 'cloud'"
            @attached="refreshAll"
        />

        <!-- Track Inspector Drawer -->
        <SubtitleInspectorDrawer
            :open="isInspectorOpen"
            :target="inspectorTarget"
            @close="isInspectorOpen = false"
            @updated="onInspectorUpdated"
        />

        <!-- Manual Cloud Picker Modal -->
        <SubtitlePickerModal
            :is-open="isPickerOpen"
            :media="selectedMediaForPicker"
            :initial-language="pickerLanguage"
            @close="isPickerOpen = false"
            @downloaded="onSubtitleDownloaded"
        />
    </div>
</template>
