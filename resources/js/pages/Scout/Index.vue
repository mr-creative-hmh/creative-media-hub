<script setup lang="ts">
import { ref, computed, onUnmounted, watch, defineAsyncComponent } from 'vue';
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/common/PageBanner.vue';
import ScoutCollectionGapsSection from '@/components/scout/ScoutCollectionGapsSection.vue';
import ScoutDiscoverTab from '@/components/scout/ScoutDiscoverTab.vue';
import ScoutLowResSection from '@/components/scout/ScoutLowResSection.vue';
import ScoutMissingEpisodesSection from '@/components/scout/ScoutMissingEpisodesSection.vue';
import ScoutMissingMoviesSection from '@/components/scout/ScoutMissingMoviesSection.vue';
import ScoutPoorQualitySection from '@/components/scout/ScoutPoorQualitySection.vue';
import ScoutSeriesGapsSection from '@/components/scout/ScoutSeriesGapsSection.vue';
import ScoutSeriesInspectorModal from '@/components/scout/ScoutSeriesInspectorModal.vue';
import ScoutStatsGrid from '@/components/scout/ScoutStatsGrid.vue';
import ScoutWorkspaceNav from '@/components/scout/ScoutWorkspaceNav.vue';
import { useScoutDiscover } from '@/composables/useScoutDiscover';
import { useScoutUpgrades } from '@/composables/useScoutUpgrades';
import { useI18n } from '@/i18n/useI18n';
import { api } from '@/lib/http';
import { gaps as scoutGaps, refresh as scoutRefresh } from '@/routes/api/scout';
import type {
    DownloadStartedPayload,
    GapsResponse,
    LowResData,
    MetricData,
    PoorQualityData,
    ScoutItem,
    ScoutNavMode,
    ScoutTab,
    UpgradeMetrics,
    UpgradesResponse,
} from '@/components/scout/types';

const TorrentSuggestionsModal = defineAsyncComponent(
    () => import('@/components/scout/TorrentSuggestionsModal.vue'),
);
const FastOrganizeModal = defineAsyncComponent(
    () => import('@/components/scout/FastOrganizeModal.vue'),
);
import { Compass, RefreshCw, FolderSync, Loader2 } from '@lucide/vue';

const props = defineProps<{
    initialMetrics: MetricData;
    initialSeriesGaps?: ScoutItem[];
    initialCollectionGaps?: ScoutItem[];
    initialEpisodes?: ScoutItem[];
    initialSeasons?: ScoutItem[];
    initialMovies?: ScoutItem[];
    initialTrending?: ScoutItem[];
    initialUpgradeMetrics?: UpgradeMetrics;
    initialLowRes?: LowResData;
    initialPoorQuality?: PoorQualityData;
}>();

const { t, isRTL } = useI18n();

const metrics = ref<MetricData>(props.initialMetrics || {});
const seriesGaps = ref<ScoutItem[]>(props.initialSeriesGaps || []);
const collectionGaps = ref<ScoutItem[]>(props.initialCollectionGaps || []);
const flatEpisodes = ref<ScoutItem[]>(props.initialEpisodes || []);
const flatSeasons = ref<ScoutItem[]>(props.initialSeasons || []);
const flatMovies = ref<ScoutItem[]>(props.initialMovies || []);

const searchQuery = ref('');
const loading = ref(false);
const refreshing = ref(false);

// Quality Upgrades State (Sub-720p & CAM/HC Detection)
const {
    upgradeMetrics,
    lowResData,
    poorQualityData,
    upgradesLoading,
    lowResMediaType,
    lowResResolution,
    lowResEpisodeView,
    expandedLowResSeries,
    poorQualityCategory,
    poorQualityMediaType,
    toggleLowResSeries,
    fetchUpgrades,
    filteredLowResMovies,
    filteredLowResEpisodes,
    filteredLowResSeriesGroups,
    filteredPoorQualityItems,
} = useScoutUpgrades({
    searchQuery,
    initialUpgradeMetrics: () => props.initialUpgradeMetrics,
    initialLowRes: () => props.initialLowRes,
    initialPoorQuality: () => props.initialPoorQuality,
});

