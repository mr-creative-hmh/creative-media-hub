<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { useI18n } from '@/i18n/useI18n';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import { api } from '@/lib/http';
import {
    overview,
    detachMovie as detachMovieRoute,
    searchMovies,
    assignMovie,
    updateCollection,
    syncTmdb,
} from '@/routes/api/collections/management';
import {
    X,
    Layers,
    Search,
    Sparkles,
    RefreshCw,
    Trash2,
    Unlink,
    Plus,
    Film,
    CheckCircle2,
    Clock,
    SlidersHorizontal,
    AlertCircle,
    ExternalLink,
    Edit3,
    Check,
    Calendar,
    Star,
    ArrowRight,
    ArrowLeft,
} from '@lucide/vue';

const props = defineProps<{
    show: boolean;
    initialCollectionSlug?: string;
}>();

const emit = defineEmits(['close', 'changed']);

const { t } = useI18n();

interface CollectionMovie {
    id: number;
    title: string;
    title_ar?: string;
    release_year?: number;
    rating?: number;
    poster_path?: string;
    resolution?: string;
    collection_id?: number;
    collection_id_source?: string;
    file_path?: string;
    folder_path?: string;
}

interface CollectionOverview {
    name: string;
    slug: string;
    collection_id?: number;
    source?: string;
    poster_path?: string;
    backdrop_path?: string;
    year_span?: string;
    movies_count: number;
    total_parts: number;
    is_complete: boolean;
    completion_percentage: number;
    movies: CollectionMovie[];
}

interface SearchMovieResult {
    id: number;
    title: string;
    release_year?: number | null;
    poster_path?: string | null;
    collection_name?: string | null;
}

interface OverviewResponse {
    collections?: CollectionOverview[];
    stats?: Record<string, number>;
}

interface ActionResponse {
    success?: boolean;
    message: string;
}

const collections = ref<CollectionOverview[]>([]);
const stats = ref<Record<string, number>>({});
const isLoading = ref(false);
const searchQuery = ref('');
const activeFilter = ref<'all' | 'complete' | 'incomplete'>('all');
const selectedCollection = ref<CollectionOverview | null>(null);

// Search & Add Movie State
const movieSearchQuery = ref('');
const movieSearchResults = ref<SearchMovieResult[]>([]);
const isSearchingMovies = ref(false);
const isAddingMovie = ref(false);

// Edit Collection Metadata State
const isEditingMetadata = ref(false);
const editName = ref('');
const editTmdbId = ref('');
const isSavingMetadata = ref(false);

// TMDb Sync State
const isSyncingTmdb = ref(false);
const syncResult = ref<ActionResponse | null>(null);
const actionFeedback = ref<{
    type: 'success' | 'error';
    message: string;
} | null>(null);

const filteredCollections = computed(() => {
    let list = collections.value;
    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(
            (c) =>
                c.name.toLowerCase().includes(q) ||
                c.movies.some((m) => m.title.toLowerCase().includes(q)),
        );
    }
    if (activeFilter.value === 'complete') {
        list = list.filter((c) => c.is_complete);
    } else if (activeFilter.value === 'incomplete') {
        list = list.filter((c) => !c.is_complete);
    }
    return list;
});

const fetchOverview = async () => {
    isLoading.value = true;
    try {
        const data = await api.get<OverviewResponse>(overview());
        collections.value = data.collections || [];
        stats.value = data.stats || {};

        // Auto-select collection if specified or preserve current selection
        if (props.initialCollectionSlug) {
            const found = collections.value.find(
                (c) => c.slug === props.initialCollectionSlug,
            );
            if (found) {
                selectedCollection.value = found;
            }
        } else if (selectedCollection.value) {
            const found = collections.value.find(
                (c) => c.name === selectedCollection.value?.name,
            );
            selectedCollection.value = found || collections.value[0] || null;
        } else if (collections.value.length > 0) {
            selectedCollection.value = collections.value[0];
        }
    } catch (e) {
        console.error('Failed to load collections overview', e);
    } finally {
        isLoading.value = false;
    }
};

