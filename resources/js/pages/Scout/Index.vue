<script setup lang="ts">
import { ref, computed, onUnmounted, watch, defineAsyncComponent } from 'vue';
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/common/PageBanner.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';
import ScoutFranchiseSkeleton from '@/components/common/skeletons/ScoutFranchiseSkeleton.vue';
import { api } from '@/lib/http';
import {
    gaps as scoutGaps,
    refresh as scoutRefresh,
    upgrades as scoutUpgrades,
} from '@/routes/api/scout';
import {
    search as discoverSearch,
    seriesDetails as discoverSeriesDetails,
} from '@/routes/api/scout/discover';
import type {
    DownloadStartedPayload,
    LowResData,
    PoorQualityData,
    ScoutItem,
} from '@/components/scout/types';

const TorrentSuggestionsModal = defineAsyncComponent(
    () => import('@/components/scout/TorrentSuggestionsModal.vue'),
);
const FastOrganizeModal = defineAsyncComponent(
    () => import('@/components/scout/FastOrganizeModal.vue'),
);
import {
    Compass,
    RefreshCw,
    Search,
    Film,
    Tv,
    Layers,
    AlertCircle,
    Download,
    Check,
    FolderSync,
    Sparkles,
    Loader2,
    Calendar,
    TrendingUp,
    Award,
    Clock,
    Star,
    ArrowRight,
    ShieldCheck,
    CheckCircle2,
    XCircle,
    ChevronDown,
    ChevronUp,
    Eye,
    X,
    AlertTriangle,
    ShieldAlert,
    ArrowDownUp,
    HardDrive,
    Filter,
    Subtitles,
    Volume2,
    Flame,
} from '@lucide/vue';

interface MetricData {
    missing_episodes_count?: number;
    missing_seasons_count?: number;
    missing_movies_count?: number;
    incomplete_franchises_count?: number;
    incomplete_series_count?: number;
    total_gaps_count?: number;
    series_completion_rate?: number;
    collections_completion_rate?: number;
    total_library_series?: number;
    total_library_movies?: number;
}

interface UpgradeMetrics {
    total_low_res?: number;
    low_res_movies?: number;
    low_res_episodes?: number;
    total_poor_quality?: number;
    cam_recorded?: number;
    hardcoded_subs?: number;
    watermarked_or_low_audio?: number;
    audited_movies_count?: number;
    audited_episodes_count?: number;
}

interface GapsResponse {
    metrics?: MetricData;
    series_gaps?: ScoutItem[];
    collection_gaps?: ScoutItem[];
    episodes?: ScoutItem[];
    seasons?: ScoutItem[];
    collections?: ScoutItem[];
}

interface LowResSeriesGroup extends ScoutItem {
    id: string;
    episodes_count: number;
    resolutions: string[];
    total_size_bytes: number;
    episodes: ScoutItem[];
    total_size_human?: string;
}

interface UpgradesResponse {
    upgrade_metrics?: UpgradeMetrics;
    metrics?: UpgradeMetrics;
    low_resolution?: LowResData;
    low_res?: LowResData;
    poor_quality?: PoorQualityData;
}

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

// Quality Upgrades State (Sub-720p & CAM/HC Detection)
const upgradeMetrics = ref<UpgradeMetrics>(props.initialUpgradeMetrics || {});
const lowResData = ref<LowResData>(
    props.initialLowRes || { movies: [], episodes: [], total_count: 0 },
);
const poorQualityData = ref<PoorQualityData>(
    props.initialPoorQuality || { items: [], total_count: 0, by_category: {} },
);
const upgradesLoading = ref(false);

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
    () => props.initialTrending,
    (val) => {
        if (val) discoverResults.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialLowRes,
    (val) => {
        if (val) lowResData.value = val;
    },
    { immediate: true },
);
watch(
    () => props.initialPoorQuality,
    (val) => {
        if (val) poorQualityData.value = val;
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
watch(
    () => props.initialUpgradeMetrics,
    (val) => {
        if (val) upgradeMetrics.value = val;
    },
    { immediate: true },
);

// Upgrade Tab Specific Filters & View State
const lowResMediaType = ref<'all' | 'movie' | 'episode'>('all');
const lowResResolution = ref<string>('all');
const lowResEpisodeView = ref<'grouped' | 'individual'>('grouped');
const expandedLowResSeries = ref<Record<string, boolean>>({});
const poorQualityCategory = ref<string>('all');
const poorQualityMediaType = ref<'all' | 'movie' | 'episode'>('all');

const activeTab = ref<
    | 'all'
    | 'discover'
    | 'series'
    | 'collections'
    | 'episodes'
    | 'movies'
    | 'all_upgrades'
    | 'low_resolution'
    | 'poor_quality'
>('all');

// Primary Navigation Mode: 'gaps' | 'upgrades' | 'discover'
const navMode = computed<'gaps' | 'upgrades' | 'discover'>({
    get: () => {
        if (activeTab.value === 'discover') return 'discover';
        if (
            activeTab.value === 'all_upgrades' ||
            activeTab.value === 'low_resolution' ||
            activeTab.value === 'poor_quality'
        )
            return 'upgrades';
        return 'gaps';
    },
    set: (mode: 'gaps' | 'upgrades' | 'discover') => {
        if (mode === 'discover') {
            activeTab.value = 'discover';
        } else if (mode === 'upgrades') {
            if (
                activeTab.value !== 'all_upgrades' &&
                activeTab.value !== 'low_resolution' &&
                activeTab.value !== 'poor_quality'
            ) {
                activeTab.value = 'all_upgrades';
            }
        } else {
            if (
                activeTab.value === 'discover' ||
                activeTab.value === 'all_upgrades' ||
                activeTab.value === 'low_resolution' ||
                activeTab.value === 'poor_quality'
            ) {
                activeTab.value = 'all';
            }
        }
    },
});

const toggleLowResSeries = (id: string) => {
    expandedLowResSeries.value[id] = !expandedLowResSeries.value[id];
};

const searchQuery = ref('');
const loading = ref(false);
const refreshing = ref(false);

// Discover Tab State
const discoverQuery = ref('');
const discoverType = ref<'all' | 'movie' | 'tv'>('all');
const discoverStyle = ref<'all' | 'animated' | 'live_action'>('all');
const discoverResults = ref<ScoutItem[]>(props.initialTrending || []);
const discoverLoading = ref(false);

const filteredDiscoverResults = computed(() => {
    let items = discoverResults.value;
    if (discoverStyle.value === 'animated') {
        items = items.filter((it: ScoutItem) => it.is_animated === true);
    } else if (discoverStyle.value === 'live_action') {
        items = items.filter((it: ScoutItem) => it.is_animated === false);
    }
    return items;
});

const inspectingSeries = ref<ScoutItem | null>(null);
const inspectingSeasons = ref<ScoutItem[]>([]);
const isSeriesInspectorOpen = ref(false);
const inspectingLoading = ref(false);

// Expanded states for series accordions
const expandedSeries = ref<Record<number, boolean>>({});

// Modals
const selectedGap = ref<ScoutItem | null>(null);
const isTorrentModalOpen = ref(false);
const isFastOrganizeOpen = ref(false);

let searchTimeout: ReturnType<typeof setTimeout> | undefined;
let discoverTimeout: ReturnType<typeof setTimeout> | undefined;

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

const searchDiscover = async () => {
    discoverLoading.value = true;
    try {
        const data = await api.get<{ results?: ScoutItem[] }>(
            discoverSearch(),
            {
                query: { query: discoverQuery.value, type: discoverType.value },
            },
        );
        discoverResults.value = data.results || [];
    } catch (err) {
        console.error('Discover search failed', err);
    } finally {
        discoverLoading.value = false;
    }
};

const openSeriesInspector = async (media: ScoutItem) => {
    inspectingSeries.value = media;
    isSeriesInspectorOpen.value = true;
    inspectingLoading.value = true;
    inspectingSeasons.value = [];

    try {
        const data = await api.get<{ seasons?: ScoutItem[] }>(
            discoverSeriesDetails(),
            { query: { tmdb_id: media.tmdb_id } },
        );
        if (data.seasons) {
            inspectingSeasons.value = data.seasons;
        }
    } catch (err) {
        console.error('Failed to load series details', err);
    } finally {
        inspectingLoading.value = false;
    }
};

const openDiscoverTorrentModal = (item: ScoutItem, seasonNum?: number) => {
    const isSeries =
        item.media_type === 'series' ||
        item.media_type === 'tv' ||
        Boolean(item.first_air_date) ||
        Boolean(item.name && !item.movie_title);
    const titleVal =
        item.title ||
        item.name ||
        item.original_title ||
        item.original_name ||
        '';
    const yearVal =
        item.release_year ||
        item.year ||
        (item.first_air_date
            ? new Date(item.first_air_date).getFullYear()
            : item.release_date
              ? new Date(item.release_date).getFullYear()
              : undefined);
    const gapPayload = {
        id: `discover_${item.tmdb_id || item.id}_${seasonNum || 1}`,
        type: isSeries ? (seasonNum ? 'season' : 'series') : 'movie',
        title: titleVal,
        name: item.name,
        original_title: item.original_title,
        original_name: item.original_name,
        movie_title: !isSeries ? titleVal : undefined,
        series_title: isSeries ? titleVal : undefined,
        release_year: yearVal,
        year: yearVal,
        air_date: item.first_air_date || item.release_date,
        season_number: seasonNum || 1,
        poster_path: item.poster_path,
        still_path: item.still_path || null,
        backdrop_path: item.backdrop_path,
        tmdb_id: item.tmdb_id || item.id,
        imdb_id: item.imdb_id || null,
        is_animated: Boolean(item.is_animated),
    };
    openTorrentModal(gapPayload);
};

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

const openUpgradeTorrentModal = (
    item: ScoutItem,
    category: 'low_resolution' | 'poor_quality',
) => {
    const isEp = item.type === 'episode';
    const sNum = item.season_number ? Number(item.season_number) : 1;
    const epNum = item.episode_number ? Number(item.episode_number) : 1;

    const gapPayload = {
        id:
            item.id ||
            `upgrade_${item.local_id || (item.title ? item.title.replace(/\s+/g, '_') : 'item')}`,
        type: isEp ? 'episode' : 'movie',
        title: item.title,
        movie_title: !isEp ? item.title : undefined,
        series_title: isEp ? item.series_title || item.title : undefined,
        series_title_ar: item.series_title_ar,
        episode_title: isEp ? item.episode_title : undefined,
        season_number: isEp ? sNum : undefined,
        episode_number: isEp ? epNum : undefined,
        release_year: item.release_year || item.year,
        year: item.release_year || item.year,
        poster_path: item.poster_path,
        still_path: item.still_path,
        backdrop_path: item.backdrop_path,
        tmdb_id: item.tmdb_id,
        imdb_id: item.imdb_id || null,
        is_animated: Boolean(item.is_animated),
        current_resolution: item.current_resolution || item.resolution,
        upgrade_mode: true,
        clean_only: true,
        upgrade_category: category,
        badge_en: item.badge_en,
        badge_ar: item.badge_ar,
        evidence: item.evidence,
        file_path: item.file_path,
        video_codec: item.video_codec,
        audio_codec: item.audio_codec,
        file_size_human: item.file_size_human,
    };
    openTorrentModal(gapPayload);
};

const openSeriesUpgradeTorrentModal = (group: ScoutItem) => {
    const gapPayload = {
        id: `upgrade_series_${group.series_id || group.id}`,
        type: 'series',
        title: group.series_title,
        series_title: group.series_title,
        series_title_ar: group.series_title_ar,
        release_year: group.release_year,
        year: group.release_year,
        poster_path: group.poster_path,
        tmdb_id: group.tmdb_id,
        imdb_id: group.imdb_id || null,
        season_number: group.episodes?.[0]?.season_number || 1,
        upgrade_mode: true,
        clean_only: true,
        upgrade_category: 'low_resolution',
    };
    openTorrentModal(gapPayload);
};

const formatBytesShort = (bytes: number): string => formatBytes(bytes);

const fetchUpgrades = async (forceRefresh = false) => {
    upgradesLoading.value = true;
    try {
        const data = await api.get<UpgradesResponse>(scoutUpgrades(), {
            query: {
                refresh: forceRefresh ? '1' : '0',
                query: searchQuery.value,
            },
        });
        if (data.upgrade_metrics) upgradeMetrics.value = data.upgrade_metrics;
        else if (data.metrics) upgradeMetrics.value = data.metrics;

        if (data.low_resolution) lowResData.value = data.low_resolution;
        else if (data.low_res) lowResData.value = data.low_res;

        if (data.poor_quality) poorQualityData.value = data.poor_quality;
    } catch (err) {
        console.error('Failed to fetch quality upgrades', err);
    } finally {
        upgradesLoading.value = false;
    }
};

const filteredLowResMovies = computed(() => {
    let list = lowResData.value.movies || [];
    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(
            (m: ScoutItem) =>
                (m.title && m.title.toLowerCase().includes(q)) ||
                (m.title_ar && m.title_ar.includes(q)),
        );
    }
    if (lowResResolution.value !== 'all') {
        list = list.filter((m: ScoutItem) =>
            (m.current_resolution || m.resolution || '')
                .toLowerCase()
                .includes(lowResResolution.value.toLowerCase()),
        );
    }
    return list;
});

const filteredLowResEpisodes = computed(() => {
    let list = lowResData.value.episodes || [];
    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(
            (e: ScoutItem) =>
                (e.title && e.title.toLowerCase().includes(q)) ||
                (e.series_title && e.series_title.toLowerCase().includes(q)) ||
                (e.series_title_ar && e.series_title_ar.includes(q)),
        );
    }
    if (lowResResolution.value !== 'all') {
        list = list.filter((e: ScoutItem) =>
            (e.current_resolution || e.resolution || '')
                .toLowerCase()
                .includes(lowResResolution.value.toLowerCase()),
        );
    }
    return list;
});

