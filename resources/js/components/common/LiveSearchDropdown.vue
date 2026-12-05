<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import {
    Search,
    X,
    Star,
    Film,
    Tv,
    Layers,
    Sparkles,
    Loader2,
    ArrowRight,
    ArrowLeft,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { api, isAbortError } from '@/lib/http';
import { instant } from '@/routes/api/search';

const props = withDefaults(
    defineProps<{
        modelValue?: string;
        placeholder?: string;
        variant?: 'navbar' | 'large';
        autoNavigate?: boolean; // if true, pressing enter with no selection goes to /movies?search=...
    }>(),
    {
        modelValue: '',
        placeholder: '',
        variant: 'navbar',
        autoNavigate: true,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', val: string): void;
    (e: 'submit', query: string): void;
    (e: 'select', item: SearchItem): void;
}>();

interface SearchItem {
    id: number | string;
    slug: string;
    title: string;
    title_ar: string | null;
    year: number | null;
    rating: number | null;
    poster: string | null;
    quality: string;
    type: 'movie' | 'series' | 'collection';
    url: string;
}

interface SearchResponse {
    query: string;
    movies: SearchItem[];
    collections?: SearchItem[];
    series: SearchItem[];
    total: number;
}

const { t, isRTL } = useI18n();

const query = ref(props.modelValue);
const isOpen = ref(false);
const isLoading = ref(false);
const movies = ref<SearchItem[]>([]);
const collections = ref<SearchItem[]>([]);
const series = ref<SearchItem[]>([]);
const totalResults = ref(0);
const selectedIndex = ref(-1);

const containerRef = ref<HTMLElement | null>(null);
const inputRef = ref<HTMLInputElement | null>(null);

// In-memory instant client-side cache: Map<query, SearchResponse>
const searchCache = new Map<string, SearchResponse>();

// Active abort controller to cancel in-flight requests
let abortController: AbortController | null = null;
let debounceTimer: ReturnType<typeof setTimeout> | null = null;

// Combined list of all items for keyboard navigation
const allItems = computed<SearchItem[]>(() => [
    ...movies.value,
    ...collections.value,
    ...series.value,
]);

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal !== query.value) {
            query.value = newVal;
        }
    },
);

watch(query, (newVal) => {
    emit('update:modelValue', newVal);
    onQueryChange(newVal);
});

const onQueryChange = (val: string) => {
    const trimmed = val.trim();
    selectedIndex.value = -1;

    if (trimmed.length < 2) {
        movies.value = [];
        collections.value = [];
        series.value = [];
        totalResults.value = 0;
        isLoading.value = false;
        isOpen.value = false;
        if (abortController) {
            abortController.abort();
            abortController = null;
        }
        return;
    }

    // 1. Check in-memory instant cache (0ms response)
    const cacheKey = trimmed.toLowerCase();
    if (searchCache.has(cacheKey)) {
        const cached = searchCache.get(cacheKey)!;
        movies.value = cached.movies || [];
        collections.value = cached.collections || [];
        series.value = cached.series || [];
        totalResults.value = cached.total || 0;
        isLoading.value = false;
        isOpen.value = true;
        return;
    }

    // 2. Debounce fetch for new queries (200ms)
    if (debounceTimer) clearTimeout(debounceTimer);
    isLoading.value = true;
    isOpen.value = true;

    debounceTimer = setTimeout(() => {
        executeSearch(trimmed);
    }, 200);
};

const executeSearch = async (searchTerm: string) => {
    if (abortController) {
        abortController.abort();
    }
    abortController = new AbortController();

    try {
        const data = await api.get<SearchResponse>(
            instant({ query: { q: searchTerm } }),
            { signal: abortController.signal },
        );

        // Save to cache
        searchCache.set(searchTerm.toLowerCase(), data);

        // Update if query still matches
        if (query.value.trim().toLowerCase() === searchTerm.toLowerCase()) {
            movies.value = data.movies || [];
            collections.value = data.collections || [];
            series.value = data.series || [];
            totalResults.value = data.total || 0;
            isLoading.value = false;
            isOpen.value = true;
        }
    } catch (err) {
        if (!isAbortError(err)) {
            isLoading.value = false;
        }
    }
};

const handleSelect = (item: SearchItem) => {
    isOpen.value = false;
    emit('select', item);
    router.visit(item.url);
};