const selectCollection = (col: CollectionOverview) => {
    selectedCollection.value = col;
    isEditingMetadata.value = false;
    movieSearchQuery.value = '';
    movieSearchResults.value = [];
    actionFeedback.value = null;
};

// Detach Movie (asks for confirmation via ConfirmModal first)
const movieToDetach = ref<CollectionMovie | null>(null);
const isDetaching = ref(false);

const detachMovie = (movie: CollectionMovie) => {
    movieToDetach.value = movie;
};

const confirmDetachMovie = async () => {
    const movie = movieToDetach.value;
    if (!movie) {
        return;
    }

    isDetaching.value = true;

    try {
        const data = await api.post<ActionResponse>(detachMovieRoute(), {
            media_item_id: movie.id,
        });
        actionFeedback.value = { type: 'success', message: data.message };

        // Optimistic update in selected collection
        if (selectedCollection.value) {
            selectedCollection.value.movies =
                selectedCollection.value.movies.filter(
                    (m) => m.id !== movie.id,
                );
            selectedCollection.value.movies_count =
                selectedCollection.value.movies.length;
        }

        emit('changed');
        fetchOverview();
    } catch {
        actionFeedback.value = {
            type: 'error',
            message: t('collections.detach_failed'),
        };
    } finally {
        isDetaching.value = false;
        movieToDetach.value = null;
    }
};

// Live Search Movies in Library to Add
watch(movieSearchQuery, async (newQuery) => {
    if (!newQuery || newQuery.trim().length < 2) {
        movieSearchResults.value = [];
        return;
    }
    isSearchingMovies.value = true;
    try {
        const data = await api.get<{ movies?: SearchMovieResult[] }>(
            searchMovies(),
            { query: { q: newQuery.trim() } },
        );
        movieSearchResults.value = data.movies || [];
    } catch (e) {
        console.error(e);
    } finally {
        isSearchingMovies.value = false;
    }
});

// Assign Movie to Collection
const assignMovieToCollection = async (movie: SearchMovieResult) => {
    if (!selectedCollection.value) {
        return;
    }
    isAddingMovie.value = true;

    try {
        const data = await api.post<ActionResponse>(assignMovie(), {
            media_item_id: movie.id,
            collection_name: selectedCollection.value.name,
            collection_id: selectedCollection.value.collection_id,
        });
        actionFeedback.value = { type: 'success', message: data.message };
        movieSearchQuery.value = '';
        movieSearchResults.value = [];
        emit('changed');
        await fetchOverview();
    } catch {
        actionFeedback.value = {
            type: 'error',
            message: t('collections.assign_failed'),
        };
    } finally {
        isAddingMovie.value = false;
    }
};

// Start Editing Collection Info
const startEditing = () => {
    if (!selectedCollection.value) {
        return;
    }
    editName.value = selectedCollection.value.name;
    editTmdbId.value = selectedCollection.value.collection_id
        ? String(selectedCollection.value.collection_id)
        : '';
    isEditingMetadata.value = true;
};

// Save Collection Info
const saveCollectionMetadata = async () => {
    if (!selectedCollection.value || !editName.value.trim()) {
        return;
    }
    isSavingMetadata.value = true;

    try {
        const data = await api.post<ActionResponse>(updateCollection(), {
            current_name: selectedCollection.value.name,
            new_name: editName.value.trim(),
            collection_id: editTmdbId.value.trim()
                ? Number(editTmdbId.value.trim())
                : null,
        });
        actionFeedback.value = { type: 'success', message: data.message };
        isEditingMetadata.value = false;
        emit('changed');
        await fetchOverview();
    } catch {
        actionFeedback.value = {
            type: 'error',
            message: t('collections.update_failed'),
        };
    } finally {
        isSavingMetadata.value = false;
    }
};

