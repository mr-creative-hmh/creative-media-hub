<script setup lang="ts">
import { ref, computed, watch, defineAsyncComponent } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { formatBytes } from '@/lib/formatters';
import ConfirmModal from '@/components/common/ConfirmModal.vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import PageBanner from '@/components/common/PageBanner.vue';
import { api, isHttpError } from '@/lib/http';
import { index as metadataIndex } from '@/routes/metadata';
import {
    batchEnrich,
    reparse,
    convertType,
    renameFile,
    verifyFile,
    relocateFile,
    deleteItem,
} from '@/routes/api/metadata';

const FixMatchModal = defineAsyncComponent(
    () => import('@/components/media/FixMatchModal.vue'),
);
import {
    Sparkles,
    Search,
    Globe,
    Film,
    Tv,
    RefreshCw,
    CheckCircle2,
    Check,
    Trash2,
    Wand2,
    Repeat,
    ArrowRightLeft,
    AlertTriangle,
    Layers,
    Copy,
    FileVideo,
    Folder,
    FileEdit,
} from '@lucide/vue';

/** A movie or series row as serialised by the Metadata Studio controller. */
interface MetadataItem {
    id: number;
    type: 'movie' | 'series';
    title: string;
    title_ar?: string | null;
    release_year?: number | null;
    poster_path?: string | null;
    file_path?: string | null;
    folder_path?: string | null;
    collection_name?: string | null;
    is_matched?: boolean;
    has_poster?: boolean;
    has_arabic?: boolean;
}

interface VerifyFileResponse {
    success: boolean;
    exists?: boolean;
    size_formatted?: string;
    candidate_path?: string | null;
}

interface RelocateFileResponse {
    success: boolean;
    item?: {
        file_path: string | null;
        folder_path: string | null;
        size?: number;
    };
    series?: { folder_path: string | null };
}

interface MediaActionResponse {
    success: boolean;
    message?: string;
    media?: MetadataItem;
    series?: MetadataItem;
}

const props = defineProps<{
    items: MetadataItem[];
    stats: {
        total_items: number;
        unmatched_count?: number;
        missing_posters_count: number;
        missing_arabic_count: number;
        movies_count: number;
        series_count: number;
    };
    filters: {
        filter?: string;
        search?: string;
        per_page?: number;
    };
    pagination?: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number;
        to: number;
    };
}>();

const { t } = useI18n();

// Local reactive items array
const localItems = ref<MetadataItem[]>([...props.items]);
watch(
    () => props.items,
    (newVal) => {
        localItems.value = [...newVal];
    },
);

const activeFilter = ref(props.filters?.filter || 'all');
const searchQuery = ref(props.filters?.search || '');
const isBatchEnriching = ref(false);
const isOperating = ref(false);
const globalToast = useToast();
const copiedItemId = ref<number | string | null>(null);

// Fix Match Modal State
const selectedItemForFix = ref<MetadataItem | null>(null);
const showFixModal = ref(false);

const confirmModal = ref<{
    show: boolean;
    title: string;
    message: string;
    confirmText: string;
    cancelText?: string;
    type: 'danger' | 'warning' | 'info';
    action: () => Promise<void> | void;
}>({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'danger',
    action: () => {},
});

const showToast = (
    msg: string,
    type: 'success' | 'info' | 'danger' = 'success',
) => {
    if (type === 'danger') {
        globalToast.error(msg);
    } else if (type === 'info') {
        globalToast.info(msg);
    } else {
        globalToast.success(msg);
    }
};

const applyFilter = (filterKey: string) => {
    activeFilter.value = filterKey;
    router.get(
        metadataIndex.url(),
        {
            filter: filterKey,
            search: searchQuery.value || undefined,
            page: 1,
            per_page:
                props.pagination?.per_page || props.filters?.per_page || 24,
        },
        { preserveState: true },
    );
};

const handleSearch = () => {
    router.get(
        metadataIndex.url(),
        {
            filter: activeFilter.value,
            search: searchQuery.value || undefined,
            page: 1,
            per_page:
                props.pagination?.per_page || props.filters?.per_page || 24,
        },
        { preserveState: true },
    );
};

