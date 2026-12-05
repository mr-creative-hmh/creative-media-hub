import { computed, ref, watch } from 'vue';
import type { Ref } from 'vue';
import type {
    LowResData,
    LowResSeriesGroup,
    PoorQualityData,
    ScoutItem,
    ScoutMediaTypeFilter,
    UpgradeMetrics,
    UpgradesResponse,
} from '@/components/scout/types';
import { api } from '@/lib/http';
import { formatBytes } from '@/lib/formatters';
import { upgrades as scoutUpgrades } from '@/routes/api/scout';

interface ScoutUpgradesOptions {
    searchQuery: Ref<string>;
    initialUpgradeMetrics: () => UpgradeMetrics | undefined;
    initialLowRes: () => LowResData | undefined;
    initialPoorQuality: () => PoorQualityData | undefined;
}

/**
 * Media Scout "Quality Upgrades" state: sub-720p and CAM/HC data, their filters and the
 * filtered lists. Owned by the page so filters survive switching tabs.
 */
export function useScoutUpgrades(options: ScoutUpgradesOptions) {
    const { searchQuery } = options;

    const upgradeMetrics = ref<UpgradeMetrics>(
        options.initialUpgradeMetrics() || {},
    );
    const lowResData = ref<LowResData>(
        options.initialLowRes() || { movies: [], episodes: [], total_count: 0 },
    );
    const poorQualityData = ref<PoorQualityData>(
        options.initialPoorQuality() || {
            items: [],
            total_count: 0,
            by_category: {},
        },
    );
    const upgradesLoading = ref(false);

    // Upgrade Tab Specific Filters & View State
    const lowResMediaType = ref<ScoutMediaTypeFilter>('all');
    const lowResResolution = ref<string>('all');
    const lowResEpisodeView = ref<'grouped' | 'individual'>('grouped');
    const expandedLowResSeries = ref<Record<string, boolean>>({});
    const poorQualityCategory = ref<string>('all');
    const poorQualityMediaType = ref<ScoutMediaTypeFilter>('all');

    // Reactive synchronization for deferred Inertia props
    watch(
        options.initialLowRes,
        (val) => {
            if (val) lowResData.value = val;
        },
        { immediate: true },
    );
    watch(
        options.initialPoorQuality,
        (val) => {
            if (val) poorQualityData.value = val;
        },
        { immediate: true },
    );
    watch(
        options.initialUpgradeMetrics,
        (val) => {
            if (val) upgradeMetrics.value = val;
        },
        { immediate: true },
    );

    const toggleLowResSeries = (id: string) => {
        expandedLowResSeries.value[id] = !expandedLowResSeries.value[id];
    };

    const fetchUpgrades = async (forceRefresh = false) => {
        upgradesLoading.value = true;
        try {
            const data = await api.get<UpgradesResponse>(scoutUpgrades(), {
                query: {
                    refresh: forceRefresh ? '1' : '0',
                    query: searchQuery.value,
                },
            });
            if (data.upgrade_metrics)
                upgradeMetrics.value = data.upgrade_metrics;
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
                    (e.series_title &&
                        e.series_title.toLowerCase().includes(q)) ||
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
                total_size_human: formatBytes(g.total_size_bytes),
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
                (it: ScoutItem) =>
                    it.flag_category === poorQualityCategory.value,
            );
        }
        if (poorQualityMediaType.value !== 'all') {
            list = list.filter(
                (it: ScoutItem) => it.type === poorQualityMediaType.value,
            );
        }
        return list;
    });

    return {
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
    };
}