// Discover Tab State
const {
    discoverQuery,
    discoverType,
    discoverStyle,
    discoverResults,
    discoverLoading,
    inspectingSeries,
    inspectingSeasons,
    isSeriesInspectorOpen,
    inspectingLoading,
    openSeriesInspector,
} = useScoutDiscover(() => props.initialTrending);

/** Deferred Inertia props are `undefined` until their partial reload resolves. */
const isGapsLoading = computed(() => props.initialSeriesGaps === undefined);
const isUpgradesLoading = computed(() => props.initialLowRes === undefined);
const isTrendingLoading = computed(() => props.initialTrending === undefined);

// Reactive synchronization for deferred Inertia props
watch(
    () => props.initialSeriesGaps,
    (val) => {
        if (val) seriesGaps.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialCollectionGaps,
    (val) => {
        if (val) collectionGaps.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialEpisodes,
    (val) => {
        if (val) flatEpisodes.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialSeasons,
    (val) => {
        if (val) flatSeasons.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialMovies,
    (val) => {
        if (val) flatMovies.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialMetrics,
    (val) => {
        if (val) metrics.value = val;
    },
    { immediate: true },
);

const activeTab = ref<ScoutTab>('all');

const isUpgradesTab = (tab: ScoutTab): boolean =>
    tab === 'all_upgrades' ||
    tab === 'low_resolution' ||
    tab === 'poor_quality';

// Primary Navigation Mode: 'gaps' | 'upgrades' | 'discover'
const navMode = computed<ScoutNavMode>({
    get: () => {
        if (activeTab.value === 'discover') return 'discover';
        if (isUpgradesTab(activeTab.value)) return 'upgrades';
        return 'gaps';
    },
    set: (mode: ScoutNavMode) => {
        if (mode === 'discover') {
            activeTab.value = 'discover';
        } else if (mode === 'upgrades') {
            if (!isUpgradesTab(activeTab.value)) {
                activeTab.value = 'all_upgrades';
            }
        } else {
            if (
                activeTab.value === 'discover' ||
                isUpgradesTab(activeTab.value)
            ) {
                activeTab.value = 'all';
            }
        }
    },
});

// Expanded states for series accordions
const expandedSeries = ref<Record<number, boolean>>({});

// Modals
const selectedGap = ref<ScoutItem | null>(null);
const isTorrentModalOpen = ref(false);
const isFastOrganizeOpen = ref(false);

let searchTimeout: ReturnType<typeof setTimeout> | undefined;

const toggleSeriesAccordion = (seriesId: number) => {
    expandedSeries.value[seriesId] = !expandedSeries.value[seriesId];
};

const fetchGaps = async () => {
    loading.value = true;
    try {
        const data = await api.get<GapsResponse>(scoutGaps(), {
            query: { query: searchQuery.value },
        });
        if (data.metrics) metrics.value = data.metrics;
        if (data.series_gaps) seriesGaps.value = data.series_gaps;
        if (data.collection_gaps) collectionGaps.value = data.collection_gaps;
        if (data.episodes) flatEpisodes.value = data.episodes;
        if (data.seasons) flatSeasons.value = data.seasons;
        if (data.collections) flatMovies.value = data.collections;
    } catch (err) {
        console.error('Failed to fetch gaps', err);
    } finally {
        loading.value = false;
    }
};

const refreshGaps = async () => {
    refreshing.value = true;
    try {
        const data = await api.post<GapsResponse & UpgradesResponse>(
            scoutRefresh(),
            {},
        );
        if (data.metrics) metrics.value = data.metrics;
        if (data.series_gaps) seriesGaps.value = data.series_gaps;
        if (data.collection_gaps) collectionGaps.value = data.collection_gaps;
        if (data.episodes) flatEpisodes.value = data.episodes;
        if (data.seasons) flatSeasons.value = data.seasons;
        if (data.collections) flatMovies.value = data.collections;
        const refreshedLowRes = data.low_resolution || data.low_res;
        if (refreshedLowRes) lowResData.value = refreshedLowRes;
        if (data.poor_quality) poorQualityData.value = data.poor_quality;
        const refreshedUpgradeMetrics = data.upgrade_metrics || data.metrics;
        if (refreshedUpgradeMetrics)
            upgradeMetrics.value = refreshedUpgradeMetrics;
        await fetchGaps();
        await fetchUpgrades(true);
    } catch (err) {
        console.error('Failed to refresh gaps', err);
    } finally {
        refreshing.value = false;
    }
};

/** Normalises a gap row (type and title) and opens the torrent suggestions modal for it. */
const openTorrentModal = (item: ScoutItem) => {
    // Explicit type guarantee
    const cloned = { ...item };
    if (!cloned.type) {
        if (cloned.episode_number) {
            cloned.type = 'episode';
        } else if (cloned.season_number && !cloned.episode_number) {
            cloned.type = 'season';
        } else if (cloned.movie_title) {
            cloned.type = 'movie';
        } else if (cloned.series_title) {
            cloned.type = 'series';
        }
    }
    if (cloned.type === 'tv') {
        cloned.type = 'series';
    }
    if (!cloned.title) {
        cloned.title =
            cloned.movie_title ||
            cloned.series_title ||
            cloned.name ||
            cloned.original_title ||
            cloned.original_name ||
            '';
    }
    selectedGap.value = cloned;
    isTorrentModalOpen.value = true;
};

// Pagination State
const seriesGapsPage = ref(1);
const collectionGapsPage = ref(1);
const episodesPage = ref(1);
const moviesPage = ref(1);
const discoverPage = ref(1);
const poorQualityPage = ref(1);
const lowResMoviesPage = ref(1);
const lowResSeriesPage = ref(1);
const lowResEpisodesPage = ref(1);

watch(
    [
        activeTab,
        navMode,
        searchQuery,
        discoverQuery,
        discoverType,
        discoverStyle,
        lowResMediaType,
        lowResResolution,
        poorQualityCategory,
    ],
    () => {
        seriesGapsPage.value = 1;
        collectionGapsPage.value = 1;
        episodesPage.value = 1;
        moviesPage.value = 1;
        discoverPage.value = 1;
        poorQualityPage.value = 1;
        lowResMoviesPage.value = 1;
        lowResSeriesPage.value = 1;
        lowResEpisodesPage.value = 1;
    },
);

const onDownloadStarted = (payload: DownloadStartedPayload) => {
    const gapId = payload?.gapItem?.id;
    if (gapId) {
        const ep = flatEpisodes.value.find((e) => e.id === gapId);
        if (ep) ep.is_downloading = true;
        const mov = flatMovies.value.find((m) => m.id === gapId);
        if (mov) mov.is_downloading = true;
    }
};

const onFastOrganized = () => {
    refreshGaps();
};

watch(searchQuery, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        fetchGaps();
        if (isUpgradesTab(activeTab.value)) {
            fetchUpgrades();
        }
    }, 300);
});

watch(activeTab, (tab) => {
    if (
        isUpgradesTab(tab) &&
        !isUpgradesLoading.value &&
        !lowResData.value.movies?.length &&
        !poorQualityData.value.items?.length
    ) {
        fetchUpgrades();
    }
});

// Gaps, upgrades and trending arrive as Inertia deferred props (synced by the watchers
// above), so nothing is fetched on mount; fetching here duplicated every request.
onUnmounted(() => {
    clearTimeout(searchTimeout);
});
</script>

<template>
    <div>
        <Head :title="t('scout.media_scout_library_completion_radar')" />

        <div class="space-y-8 pb-16" :dir="isRTL ? 'rtl' : 'ltr'">
            <!-- Hero Banner -->
            <PageBanner
                :icon="Compass"
                :title="t('scout.library_completion_radar')"
                :badge="t('scout.media_scout_radar_discovery')"
                :description="t('scout.audits_your_library_against_tmdb_for')"
            >
                <template #actions>
                    <!-- Fast Organize & Scan Button -->
                    <button
                        type="button"
                        @click="isFastOrganizeOpen = true"
                        class="bg-primary text-primary-foreground shadow-primary/25 flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-black shadow-lg transition hover:brightness-105 active:scale-95"
                        :title="t('scout.organize_and_add_to_library_scan')"
                    >
                        <FolderSync class="size-4" />
                        <span>{{ t('scout.organize_and_scan') }}</span>
                    </button>

                    <!-- Refresh Button -->
                    <button
                        type="button"
                        @click="refreshGaps"
                        :disabled="refreshing"
                        class="cf-glass border-border/80 text-foreground hover:border-primary/40 flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold shadow-sm transition active:scale-95 disabled:opacity-50"
                    >
                        <RefreshCw
                            class="text-primary size-4"
                            :class="{ 'animate-spin': refreshing }"
                        />
                        <span>{{
                            refreshing
                                ? t('scout.auditing')
                                : t('scout.refresh_gaps')
                        }}</span>
                    </button>
                </template>
            </PageBanner>

            <!-- Stats Badges -->
            <ScoutStatsGrid
                v-model:active-tab="activeTab"
                :metrics="metrics"
                :low-res-data="lowResData"
                :poor-quality-data="poorQualityData"
                :upgrade-metrics="upgradeMetrics"
            />

            <!-- Reorganized Workspace & Navigation Control Center -->
            <ScoutWorkspaceNav
                v-model:active-tab="activeTab"
                v-model:nav-mode="navMode"
                v-model:search-query="searchQuery"
                :metrics="metrics"
                :series-gaps="seriesGaps"
                :collection-gaps="collectionGaps"
                :low-res-data="lowResData"
                :poor-quality-data="poorQualityData"
            />

            <!-- TAB 0: DISCOVER NEW MEDIA (TMDb Live Search & Trending) -->
            <ScoutDiscoverTab
                v-if="activeTab === 'discover'"
                v-model:discover-query="discoverQuery"
                v-model:discover-type="discoverType"
                v-model:discover-style="discoverStyle"
                v-model:discover-page="discoverPage"
                :discover-results="discoverResults"
                :discover-loading="discoverLoading"
                :is-trending-loading="isTrendingLoading"
                @inspect="openSeriesInspector"
                @open-torrent="openTorrentModal"
            />

            <!-- Loading Skeletons & Spinner for Gap Audits & Quality Upgrades -->
            <div
                v-else-if="
                    loading ||
                    (isGapsLoading && navMode === 'gaps') ||
                    ((upgradesLoading || isUpgradesLoading) &&
                        navMode === 'upgrades')
                "
                class="space-y-6 py-6"
            >
                <div class="flex items-center justify-center gap-3 text-center">
                    <Loader2 class="text-accent-400 h-6 w-6 animate-spin" />
                    <p class="text-xs font-semibold text-ink-soft">
                        {{ t('scout.auditing_media_library_and_running_deep') }}
                    </p>
                </div>
                <div
                    class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                >
                    <div
                        v-for="n in 6"
                        :key="n"
                        class="glass-panel animate-pulse space-y-4 rounded-3xl border border-white/10 bg-surface-raised/40 p-5"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="h-20 w-14 shrink-0 rounded-xl bg-white/10"
                            ></div>
                            <div class="flex-1 space-y-2">
                                <div
                                    class="h-4 w-3/4 rounded bg-white/10"
                                ></div>
                                <div class="h-3 w-1/2 rounded bg-white/5"></div>
                                <div class="h-3 w-1/3 rounded bg-white/5"></div>
                            </div>
                        </div>
                        <div class="h-12 rounded-xl bg-white/5"></div>
                        <div class="h-9 rounded-xl bg-white/10"></div>
                    </div>
                </div>
            </div>

            <!-- MAIN CONTENT SECTIONS (LIBRARY GAPS) -->
            <div v-else class="space-y-10">
                <!-- SECTION 1: TV SERIES GAPS (Grouped by Show) -->
                <ScoutSeriesGapsSection
                    v-if="activeTab === 'all' || activeTab === 'series'"
                    v-model:series-gaps-page="seriesGapsPage"
                    :series-gaps="seriesGaps"
                    :expanded-series="expandedSeries"
                    @toggle-series="toggleSeriesAccordion"
                    @open-torrent="openTorrentModal"
                />

                <!-- SECTION 2: FRANCHISE / MOVIE COLLECTIONS GAPS -->
                <ScoutCollectionGapsSection
                    v-if="activeTab === 'all' || activeTab === 'collections'"
                    v-model:collection-gaps-page="collectionGapsPage"
                    :collection-gaps="collectionGaps"
                    :loading="loading"
                    @open-torrent="openTorrentModal"
                />

                <!-- SECTION 3: FLAT EPISODES VIEW -->
                <ScoutMissingEpisodesSection
                    v-if="activeTab === 'episodes'"
                    v-model:episodes-page="episodesPage"
                    :flat-episodes="flatEpisodes"
                    @open-torrent="openTorrentModal"
                />

                <!-- SECTION 4: FLAT MOVIES VIEW -->
                <ScoutMissingMoviesSection
                    v-if="activeTab === 'movies'"
                    v-model:movies-page="moviesPage"
                    :flat-movies="flatMovies"
                    @open-torrent="openTorrentModal"
                />

                <!-- SECTION 5 & 6: QUALITY UPGRADES WORKSPACE (FORENSIC ALERTS FIRST, THEN LOW-RES) -->
                <ScoutPoorQualitySection
                    v-if="
                        activeTab === 'all_upgrades' ||
                        activeTab === 'poor_quality'
                    "
                    v-model:poor-quality-category="poorQualityCategory"
                    v-model:poor-quality-media-type="poorQualityMediaType"
                    v-model:poor-quality-page="poorQualityPage"
                    :active-tab="activeTab"
                    :poor-quality-data="poorQualityData"
                    :filtered-poor-quality-items="filteredPoorQualityItems"
                    :upgrades-loading="upgradesLoading"
                    @fetch-upgrades="fetchUpgrades"
                    @open-torrent="openTorrentModal"
                />

                <!-- LOW RESOLUTION (<720p) UPGRADES -->
                <ScoutLowResSection
                    v-if="
                        activeTab === 'all_upgrades' ||
                        activeTab === 'low_resolution'
                    "
                    v-model:low-res-media-type="lowResMediaType"
                    v-model:low-res-resolution="lowResResolution"
                    v-model:low-res-episode-view="lowResEpisodeView"
                    v-model:low-res-movies-page="lowResMoviesPage"
                    v-model:low-res-series-page="lowResSeriesPage"
                    v-model:low-res-episodes-page="lowResEpisodesPage"
                    :active-tab="activeTab"
                    :low-res-data="lowResData"
                    :filtered-low-res-movies="filteredLowResMovies"
                    :filtered-low-res-episodes="filteredLowResEpisodes"
                    :filtered-low-res-series-groups="filteredLowResSeriesGroups"
                    :filtered-poor-quality-items="filteredPoorQualityItems"
                    :expanded-low-res-series="expandedLowResSeries"
                    :upgrades-loading="upgradesLoading"
                    @fetch-upgrades="fetchUpgrades"
                    @toggle-series="toggleLowResSeries"
                    @open-torrent="openTorrentModal"
                />
            </div>
        </div>

        <!-- Series Seasons Inspector Modal (For Discover) -->
        <ScoutSeriesInspectorModal
            v-if="isSeriesInspectorOpen"
            :inspecting-series="inspectingSeries"
            :inspecting-seasons="inspectingSeasons"
            :inspecting-loading="inspectingLoading"
            @close="isSeriesInspectorOpen = false"
            @open-torrent="openTorrentModal"
        />

        <!-- Modals -->
        <TorrentSuggestionsModal
            v-if="isTorrentModalOpen"
            :is-open="isTorrentModalOpen"
            :gap-item="selectedGap"
            @close="isTorrentModalOpen = false"
            @download-started="onDownloadStarted"
        />

        <FastOrganizeModal
            v-if="isFastOrganizeOpen"
            :is-open="isFastOrganizeOpen"
            @close="isFastOrganizeOpen = false"
            @organized="onFastOrganized"
        />
    </div>
</template>