const handleEnter = () => {
    if (
        selectedIndex.value >= 0 &&
        selectedIndex.value < allItems.value.length
    ) {
        handleSelect(allItems.value[selectedIndex.value]);
        return;
    }

    if (query.value.trim()) {
        isOpen.value = false;
        emit('submit', query.value.trim());
        if (props.autoNavigate) {
            router.get('/movies', { search: query.value.trim() });
        }
    }
};

const handleKeyDown = (e: KeyboardEvent) => {
    if (!isOpen.value || allItems.value.length === 0) return;

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        selectedIndex.value = (selectedIndex.value + 1) % allItems.value.length;
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        selectedIndex.value =
            selectedIndex.value <= 0
                ? allItems.value.length - 1
                : selectedIndex.value - 1;
    } else if (e.key === 'Escape') {
        isOpen.value = false;
    }
};

const clearQuery = () => {
    query.value = '';
    isOpen.value = false;
    movies.value = [];
    collections.value = [];
    series.value = [];
    totalResults.value = 0;
    emit('submit', '');
    inputRef.value?.focus();
};

const onFocus = () => {
    if (
        query.value.trim().length >= 2 &&
        (movies.value.length > 0 ||
            collections.value.length > 0 ||
            series.value.length > 0 ||
            !isLoading.value)
    ) {
        isOpen.value = true;
    }
};

// Dismiss when clicking outside
const handleClickOutside = (e: MouseEvent) => {
    if (containerRef.value && !containerRef.value.contains(e.target as Node)) {
        isOpen.value = false;
    }
};

const handleGlobalKeyDown = (e: KeyboardEvent) => {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
        const target = e.target as HTMLElement | null;
        const tagName = target?.tagName?.toLowerCase();
        const isEditable =
            tagName === 'input' ||
            tagName === 'textarea' ||
            Boolean(target?.isContentEditable);

        if (!isEditable || target === inputRef.value) {
            e.preventDefault();
            inputRef.value?.focus();
            inputRef.value?.select();
        }
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    window.addEventListener('keydown', handleGlobalKeyDown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
    window.removeEventListener('keydown', handleGlobalKeyDown);
    if (debounceTimer) clearTimeout(debounceTimer);
    if (abortController) abortController.abort();
});
</script>

