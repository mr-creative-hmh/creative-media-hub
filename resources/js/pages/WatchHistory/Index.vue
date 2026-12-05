<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { usePlayer } from '@/composables/usePlayer';
import PageBanner from '@/components/common/PageBanner.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import { Button } from '@/components/ui/button';
import ClientPagination from '@/components/common/ClientPagination.vue';
import FilterPills, {
    type FilterPillOption,
} from '@/components/common/FilterPills.vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import MotionList from '@/components/motion/MotionList.vue';
import CinemaSkeleton from '@/components/common/skeletons/CinemaSkeleton.vue';
import WatchHistoryCard, {
    type WatchHistoryItem,
} from '@/components/media/WatchHistoryCard.vue';
import { api } from '@/lib/http';
import {
    createDeferredAction,
    type DeferredAction,
} from '@/lib/deferredAction';
import {
    clear as clearWatchHistory,
    deleteMethod as destroyWatchHistory,
    index as watchHistoryIndex,
} from '@/routes/api/watch-history';
import {
    History,
    Clock,
    Trash2,
    X,
    Film,
    Tv,
    Layers,
    Search,
} from '@lucide/vue';

type WatchHistoryTab = 'all' | 'movie' | 'series' | 'collection';

interface WatchHistoryCounts {
    all: number;
    movies: number;
    series: number;
    collections: number;
}

interface WatchHistoryResponse {
    items?: WatchHistoryItem[];
    counts?: WatchHistoryCounts;
}

const { play } = usePlayer();

const { t } = useI18n();
const toast = useToast();

const activeTab = ref<WatchHistoryTab>('all');
const searchQuery = ref('');
const isLoading = ref(true);

const allItems = ref<WatchHistoryItem[]>([]);
const counts = ref<WatchHistoryCounts>({
    all: 0,
    movies: 0,
    series: 0,
    collections: 0,
});

// Confirmation Modal State
const isClearModalOpen = ref(false);
const clearTargetCategory = ref<'all' | 'movie' | 'series' | 'collection'>(
    'all',
);
const isClearing = ref(false);

/** How long a removed item can still be restored before the delete is sent. */
const REMOVE_UNDO_WINDOW_MS = 5000;

interface PendingRemoval {
    matches: (item: WatchHistoryItem) => boolean;
    action: DeferredAction<Promise<void>>;
    toastId?: string;
}

/** Items removed from view whose delete waits for the undo window to pass. */
const pendingRemovals = ref<Map<number, PendingRemoval>>(new Map());

/** The history list minus items waiting to be deleted. */
const visibleItems = computed(() => {
    const pending = [...pendingRemovals.value.values()];
    if (pending.length === 0) {
        return allItems.value;
    }

    return allItems.value.filter(
        (item) => !pending.some((removal) => removal.matches(item)),
    );
});

const filterPillOptions = computed<FilterPillOption[]>(() => [
    {
        value: 'all',
        label: t('watch_history.all'),
        count: counts.value.all,
    },
    {
        value: 'movie',
        label: t('watch_history.movies'),
        count: counts.value.movies,
    },
    {
        value: 'series',
        label: t('watch_history.series'),
        count: counts.value.series,
    },
    {
        value: 'collection',
        label: t('watch_history.collections'),
        count: counts.value.collections,
    },
]);

const fetchWatchHistory = async () => {
    isLoading.value = true;
    try {
        const data = await api.get<WatchHistoryResponse>(
            watchHistoryIndex({ query: { type: 'all' } }),
        );
        allItems.value = data.items || [];
        if (data.counts) {
            counts.value = data.counts;
        }
    } catch (e) {
        console.error('Failed to fetch watch history', e);
    } finally {
        isLoading.value = false;
    }
};

// Filtered list based on search and active tab
const filteredItems = computed(() => {
    let list = visibleItems.value;

    if (activeTab.value === 'movie') {
        list = list.filter(
            (i) => i.watchable_type === 'movie' || i.type === 'movie',
        );
    } else if (activeTab.value === 'series') {
        list = list.filter(
            (i) => i.watchable_type === 'episode' || i.type === 'episode',
        );
    } else if (activeTab.value === 'collection') {
        list = list.filter(
            (i) => i.category === 'collection' || !!i.collection_name,
        );
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase().trim();
        list = list.filter((i) => {
            const titleEn = (i.title || '').toLowerCase();
            const titleAr = (i.title_ar || '').toLowerCase();
            const seriesEn = (i.series_title || '').toLowerCase();
            const seriesAr = (i.series_title_ar || '').toLowerCase();
            const colName = (i.collection_name || '').toLowerCase();
            return (
                titleEn.includes(q) ||
                titleAr.includes(q) ||
                seriesEn.includes(q) ||
                seriesAr.includes(q) ||
                colName.includes(q)
            );
        });
    }

    return list;
});

