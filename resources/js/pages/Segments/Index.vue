<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Activity, Pause, Play, Search, SkipForward } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { seasons as seasonsRoute } from '@/actions/App/Http/Controllers/MediaSegmentController';
import ActionButton from '@/components/common/ActionButton.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import FilterPills from '@/components/common/FilterPills.vue';
import PageBanner from '@/components/common/PageBanner.vue';
import SegmentSeriesCard from '@/components/segments/SegmentSeriesCard.vue';
import { useActivityCenter } from '@/composables/useActivityCenter';
import { useSegmentDetectionJob } from '@/composables/useSegmentDetectionJob';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';
import {
    countSeasonsByState,
    filterSegmentSeries,
    type SegmentFilter,
    type SegmentSeries,
} from '@/lib/segmentSeasons';

const { t, isRTL } = useI18n();
const { openActivityCenter } = useActivityCenter();
const {
    detection,
    runState,
    isSegmentRunning,
    isSegmentPaused,
    remainingSeasons,
    segmentPercent,
    refreshSegmentJob,
    startSegmentJob,
    pauseSegmentJob,
} = useSegmentDetectionJob();

const library = ref<SegmentSeries[]>([]);
const isLoading = ref(true);
const filter = ref<SegmentFilter>('all');
const query = ref('');

const loadSeasons = async (): Promise<void> => {
    try {
        library.value = (
            await api.get<{ series: SegmentSeries[] }>(seasonsRoute())
        ).series;
    } finally {
        isLoading.value = false;
    }
};

onMounted(() => {
    void refreshSegmentJob();
    void loadSeasons();
});

// The list moves on when the run finishes a season (or stops), not on every episode.
watch(
    () => [detection.value?.run.season_id, runState.value],
    () => void loadSeasons(),
);

const counts = computed(() => countSeasonsByState(library.value));
const filterOptions = computed(() =>
    (['all', 'running', 'waiting', 'done'] as const).map((value) => ({
        value,
        label: t(`segments.filter_${value}`),
        count: counts.value[value],
    })),
);
const visibleSeries = computed(() =>
    filterSegmentSeries(library.value, filter.value, query.value),
);
const seasonsById = computed(
    () => new Map(library.value.map((item) => [item.id, item.seasons])),
);

const run = computed(() => detection.value?.run);
const runningStep = computed(() =>
    run.value && run.value.season_number !== null
        ? t('segments.running_step', {
              season: run.value.season_number,
              episode: run.value.episode,
              episodes: run.value.episodes,
          })
        : null,
);
/** The tile already names the season, so it only needs the episode. */
const runningEpisode = computed(() =>
    run.value && run.value.season_number !== null
        ? t('segments.running_episode', {
              episode: run.value.episode,
              episodes: run.value.episodes,
          })
        : null,
);
const currentSeriesName = computed(() =>
    run.value
        ? ((isRTL.value ? run.value.series_ar : run.value.series) ?? '')
        : '',
);

const statusText = computed(() => {
    if (runState.value === 'stopping') return t('segments.status_pausing');
    if (runState.value === 'running') {
        return currentSeriesName.value
            ? t('segments.status_running_on', {
                  series: currentSeriesName.value,
                  step: runningStep.value ?? '',
              })
            : t('segments.status_starting');
    }
    if (runState.value === 'stalled') return t('segments.status_stalled');
    if (isSegmentPaused.value) return t('segments.status_paused');
    if (detection.value && remainingSeasons.value === 0)
        return t('segments.status_done');
    return t('segments.status_idle', { count: remainingSeasons.value });
});
</script>

<template>
    <div>
        <Head :title="t('segments.title')" />

        <PageBanner
            :icon="SkipForward"
            :title="t('segments.title')"
            :badge="
                detection
                    ? `${detection.checked_seasons} / ${detection.total_seasons}`
                    : undefined
            "
            :description="t('segments.description')"
            class="mb-6"
        />

        <!-- The run: what it is doing, how far it is, and its controls -->
        <section
            class="cf-glass border-border/80 mb-6 rounded-2xl border p-4 sm:p-5"
            :aria-label="t('segments.run_section')"
        >
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0">
                    <p
                        class="text-foreground text-sm font-bold"
                        dir="auto"
                        aria-live="polite"
                    >
                        {{ statusText }}
                    </p>
                    <p class="text-muted-foreground mt-1 text-xs tabular-nums">
                        {{
                            t('segments.run_totals', {
                                intros: run?.intros_found ?? 0,
                                credits: run?.credits_found ?? 0,
                            })
                        }}
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <ActionButton
                        v-if="runState === 'running'"
                        variant="outline"
                        :icon="Pause"
                        :label="t('common.pause')"
                        @click="pauseSegmentJob"
                    />
                    <ActionButton
                        v-else-if="!isSegmentRunning && remainingSeasons > 0"
                        :icon="Play"
                        :label="
                            isSegmentPaused
                                ? t('common.resume')
                                : t('jobs.segments_start')
                        "
                        @click="startSegmentJob"
                    />
                    <ActionButton
                        variant="outline"
                        :icon="Activity"
                        :label="t('segments.open_log')"
                        @click="openActivityCenter('segments')"
                    />
                </div>
            </div>

            <div class="mt-4 flex items-center gap-3">
                <div
                    class="bg-muted/50 h-2 flex-1 overflow-hidden rounded-full"
                    role="progressbar"
                    :aria-valuenow="segmentPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="t('segments.overall_progress')"
                >
                    <div
                        class="bg-primary h-full transition-all duration-300"
                        :style="{ width: `${segmentPercent}%` }"
                    />
                </div>
                <span
                    class="text-foreground w-10 text-end text-xs font-bold tabular-nums"
                    >{{ segmentPercent }}%</span
                >
            </div>
        </section>

        <!-- Every season: done, being checked, or waiting -->
        <div
            class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <FilterPills v-model="filter" :options="filterOptions" />
            <div class="relative w-full sm:w-64">
                <Search
                    class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2"
                />
                <input
                    v-model="query"
                    type="search"
                    :placeholder="t('segments.search_series')"
                    :aria-label="t('segments.search_series')"
                    class="cf-field w-full ps-9 pe-3 text-xs"
                />
            </div>
        </div>

        <div
            v-if="isLoading"
            class="grid gap-4 lg:grid-cols-2"
            aria-hidden="true"
        >
            <div
                v-for="n in 4"
                :key="n"
                class="bg-muted/40 h-40 animate-pulse rounded-2xl"
            />
        </div>
        <EmptyState
            v-else-if="visibleSeries.length === 0"
            :icon="SkipForward"
            :title="t('segments.nothing_here')"
            size="compact"
        />
        <div v-else class="grid gap-4 lg:grid-cols-2">
            <SegmentSeriesCard
                v-for="item in visibleSeries"
                :key="item.id"
                :series="item"
                :all-seasons="seasonsById.get(item.id) ?? item.seasons"
                :running-step="runningEpisode"
            />
        </div>
    </div>
</template>
