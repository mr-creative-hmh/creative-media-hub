<script setup lang="ts">
import {
    ref,
    computed,
    watch,
    onMounted,
    onUnmounted,
    defineAsyncComponent,
} from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { usePlayer } from '@/composables/usePlayer';
import HeroBanner from '@/components/media/HeroBanner.vue';
import WatchHistoryBar from '@/components/layout/WatchHistoryBar.vue';
import FilterBar from '@/components/media/FilterBar.vue';
import MediaCard from '@/components/media/MediaCard.vue';
import MediaCardSkeleton from '@/components/common/skeletons/MediaCardSkeleton.vue';
import Pagination from '@/components/common/Pagination.vue';
import MotionList from '@/components/motion/MotionList.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import { useIsAdmin } from '@/composables/useIsAdmin';
import { index as scannerRoute } from '@/routes/scanner';
import { Film, ScanLine, Plus, SearchX, RotateCcw } from '@lucide/vue';
import { api } from '@/lib/http';
import { favorite } from '@/routes/movies';
import type { Genre, MediaItem, Paginated } from '@/types';

const { play } = usePlayer();

const MediaDetailModal = defineAsyncComponent(
    () => import('@/components/media/MediaDetailModal.vue'),
);

const props = defineProps<{
    movies: Paginated<MediaItem>;
    genres: Genre[];
    heroItem?: MediaItem | null;
    heroItems?: MediaItem[];
    filters: Record<string, any>;
    activeMovie?: MediaItem | null;
    autoPlay?: boolean;
}>();

const { t } = useI18n();

const isAdmin = useIsAdmin();

/** Whether the list is narrowed by a search or filter (sorting alone does not count). */
const isFiltered = computed(() =>
    ['search', 'genre', 'vibe', 'origin', 'resolution', 'favorite_only'].some(
        (key) => Boolean(props.filters?.[key]),
    ),
);

/** Back to the unfiltered list (a fresh visit, so the filter bar resets too). */
const clearFilters = () => {
    router.get(window.location.pathname, {}, { preserveScroll: true });
};

const selectedDetailItem = ref<MediaItem | null>(
    props.activeMovie ? { ...props.activeMovie } : null,
);
const movieList = ref<MediaItem[]>(props.movies.data.map((m) => ({ ...m })));
const localHeroItems = ref<MediaItem[]>(
    props.heroItems ? props.heroItems.map((h) => ({ ...h })) : [],
);
const localHeroItem = ref<MediaItem | null>(
    props.heroItem ? { ...props.heroItem } : null,
);

const isNavigating = ref(false);
let removeStartListener: (() => void) | null = null;
let removeFinishListener: (() => void) | null = null;

onMounted(() => {
    removeStartListener = router.on('start', () => {
        isNavigating.value = true;
    });
    removeFinishListener = router.on('finish', () => {
        isNavigating.value = false;
    });
});

onUnmounted(() => {
    if (removeStartListener) removeStartListener();
    if (removeFinishListener) removeFinishListener();
});

watch(
    () => props.movies.data,
    (newData) => {
        movieList.value = newData.map((m) => ({ ...m }));
    },
);

watch(
    () => props.heroItems,
    (newHeroItems) => {
        localHeroItems.value = newHeroItems
            ? newHeroItems.map((h) => ({ ...h }))
            : [];
    },
);

watch(
    () => props.heroItem,
    (newHeroItem) => {
        localHeroItem.value = newHeroItem ? { ...newHeroItem } : null;
    },
);

watch(
    () => props.activeMovie,
    (newMovie) => {
        if (newMovie) {
            selectedDetailItem.value = { ...newMovie };
        }
    },
    { immediate: true },
);

const handleDetails = (item: MediaItem) => {
    selectedDetailItem.value = { ...item };
};

const handleCloseModal = () => {
    selectedDetailItem.value = null;
    if (
        window.location.pathname.startsWith('/movies/') ||
        window.location.pathname.startsWith('/movie/')
    ) {
        window.history.replaceState(
            {},
            '',
            '/movies' + (window.location.search || ''),
        );
    }
};

const handleToggleFavorite = async (item: MediaItem) => {
    try {
        const data = await api.post<{ is_favorite: boolean }>(
            favorite(item.id),
        );
        movieList.value = movieList.value.map((m) =>
            m.id === item.id ? { ...m, is_favorite: data.is_favorite } : m,
        );
        if (
            selectedDetailItem.value &&
            selectedDetailItem.value.id === item.id
        ) {
            selectedDetailItem.value = {
                ...selectedDetailItem.value,
                is_favorite: data.is_favorite,
            };
        }
    } catch (e) {
        console.error(e);
    }
};