const visibleLowResEpisodes = computed(() => {
    const start = (lowResEpisodesPage.value - 1) * 18;
    return filteredLowResEpisodes.value.slice(start, start + 18);
});

const filteredLowResSeriesGroups = computed(() => {
    const groupsMap: Record<string, LowResSeriesGroup> = {};
    for (const ep of filteredLowResEpisodes.value) {
        const key = ep.series_id
            ? `series_${ep.series_id}`
            : `title_${ep.series_title || 'TV Series'}`;
        if (!groupsMap[key]) {
            groupsMap[key] = {
                id: key,
                series_id: ep.series_id,
                series_title: ep.series_title || 'TV Series',
                series_title_ar: ep.series_title_ar,
                poster_path: ep.series_poster_path || ep.poster_path,
                release_year: ep.release_year,
                tmdb_id: ep.tmdb_id,
                imdb_id: ep.imdb_id,
                episodes_count: 0,
                resolutions: [] as string[],
                total_size_bytes: 0,
                episodes: [] as ScoutItem[],
            };
        }
        groupsMap[key].episodes_count++;
        groupsMap[key].total_size_bytes += Number(ep.file_size_bytes || 0);
        const res = ep.current_resolution || ep.resolution || 'SD';
        if (!groupsMap[key].resolutions.includes(res)) {
            groupsMap[key].resolutions.push(res);
        }
        groupsMap[key].episodes.push(ep);
    }

    return Object.values(groupsMap)
        .map((g): LowResSeriesGroup => ({
            ...g,
            total_size_human: formatBytesShort(g.total_size_bytes),
        }))
        .sort((a, b) => b.episodes_count - a.episodes_count);
});

const filteredPoorQualityItems = computed(() => {
    let list = poorQualityData.value.items || [];
    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(
            (it: ScoutItem) =>
                (it.title && it.title.toLowerCase().includes(q)) ||
                (it.series_title &&
                    it.series_title.toLowerCase().includes(q)) ||
                (it.evidence && it.evidence.toLowerCase().includes(q)),
        );
    }
    if (poorQualityCategory.value !== 'all') {
        list = list.filter(
            (it: ScoutItem) => it.flag_category === poorQualityCategory.value,
        );
    }
    if (poorQualityMediaType.value !== 'all') {
        list = list.filter(
            (it: ScoutItem) => it.type === poorQualityMediaType.value,
        );
    }
    return list;
});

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

const paginateList = <T>(items: T[], page: number, perPage: number): T[] => {
    const start = (page - 1) * perPage;
    return items.slice(start, start + perPage);
};

const paginatedSeriesGaps = computed(() =>
    paginateList(seriesGaps.value, seriesGapsPage.value, 10),
);
const paginatedCollectionGaps = computed(() =>
    paginateList(collectionGaps.value, collectionGapsPage.value, 10),
);
const paginatedEpisodes = computed(() =>
    paginateList(flatEpisodes.value, episodesPage.value, 18),
);
const paginatedMovies = computed(() =>
    paginateList(flatMovies.value, moviesPage.value, 18),
);
const paginatedDiscoverResults = computed(() =>
    paginateList(filteredDiscoverResults.value, discoverPage.value, 18),
);
const paginatedPoorQualityItems = computed(() =>
    paginateList(filteredPoorQualityItems.value, poorQualityPage.value, 18),
);
const paginatedLowResMovies = computed(() =>
    paginateList(filteredLowResMovies.value, lowResMoviesPage.value, 18),
);
const paginatedLowResSeriesGroups = computed(() =>
    paginateList(filteredLowResSeriesGroups.value, lowResSeriesPage.value, 10),
);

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
        if (
            activeTab.value === 'all_upgrades' ||
            activeTab.value === 'low_resolution' ||
            activeTab.value === 'poor_quality'
        ) {
            fetchUpgrades();
        }
    }, 300);
});

watch(activeTab, (tab) => {
    if (
        (tab === 'all_upgrades' ||
            tab === 'low_resolution' ||
            tab === 'poor_quality') &&
        !isUpgradesLoading.value &&
        !lowResData.value.movies?.length &&
        !poorQualityData.value.items?.length
    ) {
        fetchUpgrades();
    }
});

watch([discoverQuery, discoverType], () => {
    clearTimeout(discoverTimeout);
    discoverTimeout = setTimeout(() => {
        searchDiscover();
    }, 350);
});

