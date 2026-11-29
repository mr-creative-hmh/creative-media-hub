import { onUnmounted, ref, watch } from 'vue';
import type {
    DiscoverMediaType,
    DiscoverStyle,
    ScoutItem,
} from '@/components/scout/types';
import { api } from '@/lib/http';
import {
    search as discoverSearch,
    seriesDetails as discoverSeriesDetails,
} from '@/routes/api/scout/discover';

/**
 * Media Scout "Discover" state: the TMDB live search (debounced), its filters and the
 * series-seasons inspector. Owned by the page so it survives switching tabs.
 */
export function useScoutDiscover(
    initialTrending: () => ScoutItem[] | undefined,
) {
    const discoverQuery = ref('');
    const discoverType = ref<DiscoverMediaType>('all');
    const discoverStyle = ref<DiscoverStyle>('all');
    const discoverResults = ref<ScoutItem[]>(initialTrending() || []);
    const discoverLoading = ref(false);

    const inspectingSeries = ref<ScoutItem | null>(null);
    const inspectingSeasons = ref<ScoutItem[]>([]);
    const isSeriesInspectorOpen = ref(false);
    const inspectingLoading = ref(false);

    let discoverTimeout: ReturnType<typeof setTimeout> | undefined;

    /** Trending results arrive as a deferred Inertia prop. */
    watch(
        initialTrending,
        (val) => {
            if (val) discoverResults.value = val;
        },
        { immediate: true },
    );

    const searchDiscover = async () => {
        discoverLoading.value = true;
        try {
            const data = await api.get<{ results?: ScoutItem[] }>(
                discoverSearch(),
                {
                    query: {
                        query: discoverQuery.value,
                        type: discoverType.value,
                    },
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

    watch([discoverQuery, discoverType], () => {
        clearTimeout(discoverTimeout);
        discoverTimeout = setTimeout(() => {
            void searchDiscover();
        }, 350);
    });

    onUnmounted(() => {
        clearTimeout(discoverTimeout);
    });

    return {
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
    };
}