const handleMediaUpdated = (updatedItem: Partial<MediaItem> | null) => {
    if (!updatedItem) return;

    movieList.value = movieList.value.map((m) =>
        m.id === updatedItem.id ? { ...m, ...updatedItem } : m,
    );

    if (localHeroItems.value.length > 0) {
        localHeroItems.value = localHeroItems.value.map((h) =>
            h.id === updatedItem.id ? { ...h, ...updatedItem } : h,
        );
    }

    if (localHeroItem.value && localHeroItem.value.id === updatedItem.id) {
        localHeroItem.value = { ...localHeroItem.value, ...updatedItem };
    }

    if (
        selectedDetailItem.value &&
        selectedDetailItem.value.id === updatedItem.id
    ) {
        selectedDetailItem.value = {
            ...selectedDetailItem.value,
            ...updatedItem,
        };
    }
};
</script>

<template>
    <div>
        <Head :title="t('nav.movies')" />
        <!-- Spotlight Hero Banner -->
        <HeroBanner
            v-if="
                localHeroItem &&
                !filters.search &&
                !filters.genre &&
                !filters.vibe
            "
            :items="
                localHeroItems.length > 0
                    ? localHeroItems
                    : localHeroItem
                      ? [localHeroItem]
                      : []
            "
            @play="play"
            @details="handleDetails"
        />

        <!-- In-Progress Continue Watching Bar (Movies Only) -->
        <WatchHistoryBar type="movie" @play="play" />

        <!-- Filter & Search Studio -->
        <FilterBar :genres="genres" :filters="filters" :show-vibes="true" />

        <!-- Media Grid Header -->
        <div class="mb-4 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div
                    class="bg-primary/10 text-primary ring-primary/20 flex size-8 items-center justify-center rounded-xl ring-1"
                >
                    <Film class="size-4" />
                </div>
                <h2
                    class="text-foreground font-sans text-xl font-extrabold tracking-tight"
                >
                    {{ t('nav.movies') }}
                </h2>
                <span
                    class="border-primary/25 bg-primary/10 text-primary rounded-full border px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                >
                    {{ movies.total }}
                </span>
            </div>
        </div>

        <!-- Movies Skeleton or Grid -->
        <div v-if="isNavigating" class="space-y-8">
            <div
                class="3xl:grid-cols-8 grid grid-cols-2 gap-4 sm:grid-cols-3 sm:gap-6 md:grid-cols-4 lg:grid-cols-6 2xl:grid-cols-7"
            >
                <MediaCardSkeleton :count="12" />
            </div>
        </div>

        <div v-else-if="movieList.length > 0" class="space-y-8">
            <MotionList
                class="3xl:grid-cols-8 grid grid-cols-2 gap-4 sm:grid-cols-3 sm:gap-6 md:grid-cols-4 lg:grid-cols-6 2xl:grid-cols-7"
            >
                <MediaCard
                    v-for="movie in movieList"
                    :key="movie.id"
                    :item="movie"
                    type="movie"
                    @play="play"
                    @details="handleDetails"
                    @toggleFavorite="handleToggleFavorite"
                />
            </MotionList>

            <!-- Pagination Bar -->
            <Pagination
                :links="movies.links"
                :from="movies.from"
                :to="movies.to"
                :total="movies.total"
                :current-page="movies.current_page"
                :last-page="movies.last_page"
            />
        </div>

        <!-- Empty: filters match nothing, or the library has no movies yet -->
        <EmptyState
            v-else-if="isFiltered"
            :icon="SearchX"
            :title="t('common.no_matches_title')"
            :description="t('common.no_matches_desc')"
        >
            <button
                type="button"
                class="bg-primary text-primary-foreground shadow-primary/20 inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-5 py-2.5 text-xs font-extrabold shadow-lg transition hover:brightness-105 active:scale-95"
                @click="clearFilters"
            >
                <RotateCcw class="size-4" />
                <span>{{ t('common.clear_filters') }}</span>
            </button>
        </EmptyState>
        <EmptyState
            v-else
            :icon="ScanLine"
            :title="t('movies.empty_title')"
            :description="isAdmin ? t('movies.empty_desc') : null"
        >
            <Link
                v-if="isAdmin"
                :href="scannerRoute.url()"
                class="bg-primary text-primary-foreground shadow-primary/20 inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-5 py-2.5 text-xs font-extrabold shadow-lg transition hover:brightness-105 active:scale-95"
            >
                <Plus class="size-4" />
                <span>{{ t('movies.empty_action') }}</span>
            </Link>
        </EmptyState>

        <!-- Detail Modal -->
        <MediaDetailModal
            v-if="selectedDetailItem"
            :item="selectedDetailItem"
            type="movie"
            :is-open="!!selectedDetailItem"
            @close="handleCloseModal"
            @play="
                (item) => {
                    handleCloseModal();
                    play(item);
                }
            "
            @updated="handleMediaUpdated"
        />
    </div>
</template>