// Gaps, upgrades and trending arrive as Inertia deferred props (synced by the watchers
// above), so nothing is fetched on mount; fetching here duplicated every request.
onUnmounted(() => {
    clearTimeout(searchTimeout);
    clearTimeout(discoverTimeout);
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
            <div
                class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6 lg:gap-4"
            >
                <!-- Series Completion -->
                <div
                    @click="activeTab = 'series'"
                    class="cf-glass border-border/80 hover:border-primary/45 group flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_tv_series_gaps')"
                >
                    <div
                        class="border-success-500/30 bg-success-500/15 text-success-400 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <Tv class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-success-400 text-2xl font-black tracking-tight"
                        >
                            {{ metrics.series_completion_rate || 100 }}%
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.series_completion') }}
                        </div>
                    </div>
                </div>

                <!-- Franchise Completion -->
                <div
                    @click="activeTab = 'collections'"
                    class="cf-glass border-border/80 hover:border-primary/45 group flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_movie_franchise_gaps')"
                >
                    <div
                        class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <Film class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-primary text-2xl font-black tracking-tight"
                        >
                            {{ metrics.collections_completion_rate || 100 }}%
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.collections_completion') }}
                        </div>
                    </div>
                </div>

                <!-- Missing Episodes -->
                <div
                    @click="activeTab = 'episodes'"
                    class="cf-glass border-border/80 hover:border-primary/45 group flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_all_missing_episodes')"
                >
                    <div
                        class="border-warning-500/30 bg-warning-500/15 text-warning-400 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <Layers class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-warning-400 text-2xl font-black tracking-tight"
                        >
                            {{ metrics.missing_episodes_count || 0 }}
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.tab_episodes') }}
                        </div>
                    </div>
                </div>

                <!-- Missing Franchise Movies -->
                <div
                    @click="activeTab = 'movies'"
                    class="cf-glass border-border/80 hover:border-primary/45 group flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_all_missing_franchise_movies')"
                >
                    <div
                        class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <Award class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-foreground text-2xl font-black tracking-tight"
                        >
                            {{ metrics.missing_movies_count || 0 }}
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.missing_movies') }}
                        </div>
                    </div>
                </div>

                <!-- Low Resolution Upgrades Card (<720p) -->
                <div
                    @click="activeTab = 'low_resolution'"
                    class="cf-glass group border-warning-500/30 bg-warning-500/[0.06] hover:border-warning-400/60 hover:bg-warning-500/10 flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_all_files_below_720p_for_instant')"
                >
                    <div
                        class="border-warning-500/40 bg-warning-500/20 text-warning-300 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <ArrowDownUp class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-warning-400 flex items-center gap-1.5 text-2xl font-black tracking-tight"
                        >
                            <span>{{
                                lowResData.total_count ||
                                upgradeMetrics.total_low_res ||
                                0
                            }}</span>
                            <span
                                class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded border px-1.5 py-0.5 text-[10px] font-bold"
                                >&lt;720p</span
                            >
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.low_resolution_2') }}
                        </div>
                    </div>
                </div>

                <!-- CAM & Hardcoded Subs Card -->
                <div
                    @click="activeTab = 'poor_quality'"
                    class="cf-glass group border-danger-500/30 bg-danger-500/[0.06] hover:border-danger-400/60 hover:bg-danger-500/10 flex cursor-pointer items-center gap-3 rounded-2xl border p-4 tabular-nums transition active:scale-95"
                    :title="t('scout.view_forensically_detected_cam_hardcoded')"
                >
                    <div
                        class="border-danger-500/40 bg-danger-500/20 text-danger-300 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
                    >
                        <AlertTriangle class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div
                            class="text-danger-400 flex items-center gap-1.5 text-2xl font-black tracking-tight"
                        >
                            <span>{{
                                poorQualityData.total_count ||
                                upgradeMetrics.total_poor_quality ||
                                0
                            }}</span>
                            <span
                                class="border-danger-500/30 bg-danger-500/20 text-danger-300 rounded border px-1.5 py-0.5 text-[10px] font-bold"
                                >{{ t('scout.cam_hc') }}</span
                            >
                        </div>
                        <div
                            class="text-muted-foreground truncate text-[11px] font-semibold uppercase"
                        >
                            {{ t('scout.cam_hc_subs_2') }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Reorganized Workspace & Navigation Control Center -->
            <div class="space-y-4">
                <!-- Top Workspace Segmented Bar & Search Input -->
                <div
                    class="cf-glass border-border/80 flex flex-col items-stretch justify-between gap-4 rounded-2xl border p-2 shadow-xl lg:flex-row lg:items-center"
                >
                    <!-- Primary Workspace Segments -->
                    <div
                        class="border-border/80 bg-card/70 flex shrink-0 scrollbar-none items-center gap-1.5 overflow-x-auto rounded-xl border p-1"
                    >
                        <!-- Segment 1: Library Gaps Radar -->
                        <button
                            type="button"
                            @click="navMode = 'gaps'"
                            :class="[
                                'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                                navMode === 'gaps'
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                        >
                            <Compass class="size-4" />
                            <span>{{ t('scout.library_gaps_radar') }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-black tabular-nums"
                                :class="
                                    navMode === 'gaps'
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-primary/15 text-primary'
                                "
                            >
                                {{
                                    (metrics.missing_episodes_count || 0) +
                                    (metrics.missing_movies_count || 0)
                                }}
                            </span>
                        </button>

                        <!-- Segment 2: Quality Upgrades (<720p & CAM/HC) -->
                        <button
                            type="button"
                            @click="navMode = 'upgrades'"
                            :class="[
                                'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                                navMode === 'upgrades'
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                        >
                            <ArrowDownUp class="size-4" />
                            <span>{{ t('scout.quality_upgrades') }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-black tabular-nums"
                                :class="
                                    navMode === 'upgrades'
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-warning-500/20 text-warning-300'
                                "
                            >
                                {{
                                    (lowResData.total_count || 0) +
                                    (poorQualityData.total_count || 0)
                                }}
                            </span>
                        </button>

                        <!-- Segment 3: Discover New Media (TMDb) -->
                        <button
                            type="button"
                            @click="navMode = 'discover'"
                            :class="[
                                'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                                navMode === 'discover'
                                    ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            ]"
                        >
                            <Sparkles class="size-4" />
                            <span>{{ t('scout.discover_new_media') }}</span>
                        </button>
                    </div>

                    <!-- Filter Search Input -->
                    <div
                        v-if="navMode !== 'discover'"
                        class="relative min-w-[260px] lg:w-80"
                    >
                        <Search
                            class="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2"
                        />
                        <input
                            type="text"
                            v-model="searchQuery"
                            :placeholder="
                                navMode === 'upgrades'
                                    ? t('scout.filter_upgrade_titles')
                                    : t('scout.filter_gap_titles')
                            "
                            class="cf-field w-full rounded-xl py-2 ps-10 pe-4 text-xs"
                        />
                    </div>
                </div>

                <!-- Contextual Sub-Tabs (Clean, non-cramped second tier) -->
                <!-- A. Library Gaps Sub-Tabs -->
                <div
                    v-if="navMode === 'gaps'"
                    class="flex scrollbar-none items-center gap-2 overflow-x-auto pb-1"
                >
                    <button
                        @click="activeTab = 'all'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'all'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                        ]"
                    >
                        <Compass class="h-3.5 w-3.5" />
                        <span>{{ t('scout.all_gaps') }}</span>
                    </button>

                    <button
                        @click="activeTab = 'series'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'series'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                        ]"
                    >
                        <Tv class="h-3.5 w-3.5" />
                        <span>{{ t('scout.tab_series') }}</span>
                        <span
                            class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                        >
                            {{ seriesGaps.length }}
                        </span>
                    </button>

                    <button
                        @click="activeTab = 'collections'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'collections'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                        ]"
                    >
                        <Film class="h-3.5 w-3.5" />
                        <span>{{ t('scout.tab_collections') }}</span>
                        <span
                            class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                        >
                            {{ collectionGaps.length }}
                        </span>
                    </button>

                    <button
                        @click="activeTab = 'episodes'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'episodes'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                        ]"
                    >
                        <Clock class="h-3.5 w-3.5" />
                        <span>{{ t('scout.tab_episodes') }}</span>
                        <span
                            class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                        >
                            {{ metrics.missing_episodes_count || 0 }}
                        </span>
                    </button>

                    <button
                        @click="activeTab = 'movies'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'movies'
                                ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                                : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                        ]"
                    >
                        <Award class="h-3.5 w-3.5" />
                        <span>{{ t('scout.missing_movies') }}</span>
                        <span
                            class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                        >
                            {{ metrics.missing_movies_count || 0 }}
                        </span>
                    </button>
                </div>

                <!-- B. Quality Upgrades Sub-Tabs -->
                <div
                    v-if="navMode === 'upgrades'"
                    class="flex scrollbar-none items-center gap-2 overflow-x-auto pb-1"
                >
                    <button
                        @click="activeTab = 'all_upgrades'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'all_upgrades'
                                ? 'border-warning-400/60 from-danger-500 to-warning-500 shadow-warning-500/20 bg-gradient-to-r font-black text-white shadow-md'
                                : 'border-white/10 bg-white/5 text-slate-300 hover:bg-white/10 hover:text-white',
                        ]"
                    >
                        <Flame class="h-3.5 w-3.5" />
                        <span>{{ t('scout.all_quality_upgrades') }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-black"
                            :class="
                                activeTab === 'all_upgrades'
                                    ? 'bg-black/30 text-white'
                                    : 'bg-white/10 text-slate-300'
                            "
                        >
                            {{
                                (poorQualityData.total_count || 0) +
                                (lowResData.total_count || 0)
                            }}
                        </span>
                    </button>

                    <button
                        @click="activeTab = 'poor_quality'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'poor_quality'
                                ? 'border-danger-400 bg-danger-500 shadow-danger-500/20 font-black text-white shadow-md'
                                : 'border-danger-500/30 bg-danger-500/10 text-danger-400 hover:bg-danger-500/20 hover:text-white',
                        ]"
                    >
                        <AlertTriangle class="h-3.5 w-3.5" />
                        <span>{{ t('scout.cam_hc_forensic_rips') }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-black"
                            :class="
                                activeTab === 'poor_quality'
                                    ? 'bg-black/30 text-white'
                                    : 'bg-danger-500/20 text-danger-300'
                            "
                        >
                            {{ poorQualityData.total_count || 0 }}
                        </span>
                    </button>

                    <button
                        @click="activeTab = 'low_resolution'"
                        :class="[
                            'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                            activeTab === 'low_resolution'
                                ? 'border-warning-400 bg-warning-500 shadow-warning-500/20 font-black text-slate-950 shadow-md'
                                : 'border-warning-500/30 bg-warning-500/10 text-warning-400 hover:bg-warning-500/20 hover:text-white',
                        ]"
                    >
                        <ArrowDownUp class="h-3.5 w-3.5" />
                        <span>{{ t('scout.low_resolution') }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-black"
                            :class="
                                activeTab === 'low_resolution'
                                    ? 'bg-black/20 text-slate-950'
                                    : 'bg-warning-500/20 text-warning-300'
                            "
                        >
                            {{ lowResData.total_count || 0 }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- TAB 0: DISCOVER NEW MEDIA (TMDb Live Search & Trending) -->
            <div v-if="activeTab === 'discover'" class="space-y-6">
                <!-- Discover Control Bar -->
                <div
                    class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6"
                >
                    <div
                        class="flex flex-col items-stretch justify-between gap-4 lg:flex-row lg:items-center"
                    >
                        <!-- TMDb Live Search Input -->
                        <div class="relative flex-1">
                            <Search
                                class="text-primary pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2"
                            />
                            <input
                                type="text"
                                v-model="discoverQuery"
                                :placeholder="
                                    t(
                                        'scout.search_any_new_movie_or_tv_series_on',
                                    )
                                "
                                class="cf-field w-full rounded-2xl py-3 ps-12 pe-4 text-sm"
                            />
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <!-- Media Type Filter Pills -->
                            <div
                                class="border-border/80 bg-card/70 flex shrink-0 items-center gap-1 rounded-2xl border p-1"
                            >
                                <button
                                    type="button"
                                    @click="discoverType = 'all'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverType === 'all'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    {{ t('scout.all_media') }}
                                </button>
                                <button
                                    type="button"
                                    @click="discoverType = 'movie'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverType === 'movie'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    🎬 {{ t('scout.movies') }}
                                </button>
                                <button
                                    type="button"
                                    @click="discoverType = 'tv'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverType === 'tv'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    📺 {{ t('scout.tv_shows') }}
                                </button>
                            </div>

                            <!-- Style Filter Pills (Animated vs Live-Action) -->
                            <div
                                class="border-border/80 bg-card/70 flex shrink-0 items-center gap-1 rounded-2xl border p-1"
                            >
                                <button
                                    type="button"
                                    @click="discoverStyle = 'all'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverStyle === 'all'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    {{ t('scout.all_styles') }}
                                </button>
                                <button
                                    type="button"
                                    @click="discoverStyle = 'animated'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverStyle === 'animated'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    🎨 {{ t('scout.animated') }}
                                </button>
                                <button
                                    type="button"
                                    @click="discoverStyle = 'live_action'"
                                    :class="[
                                        'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        discoverStyle === 'live_action'
                                            ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    🎭 {{ t('scout.live_action') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        class="text-muted-foreground flex items-center justify-between text-xs"
                    >
                        <span class="flex items-center gap-1.5">
                            <Sparkles class="text-primary size-3.5" />
                            <span>{{
                                discoverQuery
                                    ? t('scout.search_results_for', {
                                          query: discoverQuery,
                                      })
                                    : t('scout.trending_this_week_on_tmdb')
                            }}</span>
                        </span>
                        <span
                            v-if="discoverLoading"
                            class="text-primary flex items-center gap-1.5 font-bold"
                        >
                            <Loader2 class="size-3.5 animate-spin" />
                            <span>{{ t('scout.querying_tmdb') }}</span>
                        </span>
                    </div>
                </div>

                <!-- Discover Skeletons Grid (6 items) -->
                <div
                    v-if="discoverLoading || isTrendingLoading"
                    class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6"
                >
                    <div
                        v-for="s in 6"
                        :key="s"
                        class="cf-glass border-border/60 flex flex-col justify-between overflow-hidden rounded-3xl border p-2"
                    >
                        <div
                            class="cf-shimmer bg-muted/60 relative aspect-[2/3] w-full overflow-hidden rounded-2xl"
                        ></div>
                        <div class="space-y-2 p-3">
                            <div
                                class="cf-shimmer bg-muted/60 h-4 w-4/5 rounded"
                            ></div>
                            <div class="flex items-center justify-between">
                                <div
                                    class="cf-shimmer bg-muted/40 h-3 w-1/3 rounded"
                                ></div>
                                <div
                                    class="cf-shimmer bg-muted/40 h-3 w-1/4 rounded"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Discover Results Grid -->
                <div
                    v-else-if="filteredDiscoverResults.length > 0"
                    class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6"
                >
                    <div
                        v-for="item in paginatedDiscoverResults"
                        :key="`${item.media_type}_${item.tmdb_id}`"
                        class="cf-glass border-border/80 hover:border-primary/45 group flex flex-col justify-between overflow-hidden rounded-3xl border transition duration-200 hover:-translate-y-0.5 hover:shadow-xl"
                    >
                        <!-- Poster Container -->
                        <div
                            class="relative aspect-[2/3] w-full overflow-hidden bg-slate-950"
                        >
                            <img
                                v-if="item.poster_path"
                                :src="item.poster_path"
                                :alt="item.title"
                                class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                                loading="lazy"
                                @error="
                                    (e: Event) =>
                                        ((
                                            e.target as HTMLElement
                                        ).style.display = 'none')
                                "
                            />
                            <div
                                v-else
                                class="flex h-full w-full items-center justify-center text-slate-700"
                            >
                                <Film
                                    v-if="item.media_type === 'movie'"
                                    class="h-12 w-12"
                                />
                                <Tv v-else class="h-12 w-12" />
                            </div>

                            <!-- Rating Badge -->
                            <div
                                v-if="item.rating"
                                class="text-warning-400 absolute start-2.5 top-2.5 flex items-center gap-1 rounded-lg border border-white/10 bg-black/80 px-2 py-0.5 text-[10px] font-black shadow-md backdrop-blur-md"
                            >
                                <Star
                                    class="fill-warning-400 text-warning-400 h-3 w-3"
                                />
                                <span>{{ item.rating }}</span>
                            </div>

                            <!-- Media Type & Style Chips (Top Right) -->
                            <div
                                class="absolute end-2.5 top-2.5 flex flex-col items-end gap-1"
                            >
                                <span
                                    v-if="item.is_animated !== undefined"
                                    :class="[
                                        'rounded-lg border px-2 py-0.5 text-[10px] font-black shadow-md backdrop-blur-md',
                                        item.is_animated
                                            ? 'border-success-400 bg-success-500/90 text-slate-950'
                                            : 'border-warning-400 bg-warning-500/90 text-slate-950',
                                    ]"
                                >
                                    {{
                                        item.is_animated
                                            ? t('scout.animated_2')
                                            : t('scout.live_action_2')
                                    }}
                                </span>
                                <span
                                    class="rounded-lg border border-white/10 bg-black/80 px-2 py-0.5 text-[10px] font-black tracking-wider text-white uppercase backdrop-blur-md"
                                >
                                    {{
                                        item.media_type === 'series' ||
                                        item.media_type === 'tv'
                                            ? t('scout.series')
                                            : t('scout.movie')
                                    }}
                                </span>
                            </div>

                            <!-- In Library Status Overlay -->
                            <div
                                class="absolute inset-x-2 bottom-2 flex items-center justify-center"
                            >
                                <span
                                    v-if="item.in_library"
                                    class="bg-success-500/95 flex w-full items-center justify-center gap-1 rounded-xl px-2 py-1 text-center text-[11px] font-black text-slate-950 shadow-md backdrop-blur-md"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                    <span>{{ t('scout.in_library') }}</span>
                                </span>
                                <span
                                    v-else
                                    class="bg-accent-500/95 flex w-full items-center justify-center gap-1 rounded-xl px-2 py-1 text-center text-[11px] font-black text-slate-950 shadow-md backdrop-blur-md"
                                >
                                    <Sparkles class="h-3.5 w-3.5" />
                                    <span>{{ t('scout.new_not_owned') }}</span>
                                </span>
                            </div>
                        </div>

                        <!-- Card Content & Action Button -->
                        <div
                            class="flex flex-1 flex-col justify-between space-y-2.5 p-3.5"
                        >
                            <div>
                                <h4
                                    class="truncate text-xs font-black text-white"
                                    :title="item.title"
                                >
                                    {{ item.title }}
                                </h4>
                                <div
                                    class="text-muted-foreground mt-0.5 flex items-center justify-between text-[11px]"
                                >
                                    <span class="font-bold text-slate-300">
                                        {{
                                            item.release_year ||
                                            item.year ||
                                            item.first_air_date
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            item.owned_episodes_count !==
                                                undefined &&
                                            item.owned_episodes_count > 0
                                        "
                                        class="text-success-400 font-bold"
                                    >
                                        {{ item.owned_episodes_count }}
                                        {{ t('scout.eps') }}
                                    </span>
                                    <span
                                        v-else-if="item.is_animated"
                                        class="text-success-400/90 text-[10px] font-semibold"
                                    >
                                        {{ t('scout.animated') }}
                                    </span>
                                    <span
                                        v-else
                                        class="text-warning-400/90 text-[10px] font-semibold"
                                    >
                                        {{ t('scout.live_action') }}
                                    </span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="space-y-1.5 pt-1">
                                <!-- Series Inspector Button -->
                                <button
                                    v-if="
                                        item.media_type === 'series' ||
                                        item.media_type === 'tv'
                                    "
                                    @click="openSeriesInspector(item)"
                                    class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-white/10 py-1.5 text-xs font-bold text-white transition hover:bg-white/20"
                                >
                                    <Eye class="h-3.5 w-3.5" />
                                    <span>{{
                                        t('scout.inspect_seasons')
                                    }}</span>
                                </button>

                                <!-- Direct Find Torrents Button -->
                                <button
                                    @click="openDiscoverTorrentModal(item)"
                                    class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl py-1.5 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                                >
                                    <Compass class="h-3.5 w-3.5" />
                                    <span>{{ t('scout.find_torrents') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <ClientPagination
                        :current-page="discoverPage"
                        :total-items="filteredDiscoverResults.length"
                        :per-page="18"
                        :scroll-to-top="true"
                        @update:current-page="discoverPage = $event"
                    />
                </div>

                <!-- Empty State -->
                <div
                    v-else
                    class="glass-panel space-y-3 rounded-3xl border border-white/10 px-4 py-16 text-center"
                >
                    <Search class="mx-auto h-10 w-10 text-slate-500" />
                    <h3 class="text-base font-bold text-white">
                        {{ t('scout.no_results_found') }}
                    </h3>
                    <p class="text-muted-foreground mx-auto max-w-sm text-xs">
                        {{
                            discoverResults.length > 0
                                ? t(
                                      'scout.no_items_match_the_selected_style_filter',
                                  )
                                : t(
                                      'scout.try_searching_by_english_or_arabic_title',
                                  )
                        }}
                    </p>
                </div>
            </div>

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
                    <p class="text-xs font-semibold text-slate-300">
                        {{ t('scout.auditing_media_library_and_running_deep') }}
                    </p>
                </div>
                <div
                    class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                >
                    <div
                        v-for="n in 6"
                        :key="n"
                        class="glass-panel animate-pulse space-y-4 rounded-3xl border border-white/10 bg-slate-900/40 p-5"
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
                <div
                    v-if="activeTab === 'all' || activeTab === 'series'"
                    class="space-y-4"
                >
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <Tv class="text-accent-400 h-5 w-5" />
                            <h2
                                class="text-xl font-black tracking-tight text-white"
                            >
                                {{ t('scout.tv_series_with_missing_content') }}
                            </h2>
                        </div>
                        <span class="text-muted-foreground text-xs font-bold">
                            {{ seriesGaps.length }}
                            {{ t('scout.series_2') }}
                        </span>
                    </div>

                    <!-- Series Cards Grid -->
                    <div
                        v-if="seriesGaps.length > 0"
                        class="grid grid-cols-1 gap-6 lg:grid-cols-2"
                    >
                        <div
                            v-for="sg in paginatedSeriesGaps"
                            :key="sg.series_id"
                            class="glass-panel hover:border-accent-500/30 flex flex-col justify-between space-y-5 overflow-hidden rounded-3xl border border-white/10 bg-slate-900/40 p-6 transition"
                        >
                            <!-- Show Header -->
                            <div class="flex items-start gap-4">
                                <img
                                    v-if="sg.poster_path"
                                    :src="sg.poster_path"
                                    :alt="sg.series_title"
                                    class="h-28 w-20 shrink-0 rounded-2xl border border-white/10 object-cover shadow-lg"
                                    loading="lazy"
                                    @error="
                                        (e: Event) =>
                                            ((
                                                e.target as HTMLElement
                                            ).style.display = 'none')
                                    "
                                />
                                <div
                                    v-else
                                    class="flex h-28 w-20 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-slate-950 text-slate-600"
                                >
                                    <Tv class="h-8 w-8" />
                                </div>

                                <div class="min-w-0 flex-1 space-y-2">
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <h3
                                            class="truncate text-lg font-black text-white"
                                        >
                                            {{ sg.series_title }}
                                        </h3>
                                        <span
                                            class="border-accent-500/30 bg-accent-500/20 text-accent-300 shrink-0 rounded-full border px-2.5 py-0.5 text-xs font-black"
                                        >
                                            {{ sg.completion_percent }}%
                                        </span>
                                    </div>
                                    <p
                                        v-if="sg.series_title_ar"
                                        class="text-muted-foreground truncate text-xs"
                                    >
                                        {{ sg.series_title_ar }}
                                    </p>

                                    <!-- Completion Bar -->
                                    <div class="space-y-1 pt-1">
                                        <div
                                            class="h-2 w-full overflow-hidden rounded-full border border-white/5 bg-slate-950"
                                        >
                                            <div
                                                class="h-full rounded-full transition-all duration-500"
                                                :class="
                                                    sg.completion_percent >= 90
                                                        ? 'from-accent-500 to-success-400 bg-gradient-to-r'
                                                        : 'from-warning-500 to-accent-400 bg-gradient-to-r'
                                                "
                                                :style="{
                                                    width: `${sg.completion_percent}%`,
                                                }"
                                            ></div>
                                        </div>
                                        <div
                                            class="text-muted-foreground flex items-center justify-between text-[11px] font-semibold"
                                        >
                                            <span
                                                >{{ sg.local_episodes_count }}
                                                {{
                                                    t('scout.episodes_owned')
                                                }}</span
                                            >
                                            <span
                                                class="text-warning-400 font-bold"
                                            >
                                                {{ sg.missing_episodes_count }}
                                                {{ t('scout.missing') }}
                                                <span
                                                    v-if="
                                                        sg.missing_seasons_count >
                                                        0
                                                    "
                                                >
                                                    +
                                                    {{
                                                        sg.missing_seasons_count
                                                    }}
                                                    {{ t('common.seasons') }}
                                                </span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Missing Content Breakdown -->
                            <div
                                class="space-y-2.5 border-t border-white/5 pt-2"
                            >
                                <div
                                    class="flex items-center justify-between text-xs font-bold text-slate-300"
                                >
                                    <span>{{
                                        t('scout.available_missing_content')
                                    }}</span>
                                    <button
                                        v-if="sg.missing_episodes.length > 2"
                                        @click="
                                            toggleSeriesAccordion(sg.series_id)
                                        "
                                        class="text-accent-400 hover:text-accent-300 flex cursor-pointer items-center gap-1 text-[11px]"
                                    >
                                        <span>{{
                                            expandedSeries[sg.series_id]
                                                ? t('scout.show_less')
                                                : t('scout.show_all_count', {
                                                      count: sg.missing_episodes
                                                          .length,
                                                  })
                                        }}</span>
                                        <component
                                            :is="
                                                expandedSeries[sg.series_id]
                                                    ? ChevronUp
                                                    : ChevronDown
                                            "
                                            class="h-3.5 w-3.5"
                                        />
                                    </button>
                                </div>

                                <!-- Missing Entire Seasons (Distinct Season Pack) -->
                                <div
                                    v-for="sGap in sg.missing_seasons"
                                    :key="sGap.id"
                                    class="flex items-center justify-between gap-3 rounded-2xl border border-purple-500/30 bg-black/40 p-3"
                                >
                                    <div class="space-y-0.5">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="rounded-md border border-purple-500/30 bg-purple-500/20 px-2 py-0.5 text-[10px] font-black text-purple-300"
                                            >
                                                {{ sGap.season_name }}
                                            </span>
                                            <span
                                                class="text-xs font-bold text-white"
                                            >
                                                {{
                                                    t(
                                                        'scout.entire_season_eps',
                                                        {
                                                            count: sGap.episode_count,
                                                        },
                                                    )
                                                }}
                                            </span>
                                        </div>
                                        <div
                                            class="text-muted-foreground text-[11px]"
                                        >
                                            {{ t('scout.aired') }}
                                            {{ sGap.air_date }}
                                        </div>
                                    </div>

                                    <button
                                        @click="
                                            openTorrentModal({
                                                ...sGap,
                                                type: 'season',
                                            })
                                        "
                                        class="flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-purple-500 px-3.5 py-1.5 text-xs font-black text-white shadow-md shadow-purple-500/20 transition hover:bg-purple-400 active:scale-95"
                                    >
                                        <Compass class="h-3.5 w-3.5" />
                                        <span>{{
                                            t('scout.find_season_pack')
                                        }}</span>
                                    </button>
                                </div>

                                <!-- Missing Specific Episodes -->
                                <div
                                    v-for="ep in expandedSeries[sg.series_id]
                                        ? sg.missing_episodes
                                        : sg.missing_episodes.slice(0, 2)"
                                    :key="ep.id"
                                    class="hover:border-accent-500/30 flex items-center justify-between gap-3 rounded-2xl border border-white/5 bg-black/40 p-3 transition"
                                >
                                    <div class="min-w-0 space-y-0.5">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="border-warning-500/30 bg-warning-500/20 text-warning-300 shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-black"
                                            >
                                                {{ ep.episode_code }}
                                            </span>
                                            <span
                                                class="truncate text-xs font-bold text-white"
                                            >
                                                {{
                                                    isRTL && ep.episode_title_ar
                                                        ? ep.episode_title_ar
                                                        : ep.episode_title
                                                }}
                                            </span>
                                        </div>
                                        <div
                                            class="text-muted-foreground flex items-center gap-3 text-[11px]"
                                        >
                                            <span
                                                >{{ t('scout.aired') }}
                                                {{ ep.air_date }}</span
                                            >
                                            <span
                                                v-if="ep.rating"
                                                class="text-warning-400 flex items-center gap-0.5 font-bold"
                                            >
                                                ★ {{ ep.rating }}
                                            </span>
                                        </div>
                                    </div>

                                    <button
                                        @click="
                                            openTorrentModal({
                                                ...ep,
                                                type: 'episode',
                                            })
                                        "
                                        class="bg-warning-500 shadow-warning-500/20 hover:bg-warning-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                                    >
                                        <Compass class="h-3.5 w-3.5" />
                                        <span>{{
                                            t('scout.find_episode')
                                        }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <ClientPagination
                            :current-page="seriesGapsPage"
                            :total-items="seriesGaps.length"
                            :per-page="10"
                            :scroll-to-top="true"
                            @update:current-page="seriesGapsPage = $event"
                        />
                    </div>

                    <!-- Series Empty State -->
                    <div
                        v-else
                        class="glass-panel space-y-2 rounded-3xl border border-white/10 px-4 py-12 text-center"
                    >
                        <CheckCircle2
                            class="text-success-400 mx-auto h-10 w-10"
                        />
                        <h3 class="text-base font-bold text-white">
                            {{ t('scout.all_tv_series_are_100_complete') }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{
                                t('scout.no_missing_released_episodes_detected')
                            }}
                        </p>
                    </div>
                </div>

                <!-- SECTION 2: FRANCHISE / MOVIE COLLECTIONS GAPS -->
                <div
                    v-if="activeTab === 'all' || activeTab === 'collections'"
                    class="space-y-4"
                >
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <Film class="h-5 w-5 text-purple-400" />
                            <h2
                                class="text-xl font-black tracking-tight text-white"
                            >
                                {{ t('scout.incomplete_movie_franchises') }}
                            </h2>
                        </div>
                        <span class="text-muted-foreground text-xs font-bold">
                            {{ collectionGaps.length }}
                            {{ t('scout.franchises') }}
                        </span>
                    </div>

                    <!-- Collections Skeletons State -->
                    <div v-if="loading">
                        <ScoutFranchiseSkeleton :count="2" />
                    </div>

                    <!-- Collections Grid -->
                    <div
                        v-else-if="collectionGaps.length > 0"
                        class="grid grid-cols-1 gap-6 lg:grid-cols-2"
                    >
                        <div
                            v-for="cg in paginatedCollectionGaps"
                            :key="cg.collection_id"
                            class="glass-panel flex flex-col justify-between space-y-5 overflow-hidden rounded-3xl border border-white/10 bg-slate-900/40 p-6 transition hover:border-purple-500/30"
                        >
                            <!-- Collection Header -->
                            <div class="flex items-start gap-4">
                                <img
                                    v-if="cg.poster_path"
                                    :src="cg.poster_path"
                                    :alt="cg.collection_name"
                                    class="h-28 w-20 shrink-0 rounded-2xl border border-white/10 object-cover shadow-lg"
                                    loading="lazy"
                                    @error="
                                        (e: Event) =>
                                            ((
                                                e.target as HTMLElement
                                            ).style.display = 'none')
                                    "
                                />
                                <div
                                    v-else
                                    class="flex h-28 w-20 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-slate-950 text-slate-600"
                                >
                                    <Film class="h-8 w-8" />
                                </div>

                                <div class="min-w-0 flex-1 space-y-2">
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <h3
                                            class="truncate text-lg font-black text-white"
                                        >
                                            {{ cg.collection_name }}
                                        </h3>
                                        <span
                                            class="shrink-0 rounded-full border border-purple-500/30 bg-purple-500/20 px-2.5 py-0.5 text-xs font-black text-purple-300"
                                        >
                                            {{ cg.completion_percent }}%
                                        </span>
                                    </div>

                                    <!-- Completion Bar -->
                                    <div class="space-y-1 pt-1">
                                        <div
                                            class="h-2 w-full overflow-hidden rounded-full border border-white/5 bg-slate-950"
                                        >
                                            <div
                                                class="to-accent-400 h-full rounded-full bg-gradient-to-r from-purple-500 transition-all duration-500"
                                                :style="{
                                                    width: `${cg.completion_percent}%`,
                                                }"
                                            ></div>
                                        </div>
                                        <div
                                            class="text-muted-foreground flex items-center justify-between text-[11px] font-semibold"
                                        >
                                            <span
                                                >{{ cg.owned_count }}
                                                {{
                                                    t('scout.films_owned')
                                                }}</span
                                            >
                                            <span
                                                class="text-warning-400 font-bold"
                                            >
                                                {{ cg.missing_count }}
                                                {{ t('scout.missing_parts') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Saga Breakdown (Parts with In Library vs Missing Badges) -->
                            <div
                                class="space-y-2.5 border-t border-white/5 pt-2"
                            >
                                <div class="text-xs font-bold text-slate-300">
                                    {{
                                        t(
                                            'scout.franchise_films_owned_vs_missing',
                                        )
                                    }}
                                </div>

                                <div class="space-y-2">
                                    <div
                                        v-for="part in cg.parts"
                                        :key="part.id"
                                        class="flex items-center justify-between gap-3 rounded-2xl p-3 transition"
                                        :class="
                                            part.in_library
                                                ? 'border border-white/5 bg-white/[0.02]'
                                                : 'border-warning-500/30 bg-warning-500/5 border shadow-inner'
                                        "
                                    >
                                        <div
                                            class="flex min-w-0 items-center gap-3"
                                        >
                                            <img
                                                v-if="part.poster_path"
                                                :src="part.poster_path"
                                                :alt="part.movie_title"
                                                class="h-12 w-8 shrink-0 rounded-lg border border-white/10 object-cover"
                                                loading="lazy"
                                                @error="
                                                    (e: Event) =>
                                                        ((
                                                            e.target as HTMLElement
                                                        ).style.display =
                                                            'none')
                                                "
                                            />
                                            <div class="min-w-0 space-y-0.5">
                                                <div
                                                    class="flex items-center gap-2"
                                                >
                                                    <h4
                                                        class="max-w-xs truncate text-xs font-bold text-white"
                                                    >
                                                        {{ part.movie_title }}
                                                    </h4>
                                                    <span
                                                        v-if="part.release_year"
                                                        class="text-muted-foreground text-[10px] font-semibold"
                                                    >
                                                        ({{
                                                            part.release_year
                                                        }})
                                                    </span>
                                                </div>

                                                <!-- Status Chip -->
                                                <div
                                                    class="flex items-center gap-2"
                                                >
                                                    <span
                                                        v-if="part.in_library"
                                                        class="border-success-500/20 bg-success-500/10 text-success-400 inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                                    >
                                                        <CheckCircle2
                                                            class="text-success-400 h-3 w-3"
                                                        />
                                                        <span>{{
                                                            t(
                                                                'scout.in_library',
                                                            )
                                                        }}</span>
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="border-warning-500/30 bg-warning-500/10 text-warning-400 inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                                    >
                                                        <XCircle
                                                            class="text-warning-400 h-3 w-3"
                                                        />
                                                        <span>{{
                                                            t('scout.missing')
                                                        }}</span>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Action if missing -->
                                        <button
                                            v-if="!part.in_library"
                                            @click="
                                                openTorrentModal({
                                                    ...part,
                                                    type: 'collection_movie',
                                                })
                                            "
                                            class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                                        >
                                            <Compass class="h-3.5 w-3.5" />
                                            <span>{{
                                                t('scout.find_torrents')
                                            }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <ClientPagination
                            :current-page="collectionGapsPage"
                            :total-items="collectionGaps.length"
                            :per-page="10"
                            :scroll-to-top="true"
                            @update:current-page="collectionGapsPage = $event"
                        />
                    </div>

                    <!-- Collections Empty State -->
                    <div
                        v-else
                        class="glass-panel space-y-2 rounded-3xl border border-white/10 px-4 py-12 text-center"
                    >
                        <CheckCircle2
                            class="text-success-400 mx-auto h-10 w-10"
                        />
                        <h3 class="text-base font-bold text-white">
                            {{
                                t('scout.all_movie_franchises_are_100_complete')
                            }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{ t('scout.all_parts_of_your_movie_sagas_are') }}
                        </p>
                    </div>
                </div>

                <!-- SECTION 3: FLAT EPISODES VIEW -->
                <div v-if="activeTab === 'episodes'" class="space-y-4">
                    <h2
                        class="flex items-center gap-2 text-xl font-black tracking-tight text-white"
                    >
                        <Clock class="text-warning-400 h-5 w-5" />
                        <span>{{ t('scout.all_missing_episodes') }}</span>
                    </h2>

                    <div
                        v-if="flatEpisodes.length > 0"
                        class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <div
                            v-for="ep in paginatedEpisodes"
                            :key="ep.id"
                            class="glass-panel hover:border-accent-500/30 flex items-center justify-between gap-4 rounded-2xl border border-white/5 bg-slate-900/40 p-4 transition"
                        >
                            <div class="flex min-w-0 items-center gap-3.5">
                                <img
                                    v-if="ep.series_poster || ep.still_path"
                                    :src="ep.series_poster || ep.still_path"
                                    :alt="ep.series_title"
                                    class="h-16 w-11 shrink-0 rounded-xl border border-white/10 object-cover shadow-md"
                                    loading="lazy"
                                    @error="
                                        (e: Event) =>
                                            ((
                                                e.target as HTMLElement
                                            ).style.display = 'none')
                                    "
                                />
                                <div
                                    v-else
                                    class="flex h-16 w-11 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                >
                                    <Tv class="h-5 w-5" />
                                </div>
                                <div class="min-w-0 space-y-1">
                                    <span
                                        class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-md border px-2 py-0.5 text-[10px] font-black"
                                    >
                                        {{ ep.episode_code }}
                                    </span>
                                    <h4
                                        class="truncate text-sm font-bold text-white"
                                    >
                                        {{ ep.series_title }}
                                    </h4>
                                    <p
                                        class="text-muted-foreground truncate text-xs"
                                    >
                                        {{
                                            isRTL && ep.episode_title_ar
                                                ? ep.episode_title_ar
                                                : ep.episode_title
                                        }}
                                    </p>
                                    <span
                                        class="block text-[11px] text-slate-500"
                                    >
                                        {{ t('scout.aired_2') }}
                                        {{ ep.air_date }}
                                    </span>
                                </div>
                            </div>

                            <button
                                @click="
                                    openTorrentModal({ ...ep, type: 'episode' })
                                "
                                class="bg-warning-500 shadow-warning-500/20 hover:bg-warning-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                            >
                                <Compass class="h-3.5 w-3.5" />
                                <span>{{ t('scout.torrents') }}</span>
                            </button>
                        </div>
                    </div>

                    <ClientPagination
                        v-if="flatEpisodes.length > 0"
                        :current-page="episodesPage"
                        :total-items="flatEpisodes.length"
                        :per-page="18"
                        :scroll-to-top="true"
                        @update:current-page="episodesPage = $event"
                    />
                </div>

                <!-- SECTION 4: FLAT MOVIES VIEW -->
                <div v-if="activeTab === 'movies'" class="space-y-4">
                    <h2
                        class="flex items-center gap-2 text-xl font-black tracking-tight text-white"
                    >
                        <Award class="h-5 w-5 text-purple-400" />
                        <span>{{
                            t('scout.all_missing_franchise_movies')
                        }}</span>
                    </h2>

                    <div
                        v-if="flatMovies.length > 0"
                        class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <div
                            v-for="m in paginatedMovies"
                            :key="m.id"
                            class="glass-panel flex items-center justify-between gap-4 rounded-2xl border border-white/5 bg-slate-900/40 p-4 transition hover:border-purple-500/30"
                        >
                            <div class="flex min-w-0 items-center gap-3.5">
                                <img
                                    v-if="m.poster_path || m.collection_poster"
                                    :src="m.poster_path || m.collection_poster"
                                    :alt="m.movie_title"
                                    class="h-16 w-11 shrink-0 rounded-xl border border-white/10 object-cover shadow-md"
                                    loading="lazy"
                                    @error="
                                        (e: Event) =>
                                            ((
                                                e.target as HTMLElement
                                            ).style.display = 'none')
                                    "
                                />
                                <div
                                    v-else
                                    class="flex h-16 w-11 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                >
                                    <Film class="h-5 w-5" />
                                </div>
                                <div class="min-w-0 space-y-1">
                                    <span
                                        class="inline-block max-w-[200px] truncate rounded-md border border-purple-500/30 bg-purple-500/20 px-2 py-0.5 text-[10px] font-black text-purple-300"
                                    >
                                        {{ m.collection_name }}
                                    </span>
                                    <h4
                                        class="truncate text-sm font-bold text-white"
                                    >
                                        {{ m.movie_title }}
                                    </h4>
                                    <span
                                        class="text-muted-foreground block text-[11px]"
                                    >
                                        {{ m.release_year }}
                                    </span>
                                </div>
                            </div>

                            <button
                                @click="
                                    openTorrentModal({
                                        ...m,
                                        type: 'collection_movie',
                                    })
                                "
                                class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                            >
                                <Compass class="h-3.5 w-3.5" />
                                <span>{{ t('scout.torrents') }}</span>
                            </button>
                        </div>
                    </div>

                    <ClientPagination
                        v-if="flatMovies.length > 0"
                        :current-page="moviesPage"
                        :total-items="flatMovies.length"
                        :per-page="18"
                        :scroll-to-top="true"
                        @update:current-page="moviesPage = $event"
                    />
                </div>

                <!-- SECTION 5 & 6: QUALITY UPGRADES WORKSPACE (FORENSIC ALERTS FIRST, THEN LOW-RES) -->
                <div
                    v-if="
                        activeTab === 'all_upgrades' ||
                        activeTab === 'poor_quality'
                    "
                    class="space-y-6"
                >
                    <!-- Forensic CAM / HC Header Card -->
                    <div
                        class="glass-panel border-danger-500/30 from-danger-950/40 space-y-4 rounded-3xl border bg-gradient-to-r via-slate-900/60 to-slate-900/80 p-6"
                    >
                        <div
                            class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center"
                        >
                            <div class="flex items-start gap-4">
                                <div
                                    class="border-danger-500/30 bg-danger-500/20 text-danger-400 shrink-0 rounded-2xl border p-3.5"
                                >
                                    <ShieldAlert class="h-6 w-6" />
                                </div>
                                <div class="space-y-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <h2
                                            class="text-xl font-black tracking-tight text-white"
                                        >
                                            {{
                                                t(
                                                    'scout.forensic_alerts_cam_hardcoded_subs_hc',
                                                )
                                            }}
                                        </h2>
                                        <span
                                            class="border-danger-500/30 bg-danger-500/20 text-danger-300 rounded-full border px-2.5 py-0.5 text-xs font-black"
                                        >
                                            {{
                                                filteredPoorQualityItems.length
                                            }}
                                            {{ t('scout.flagged_releases') }}
                                        </span>
                                    </div>
                                    <p
                                        class="max-w-3xl text-xs leading-relaxed text-slate-300"
                                    >
                                        {{
                                            t(
                                                'scout.multi_layer_forensic_engine_detecting',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>

                            <button
                                @click="fetchUpgrades(true)"
                                :disabled="upgradesLoading"
                                class="border-danger-500/40 bg-danger-500/20 text-danger-300 hover:bg-danger-500/30 flex shrink-0 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold disabled:opacity-50"
                            >
                                <RefreshCw
                                    class="h-3.5 w-3.5"
                                    :class="{ 'animate-spin': upgradesLoading }"
                                />
                                <span>{{ t('scout.re_run_forensics') }}</span>
                            </button>
                        </div>

                        <!-- Filter Sub-bar -->
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-3"
                        >
                            <!-- Issue Category Filter -->
                            <div
                                class="flex flex-wrap items-center gap-1 rounded-xl border border-white/10 bg-black/40 p-1"
                            >
                                <button
                                    @click="poorQualityCategory = 'all'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityCategory === 'all'
                                            ? 'bg-danger-500 font-black text-white shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    {{ t('scout.all_issues') }} ({{
                                        poorQualityData.total_count || 0
                                    }})
                                </button>
                                <button
                                    @click="
                                        poorQualityCategory = 'hardcoded_subs'
                                    "
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityCategory === 'hardcoded_subs'
                                            ? 'bg-danger-500 font-black text-white shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Subtitles
                                        class="me-1 inline h-3.5 w-3.5"
                                    />
                                    {{ t('scout.hardcoded_subs_hc') }}
                                    ({{
                                        poorQualityData.by_category
                                            ?.hardcoded_subs || 0
                                    }})
                                </button>
                                <button
                                    @click="
                                        poorQualityCategory = 'cam_recorded'
                                    "
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityCategory === 'cam_recorded'
                                            ? 'bg-danger-500 font-black text-white shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    🎥
                                    {{ t('scout.cam_recordings') }}
                                    ({{
                                        poorQualityData.by_category
                                            ?.cam_recorded || 0
                                    }})
                                </button>
                                <button
                                    @click="
                                        poorQualityCategory =
                                            'watermarked_or_low_audio'
                                    "
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityCategory ===
                                        'watermarked_or_low_audio'
                                            ? 'bg-danger-500 font-black text-white shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Volume2 class="me-1 inline h-3.5 w-3.5" />
                                    {{ t('scout.watermark_bitrate_mono') }}
                                    ({{
                                        poorQualityData.by_category
                                            ?.watermarked_or_low_audio || 0
                                    }})
                                </button>
                            </div>

                            <!-- Media Type Filter -->
                            <div
                                class="flex items-center gap-1 rounded-xl border border-white/10 bg-black/40 p-1"
                            >
                                <button
                                    @click="poorQualityMediaType = 'all'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityMediaType === 'all'
                                            ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    {{ t('scout.all') }}
                                </button>
                                <button
                                    @click="poorQualityMediaType = 'movie'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityMediaType === 'movie'
                                            ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    🎬 {{ t('scout.movies') }}
                                </button>
                                <button
                                    @click="poorQualityMediaType = 'episode'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        poorQualityMediaType === 'episode'
                                            ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    📺 {{ t('scout.series_2') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Forensic Items Grid -->
                    <div
                        v-if="filteredPoorQualityItems.length > 0"
                        class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <div
                            v-for="it in paginatedPoorQualityItems"
                            :key="`pq_${it.type}_${it.id}`"
                            class="glass-panel group border-danger-500/25 hover:border-danger-500/60 hover:shadow-danger-500/10 flex flex-col justify-between gap-4 rounded-3xl border bg-slate-900/60 p-5 transition hover:shadow-xl"
                        >
                            <div class="space-y-3">
                                <!-- Top Row: Issue Badges -->
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span
                                        class="flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[10px] font-black tracking-wider uppercase"
                                        :class="
                                            it.flag_category === 'cam_recorded'
                                                ? 'border-red-500/30 bg-red-500/20 text-red-300'
                                                : it.flag_category ===
                                                    'hardcoded_subs'
                                                  ? 'border-warning-500/30 bg-warning-500/20 text-warning-300'
                                                  : 'border-danger-500/30 bg-danger-500/20 text-danger-300'
                                        "
                                    >
                                        <AlertCircle class="h-3 w-3" />
                                        <span>{{
                                            isRTL && it.badge_ar
                                                ? it.badge_ar
                                                : it.badge_en
                                        }}</span>
                                    </span>

                                    <span
                                        class="rounded-md px-2 py-0.5 text-[9px] font-black uppercase"
                                        :class="
                                            it.severity === 'high'
                                                ? 'border border-red-500/30 bg-red-500/20 text-red-400'
                                                : 'border-warning-500/30 bg-warning-500/20 text-warning-400 border'
                                        "
                                    >
                                        {{ it.severity }}
                                        {{ t('scout.priority') }}
                                    </span>
                                </div>

                                <!-- Media Info Row -->
                                <div class="flex items-start gap-3.5">
                                    <div class="relative shrink-0">
                                        <img
                                            v-if="it.poster_path"
                                            :src="it.poster_path"
                                            :alt="it.title"
                                            class="h-20 w-14 rounded-xl border border-white/10 object-cover shadow-md"
                                            loading="lazy"
                                            @error="
                                                (e: Event) =>
                                                    ((
                                                        e.target as HTMLElement
                                                    ).style.display = 'none')
                                            "
                                        />
                                        <div
                                            v-else
                                            class="flex h-20 w-14 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                        >
                                            <Film
                                                v-if="it.type === 'movie'"
                                                class="h-6 w-6"
                                            />
                                            <Tv v-else class="h-6 w-6" />
                                        </div>
                                        <span
                                            v-if="it.current_resolution"
                                            class="py-0.2 bg-danger-600 absolute -end-1.5 -bottom-1.5 rounded border border-white/10 px-1.5 text-[9px] font-black text-white shadow"
                                        >
                                            {{ it.current_resolution }}
                                        </span>
                                    </div>

                                    <div class="min-w-0 flex-1 space-y-1">
                                        <h4
                                            class="truncate text-sm font-black text-white"
                                            :title="it.title"
                                        >
                                            {{ it.title }}
                                        </h4>
                                        <p
                                            v-if="
                                                it.series_title &&
                                                it.type === 'episode'
                                            "
                                            class="truncate text-xs font-semibold text-purple-300"
                                        >
                                            {{ it.series_title }}
                                        </p>
                                        <div
                                            class="text-muted-foreground flex flex-wrap items-center gap-1.5 text-[11px]"
                                        >
                                            <span v-if="it.release_year">{{
                                                it.release_year
                                            }}</span>
                                            <span v-if="it.release_year"
                                                >•</span
                                            >
                                            <span
                                                class="text-danger-300 font-semibold"
                                                >{{
                                                    it.current_resolution
                                                }}</span
                                            >
                                            <span v-if="it.file_size_human"
                                                >•</span
                                            >
                                            <span v-if="it.file_size_human">{{
                                                it.file_size_human
                                            }}</span>
                                            <span
                                                v-if="
                                                    it.video_codec &&
                                                    it.video_codec !== 'Unknown'
                                                "
                                                class="py-0.2 rounded border border-white/10 bg-white/5 px-1.5 font-mono text-[10px] text-slate-300"
                                            >
                                                {{ it.video_codec }}
                                            </span>
                                        </div>
                                        <p
                                            v-if="it.file_path"
                                            class="truncate font-mono text-[10px] text-slate-500"
                                            :title="it.file_path"
                                        >
                                            {{ it.file_path }}
                                        </p>
                                    </div>
                                </div>

                                <!-- Forensic Evidence Box -->
                                <div
                                    class="space-y-1 rounded-xl border border-white/10 bg-black/50 p-2.5 font-mono text-[11px]"
                                >
                                    <div
                                        class="text-muted-foreground flex items-center gap-1 text-[10px] font-bold tracking-wider uppercase"
                                    >
                                        <Eye class="text-danger-400 h-3 w-3" />
                                        <span>{{
                                            t('scout.forensic_evidence')
                                        }}</span>
                                    </div>
                                    <p
                                        class="text-xs leading-snug break-words text-slate-200"
                                    >
                                        {{ it.evidence }}
                                    </p>
                                </div>
                            </div>

                            <!-- Action Button -->
                            <button
                                @click="
                                    openUpgradeTorrentModal(it, 'poor_quality')
                                "
                                class="from-danger-500 shadow-danger-500/20 hover:from-danger-400 mt-1 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r to-red-600 py-2.5 text-xs font-black text-white shadow-lg transition hover:to-red-500 active:scale-95"
                                :title="
                                    t(
                                        'scout.find_clean_1080p_4k_web_dl_or_bluray',
                                    )
                                "
                            >
                                <ShieldCheck class="h-4 w-4 text-white" />
                                <span>{{
                                    t('scout.find_clean_replacement')
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <ClientPagination
                        v-if="filteredPoorQualityItems.length > 0"
                        :current-page="poorQualityPage"
                        :total-items="filteredPoorQualityItems.length"
                        :per-page="18"
                        :scroll-to-top="true"
                        @update:current-page="poorQualityPage = $event"
                    />

                    <!-- Empty State (Only in dedicated poor_quality tab or when all_upgrades has nothing) -->
                    <div
                        v-else-if="activeTab === 'poor_quality'"
                        class="glass-panel border-success-500/20 bg-success-950/10 space-y-3 rounded-3xl border px-4 py-16 text-center"
                    >
                        <ShieldCheck
                            class="text-success-400 mx-auto h-12 w-12"
                        />
                        <h3 class="text-lg font-black text-white">
                            {{
                                t('scout.pristine_library_no_cam_or_hardcoded')
                            }}
                        </h3>
                        <p
                            class="text-muted-foreground mx-auto max-w-md text-xs"
                        >
                            {{ t('scout.all_audited_files_in_your_organized') }}
                        </p>
                    </div>
                </div>

                <!-- LOW RESOLUTION (<720p) UPGRADES -->
                <div
                    v-if="
                        activeTab === 'all_upgrades' ||
                        activeTab === 'low_resolution'
                    "
                    class="space-y-6"
                >
                    <!-- Header Card -->
                    <div
                        class="glass-panel border-warning-500/30 from-warning-950/40 space-y-4 rounded-3xl border bg-gradient-to-r via-slate-900/60 to-slate-900/80 p-6"
                    >
                        <div
                            class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center"
                        >
                            <div class="flex items-start gap-4">
                                <div
                                    class="border-warning-500/30 bg-warning-500/20 text-warning-400 shrink-0 rounded-2xl border p-3.5"
                                >
                                    <ArrowDownUp class="h-6 w-6" />
                                </div>
                                <div class="space-y-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <h2
                                            class="text-xl font-black tracking-tight text-white"
                                        >
                                            {{
                                                t(
                                                    'scout.low_resolution_upgrades_720p',
                                                )
                                            }}
                                        </h2>
                                        <span
                                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-full border px-2.5 py-0.5 text-xs font-black"
                                        >
                                            {{
                                                filteredLowResMovies.length +
                                                filteredLowResEpisodes.length
                                            }}
                                            {{ t('scout.items_flagged') }}
                                        </span>
                                    </div>
                                    <p
                                        class="max-w-3xl text-xs leading-relaxed text-slate-300"
                                    >
                                        {{
                                            t(
                                                'scout.strictly_audits_media_below_720p_480p_sd',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>

                            <button
                                @click="fetchUpgrades(true)"
                                :disabled="upgradesLoading"
                                class="border-warning-500/40 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 flex shrink-0 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold disabled:opacity-50"
                            >
                                <RefreshCw
                                    class="h-3.5 w-3.5"
                                    :class="{ 'animate-spin': upgradesLoading }"
                                />
                                <span>{{ t('scout.re_scan_resolution') }}</span>
                            </button>
                        </div>

                        <!-- Filter Sub-bar -->
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-3"
                        >
                            <!-- Media Type Filter -->
                            <div
                                class="flex items-center gap-1 rounded-xl border border-white/10 bg-black/40 p-1"
                            >
                                <button
                                    @click="lowResMediaType = 'all'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        lowResMediaType === 'all'
                                            ? 'bg-warning-500 font-black text-slate-950 shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    {{ t('scout.all_media') }} ({{
                                        lowResData.total_count || 0
                                    }})
                                </button>
                                <button
                                    @click="lowResMediaType = 'movie'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        lowResMediaType === 'movie'
                                            ? 'bg-warning-500 font-black text-slate-950 shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    🎬 {{ t('scout.movies') }} ({{
                                        lowResData.movies?.length || 0
                                    }})
                                </button>
                                <button
                                    @click="lowResMediaType = 'episode'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                                        lowResMediaType === 'episode'
                                            ? 'bg-warning-500 font-black text-slate-950 shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    📺 {{ t('common.episodes') }} ({{
                                        lowResData.episodes?.length || 0
                                    }})
                                </button>
                            </div>

                            <!-- Resolution Filter -->
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="text-muted-foreground text-xs font-semibold"
                                    >{{ t('scout.filter_res') }}</span
                                >
                                <button
                                    v-for="r in [
                                        'all',
                                        '480p',
                                        '576p',
                                        '360p',
                                        'SD',
                                        'Unknown',
                                    ]"
                                    :key="r"
                                    @click="lowResResolution = r"
                                    :class="[
                                        'cursor-pointer rounded-lg border px-2.5 py-1 text-xs font-bold transition',
                                        lowResResolution === r
                                            ? 'border-warning-400 bg-warning-500/30 text-warning-300'
                                            : 'text-muted-foreground border-white/10 bg-white/5 hover:text-white',
                                    ]"
                                >
                                    {{
                                        r === 'all'
                                            ? t('scout.all_sub_720p')
                                            : r
                                    }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Movies Grid -->
                    <div
                        v-if="
                            (lowResMediaType === 'all' ||
                                lowResMediaType === 'movie') &&
                            filteredLowResMovies.length > 0
                        "
                        class="space-y-3"
                    >
                        <h3
                            class="text-warning-400 flex items-center gap-2 text-sm font-black tracking-wider uppercase"
                        >
                            <Film class="h-4 w-4" />
                            <span>{{
                                t('scout.library_movies_below_720p')
                            }}</span>
                            <span
                                class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-full border px-2 py-0.5 text-[10px]"
                                >{{ filteredLowResMovies.length }}</span
                            >
                        </h3>

                        <div
                            class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                        >
                            <div
                                v-for="m in paginatedLowResMovies"
                                :key="`lrm_${m.id}`"
                                class="glass-panel group border-warning-500/20 hover:border-warning-500/50 hover:shadow-warning-500/5 flex items-center justify-between gap-4 rounded-2xl border bg-slate-900/50 p-4 transition hover:shadow-lg"
                            >
                                <div
                                    class="flex min-w-0 flex-1 items-center gap-3.5"
                                >
                                    <div class="relative shrink-0">
                                        <img
                                            v-if="m.poster_path"
                                            :src="m.poster_path"
                                            :alt="m.title"
                                            class="h-18 w-12 rounded-xl border border-white/10 object-cover shadow-md"
                                            loading="lazy"
                                            @error="
                                                (e: Event) =>
                                                    ((
                                                        e.target as HTMLElement
                                                    ).style.display = 'none')
                                            "
                                        />
                                        <div
                                            v-else
                                            class="flex h-18 w-12 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                        >
                                            <Film class="h-6 w-6" />
                                        </div>
                                        <span
                                            class="py-0.2 bg-warning-500 absolute -end-1.5 -bottom-1.5 rounded px-1.5 text-[9px] font-black text-slate-950 shadow"
                                        >
                                            {{ m.current_resolution }}
                                        </span>
                                    </div>

                                    <div class="min-w-0 flex-1 space-y-1">
                                        <h4
                                            class="truncate text-sm font-bold text-white"
                                            :title="m.title"
                                        >
                                            {{
                                                isRTL && m.title_ar
                                                    ? m.title_ar
                                                    : m.title
                                            }}
                                        </h4>
                                        <div
                                            class="text-muted-foreground flex flex-wrap items-center gap-2 text-xs"
                                        >
                                            <span v-if="m.release_year">{{
                                                m.release_year
                                            }}</span>
                                            <span v-if="m.release_year">•</span>
                                            <span
                                                class="text-warning-300 font-semibold"
                                                >{{ m.file_size_human }}</span
                                            >
                                            <span
                                                v-if="
                                                    m.video_codec &&
                                                    m.video_codec !== 'Unknown'
                                                "
                                                >•</span
                                            >
                                            <span
                                                v-if="
                                                    m.video_codec &&
                                                    m.video_codec !== 'Unknown'
                                                "
                                                class="font-mono text-[10px]"
                                                >{{ m.video_codec }}</span
                                            >
                                        </div>
                                        <p
                                            v-if="m.file_path"
                                            class="truncate font-mono text-[10px] text-slate-500"
                                            :title="m.file_path"
                                        >
                                            {{ m.file_path }}
                                        </p>
                                        <div
                                            class="flex items-center gap-1.5 pt-0.5"
                                        >
                                            <span
                                                class="border-accent-500/30 bg-accent-500/15 text-accent-300 rounded border px-1.5 py-0.5 text-[10px] font-bold"
                                            >
                                                {{
                                                    t(
                                                        'scout.target_1080p_bluray',
                                                    )
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <button
                                    @click="
                                        openUpgradeTorrentModal(
                                            m,
                                            'low_resolution',
                                        )
                                    "
                                    class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3.5 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                                    :title="
                                        t(
                                            'scout.search_1080p_4k_upgrade_torrents',
                                        )
                                    "
                                >
                                    <Compass class="h-3.5 w-3.5" />
                                    <span>{{ t('scout.upgrade') }}</span>
                                </button>
                            </div>
                        </div>

                        <ClientPagination
                            :current-page="lowResMoviesPage"
                            :total-items="filteredLowResMovies.length"
                            :per-page="18"
                            :scroll-to-top="true"
                            @update:current-page="lowResMoviesPage = $event"
                        />
                    </div>

                    <!-- Episodes Section (Grouped by Series vs Individual Paginated) -->
                    <div
                        v-if="
                            (lowResMediaType === 'all' ||
                                lowResMediaType === 'episode') &&
                            filteredLowResEpisodes.length > 0
                        "
                        class="space-y-4"
                    >
                        <div
                            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                        >
                            <h3
                                class="text-warning-400 flex items-center gap-2 text-sm font-black tracking-wider uppercase"
                            >
                                <Tv class="h-4 w-4" />
                                <span>{{
                                    t('scout.tv_episodes_below_720p')
                                }}</span>
                                <span
                                    class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-full border px-2 py-0.5 text-[10px]"
                                    >{{ filteredLowResEpisodes.length }}</span
                                >
                            </h3>

                            <!-- Grouped vs Individual View Toggle -->
                            <div
                                class="flex items-center gap-1 self-start rounded-xl border border-white/10 bg-black/40 p-1 sm:self-auto"
                            >
                                <button
                                    @click="lowResEpisodeView = 'grouped'"
                                    :class="[
                                        'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-bold transition',
                                        lowResEpisodeView === 'grouped'
                                            ? 'bg-warning-500 font-black text-slate-950 shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Layers class="h-3.5 w-3.5" />
                                    <span
                                        >{{ t('scout.grouped_by_series') }} ({{
                                            filteredLowResSeriesGroups.length
                                        }})</span
                                    >
                                </button>
                                <button
                                    @click="lowResEpisodeView = 'individual'"
                                    :class="[
                                        'flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-bold transition',
                                        lowResEpisodeView === 'individual'
                                            ? 'bg-warning-500 font-black text-slate-950 shadow'
                                            : 'text-muted-foreground hover:text-white',
                                    ]"
                                >
                                    <Tv class="h-3.5 w-3.5" />
                                    <span>{{
                                        t('scout.individual_episodes')
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Grouped by Series Cards -->
                        <div
                            v-if="lowResEpisodeView === 'grouped'"
                            class="grid grid-cols-1 gap-4 md:grid-cols-2"
                        >
                            <div
                                v-for="group in paginatedLowResSeriesGroups"
                                :key="group.id"
                                class="glass-panel border-warning-500/25 hover:border-warning-500/50 overflow-hidden rounded-3xl border bg-slate-900/60 transition"
                            >
                                <div
                                    class="flex items-center justify-between gap-4 p-4"
                                >
                                    <div
                                        class="flex min-w-0 flex-1 items-center gap-3.5"
                                    >
                                        <div class="relative shrink-0">
                                            <img
                                                v-if="group.poster_path"
                                                :src="group.poster_path"
                                                :alt="group.series_title"
                                                class="h-18 w-12 rounded-xl border border-white/10 object-cover shadow-md"
                                                loading="lazy"
                                                @error="
                                                    (e: Event) =>
                                                        ((
                                                            e.target as HTMLElement
                                                        ).style.display =
                                                            'none')
                                                "
                                            />
                                            <div
                                                v-else
                                                class="flex h-18 w-12 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                            >
                                                <Tv class="h-6 w-6" />
                                            </div>
                                            <span
                                                class="py-0.2 bg-warning-500 absolute -end-1.5 -bottom-1.5 rounded px-1.5 text-[9px] font-black text-slate-950 shadow"
                                            >
                                                {{ group.worst_resolution }}
                                            </span>
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-1">
                                            <h4
                                                class="truncate text-sm font-black text-white"
                                                :title="group.series_title"
                                            >
                                                {{ group.series_title }}
                                            </h4>
                                            <div
                                                class="text-muted-foreground flex flex-wrap items-center gap-2 text-xs"
                                            >
                                                <span
                                                    class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-md border px-2 py-0.5 text-[10px] font-black"
                                                >
                                                    {{ group.episode_count }}
                                                    {{ t('scout.episodes') }}
                                                </span>
                                                <span>•</span>
                                                <span
                                                    class="font-semibold text-slate-300"
                                                    >{{
                                                        formatBytesShort(
                                                            group.total_size,
                                                        )
                                                    }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        class="flex shrink-0 items-center gap-2"
                                    >
                                        <button
                                            @click="
                                                openSeriesUpgradeTorrentModal(
                                                    group,
                                                )
                                            "
                                            class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                                            :title="
                                                t(
                                                    'scout.search_1080p_4k_season_pack',
                                                )
                                            "
                                        >
                                            <Compass class="h-3.5 w-3.5" />
                                            <span>{{
                                                t('scout.upgrade_pack')
                                            }}</span>
                                        </button>

                                        <button
                                            @click="
                                                toggleLowResSeries(group.id)
                                            "
                                            class="cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition hover:bg-white/10"
                                            :title="t('scout.toggle_episodes')"
                                        >
                                            <ChevronUp
                                                v-if="
                                                    expandedLowResSeries[
                                                        group.id
                                                    ]
                                                "
                                                class="h-4 w-4"
                                            />
                                            <ChevronDown
                                                v-else
                                                class="h-4 w-4"
                                            />
                                        </button>
                                    </div>
                                </div>

                                <!-- Expandable Episodes List -->
                                <div
                                    v-if="expandedLowResSeries[group.id]"
                                    class="max-h-72 divide-y divide-white/5 overflow-y-auto border-t border-white/10 bg-black/30"
                                >
                                    <div
                                        v-for="ep in group.episodes"
                                        :key="ep.id"
                                        class="flex items-center justify-between gap-3 px-4 py-2.5 transition-colors hover:bg-white/5"
                                    >
                                        <div
                                            class="flex min-w-0 flex-1 items-center gap-2.5"
                                        >
                                            <span
                                                class="shrink-0 rounded border border-purple-500/30 bg-purple-500/20 px-1.5 py-0.5 text-[10px] font-black text-purple-300"
                                            >
                                                {{ ep.episode_code }}
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-xs font-semibold text-slate-200"
                                                    :title="ep.episode_title"
                                                >
                                                    {{ ep.episode_title }}
                                                </p>
                                                <p
                                                    class="text-muted-foreground truncate font-mono text-[10px]"
                                                    :title="ep.file_path"
                                                >
                                                    {{ ep.current_resolution }}
                                                    • {{ ep.file_size_human }}
                                                    <span
                                                        v-if="
                                                            ep.video_codec &&
                                                            ep.video_codec !==
                                                                'Unknown'
                                                        "
                                                        >•
                                                        {{
                                                            ep.video_codec
                                                        }}</span
                                                    >
                                                </p>
                                            </div>
                                        </div>

                                        <button
                                            @click="
                                                openUpgradeTorrentModal(
                                                    ep,
                                                    'low_resolution',
                                                )
                                            "
                                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 hover:bg-warning-500/30 shrink-0 cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-black transition"
                                        >
                                            {{ t('scout.upgrade_2') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <ClientPagination
                                :current-page="lowResSeriesPage"
                                :total-items="filteredLowResSeriesGroups.length"
                                :per-page="10"
                                :scroll-to-top="true"
                                @update:current-page="lowResSeriesPage = $event"
                            />
                        </div>

                        <!-- Individual Episodes Grid (Paginated) -->
                        <div v-else class="space-y-4">
                            <div
                                class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                            >
                                <div
                                    v-for="ep in visibleLowResEpisodes"
                                    :key="ep.id"
                                    class="glass-panel group border-warning-500/20 hover:border-warning-500/50 hover:shadow-warning-500/5 flex items-center justify-between gap-4 rounded-2xl border bg-slate-900/50 p-4 transition hover:shadow-lg"
                                >
                                    <div
                                        class="flex min-w-0 flex-1 items-center gap-3.5"
                                    >
                                        <div class="relative shrink-0">
                                            <img
                                                v-if="
                                                    ep.poster_path ||
                                                    ep.still_path
                                                "
                                                :src="
                                                    ep.still_path ||
                                                    ep.poster_path
                                                "
                                                :alt="ep.title"
                                                class="h-18 w-12 rounded-xl border border-white/10 object-cover shadow-md"
                                                loading="lazy"
                                                @error="
                                                    (e: Event) =>
                                                        ((
                                                            e.target as HTMLElement
                                                        ).style.display =
                                                            'none')
                                                "
                                            />
                                            <div
                                                v-else
                                                class="flex h-18 w-12 items-center justify-center rounded-xl border border-white/10 bg-slate-950 text-slate-600"
                                            >
                                                <Tv class="h-6 w-6" />
                                            </div>
                                            <span
                                                class="py-0.2 bg-warning-500 absolute -end-1.5 -bottom-1.5 rounded px-1.5 text-[9px] font-black text-slate-950 shadow"
                                            >
                                                {{ ep.current_resolution }}
                                            </span>
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-1">
                                            <div
                                                class="flex items-center gap-1.5"
                                            >
                                                <span
                                                    class="py-0.2 shrink-0 rounded border border-purple-500/30 bg-purple-500/20 px-1.5 text-[10px] font-black text-purple-300"
                                                >
                                                    {{ ep.episode_code }}
                                                </span>
                                                <span
                                                    class="truncate text-xs font-bold text-white"
                                                    :title="ep.series_title"
                                                >
                                                    {{ ep.series_title }}
                                                </span>
                                            </div>
                                            <h4
                                                class="truncate text-xs text-slate-300"
                                                :title="ep.episode_title"
                                            >
                                                {{ ep.episode_title }}
                                            </h4>
                                            <div
                                                class="text-muted-foreground flex items-center gap-2 text-xs"
                                            >
                                                <span
                                                    class="text-warning-300 font-semibold"
                                                    >{{
                                                        ep.file_size_human
                                                    }}</span
                                                >
                                                <span
                                                    v-if="
                                                        ep.video_codec &&
                                                        ep.video_codec !==
                                                            'Unknown'
                                                    "
                                                    >•</span
                                                >
                                                <span
                                                    v-if="
                                                        ep.video_codec &&
                                                        ep.video_codec !==
                                                            'Unknown'
                                                    "
                                                    class="font-mono text-[10px]"
                                                    >{{ ep.video_codec }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>

                                    <button
                                        @click="
                                            openUpgradeTorrentModal(
                                                ep,
                                                'low_resolution',
                                            )
                                        "
                                        class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3.5 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                                        :title="
                                            t(
                                                'scout.search_1080p_upgrade_episode',
                                            )
                                        "
                                    >
                                        <Compass class="h-3.5 w-3.5" />
                                        <span>{{ t('scout.upgrade_2') }}</span>
                                    </button>
                                </div>
                            </div>

                            <ClientPagination
                                :current-page="lowResEpisodesPage"
                                :total-items="filteredLowResEpisodes.length"
                                :per-page="18"
                                :scroll-to-top="true"
                                @update:current-page="
                                    lowResEpisodesPage = $event
                                "
                            />
                        </div>
                    </div>

                    <!-- Empty State for Low Resolution -->
                    <div
                        v-if="
                            filteredLowResMovies.length === 0 &&
                            filteredLowResEpisodes.length === 0 &&
                            (activeTab === 'low_resolution' ||
                                filteredPoorQualityItems.length === 0)
                        "
                        class="glass-panel border-success-500/20 bg-success-950/10 space-y-3 rounded-3xl border px-4 py-16 text-center"
                    >
                        <CheckCircle2
                            class="text-success-400 mx-auto h-12 w-12"
                        />
                        <h3 class="text-lg font-black text-white">
                            {{
                                activeTab === 'all_upgrades'
                                    ? t(
                                          'scout.library_audit_clean_no_upgrades_needed',
                                      )
                                    : t(
                                          'scout.all_media_meets_hd_quality_standard',
                                      )
                            }}
                        </h3>
                        <p
                            class="text-muted-foreground mx-auto max-w-md text-xs"
                        >
                            {{
                                t(
                                    'scout.every_movie_and_episode_in_your_library',
                                )
                            }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Series Seasons Inspector Modal (For Discover) -->
        <div
            v-if="isSeriesInspectorOpen"
            class="animate-fade-in fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4 backdrop-blur-md"
            :dir="isRTL ? 'rtl' : 'ltr'"
        >
            <div
                class="glass-panel border-accent-500/20 relative flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-3xl border bg-slate-900/95 shadow-2xl"
            >
                <!-- Inspector Header -->
                <div
                    class="flex items-start justify-between gap-4 border-b border-white/10 p-6"
                >
                    <div class="flex items-center gap-3">
                        <img
                            v-if="inspectingSeries?.poster_path"
                            :src="inspectingSeries.poster_path"
                            :alt="inspectingSeries.title"
                            class="h-20 w-14 rounded-xl border border-white/10 object-cover shadow"
                        />
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="border-accent-500/30 bg-accent-500/20 text-accent-300 rounded-md border px-2 py-0.5 text-[10px] font-black"
                                >
                                    {{ t('scout.series_seasons') }}
                                </span>
                                <span class="text-muted-foreground text-xs">{{
                                    inspectingSeries?.year
                                }}</span>
                            </div>
                            <h3 class="mt-1 text-lg font-black text-white">
                                {{ inspectingSeries?.title }}
                            </h3>
                        </div>
                    </div>

                    <button
                        @click="isSeriesInspectorOpen = false"
                        class="text-muted-foreground rounded-xl p-2 hover:bg-white/10 hover:text-white"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Inspector Seasons List -->
                <div class="flex-1 space-y-3 overflow-y-auto p-6">
                    <!-- Season Row Skeletons (4 items) -->
                    <div v-if="inspectingLoading" class="space-y-3">
                        <div
                            v-for="s in 4"
                            :key="s"
                            class="flex animate-pulse items-center justify-between gap-4 rounded-2xl border border-white/5 bg-slate-950/40 p-4"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="h-10 w-10 rounded-xl bg-white/10"
                                ></div>
                                <div class="space-y-2">
                                    <div
                                        class="h-3.5 w-32 rounded bg-white/10"
                                    ></div>
                                    <div
                                        class="h-2.5 w-20 rounded bg-white/5"
                                    ></div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <div
                                    class="h-7 w-20 rounded-xl bg-white/10"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        v-for="s in inspectingSeasons"
                        :key="s.season_number"
                        class="glass-panel hover:border-accent-500/30 flex items-center justify-between gap-4 rounded-2xl border border-white/5 bg-slate-950/40 p-4"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex h-10 w-10 items-center justify-center rounded-xl border border-purple-500/30 bg-purple-500/20 text-sm font-black text-purple-300"
                            >
                                S{{ s.season_number }}
                            </span>
                            <div>
                                <h4 class="text-xs font-black text-white">
                                    {{ s.name }}
                                </h4>
                                <div
                                    class="text-muted-foreground mt-0.5 flex items-center gap-2 text-[11px]"
                                >
                                    <span
                                        >{{ s.episode_count }}
                                        {{ t('scout.episodes_2') }}</span
                                    >
                                    <span>•</span>
                                    <span>{{ s.air_date }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                v-if="s.in_library"
                                class="border-success-500/20 bg-success-500/10 text-success-400 flex items-center gap-1 rounded-xl border px-2.5 py-1 text-[10px] font-black"
                            >
                                <CheckCircle2 class="h-3 w-3" />
                                <span>{{ t('scout.owned') }}</span>
                            </span>
                            <button
                                @click="
                                    inspectingSeries &&
                                    openDiscoverTorrentModal(
                                        inspectingSeries,
                                        s.season_number,
                                    )
                                "
                                class="bg-accent-500 hover:bg-accent-400 flex cursor-pointer items-center gap-1 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-950 shadow-md"
                            >
                                <Compass class="h-3.5 w-3.5" />
                                <span>{{ t('scout.find_torrents') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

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