// 1-Click Sync TMDb Collections
const syncAllWithTmdb = async () => {
    if (isSyncingTmdb.value) {
        return;
    }
    isSyncingTmdb.value = true;
    syncResult.value = null;
    actionFeedback.value = null;

    try {
        const data = await api.post<ActionResponse>(syncTmdb(), {
            force: false,
        });
        syncResult.value = data;
        actionFeedback.value = { type: 'success', message: data.message };
        emit('changed');
        await fetchOverview();
    } catch {
        actionFeedback.value = {
            type: 'error',
            message: t('collections.sync_failed'),
        };
    } finally {
        isSyncingTmdb.value = false;
    }
};

watch(
    () => props.show,
    (newVal) => {
        if (newVal) {
            fetchOverview();
        }
    },
);

onMounted(() => {
    if (props.show) {
        fetchOverview();
    }
});
</script>

<template>
    <div
        v-if="show"
        class="animate-fadeIn fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-3 backdrop-blur-md sm:p-6"
        @click.self="emit('close')"
    >
        <div
            class="glass-panel border-accent-500/20 from-surface via-surface-raised/95 to-surface relative flex h-[92vh] max-h-[900px] w-full max-w-6xl flex-col overflow-hidden rounded-3xl border bg-gradient-to-br shadow-2xl"
        >
            <!-- Modal Header -->
            <div
                class="flex shrink-0 flex-wrap items-center justify-between gap-4 border-b border-white/10 bg-white/[0.02] p-4 sm:p-6"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="border-accent-500/30 bg-accent-500/20 text-accent-400 flex h-10 w-10 items-center justify-center rounded-2xl border"
                    >
                        <Layers class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2
                                class="text-lg font-black tracking-tight text-white sm:text-xl"
                            >
                                {{ t('collections.studio_title') }}
                            </h2>
                            <span
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs rounded-md border px-2 py-0.5 font-bold tracking-wider uppercase"
                            >
                                Permanent Fix
                            </span>
                        </div>
                        <p class="text-muted-foreground text-xs">
                            {{ t('collections.studio_description') }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    <!-- TMDb Sync Button -->
                    <button
                        @click="syncAllWithTmdb"
                        :disabled="isSyncingTmdb"
                        class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 text-surface flex cursor-pointer items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-black shadow-lg transition disabled:opacity-50"
                        :title="t('collections.sync_all_hint')"
                    >
                        <RefreshCw
                            class="h-3.5 w-3.5"
                            :class="{ 'animate-spin': isSyncingTmdb }"
                        />
                        <span>{{
                            isSyncingTmdb
                                ? t('collections.syncing_tmdb')
                                : t('collections.sync_all')
                        }}</span>
                    </button>

                    <!-- Close Button -->
                    <button
                        :aria-label="t('common.close')"
                        @click="emit('close')"
                        class="text-ink-soft flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl bg-white/10 transition hover:bg-white/20 hover:text-white"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Feedback Banner -->
            <div
                v-if="actionFeedback"
                class="flex items-center justify-between border-b px-6 py-2 text-xs font-semibold transition"
                :class="
                    actionFeedback.type === 'success'
                        ? 'border-success-500/30 bg-success-950/70 text-success-300'
                        : 'border-danger-500/30 bg-danger-950/70 text-danger-300'
                "
            >
                <div class="flex items-center gap-2">
                    <CheckCircle2
                        v-if="actionFeedback.type === 'success'"
                        class="text-success-400 h-4 w-4"
                    />
                    <AlertCircle v-else class="text-danger-400 h-4 w-4" />
                    <span>{{ actionFeedback.message }}</span>
                </div>
                <button
                    @click="actionFeedback = null"
                    class="cursor-pointer text-xs opacity-70 hover:opacity-100"
                >
                    &times;
                </button>
            </div>

            <!-- Modal Body Two-Column Grid -->
            <div class="flex flex-1 flex-col overflow-hidden md:flex-row">
                <!-- LEFT PANEL: Collections List -->
                <div
                    class="bg-surface/40 flex w-full shrink-0 flex-col border-b border-white/10 md:w-80 md:border-e md:border-b-0 lg:w-96"
                >
                    <!-- Search & Filter Controls -->
                    <div class="space-y-2.5 border-b border-white/10 p-3.5">
                        <div class="relative">
                            <Search
                                class="text-muted-foreground absolute start-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2"
                            />
                            <input
                                v-model="searchQuery"
                                type="text"
                                :placeholder="
                                    t('collections.search_collections')
                                "
                                class="focus:border-accent-400 placeholder-ink-soft w-full rounded-xl border border-white/10 bg-black/40 py-1.5 ps-8 pe-3 text-xs text-white focus:outline-none"
                            />
                        </div>

                        <!-- Filter Tabs -->
                        <div
                            class="grid grid-cols-3 gap-1 rounded-xl border border-white/5 bg-black/40 p-1 text-xs font-bold"
                        >
                            <button
                                @click="activeFilter = 'all'"
                                class="cursor-pointer rounded-lg py-1 text-center transition"
                                :class="
                                    activeFilter === 'all'
                                        ? 'bg-accent-500/20 text-accent-300 font-black'
                                        : 'text-muted-foreground hover:text-white'
                                "
                            >
                                {{ t('collections.filter_all_short') }} ({{
                                    collections.length
                                }})
                            </button>
                            <button
                                @click="activeFilter = 'complete'"
                                class="cursor-pointer rounded-lg py-1 text-center transition"
                                :class="
                                    activeFilter === 'complete'
                                        ? 'bg-success-500/20 text-success-300 font-black'
                                        : 'text-muted-foreground hover:text-white'
                                "
                            >
                                {{ t('collections.complete') }}
                            </button>
                            <button
                                @click="activeFilter = 'incomplete'"
                                class="cursor-pointer rounded-lg py-1 text-center transition"
                                :class="
                                    activeFilter === 'incomplete'
                                        ? 'bg-warning-500/20 text-warning-300 font-black'
                                        : 'text-muted-foreground hover:text-white'
                                "
                            >
                                {{ t('collections.filter_gaps') }}
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Collections List -->
                    <div
                        class="custom-scrollbar flex-1 space-y-1.5 overflow-y-auto p-2"
                    >
                        <div
                            v-for="col in filteredCollections"
                            :key="col.slug"
                            @click="selectCollection(col)"
                            class="group flex cursor-pointer items-center gap-3 rounded-2xl border p-2.5 transition"
                            :class="
                                selectedCollection?.slug === col.slug
                                    ? 'border-accent-500/50 bg-accent-950/40 shadow-md'
                                    : 'border-white/5 bg-white/[0.02] hover:border-white/10 hover:bg-white/[0.06]'
                            "
                        >
                            <!-- Mini Poster -->
                            <div
                                class="bg-surface-raised h-14 w-10 shrink-0 overflow-hidden rounded-lg border border-white/10"
                            >
                                <img
                                    v-if="col.poster_path"
                                    :src="col.poster_path"
                                    :alt="col.name"
                                    class="h-full w-full object-cover"
                                    loading="lazy"
                                />
                                <div
                                    v-else
                                    class="text-ink-faint flex h-full w-full items-center justify-center"
                                >
                                    <Film class="h-4 w-4" />
                                </div>
                            </div>

                            <!-- Meta -->
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex items-center justify-between gap-1"
                                >
                                    <h4
                                        class="group-hover:text-accent-400 truncate text-xs font-bold text-white transition-colors"
                                    >
                                        {{ col.name }}
                                    </h4>
                                    <span
                                        v-if="col.is_complete"
                                        class="bg-success-400 h-2 w-2 shrink-0 rounded-full"
                                        :title="t('collections.complete')"
                                    ></span>
                                </div>
                                <div
                                    class="text-muted-foreground text-2xs mt-1 flex items-center gap-2"
                                >
                                    <span
                                        >{{ col.movies_count }}
                                        {{ t('collections.films_lower') }}</span
                                    >
                                    <span
                                        v-if="col.collection_id"
                                        class="text-accent-400/80 font-mono"
                                        >#{{ col.collection_id }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="filteredCollections.length === 0"
                            class="text-ink-muted p-8 text-center text-xs"
                        >
                            {{ t('collections.no_matches') }}
                        </div>
                    </div>
                </div>

                <!-- RIGHT PANEL: Selected Collection Management -->
                <div
                    v-if="selectedCollection"
                    class="custom-scrollbar flex flex-1 flex-col space-y-6 overflow-y-auto p-4 sm:p-6"
                >
                    <!-- Collection Header & Info Banner -->
                    <div
                        class="flex flex-col items-start justify-between gap-6 rounded-3xl border border-white/10 bg-white/[0.03] p-5 sm:flex-row sm:items-center"
                    >
                        <div class="flex items-center gap-4">
                            <div
                                class="bg-surface-raised h-24 w-16 shrink-0 overflow-hidden rounded-xl border border-white/10 shadow-lg"
                            >
                                <img
                                    v-if="selectedCollection.poster_path"
                                    :src="selectedCollection.poster_path"
                                    :alt="selectedCollection.name"
                                    class="h-full w-full object-cover"
                                />
                                <div
                                    v-else
                                    class="text-ink-faint flex h-full w-full items-center justify-center"
                                >
                                    <Film class="h-6 w-6" />
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-xl font-black text-white">
                                        {{ selectedCollection.name }}
                                    </h3>
                                    <span
                                        v-if="selectedCollection.collection_id"
                                        class="border-accent-500/30 bg-accent-500/20 text-accent-300 text-2xs rounded-md border px-2 py-0.5 font-mono font-bold"
                                    >
                                        TMDb #{{
                                            selectedCollection.collection_id
                                        }}
                                    </span>
                                </div>

                                <div
                                    class="text-ink-soft flex items-center gap-3 text-xs"
                                >
                                    <span class="text-accent-400 font-bold"
                                        >{{ selectedCollection.movies_count }}
                                        {{ t('collections.owned') }}</span
                                    >
                                    <span class="text-ink-muted">•</span>
                                    <span v-if="selectedCollection.year_span">{{
                                        selectedCollection.year_span
                                    }}</span>
                                    <span class="text-ink-muted">•</span>
                                    <span
                                        :class="
                                            selectedCollection.is_complete
                                                ? 'text-success-400 font-bold'
                                                : 'text-warning-400 font-bold'
                                        "
                                    >
                                        {{
                                            selectedCollection.is_complete
                                                ? t(
                                                      'collections.complete_percent',
                                                  )
                                                : `${selectedCollection.completion_percentage}% Owned`
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center gap-2">
                            <a
                                :href="`/collections/${selectedCollection.slug}`"
                                target="_blank"
                                class="text-ink-soft flex items-center gap-1.5 rounded-xl border border-white/10 bg-white/5 px-3 py-1.5 text-xs font-bold transition hover:bg-white/10"
                            >
                                <span>{{ t('collections.view_page') }}</span>
                                <ExternalLink class="h-3 w-3" />
                            </a>
                            <button
                                @click="
                                    isEditingMetadata = !isEditingMetadata;
                                    startEditing();
                                "
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 hover:bg-accent-500/30 flex cursor-pointer items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                            >
                                <Edit3 class="h-3 w-3" />
                                <span>{{ t('collections.edit_info') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Metadata Edit Section (Collapsible) -->
                    <div
                        v-if="isEditingMetadata"
                        class="border-accent-500/30 bg-accent-950/20 space-y-3 rounded-2xl border p-4"
                    >
                        <h4
                            class="text-accent-300 text-xs font-black tracking-wider uppercase"
                        >
                            {{ t('collections.edit_metadata_title') }}
                        </h4>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    class="text-muted-foreground text-2xs mb-1 block font-bold uppercase"
                                    >{{
                                        t('collections.collection_name')
                                    }}</label
                                >
                                <input
                                    v-model="editName"
                                    type="text"
                                    class="focus:border-accent-400 w-full rounded-xl border border-white/15 bg-black/50 px-3 py-2 text-xs text-white focus:outline-none"
                                />
                            </div>
                            <div>
                                <label
                                    class="text-muted-foreground text-2xs mb-1 block font-bold uppercase"
                                    >{{
                                        t('collections.tmdb_collection_id')
                                    }}</label
                                >
                                <input
                                    v-model="editTmdbId"
                                    type="text"
                                    placeholder="e.g. 1769700"
                                    class="focus:border-accent-400 w-full rounded-xl border border-white/15 bg-black/50 px-3 py-2 font-mono text-xs text-white focus:outline-none"
                                />
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-2">
                            <button
                                @click="isEditingMetadata = false"
                                class="text-ink-soft cursor-pointer rounded-xl bg-white/10 px-3 py-1.5 text-xs font-bold transition hover:bg-white/20"
                            >
                                {{ t('common.cancel') }}
                            </button>
                            <button
                                @click="saveCollectionMetadata"
                                :disabled="isSavingMetadata"
                                class="bg-accent-500 hover:bg-accent-400 text-surface cursor-pointer rounded-xl px-4 py-1.5 text-xs font-black transition disabled:opacity-50"
                            >
                                {{
                                    isSavingMetadata
                                        ? t('collections.saving')
                                        : t('common.save')
                                }}
                            </button>
                        </div>
                    </div>

                    <!-- Member Movies Section -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4
                                class="flex items-center gap-2 text-sm font-black tracking-wider text-white uppercase"
                            >
                                <Film class="text-accent-400 h-4 w-4" />
                                <span>{{
                                    t('collections.assigned_movies_title')
                                }}</span>
                                <span
                                    class="text-ink-soft rounded-full bg-white/10 px-2 py-0.5 font-mono text-xs"
                                >
                                    {{ selectedCollection.movies.length }}
                                </span>
                            </h4>
                            <span class="text-muted-foreground text-xs">
                                {{ t('collections.assigned_movies_hint') }}
                            </span>
                        </div>

                        <!-- Movies Cards / Rows -->
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div
                                v-for="movie in selectedCollection.movies"
                                :key="movie.id"
                                class="group hover:border-accent-500/40 flex items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/[0.03] p-3 transition"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        class="bg-surface-raised h-14 w-10 shrink-0 overflow-hidden rounded-lg border border-white/10"
                                    >
                                        <img
                                            v-if="movie.poster_path"
                                            :src="movie.poster_path"
                                            :alt="movie.title"
                                            class="h-full w-full object-cover"
                                            loading="lazy"
                                        />
                                        <div
                                            v-else
                                            class="text-ink-faint flex h-full w-full items-center justify-center"
                                        >
                                            <Film class="h-4 w-4" />
                                        </div>
                                    </div>
                                    <div class="min-w-0">
                                        <h5
                                            class="group-hover:text-accent-300 truncate text-xs font-bold text-white transition-colors"
                                            :title="movie.title"
                                        >
                                            {{ movie.title }}
                                        </h5>
                                        <p
                                            v-if="movie.title_ar"
                                            class="text-muted-foreground text-2xs truncate"
                                        >
                                            {{ movie.title_ar }}
                                        </p>
                                        <div
                                            class="text-muted-foreground text-2xs mt-1 flex items-center gap-2"
                                        >
                                            <span v-if="movie.release_year">{{
                                                movie.release_year
                                            }}</span>
                                            <span
                                                v-if="movie.resolution"
                                                class="text-accent-400"
                                                >{{ movie.resolution }}</span
                                            >
                                        </div>
                                    </div>
                                </div>

                                <!-- 1-Click Remove / Detach Button -->
                                <button
                                    @click="detachMovie(movie)"
                                    class="border-danger-500/20 bg-danger-500/10 text-danger-400 hover:bg-danger-500/25 hover:text-danger-300 shrink-0 cursor-pointer rounded-xl border p-2 transition"
                                    :title="
                                        t('collections.remove_from_collection')
                                    "
                                    :aria-label="
                                        t('collections.remove_from_collection')
                                    "
                                >
                                    <Unlink class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="selectedCollection.movies.length === 0"
                            class="text-ink-muted rounded-2xl border border-dashed border-white/10 p-6 text-center text-xs"
                        >
                            {{ t('collections.no_assigned_movies') }}
                        </div>
                    </div>

                    <!-- ADD MOVIE TO COLLECTION -->
                    <div
                        class="space-y-3 rounded-2xl border border-white/10 bg-white/[0.02] p-4"
                    >
                        <div class="flex items-center justify-between">
                            <h4
                                class="text-accent-300 flex items-center gap-1.5 text-xs font-black tracking-wider uppercase"
                            >
                                <Plus class="h-4 w-4" />
                                <span>{{
                                    t('collections.add_from_library')
                                }}</span>
                            </h4>
                        </div>

                        <div class="relative">
                            <Search
                                class="text-muted-foreground absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                            />
                            <input
                                v-model="movieSearchQuery"
                                type="text"
                                :placeholder="
                                    t('collections.search_movie_placeholder')
                                "
                                class="focus:border-accent-400 placeholder-ink-soft w-full rounded-xl border border-white/10 bg-black/40 py-2 ps-9 pe-3 text-xs text-white focus:outline-none"
                            />
                        </div>

                        <!-- Search Dropdown Results -->
                        <div
                            v-if="movieSearchResults.length > 0"
                            class="bg-surface/80 max-h-48 space-y-1.5 overflow-y-auto rounded-xl border border-white/10 p-2"
                        >
                            <div
                                v-for="resMovie in movieSearchResults"
                                :key="resMovie.id"
                                class="flex items-center justify-between gap-2 rounded-xl bg-white/[0.03] p-2 transition hover:bg-white/[0.08]"
                            >
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <div
                                        class="bg-surface-raised h-10 w-7 shrink-0 overflow-hidden rounded"
                                    >
                                        <img
                                            v-if="resMovie.poster_path"
                                            :src="resMovie.poster_path"
                                            class="h-full w-full object-cover"
                                        />
                                    </div>
                                    <div class="min-w-0">
                                        <span
                                            class="block truncate text-xs font-bold text-white"
                                            >{{ resMovie.title }} ({{
                                                resMovie.release_year || 'N/A'
                                            }})</span
                                        >
                                        <span
                                            v-if="resMovie.collection_name"
                                            class="text-warning-400 text-2xs block truncate"
                                        >
                                            {{ t('collections.currently_in') }}
                                            {{ resMovie.collection_name }}
                                        </span>
                                        <span
                                            v-else
                                            class="text-ink-muted text-2xs block"
                                        >
                                            {{
                                                t('collections.standalone_film')
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <button
                                    @click="assignMovieToCollection(resMovie)"
                                    :disabled="isAddingMovie"
                                    class="bg-accent-500 hover:bg-accent-400 text-surface flex shrink-0 cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition disabled:opacity-50"
                                >
                                    <Plus class="h-3 w-3" />
                                    <span>{{ t('collections.assign') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ConfirmModal
            :show="!!movieToDetach"
            type="danger"
            :loading="isDetaching"
            :title="t('collections.remove_movie_title')"
            :message="
                movieToDetach
                    ? t('collections.remove_movie_confirm', {
                          title: movieToDetach.title,
                      })
                    : ''
            "
            :confirm-text="t('collections.remove_confirm')"
            @confirm="confirmDetachMovie"
            @close="movieToDetach = null"
        />
    </div>
</template>