const handlePageChange = (page: number) => {
    router.get(
        metadataIndex.url(),
        {
            filter: activeFilter.value,
            search: searchQuery.value || undefined,
            page,
            per_page:
                props.pagination?.per_page || props.filters?.per_page || 24,
        },
        { preserveState: true, preserveScroll: false },
    );
};

const handlePerPageChange = (perPage: number) => {
    router.get(
        metadataIndex.url(),
        {
            filter: activeFilter.value,
            search: searchQuery.value || undefined,
            page: 1,
            per_page: perPage,
        },
        { preserveState: true, preserveScroll: false },
    );
};

const openFixMatch = (item: MetadataItem) => {
    selectedItemForFix.value = item;
    showFixModal.value = true;
};

const cardVerifications = ref<
    Record<
        string,
        {
            checking?: boolean;
            exists?: boolean;
            size_formatted?: string;
            candidate_path?: string | null;
        }
    >
>({});

const verifyCardDisk = async (item: MetadataItem) => {
    const key = `${item.type}_${item.id}`;
    cardVerifications.value[key] = { checking: true };
    try {
        const data = await api.post<VerifyFileResponse>(
            verifyFile({ type: item.type, id: item.id }),
        );
        if (data.success) {
            cardVerifications.value[key] = {
                checking: false,
                exists: data.exists,
                size_formatted: data.size_formatted,
                candidate_path: data.candidate_path,
            };
        } else {
            cardVerifications.value[key] = { checking: false, exists: false };
        }
    } catch {
        cardVerifications.value[key] = { checking: false, exists: false };
    }
};

const autoRelinkCard = async (item: MetadataItem, newPath: string) => {
    const key = `${item.type}_${item.id}`;
    cardVerifications.value[key] = { checking: true };
    try {
        const data = await api.post<RelocateFileResponse>(
            relocateFile({ type: item.type, id: item.id }),
            { new_path: newPath },
        );
        if (data.success) {
            if (item.type === 'movie' && data.item) {
                item.file_path = data.item.file_path;
                item.folder_path = data.item.folder_path;
            } else if (data.series) {
                item.folder_path = data.series.folder_path;
            }
            cardVerifications.value[key] = {
                checking: false,
                exists: true,
                size_formatted: data.item?.size
                    ? formatBytes(data.item.size)
                    : undefined,
            };
        } else {
            cardVerifications.value[key] = { checking: false, exists: false };
        }
    } catch {
        cardVerifications.value[key] = { checking: false, exists: false };
    }
};

const copyFilePath = async (item: MetadataItem) => {
    const textToCopy = item.file_path || item.folder_path || '';
    if (!textToCopy) {
        return;
    }
    try {
        await navigator.clipboard.writeText(textToCopy);
        copiedItemId.value = item.id;
        setTimeout(() => {
            copiedItemId.value = null;
        }, 2500);
    } catch (e) {
        console.error('Failed to copy', e);
    }
};

const handleItemUpdated = (updatedItem: MetadataItem) => {
    showFixModal.value = false;
    showToast(
        t('metadata_view.updated_success', { title: updatedItem.title }),
        'success',
    );

    // If currently filtered by unmatched/missing and the item is now resolved, remove it locally
    if (
        (activeFilter.value === 'unmatched' && updatedItem.is_matched) ||
        (activeFilter.value === 'missing_posters' && updatedItem.has_poster) ||
        (activeFilter.value === 'missing_arabic' && updatedItem.has_arabic)
    ) {
        localItems.value = localItems.value.filter(
            (i) => !(i.id === updatedItem.id && i.type === updatedItem.type),
        );
    } else {
        const target = localItems.value.find(
            (i) => i.id === updatedItem.id && i.type === updatedItem.type,
        );
        if (target) {
            Object.assign(target, updatedItem);
        }
    }

    // Refresh server state to update all stats and lists
    router.reload({ only: ['items', 'pagination', 'stats'] });
};

/** Server message for a failed request, or the given fallback. */
const errorMessage = (error: unknown, fallback: string): string =>
    isHttpError(error) ? (error.data?.message ?? fallback) : fallback;