// Categorized subsets for the 'All' multi-section view
const moviesList = computed(() => {
    return filteredItems.value.filter(
        (i) =>
            (i.watchable_type === 'movie' || i.type === 'movie') &&
            !i.collection_name,
    );
});

const collectionsList = computed(() => {
    return filteredItems.value.filter(
        (i) => i.category === 'collection' || !!i.collection_name,
    );
});

const seriesList = computed(() => {
    return filteredItems.value.filter(
        (i) => i.watchable_type === 'episode' || i.type === 'episode',
    );
});

const currentPage = ref(1);
const perPage = ref(12);
const moviesPage = ref(1);
const collectionsPage = ref(1);
const seriesPage = ref(1);
const sectionPerPage = 8;

watch([activeTab, searchQuery], () => {
    currentPage.value = 1;
    moviesPage.value = 1;
    collectionsPage.value = 1;
    seriesPage.value = 1;
});

watch(perPage, () => {
    currentPage.value = 1;
});

const paginatedFilteredItems = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredItems.value.slice(start, start + perPage.value);
});

const paginatedMoviesList = computed(() => {
    const start = (moviesPage.value - 1) * sectionPerPage;
    return moviesList.value.slice(start, start + sectionPerPage);
});

const paginatedCollectionsList = computed(() => {
    const start = (collectionsPage.value - 1) * sectionPerPage;
    return collectionsList.value.slice(start, start + sectionPerPage);
});

const paginatedSeriesList = computed(() => {
    const start = (seriesPage.value - 1) * sectionPerPage;
    return seriesList.value.slice(start, start + sectionPerPage);
});

// Remove individual item: hide it now, delete it once the undo window passes
const removeItem = (item: WatchHistoryItem, e?: MouseEvent) => {
    if (e) e.stopPropagation();
    const itemId = item.history_id || item.watchable_id || item.id;
    if (pendingRemovals.value.has(itemId)) return;

    const seriesId = item.series_id || item.series?.id || null;
    const watchableId = item.watchable_id || item.id;
    const isSeries =
        item.category === 'series' ||
        item.type === 'episode' ||
        item.watchable_type === 'episode';
    const watchableType =
        item.watchable_type || (isSeries ? 'episode' : 'movie');

    const matches = (i: WatchHistoryItem) => {
        const idMatches = (i.history_id || i.watchable_id || i.id) === itemId;
        const seriesMatches =
            !!seriesId && (i.series_id || i.series?.id) === seriesId;
        return idMatches || seriesMatches;
    };

    const forgetPending = () => {
        pendingRemovals.value.delete(itemId);
        updateCountsLocally();
    };

    const action = createDeferredAction({
        delayMs: REMOVE_UNDO_WINDOW_MS,
        run: async () => {
            try {
                await api.delete(destroyWatchHistory(itemId), undefined, {
                    keepalive: true,
                    query: {
                        type:
                            item.category ||
                            item.type ||
                            (isSeries ? 'series' : 'movie'),
                        watchable_id: watchableId
                            ? String(watchableId)
                            : undefined,
                        watchable_type: watchableType
                            ? String(watchableType)
                            : undefined,
                        series_id: seriesId ? String(seriesId) : undefined,
                        is_series: seriesId ? '1' : undefined,
                    },
                });
                allItems.value = allItems.value.filter((i) => !matches(i));
            } catch (err) {
                console.error('Failed to remove item', err);
                toast.error(t('watch_history.remove_failed'));
            } finally {
                forgetPending();
            }
        },
    });

    const pending: PendingRemoval = { matches, action };
    pendingRemovals.value.set(itemId, pending);
    updateCountsLocally();
    action.schedule();

    const toastId = toast.show(t('watch_history.item_removed'), 'info', {
        duration: REMOVE_UNDO_WINDOW_MS,
        action: {
            label: t('common.undo'),
            onClick: () => {
                if (action.undo()) {
                    forgetPending();
                }
                toast.dismiss(toastId);
            },
        },
    });
    pending.toastId = toastId;
};