<template>
    <div ref="containerRef" class="relative w-full" @keydown="handleKeyDown">
        <!-- Search Input Bar -->
        <div class="relative w-full">
            <Search
                class="text-muted-foreground pointer-events-none absolute top-1/2 -translate-y-1/2 transition-colors"
                :class="[
                    'start-3.5',
                    variant === 'large' ? 'h-5 w-5' : 'h-4 w-4',
                ]"
            />

            <input
                ref="inputRef"
                type="text"
                v-model="query"
                @focus="onFocus"
                @keyup.enter="handleEnter"
                :placeholder="
                    placeholder || t('search.search_movies_series_ctrl_k')
                "
                class="placeholder:text-muted-foreground focus:border-primary focus:ring-primary/20 w-full border border-white/10 bg-white/[0.04] font-sans text-white shadow-inner transition-all hover:border-white/20 focus:ring-2 focus:outline-none"
                :class="[
                    variant === 'large'
                        ? 'h-12 rounded-2xl text-sm'
                        : 'h-10 rounded-2xl text-xs sm:text-sm',
                    variant === 'large'
                        ? 'ps-11 pe-24 sm:pe-32'
                        : 'ps-10 pe-24 sm:pe-32',
                ]"
                autocomplete="off"
                spellcheck="false"
            />

            <!-- Trailing Controls: Kbd shortcut badge, Loading Spinner, Clear Button, Enter button -->
            <div
                class="absolute end-2.5 top-1/2 flex -translate-y-1/2 items-center gap-1.5"
            >
                <div
                    v-if="!query && !isLoading"
                    class="border-border/80 text-muted-foreground text-2xs pointer-events-none hidden items-center gap-0.5 rounded-lg border bg-white/[0.05] px-1.5 py-0.5 font-mono select-none sm:flex"
                >
                    <span class="text-2xs">⌘</span>K
                </div>

                <Loader2
                    v-if="isLoading"
                    class="text-primary h-4 w-4 animate-spin"
                />

                <Button
                    v-if="query"
                    variant="ghost"
                    size="icon-sm"
                    class="text-muted-foreground hover:bg-white/10 hover:text-white max-sm:size-11 dark:hover:bg-white/10"
                    :title="t('search.clear_search')"
                    :aria-label="t('search.clear_search')"
                    @click="clearQuery"
                >
                    <X class="h-3.5 w-3.5" />
                </Button>

                <Button
                    variant="ghost"
                    size="icon-sm"
                    class="border-primary/30 bg-primary/20 text-primary hover:bg-primary/30 hover:text-primary dark:hover:bg-primary/30 border sm:w-auto sm:px-2.5"
                    :aria-label="t('common.search')"
                    @click="handleEnter"
                >
                    <Search class="size-3.5 sm:hidden" aria-hidden="true" />
                    <span class="hidden sm:inline">{{
                        t('common.search')
                    }}</span>
                </Button>
            </div>
        </div>

        <!-- Floating Live Search Results Dropdown -->
        <transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0 translate-y-1 scale-[0.98]"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-1 scale-[0.98]"
        >
            <div
                v-if="isOpen && query.trim().length >= 2"
                class="border-border/80 cf-glass-popover absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl border shadow-2xl shadow-black/80 backdrop-blur-2xl"
            >
                <!-- Loading State Shimmer (when no cached results yet) -->
                <div
                    v-if="isLoading && totalResults === 0"
                    class="text-muted-foreground flex items-center justify-center gap-3 p-5 text-xs"
                >
                    <Loader2 class="text-primary h-4 w-4 animate-spin" />
                    <span>{{ t('search.searching_library') }}</span>
                </div>

                <!-- Empty State -->
                <div
                    v-else-if="!isLoading && totalResults === 0"
                    class="text-muted-foreground space-y-1.5 p-6 text-center"
                >
                    <p class="text-ink-soft text-xs font-medium sm:text-sm">
                        {{ t('search.no_matches_for') }}
                        <span class="font-bold text-white">"{{ query }}"</span>
                    </p>
                    <p class="text-muted-foreground text-xs">
                        {{ t('search.try_different_term') }}
                    </p>
                </div>

                <!-- Results List -->
                <div
                    v-else
                    class="custom-scrollbar divide-border/40 max-h-[75vh] divide-y overflow-y-auto"
                >
                    <!-- 1. Movies Section -->
                    <div v-if="movies.length > 0" class="p-2">
                        <div
                            class="text-primary text-2xs flex items-center justify-between px-3 py-1.5 font-black tracking-wider uppercase"
                        >
                            <span class="flex items-center gap-1.5">
                                <Film class="h-3 w-3" />
                                <span>{{ t('nav.movies') }}</span>
                            </span>
                            <span class="text-muted-foreground">{{
                                movies.length
                            }}</span>
                        </div>

                        <div class="mt-1 space-y-1">
                            <div
                                v-for="movie in movies"
                                :key="movie.id"
                                @click="handleSelect(movie)"
                                class="group flex cursor-pointer items-center gap-3 rounded-xl p-2 transition select-none"
                                :class="
                                    allItems[selectedIndex]?.id === movie.id &&
                                    allItems[selectedIndex]?.type === 'movie'
                                        ? 'border-primary/30 bg-primary/15 border'
                                        : 'border border-transparent hover:bg-white/5'
                                "
                            >
                                <!-- Poster Thumbnail -->
                                <div
                                    class="border-border/60 bg-surface-overlay relative h-14 w-10 shrink-0 overflow-hidden rounded-lg border shadow-sm"
                                >
                                    <img
                                        v-if="movie.poster"
                                        :src="movie.poster"
                                        :alt="movie.title"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                        loading="lazy"
                                    />
                                    <div
                                        v-else
                                        class="text-ink-faint flex h-full w-full items-center justify-center"
                                    >
                                        <Film class="h-5 w-5" />
                                    </div>
                                </div>

                                <!-- Movie Details -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <h4
                                            class="group-hover:text-primary truncate text-xs font-bold text-white transition-colors sm:text-sm"
                                        >
                                            {{ movie.title }}
                                        </h4>
                                        <span
                                            v-if="movie.year"
                                            class="text-muted-foreground shrink-0 font-mono text-xs"
                                        >
                                            ({{ movie.year }})
                                        </span>
                                    </div>

                                    <p
                                        v-if="
                                            movie.title_ar &&
                                            movie.title_ar !== movie.title
                                        "
                                        class="text-muted-foreground mt-0.5 truncate text-xs"
                                        dir="rtl"
                                    >
                                        {{ movie.title_ar }}
                                    </p>

                                    <!-- Badges: Rating & Quality -->
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div
                                            v-if="movie.rating"
                                            class="border-warning-400/20 bg-warning-400/10 text-warning-400 text-2xs flex items-center gap-1 rounded-md border px-1.5 py-0.5 font-black"
                                        >
                                            <Star
                                                class="fill-warning-400 h-2.5 w-2.5"
                                            />
                                            <span>{{ movie.rating }}</span>
                                        </div>

                                        <span
                                            class="text-2xs rounded-md border px-1.5 py-0.5 font-black tracking-wider uppercase"
                                            :class="
                                                movie.quality === '4K'
                                                    ? 'border-warning-500/30 bg-warning-500/20 text-warning-300'
                                                    : movie.quality === '1080p'
                                                      ? 'border-primary/30 bg-primary/20 text-primary'
                                                      : 'border-ink-faint/40 bg-ink-faint/40 text-ink-soft'
                                            "
                                        >
                                            {{ movie.quality }}
                                        </span>

                                        <span
                                            class="text-muted-foreground text-2xs ms-auto font-medium"
                                        >
                                            {{ t('media.movie') }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Arrow indicator on hover -->
                                <div
                                    class="text-muted-foreground group-hover:text-primary shrink-0 px-1 transition-colors"
                                >
                                    <ArrowLeft
                                        v-if="isRTL"
                                        class="h-4 w-4 transition-transform group-hover:-translate-x-1"
                                    />
                                    <ArrowRight
                                        v-else
                                        class="h-4 w-4 transition-transform group-hover:translate-x-1"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Movie Collections Section -->
                    <div v-if="collections.length > 0" class="p-2">
                        <div
                            class="text-warning-400 text-2xs flex items-center justify-between px-3 py-1.5 font-black tracking-wider uppercase"
                        >
                            <span class="flex items-center gap-1.5">
                                <Layers class="h-3 w-3" />
                                <span>{{ t('search.collections_group') }}</span>
                            </span>
                            <span class="text-muted-foreground">{{
                                collections.length
                            }}</span>
                        </div>

                        <div class="mt-1 space-y-1">
                            <div
                                v-for="col in collections"
                                :key="col.slug"
                                @click="handleSelect(col)"
                                class="group flex cursor-pointer items-center gap-3 rounded-xl p-2 transition select-none"
                                :class="
                                    allItems[selectedIndex]?.slug ===
                                        col.slug &&
                                    allItems[selectedIndex]?.type ===
                                        'collection'
                                        ? 'border-warning-500/30 bg-warning-500/15 border'
                                        : 'border border-transparent hover:bg-white/5'
                                "
                            >
                                <!-- Poster Thumbnail -->
                                <div
                                    class="border-border/60 bg-surface-overlay relative h-14 w-10 shrink-0 overflow-hidden rounded-lg border shadow-sm"
                                >
                                    <img
                                        v-if="col.poster"
                                        :src="col.poster"
                                        :alt="col.title"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                        loading="lazy"
                                    />
                                    <div
                                        v-else
                                        class="text-ink-faint flex h-full w-full items-center justify-center"
                                    >
                                        <Layers class="h-5 w-5" />
                                    </div>
                                </div>

                                <!-- Collection Details -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <h4
                                            class="group-hover:text-warning-400 truncate text-xs font-bold text-white transition-colors sm:text-sm"
                                        >
                                            {{ col.title }}
                                        </h4>
                                        <span
                                            v-if="col.year"
                                            class="text-muted-foreground shrink-0 font-mono text-xs"
                                        >
                                            ({{ col.year }})
                                        </span>
                                    </div>

                                    <!-- Badges: Rating & Movie Count -->
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div
                                            v-if="col.rating"
                                            class="border-warning-400/20 bg-warning-400/10 text-warning-400 text-2xs flex items-center gap-1 rounded-md border px-1.5 py-0.5 font-black"
                                        >
                                            <Star
                                                class="fill-warning-400 h-2.5 w-2.5"
                                            />
                                            <span>{{ col.rating }}</span>
                                        </div>

                                        <span
                                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 text-2xs rounded-md border px-1.5 py-0.5 font-black"
                                        >
                                            {{ col.quality }}
                                        </span>

                                        <span
                                            class="text-muted-foreground text-2xs ms-auto font-medium"
                                        >
                                            {{ t('search.collection_badge') }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Arrow indicator on hover -->
                                <div
                                    class="text-muted-foreground group-hover:text-warning-400 shrink-0 px-1 transition-colors"
                                >
                                    <ArrowLeft
                                        v-if="isRTL"
                                        class="h-4 w-4 transition-transform group-hover:-translate-x-1"
                                    />
                                    <ArrowRight
                                        v-else
                                        class="h-4 w-4 transition-transform group-hover:translate-x-1"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. TV Series Section -->
                    <div v-if="series.length > 0" class="p-2">
                        <div
                            class="text-2xs text-accent-400 flex items-center justify-between px-3 py-1.5 font-black tracking-wider uppercase"
                        >
                            <span class="flex items-center gap-1.5">
                                <Tv class="h-3 w-3" />
                                <span>{{ t('search.series_group') }}</span>
                            </span>
                            <span class="text-muted-foreground">{{
                                series.length
                            }}</span>
                        </div>

                        <div class="mt-1 space-y-1">
                            <div
                                v-for="show in series"
                                :key="show.id"
                                @click="handleSelect(show)"
                                class="group flex cursor-pointer items-center gap-3 rounded-xl p-2 transition select-none"
                                :class="
                                    allItems[selectedIndex]?.id === show.id &&
                                    allItems[selectedIndex]?.type === 'series'
                                        ? 'border-accent-500/30 bg-accent-500/15 border'
                                        : 'border border-transparent hover:bg-white/5'
                                "
                            >
                                <!-- Poster Thumbnail -->
                                <div
                                    class="border-border/60 bg-surface-overlay relative h-14 w-10 shrink-0 overflow-hidden rounded-lg border shadow-sm"
                                >
                                    <img
                                        v-if="show.poster"
                                        :src="show.poster"
                                        :alt="show.title"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                        loading="lazy"
                                    />
                                    <div
                                        v-else
                                        class="text-ink-faint flex h-full w-full items-center justify-center"
                                    >
                                        <Tv class="h-5 w-5" />
                                    </div>
                                </div>

                                <!-- Series Details -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <h4
                                            class="group-hover:text-accent-400 truncate text-xs font-bold text-white transition-colors sm:text-sm"
                                        >
                                            {{ show.title }}
                                        </h4>
                                        <span
                                            v-if="show.year"
                                            class="text-muted-foreground shrink-0 font-mono text-xs"
                                        >
                                            ({{ show.year }})
                                        </span>
                                    </div>

                                    <p
                                        v-if="
                                            show.title_ar &&
                                            show.title_ar !== show.title
                                        "
                                        class="text-muted-foreground mt-0.5 truncate text-xs"
                                        dir="rtl"
                                    >
                                        {{ show.title_ar }}
                                    </p>

                                    <!-- Badges: Rating & Seasons -->
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div
                                            v-if="show.rating"
                                            class="border-warning-400/20 bg-warning-400/10 text-warning-400 text-2xs flex items-center gap-1 rounded-md border px-1.5 py-0.5 font-black"
                                        >
                                            <Star
                                                class="fill-warning-400 h-2.5 w-2.5"
                                            />
                                            <span>{{ show.rating }}</span>
                                        </div>

                                        <span
                                            class="border-accent-500/30 bg-accent-500/20 text-2xs text-accent-300 rounded-md border px-1.5 py-0.5 font-mono font-black"
                                        >
                                            {{ show.quality }}
                                        </span>

                                        <span
                                            class="text-muted-foreground text-2xs ms-auto font-medium"
                                        >
                                            {{ t('search.series_badge') }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Arrow indicator on hover -->
                                <div
                                    class="text-muted-foreground group-hover:text-accent-400 shrink-0 px-1 transition-colors"
                                >
                                    <ArrowLeft
                                        v-if="isRTL"
                                        class="h-4 w-4 transition-transform group-hover:-translate-x-1"
                                    />
                                    <ArrowRight
                                        v-else
                                        class="h-4 w-4 transition-transform group-hover:translate-x-1"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: View All Results Action Bar -->
                    <div
                        class="border-border/40 flex items-center justify-between border-t bg-white/[0.02] p-2"
                    >
                        <button
                            type="button"
                            @click="handleEnter"
                            class="border-primary/25 bg-primary/10 text-primary hover:bg-primary/20 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold transition"
                        >
                            <Sparkles class="h-3.5 w-3.5" />
                            <span>{{
                                t('search.view_all_results_for', { query })
                            }}</span>
                            <span
                                class="text-2xs rounded-md bg-white/10 px-1.5 py-0.5 font-mono"
                                >Enter ↵</span
                            >
                        </button>
                    </div>
                </div>
            </div>
        </transition>
    </div>
</template>