const quickReparse = async (item: MetadataItem) => {
    isOperating.value = true;
    try {
        const data = await api.post<MediaActionResponse>(
            reparse({ type: item.type, id: item.id }),
        );
        if (data.success) {
            handleItemUpdated((data.media || data.series) as MetadataItem);
        } else {
            showToast(
                data.message || t('metadata_view.reparse_failed'),
                'danger',
            );
        }
    } catch (e) {
        console.error('Reparse error', e);
        showToast(
            isHttpError(e)
                ? errorMessage(e, t('metadata_view.reparse_failed'))
                : t('metadata_view.reparse_error'),
            'danger',
        );
    } finally {
        isOperating.value = false;
    }
};

const quickConvert = async (item: MetadataItem) => {
    isOperating.value = true;
    try {
        const data = await api.post<MediaActionResponse>(
            convertType({ type: item.type, id: item.id }),
        );
        if (data.success) {
            showToast(
                data.message || t('metadata_view.convert_success'),
                'info',
            );
            router.reload({ only: ['items', 'pagination', 'stats'] });
        } else {
            showToast(
                data.message || t('metadata_view.convert_failed'),
                'danger',
            );
        }
    } catch (e) {
        console.error('Convert error', e);
        if (isHttpError(e)) {
            showToast(
                errorMessage(e, t('metadata_view.convert_failed')),
                'danger',
            );
        }
    } finally {
        isOperating.value = false;
    }
};