/** Send every delete still waiting on its undo window. */
const flushPendingRemovals = (): Promise<void>[] =>
    [...pendingRemovals.value.values()]
        .map((removal) => removal.action.flush())
        .filter((result): result is Promise<void> => result !== undefined);

// Open clear confirmation modal
const openClearModal = (
    category: 'all' | 'movie' | 'series' | 'collection' = 'all',
) => {
    clearTargetCategory.value = category;
    isClearModalOpen.value = true;
};

// Execute clear all
const executeClear = async () => {
    isClearing.value = true;
    await Promise.allSettled(flushPendingRemovals());
    const cat = clearTargetCategory.value;
    const previousItems = [...allItems.value];
    const previousCounts = { ...counts.value };

    // Optimistically update
    if (cat === 'all') {
        allItems.value = [];
        counts.value = { all: 0, movies: 0, series: 0, collections: 0 };
    } else if (cat === 'movie') {
        allItems.value = allItems.value.filter(
            (i) => i.type !== 'movie' && i.watchable_type !== 'movie',
        );
    } else if (cat === 'series') {
        allItems.value = allItems.value.filter(
            (i) => i.type !== 'episode' && i.watchable_type !== 'episode',
        );
    } else if (cat === 'collection') {
        allItems.value = allItems.value.filter((i) => !i.collection_name);
    }
    updateCountsLocally();

    try {
        await api.delete(clearWatchHistory({ query: { type: cat } }));

        toast.success(t('watch_history.cleared_success'));
    } catch (err) {
        console.error('Failed to clear watch history', err);
        allItems.value = previousItems;
        counts.value = previousCounts;
        updateCountsLocally();

        toast.error(t('watch_history.clear_failed'));
    } finally {
        isClearing.value = false;
        isClearModalOpen.value = false;
    }
};

const updateCountsLocally = () => {
    const items = visibleItems.value;
    const total = items.length;
    const m = items.filter(
        (i) => i.watchable_type === 'movie' || i.type === 'movie',
    ).length;
    const s = items.filter(
        (i) => i.watchable_type === 'episode' || i.type === 'episode',
    ).length;
    const c = items.filter(
        (i) => i.category === 'collection' || !!i.collection_name,
    ).length;
    counts.value = { all: total, movies: m, series: s, collections: c };
};

const playBandersnatch = (item: WatchHistoryItem, e: MouseEvent) => {
    e.stopPropagation();
    window.dispatchEvent(
        new CustomEvent('play-bandersnatch', { detail: item }),
    );
};

const flushOnPageUnload = () => {
    flushPendingRemovals();
};

onMounted(() => {
    fetchWatchHistory();
    window.addEventListener('beforeunload', flushOnPageUnload);
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', flushOnPageUnload);
    pendingRemovals.value.forEach((removal) => {
        if (removal.toastId) {
            toast.dismiss(removal.toastId);
        }
    });
    flushPendingRemovals();
});
</script>

<template>
    <div>
        <Head :title="t('watch_history.title')" />
        <div class="space-y-8 pb-16">
            <!-- 1. Header PageBanner -->
            <PageBanner
                :icon="History"
                :title="t('watch_history.title')"
                :description="t('watch_history.subtitle')"
                :badge="String(counts.all)"
            >
                <template v-if="counts.all > 0" #actions>
                    <Button
                        variant="destructive"
                        @click="openClearModal('all')"
                    >
                        <Trash2 />
                        <span>{{ t('watch_history.clear_all') }}</span>
                    </Button>
                </template>
            </PageBanner>

            <!-- 2. Controls & Filter Bar -->
            <div
                class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
            >
                <!-- Category FilterPills -->
                <FilterPills
                    :model-value="activeTab"
                    :options="filterPillOptions"
                    @update:model-value="
                        (v) => (activeTab = v as WatchHistoryTab)
                    "
                />

                <!-- Search Filter Input -->
                <div class="relative w-full sm:w-72">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2"
                    />
                    <input
                        type="text"
                        v-model="searchQuery"
                        :placeholder="t('watch_history.search_placeholder')"
                        class="cf-field placeholder:text-muted-foreground w-full ps-10 pe-9 font-sans text-xs"
                    />
                    <Button
                        v-if="searchQuery"
                        variant="ghost"
                        size="icon-sm"
                        class="text-muted-foreground hover:text-foreground absolute end-1 top-1/2 -translate-y-1/2"
                        :aria-label="t('common.clear')"
                        @click="searchQuery = ''"
                    >
                        <X class="size-3.5" />
                    </Button>
                </div>
            </div>

            <!-- Loading Skeleton -->
            <div
                v-if="isLoading"
                class="3xl:grid-cols-6 grid grid-cols-1 gap-6 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
            >
                <div
                    v-for="n in 6"
                    :key="n"
                    class="cf-glass border-border/60 space-y-3 overflow-hidden rounded-2xl border p-3"
                >
                    <CinemaSkeleton
                        className="aspect-video w-full"
                        rounded="rounded-xl"
                    />
                    <CinemaSkeleton className="h-4 w-3/4" />
                    <CinemaSkeleton className="h-3 w-1/2" />
                </div>
            </div>

            <!-- Empty State -->
            <EmptyState
                v-else-if="filteredItems.length === 0"
                class="mt-8"
                :icon="Clock"
                :title="t('watch_history.empty_title')"
                :description="
                    searchQuery
                        ? t('watch_history.empty_filter_desc')
                        : t('watch_history.empty_desc')
                "
            >
                <Button v-if="searchQuery" @click="searchQuery = ''">
                    {{ t('common.clear_filters') }}
                </Button>
            </EmptyState>

            <!-- 3. Categorized Sections (when activeTab is 'all' and no active search filter) -->
            <div
                v-else-if="activeTab === 'all' && !searchQuery"
                class="space-y-12"
            >
                <!-- Section A: Movies Watch History -->
                <div v-if="moviesList.length > 0" class="space-y-4">
                    <div
                        class="border-border/70 flex items-center justify-between border-b pb-3"
                    >
                        <div class="flex items-center gap-2.5">
                            <div
                                class="border-primary/25 bg-primary/10 text-primary flex h-8 w-8 items-center justify-center rounded-xl border"
                            >
                                <Film class="h-4 w-4" />
                            </div>
                            <h2 class="section-title">
                                {{ t('watch_history.movies_section') }}
                            </h2>
                            <span
                                class="border-primary/25 bg-primary/10 text-primary rounded-full border px-2 py-0.5 font-mono text-xs font-bold tabular-nums"
                            >
                                {{ moviesList.length }}
                            </span>
                        </div>

                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-muted-foreground hover:text-destructive -my-2"
                            @click="openClearModal('movie')"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>{{
                                t('watch_history.clear_category', {
                                    category: t('watch_history.movies'),
                                })
                            }}</span>
                        </Button>
                    </div>

                    <MotionList
                        class="3xl:grid-cols-6 grid grid-cols-1 gap-6 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    >
                        <WatchHistoryCard
                            v-for="item in paginatedMoviesList"
                            :key="`${item.watchable_type}_${item.watchable_id}`"
                            :item="item"
                            @play="play"
                            @remove="removeItem"
                            @play-interactive="playBandersnatch"
                        />
                    </MotionList>

                    <ClientPagination
                        :current-page="moviesPage"
                        :total-items="moviesList.length"
                        :per-page="sectionPerPage"
                        @update:current-page="moviesPage = $event"
                    />
                </div>

                <!-- Section B: Collections Watch History -->
                <div v-if="collectionsList.length > 0" class="space-y-4">
                    <div
                        class="border-border/70 flex items-center justify-between border-b pb-3"
                    >
                        <div class="flex items-center gap-2.5">
                            <div
                                class="border-warning-500/25 bg-warning-500/10 text-warning-400 flex h-8 w-8 items-center justify-center rounded-xl border"
                            >
                                <Layers class="h-4 w-4" />
                            </div>
                            <h2 class="section-title">
                                {{ t('watch_history.collections_section') }}
                            </h2>
                            <span
                                class="border-warning-500/25 bg-warning-500/10 text-warning-400 rounded-full border px-2 py-0.5 font-mono text-xs font-bold tabular-nums"
                            >
                                {{ collectionsList.length }}
                            </span>
                        </div>

                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-muted-foreground hover:text-destructive -my-2"
                            @click="openClearModal('collection')"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>{{
                                t('watch_history.clear_category', {
                                    category: t('watch_history.collections'),
                                })
                            }}</span>
                        </Button>
                    </div>

                    <MotionList
                        class="3xl:grid-cols-6 grid grid-cols-1 gap-6 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    >
                        <WatchHistoryCard
                            v-for="item in paginatedCollectionsList"
                            :key="`${item.watchable_type}_${item.watchable_id}`"
                            :item="item"
                            @play="play"
                            @remove="removeItem"
                            @play-interactive="playBandersnatch"
                        />
                    </MotionList>

                    <ClientPagination
                        :current-page="collectionsPage"
                        :total-items="collectionsList.length"
                        :per-page="sectionPerPage"
                        @update:current-page="collectionsPage = $event"
                    />
                </div>

                <!-- Section C: Series Watch History -->
                <div v-if="seriesList.length > 0" class="space-y-4">
                    <div
                        class="border-border/70 flex items-center justify-between border-b pb-3"
                    >
                        <div class="flex items-center gap-2.5">
                            <div
                                class="border-primary/25 bg-primary/10 text-primary flex h-8 w-8 items-center justify-center rounded-xl border"
                            >
                                <Tv class="h-4 w-4" />
                            </div>
                            <h2 class="section-title">
                                {{ t('watch_history.series_section') }}
                            </h2>
                            <span
                                class="border-primary/25 bg-primary/10 text-primary rounded-full border px-2 py-0.5 font-mono text-xs font-bold tabular-nums"
                            >
                                {{ seriesList.length }}
                            </span>
                        </div>

                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-muted-foreground hover:text-destructive -my-2"
                            @click="openClearModal('series')"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>{{
                                t('watch_history.clear_category', {
                                    category: t('watch_history.series'),
                                })
                            }}</span>
                        </Button>
                    </div>

                    <MotionList
                        class="3xl:grid-cols-6 grid grid-cols-1 gap-6 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    >
                        <WatchHistoryCard
                            v-for="item in paginatedSeriesList"
                            :key="`${item.watchable_type}_${item.watchable_id}`"
                            :item="item"
                            @play="play"
                            @remove="removeItem"
                            @play-interactive="playBandersnatch"
                        />
                    </MotionList>

                    <ClientPagination
                        :current-page="seriesPage"
                        :total-items="seriesList.length"
                        :per-page="sectionPerPage"
                        @update:current-page="seriesPage = $event"
                    />
                </div>
            </div>

            <!-- 4. Single-Category / Search Results Grid -->
            <div v-else class="space-y-4">
                <div
                    class="border-border/70 flex items-center justify-between border-b pb-3"
                >
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase tabular-nums"
                    >
                        {{
                            t('common.showing_results', {
                                from:
                                    filteredItems.length > 0
                                        ? (currentPage - 1) * perPage + 1
                                        : 0,
                                to: Math.min(
                                    currentPage * perPage,
                                    filteredItems.length,
                                ),
                                total: filteredItems.length,
                            })
                        }}
                    </span>

                    <Button
                        v-if="activeTab !== 'all'"
                        variant="ghost"
                        size="sm"
                        class="text-muted-foreground hover:text-destructive -my-2"
                        @click="openClearModal(activeTab)"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        <span>{{
                            t('watch_history.clear_category', {
                                category: t(
                                    `watch_history.${activeTab === 'movie' ? 'movies' : activeTab === 'series' ? 'series' : 'collections'}`,
                                ),
                            })
                        }}</span>
                    </Button>
                </div>

                <MotionList
                    class="3xl:grid-cols-6 grid grid-cols-1 gap-6 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                >
                    <WatchHistoryCard
                        v-for="item in paginatedFilteredItems"
                        :key="`${item.watchable_type}_${item.watchable_id}`"
                        :item="item"
                        @play="play"
                        @remove="removeItem"
                        @play-interactive="playBandersnatch"
                    />
                </MotionList>

                <ClientPagination
                    :current-page="currentPage"
                    :total-items="filteredItems.length"
                    :per-page="perPage"
                    :per-page-options="[12, 24, 48]"
                    :scroll-to-top="true"
                    @update:current-page="currentPage = $event"
                    @update:per-page="perPage = $event"
                />
            </div>
        </div>

        <!-- Accessible ConfirmModal for Clear All / Clear Category -->
        <ConfirmModal
            :show="isClearModalOpen"
            type="danger"
            :loading="isClearing"
            :title="t('watch_history.confirm_clear_title')"
            :message="t('watch_history.confirm_clear_desc')"
            :confirm-text="t('watch_history.clear_confirm_btn')"
            :cancel-text="t('common.cancel')"
            @confirm="executeClear"
            @close="isClearModalOpen = false"
        />
    </div>
</template>