const confirmRenameFile = (item: MetadataItem) => {
    const rawPath = item.file_path || item.folder_path || '';
    const oldName = rawPath.split(/[\\/]/).pop() || '';
    const ext = oldName.includes('.') ? '.' + oldName.split('.').pop() : '';
    const cleanTitle = (item.title || 'media')
        .replace(/[\\/:*?"<>|]/g, ' ')
        .trim();
    const newName = `${cleanTitle}${item.release_year ? ` (${item.release_year})` : ''}${item.type === 'movie' ? ext : ''}`;

    const isSeries = item.type === 'series';

    confirmModal.value = {
        show: true,
        title: isSeries
            ? t('metadata_view.rename_series_title')
            : t('metadata_view.rename_movie_title'),
        message: isSeries
            ? t('metadata_view.rename_series_message', { oldName, newName })
            : t('metadata_view.rename_movie_message', { oldName, newName }),
        confirmText: isSeries
            ? t('metadata_view.rename_series_confirm')
            : t('metadata_view.rename_movie_confirm'),
        type: 'info',
        action: async () => {
            confirmModal.value.show = false;
            isOperating.value = true;
            try {
                const data = await api.post<MediaActionResponse>(
                    renameFile({ type: item.type, id: item.id }),
                );
                if (data.success) {
                    showToast(
                        data.message || t('metadata_view.rename_success'),
                        'success',
                    );
                    handleItemUpdated(
                        (data.media || data.series) as MetadataItem,
                    );
                } else {
                    showToast(
                        data.message || t('metadata_view.rename_failed'),
                        'danger',
                    );
                }
            } catch (e) {
                console.error(e);
                showToast(
                    isHttpError(e)
                        ? errorMessage(e, t('metadata_view.rename_failed'))
                        : t('metadata_view.rename_error'),
                    'danger',
                );
            } finally {
                isOperating.value = false;
            }
        },
    };
};

const confirmDeleteItem = (item: MetadataItem) => {
    confirmModal.value = {
        show: true,
        title: t('metadata_view.delete_title'),
        message: t('metadata_view.delete_message', { title: item.title }),
        confirmText: t('metadata_view.delete_confirm'),
        cancelText: t('common.cancel'),
        type: 'danger',
        action: async () => {
            confirmModal.value.show = false;
            isOperating.value = true;
            try {
                const data = await api.delete<MediaActionResponse>(
                    deleteItem({ type: item.type, id: item.id }),
                );
                if (data.success) {
                    showToast(
                        data.message || t('metadata_view.delete_success'),
                        'info',
                    );
                    localItems.value = localItems.value.filter(
                        (i) => !(i.id === item.id && i.type === item.type),
                    );
                    router.reload({ only: ['items', 'pagination', 'stats'] });
                } else {
                    showToast(
                        data.message || t('metadata_view.delete_failed'),
                        'danger',
                    );
                }
            } catch (e) {
                console.error(e);
                showToast(
                    isHttpError(e)
                        ? errorMessage(e, t('metadata_view.delete_failed'))
                        : t('metadata_view.delete_error'),
                    'danger',
                );
            } finally {
                isOperating.value = false;
            }
        },
    };
};

const triggerBatchEnrich = async () => {
    confirmModal.value = {
        show: true,
        title: t('metadata_view.batch_enrich_title'),
        message: t('metadata_view.batch_enrich_message'),
        confirmText: t('metadata_view.batch_enrich_confirm'),
        type: 'info',
        action: async () => {
            confirmModal.value.show = false;
            isBatchEnriching.value = true;
            showToast(t('metadata_view.batch_enrich_running'), 'info');
            try {
                const data = await api.post<{ message?: string }>(
                    batchEnrich(),
                );
                showToast(
                    data.message || t('metadata_view.batch_enrich_finished'),
                    'success',
                );
                router.reload({ only: ['items', 'pagination', 'stats'] });
            } catch (e) {
                console.error(e);
                showToast(t('metadata_view.batch_enrich_error'), 'danger');
            } finally {
                isBatchEnriching.value = false;
            }
        },
    };
};
</script>

<template>
    <div>
        <Head :title="t('metadata_view.page_title')" />

        <div class="mx-auto max-w-7xl space-y-8 pb-24">
            <!-- Header Showcase Hero -->
            <PageBanner
                :icon="Sparkles"
                :title="t('metadata_view.banner_badge')"
                :badge="t('metadata_view.banner_title')"
                :description="t('metadata_view.banner_description')"
            >
                <template #actions>
                    <button
                        type="button"
                        @click="triggerBatchEnrich"
                        :disabled="isBatchEnriching"
                        class="bg-primary text-primary-foreground shadow-primary/25 flex shrink-0 cursor-pointer items-center gap-2.5 rounded-2xl px-6 py-3 text-sm font-black shadow-lg transition hover:brightness-105 active:scale-95 disabled:opacity-50"
                    >
                        <RefreshCw
                            v-if="isBatchEnriching"
                            class="size-4 animate-spin"
                        />
                        <Wand2 v-else class="size-4" />
                        <span>{{ t('metadata_view.auto_fix_all') }}</span>
                    </button>
                </template>
            </PageBanner>

            <!-- Live Quick Stats Counter -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div
                    class="cf-glass border-border/80 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-muted-foreground block text-xs">{{
                        t('metadata_view.stat_total')
                    }}</span>
                    <span
                        class="text-foreground mt-1 block text-xl font-black"
                        >{{ stats.total_items }}</span
                    >
                </div>
                <div
                    class="cf-glass border-warning-500/25 bg-warning-500/5 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-warning-300 block text-xs">{{
                        t('metadata_view.unmatched')
                    }}</span>
                    <span
                        class="text-warning-400 mt-1 block text-xl font-black"
                        >{{ stats.unmatched_count ?? 0 }}</span
                    >
                </div>
                <div
                    class="cf-glass border-danger-500/25 bg-danger-500/5 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-danger-300 block text-xs">{{
                        t('metadata_view.missing_posters')
                    }}</span>
                    <span
                        class="text-danger-400 mt-1 block text-xl font-black"
                        >{{ stats.missing_posters_count }}</span
                    >
                </div>
                <div
                    class="cf-glass border-primary/25 bg-primary/5 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-primary block text-xs">{{
                        t('metadata_view.missing_arabic')
                    }}</span>
                    <span class="text-primary mt-1 block text-xl font-black">{{
                        stats.missing_arabic_count
                    }}</span>
                </div>
                <div
                    class="cf-glass border-border/80 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-muted-foreground block text-xs">{{
                        t('metadata_view.stat_movies')
                    }}</span>
                    <span
                        class="text-foreground mt-1 block text-xl font-black"
                        >{{ stats.movies_count }}</span
                    >
                </div>
                <div
                    class="cf-glass border-border/80 rounded-2xl border p-3.5 tabular-nums"
                >
                    <span class="text-muted-foreground block text-xs">{{
                        t('metadata_view.stat_series')
                    }}</span>
                    <span
                        class="text-foreground mt-1 block text-xl font-black"
                        >{{ stats.series_count }}</span
                    >
                </div>
            </div>

            <!-- Triage Filters & Search Bar -->
            <div
                class="flex flex-col items-center justify-between gap-4 md:flex-row"
            >
                <!-- Filter Tabs -->
                <div
                    class="cf-glass border-border/80 flex w-full flex-wrap items-center gap-1.5 rounded-2xl border p-1.5 md:w-auto"
                >
                    <button
                        type="button"
                        @click="applyFilter('all')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'all'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.filter_all') }}
                    </button>
                    <button
                        type="button"
                        @click="applyFilter('unmatched')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'unmatched'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.unmatched') }}
                        <span
                            v-if="stats.unmatched_count"
                            class="py-0.2 ms-1 rounded-full bg-black/25 px-1.5 text-[11px] tabular-nums"
                        >
                            {{ stats.unmatched_count }}
                        </span>
                    </button>
                    <button
                        type="button"
                        @click="applyFilter('missing_posters')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'missing_posters'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.missing_posters') }}
                    </button>
                    <button
                        type="button"
                        @click="applyFilter('missing_arabic')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'missing_arabic'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.missing_arabic') }}
                    </button>
                    <button
                        type="button"
                        @click="applyFilter('movies')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'movies'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.filter_movies') }}
                    </button>
                    <button
                        type="button"
                        @click="applyFilter('series')"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="
                            activeFilter === 'series'
                                ? 'bg-primary text-primary-foreground shadow-primary/20 shadow-md'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ t('metadata_view.filter_series') }}
                    </button>
                </div>

                <!-- Instant Search Input -->
                <div class="relative w-full md:w-80">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2"
                    />
                    <input
                        v-model="searchQuery"
                        :aria-label="t('common.search')"
                        @keyup.enter="handleSearch"
                        type="text"
                        :placeholder="t('metadata_view.search_placeholder')"
                        class="cf-field w-full rounded-2xl py-2.5 ps-10 pe-4 font-mono text-xs"
                    />
                </div>
            </div>

            <!-- Items List Container -->
            <div v-if="localItems.length > 0" class="space-y-4">
                <div
                    v-for="item in localItems"
                    :key="`${item.type}-${item.id}`"
                    class="cf-glass border-border/80 hover:border-primary/45 group flex flex-col gap-3 rounded-3xl border p-4 transition"
                >
                    <!-- Top Row: Poster, Title & Actions -->
                    <div
                        class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center"
                    >
                        <!-- Left: Poster + Core Info -->
                        <div class="flex min-w-0 flex-1 items-center gap-4">
                            <!-- Poster Preview -->
                            <div
                                class="bg-surface relative aspect-[2/3] w-14 shrink-0 overflow-hidden rounded-xl border border-white/10 shadow-md"
                            >
                                <img
                                    v-if="item.poster_path"
                                    :src="item.poster_path"
                                    :alt="item.title"
                                    class="h-full w-full object-cover"
                                    loading="lazy"
                                />
                                <div
                                    v-else
                                    class="bg-surface-raised text-ink-faint flex h-full w-full items-center justify-center"
                                >
                                    <Film
                                        v-if="item.type === 'movie'"
                                        class="text-accent-400/50 h-5 w-5"
                                    />
                                    <Tv
                                        v-else
                                        class="text-accent-400/50 h-5 w-5"
                                    />
                                </div>

                                <!-- Match Status Dot -->
                                <div
                                    class="absolute end-1 top-1 h-2.5 w-2.5 rounded-full border border-black/80 shadow-sm"
                                    :class="
                                        item.is_matched
                                            ? 'bg-success-400 shadow-success-400/50'
                                            : 'bg-warning-400 animate-pulse'
                                    "
                                    :title="
                                        item.is_matched
                                            ? t('metadata_view.tmdb_matched')
                                            : t(
                                                  'metadata_view.unmatched_pending',
                                              )
                                    "
                                ></div>
                            </div>

                            <!-- Title & Metadata Badges -->
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-md px-2 py-0.5 text-[11px] font-black uppercase"
                                        :class="
                                            item.type === 'series'
                                                ? 'border-accent-500/30 bg-accent-500/20 text-accent-300 border'
                                                : 'border-accent-500/30 bg-accent-500/20 text-accent-300 border'
                                        "
                                    >
                                        {{
                                            item.type === 'series'
                                                ? t('metadata_view.type_series')
                                                : t('metadata_view.type_movie')
                                        }}
                                    </span>

                                    <h3
                                        class="group-hover:text-accent-400 truncate text-sm font-bold text-white transition-colors"
                                    >
                                        {{ item.title }}
                                    </h3>

                                    <span
                                        v-if="item.title_ar"
                                        class="text-accent-300 truncate text-xs font-medium"
                                        dir="rtl"
                                    >
                                        ({{ item.title_ar }})
                                    </span>

                                    <span
                                        v-if="item.release_year"
                                        class="text-ink-soft rounded bg-white/[0.06] px-1.5 py-0.5 text-[11px] font-semibold"
                                    >
                                        {{ item.release_year }}
                                    </span>
                                </div>

                                <!-- Status Badges -->
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-bold"
                                        :class="
                                            item.is_matched
                                                ? 'border-success-500/20 bg-success-500/10 text-success-400 border'
                                                : 'border-warning-500/30 bg-warning-500/10 text-warning-300 border'
                                        "
                                    >
                                        <CheckCircle2
                                            v-if="item.is_matched"
                                            class="h-3 w-3"
                                        />
                                        <AlertTriangle v-else class="h-3 w-3" />
                                        <span>{{
                                            item.is_matched
                                                ? t(
                                                      'metadata_view.tmdb_matched',
                                                  )
                                                : t('metadata_view.unmatched')
                                        }}</span>
                                    </span>

                                    <span
                                        class="flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-bold"
                                        :class="
                                            item.has_arabic
                                                ? 'border-accent-500/20 bg-accent-500/10 text-accent-300 border'
                                                : 'text-muted-foreground border border-white/10 bg-white/[0.05]'
                                        "
                                    >
                                        <Globe class="h-3 w-3" />
                                        <span>{{
                                            item.has_arabic
                                                ? t(
                                                      'metadata_view.arabic_ready',
                                                  )
                                                : t('metadata_view.no_arabic')
                                        }}</span>
                                    </span>

                                    <span
                                        v-if="item.collection_name"
                                        class="border-accent-500/20 bg-accent-500/10 text-accent-300 inline-flex items-center gap-1 rounded border px-2 py-0.5 text-[11px] font-bold"
                                    >
                                        <Layers class="h-2.5 w-2.5" />
                                        <span>{{ item.collection_name }}</span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Right: Action Buttons -->
                        <div
                            class="flex shrink-0 items-center gap-2 self-end md:self-center"
                        >
                            <!-- Rename File on Disk -->
                            <button
                                @click="confirmRenameFile(item)"
                                :disabled="isOperating"
                                class="border-success-500/20 bg-success-500/10 text-success-300 hover:bg-success-500/20 cursor-pointer rounded-xl border p-2.5 text-xs font-bold transition"
                                :title="t('metadata_view.rename_hint')"
                                :aria-label="t('metadata_view.rename_hint')"
                            >
                                <FileEdit class="h-4 w-4" />
                            </button>

                            <!-- Quick Re-Parse -->
                            <button
                                @click="quickReparse(item)"
                                :disabled="isOperating"
                                class="hover:text-accent-300 text-ink-soft cursor-pointer rounded-xl border border-white/10 bg-white/[0.05] p-2.5 text-xs font-bold transition hover:bg-white/[0.1]"
                                :title="t('metadata_view.reparse_hint')"
                                :aria-label="t('metadata_view.reparse_hint')"
                            >
                                <Repeat class="h-4 w-4" />
                            </button>

                            <!-- Quick Convert Type -->
                            <button
                                @click="quickConvert(item)"
                                :disabled="isOperating"
                                class="border-accent-500/20 bg-accent-500/10 text-accent-300 hover:bg-accent-500/20 cursor-pointer rounded-xl border p-2.5 text-xs font-bold transition"
                                :title="
                                    item.type === 'movie'
                                        ? t('metadata_view.convert_to_series')
                                        : t('metadata_view.convert_to_movie')
                                "
                                :aria-label="
                                    item.type === 'movie'
                                        ? t('metadata_view.convert_to_series')
                                        : t('metadata_view.convert_to_movie')
                                "
                            >
                                <ArrowRightLeft class="h-4 w-4" />
                            </button>

                            <!-- Delete Index from Library -->
                            <button
                                @click="confirmDeleteItem(item)"
                                :disabled="isOperating"
                                class="border-danger-500/20 bg-danger-500/10 text-danger-400 hover:bg-danger-500/20 hover:text-danger-300 cursor-pointer rounded-xl border p-2.5 text-xs font-bold transition"
                                :title="t('metadata_view.remove_hint')"
                                :aria-label="t('metadata_view.remove_hint')"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>

                            <!-- Fix Match Modal Trigger -->
                            <button
                                type="button"
                                @click="openFixMatch(item)"
                                class="bg-primary text-primary-foreground shadow-primary/20 flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2.5 text-xs font-black shadow-md transition hover:brightness-105 active:scale-95"
                            >
                                <Wand2 class="size-3.5" />
                                <span>{{ t('metadata_view.fix_match') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Bottom Row: Full Physical Storage File Path Box (Un-truncated, Fully Visible & Copyable) -->
                    <div
                        class="bg-surface/80 flex items-center justify-between gap-3 rounded-2xl border border-white/5 p-2.5 shadow-inner transition-colors hover:border-white/10"
                    >
                        <div
                            class="flex min-w-0 flex-1 items-start gap-2 overflow-hidden sm:items-center"
                        >
                            <FileVideo
                                v-if="item.type === 'movie'"
                                class="text-accent-400 mt-0.5 h-3.5 w-3.5 shrink-0 sm:mt-0"
                            />
                            <Folder
                                v-else
                                class="text-accent-400 mt-0.5 h-3.5 w-3.5 shrink-0 sm:mt-0"
                            />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="text-ink-soft block font-mono text-xs leading-relaxed break-all select-all"
                                >
                                    {{
                                        item.file_path ||
                                        item.folder_path ||
                                        'No Path'
                                    }}
                                </span>
                            </div>
                        </div>
                        <button
                            @click="copyFilePath(item)"
                            type="button"
                            class="tap-area-y hover:border-accent-500/30 text-ink-soft flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-white/5 bg-white/[0.06] px-2.5 py-1 text-xs font-semibold transition hover:bg-white/[0.12] active:scale-95"
                            :title="t('metadata_view.copy_path_hint')"
                        >
                            <Check
                                v-if="copiedItemId === item.id"
                                class="text-success-400 h-3 w-3"
                            />
                            <Copy
                                v-else
                                class="text-muted-foreground h-3 w-3"
                            />
                            <span>{{
                                copiedItemId === item.id
                                    ? t('metadata_view.copied')
                                    : t('metadata_view.copy')
                            }}</span>
                        </button>
                    </div>
                </div>

                <ClientPagination
                    :current-page="pagination?.current_page ?? 1"
                    :total-items="pagination?.total ?? localItems.length"
                    :per-page="pagination?.per_page ?? 24"
                    :per-page-options="[12, 24, 48, 100]"
                    :scroll-to-top="true"
                    @update:current-page="handlePageChange"
                    @update:per-page="handlePerPageChange"
                />
            </div>

            <!-- Empty State -->
            <div
                v-else
                class="space-y-4 rounded-3xl border border-dashed border-white/10 p-16 text-center"
            >
                <div
                    class="bg-surface-raised text-ink-faint mx-auto flex h-16 w-16 items-center justify-center rounded-full border border-white/10"
                >
                    <CheckCircle2 class="text-success-400 h-8 w-8" />
                </div>
                <h3 class="text-xl font-bold text-white">
                    {{ t('metadata_view.empty_title') }}
                </h3>
                <p class="text-muted-foreground mx-auto max-w-md text-sm">
                    {{ t('metadata_view.empty_description') }}
                </p>
            </div>
        </div>

        <!-- Fix Match Studio Modal -->
        <FixMatchModal
            v-if="showFixModal"
            :show="showFixModal"
            :item="selectedItemForFix"
            :type="selectedItemForFix?.type"
            @close="showFixModal = false"
            @updated="handleItemUpdated"
            @deleted="confirmDeleteItem"
        />

        <!-- Confirm Modal Dialog -->
        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            :confirm-text="confirmModal.confirmText"
            :cancel-text="confirmModal.cancelText"
            :type="confirmModal.type"
            @confirm="confirmModal.action"
            @close="confirmModal.show = false"
            @cancel="confirmModal.show = false"
        />
    </div>
</template>
