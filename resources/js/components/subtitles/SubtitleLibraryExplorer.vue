<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import TableRowSkeleton from '@/components/common/skeletons/TableRowSkeleton.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/i18n/useI18n';
import { useToast } from '@/composables/useToast';
import { api, isHttpError } from '@/lib/http';
import {
    library as libraryRoute,
    series as seriesDetailsRoute,
} from '@/routes/api/subtitles';
import type {
    EpisodeSubtitleRow,
    LibraryMediaRow,
    SeriesDetailsResponse,
    SubtitleInspectorTarget,
} from '@/types/subtitles';
import {
    AlertTriangle,
    ChevronDown,
    ChevronRight,
    Download,
    Film,
    Search,
    Settings2,
    Tv,
} from '@lucide/vue';

const emit = defineEmits<{
    (e: 'inspect', target: SubtitleInspectorTarget): void;
    (e: 'batch-acquire-series', seriesId: number, seasonNumber?: number): void;
}>();

const { t } = useI18n();
const toast = useToast();

const items = ref<LibraryMediaRow[]>([]);
const isLoading = ref(true);
const search = ref('');
const mediaType = ref<'all' | 'movie' | 'series'>('all');
const statusFilter = ref<'all' | 'missing_ar' | 'has_issues' | 'complete'>(
    'all',
);
const languageFilter = ref('');
const currentPage = ref(1);
const perPage = ref(24);
const totalItems = ref(0);

const expandedSeriesId = ref<number | null>(null);
const loadingSeriesId = ref<number | null>(null);
const seriesDetailsCache = ref<Record<number, SeriesDetailsResponse>>({});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

const fetchLibrary = async () => {
    isLoading.value = true;
    try {
        const res = await api.get<{
            data: LibraryMediaRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
        }>(libraryRoute(), {
            query: {
                type: mediaType.value,
                status: statusFilter.value,
                search: search.value.trim() || undefined,
                language: languageFilter.value.trim() || undefined,
                page: currentPage.value,
                per_page: perPage.value,
            },
        });
        items.value = res.data;
        totalItems.value = res.meta.total;
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        isLoading.value = false;
    }
};

const loadSeriesDetails = async (seriesId: number, force = false) => {
    if (!force && seriesDetailsCache.value[seriesId]) {
        return;
    }
    loadingSeriesId.value = seriesId;
    try {
        const details = await api.get<SeriesDetailsResponse>(
            seriesDetailsRoute(seriesId),
        );
        seriesDetailsCache.value[seriesId] = details;
    } catch (e) {
        toast.error(isHttpError(e) ? e.message : t('subtitles.error'));
    } finally {
        loadingSeriesId.value = null;
    }
};

const toggleSeriesExpand = async (row: LibraryMediaRow) => {
    if (expandedSeriesId.value === row.id) {
        expandedSeriesId.value = null;
        return;
    }
    expandedSeriesId.value = row.id;
    await loadSeriesDetails(row.id);
};

const refreshExplorer = async (updatedSeriesId?: number) => {
    await fetchLibrary();
    if (expandedSeriesId.value !== null) {
        await loadSeriesDetails(
            updatedSeriesId ?? expandedSeriesId.value,
            true,
        );
    }
};

defineExpose({ refreshExplorer });

const inspectMovie = (row: LibraryMediaRow) => {
    emit('inspect', {
        kind: 'movie',
        id: row.id,
        title: row.title,
        subtitle: row.year ? String(row.year) : undefined,
        subtitles: row.subtitles,
    });
};

const inspectEpisode = (ep: EpisodeSubtitleRow) => {
    const s = String(ep.season_number).padStart(2, '0');
    const e = String(ep.episode_number).padStart(2, '0');
    emit('inspect', {
        kind: 'episode',
        id: ep.id,
        title: `${ep.series_title} — S${s}E${e}`,
        subtitle: ep.title,
        subtitles: ep.subtitles,
    });
};

watch([mediaType, statusFilter, languageFilter], () => {
    currentPage.value = 1;
    void fetchLibrary();
});

watch(search, () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    debounceTimer = setTimeout(() => {
        currentPage.value = 1;
        void fetchLibrary();
    }, 300);
});

watch([currentPage, perPage], () => {
    void fetchLibrary();
});

onMounted(() => {
    void fetchLibrary();
});
</script>

<template>
    <div class="space-y-4">
        <!-- Filter Controls -->
        <div
            class="cf-glass border-border/70 flex flex-wrap items-center gap-3 rounded-2xl border p-3.5"
        >
            <div class="relative min-w-56 flex-1">
                <Search
                    class="text-muted-foreground pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2"
                />
                <input
                    v-model="search"
                    type="text"
                    :placeholder="
                        t('subtitles_view.explorer_search_placeholder')
                    "
                    class="border-border/70 bg-background/80 w-full rounded-xl border py-2 ps-9 pe-3 text-xs"
                />
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <Button
                    v-for="tab in ['all', 'movie', 'series'] as const"
                    :key="tab"
                    size="sm"
                    :variant="mediaType === tab ? 'default' : 'outline'"
                    @click="mediaType = tab"
                >
                    {{
                        tab === 'all'
                            ? t('subtitles.all_media_types')
                            : tab === 'movie'
                              ? t('subtitles.movies_only')
                              : t('subtitles.series')
                    }}
                </Button>
            </div>

            <select
                v-model="statusFilter"
                class="border-border/70 bg-background/80 rounded-xl border px-3 py-2 text-xs font-semibold"
            >
                <option value="all">{{ t('subtitles.all_status') }}</option>
                <option value="missing_ar">
                    {{ t('subtitles.missing_arabic') }}
                </option>
                <option value="has_issues">
                    {{ t('subtitles_view.filter_has_issues') }}
                </option>
                <option value="complete">
                    {{ t('subtitles_view.filter_ar_ready') }}
                </option>
            </select>

            <input
                v-model="languageFilter"
                type="text"
                maxlength="5"
                :placeholder="t('subtitles_view.lang_code_filter')"
                class="border-border/70 bg-background/80 w-24 rounded-xl border px-2.5 py-2 font-mono text-xs uppercase"
            />
        </div>

        <!-- Loading Skeletons -->
        <div v-if="isLoading" class="space-y-2.5">
            <TableRowSkeleton v-for="n in 6" :key="n" />
        </div>

        <EmptyState
            v-else-if="items.length === 0"
            :icon="Film"
            :title="t('subtitles_view.explorer_empty_title')"
            :description="t('subtitles.no_items_match_your_filter_criteria')"
            size="compact"
        />

        <!-- Explorer Cards -->
        <div v-else class="space-y-2.5">
            <div
                v-for="row in items"
                :key="`${row.kind}-${row.id}`"
                class="cf-glass border-border/70 overflow-hidden rounded-2xl border"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 p-4"
                    :class="{
                        'hover:bg-card/60 cursor-pointer transition':
                            row.kind === 'series',
                    }"
                    @click="row.kind === 'series' && toggleSeriesExpand(row)"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <div
                            class="bg-primary/10 text-primary flex size-10 shrink-0 items-center justify-center rounded-xl"
                        >
                            <Tv v-if="row.kind === 'series'" class="size-5" />
                            <Film v-else class="size-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    dir="auto"
                                    class="truncate text-sm font-bold"
                                >
                                    {{ row.title }}
                                </span>
                                <span
                                    v-if="row.year"
                                    class="text-muted-foreground text-xs"
                                >
                                    ({{ row.year }})
                                </span>
                                <span
                                    v-if="row.issue_count > 0"
                                    class="bg-destructive/15 text-destructive inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold"
                                >
                                    <AlertTriangle class="h-3 w-3" />
                                    {{ row.issue_count }}
                                </span>
                            </div>

                            <div
                                class="text-muted-foreground mt-1 flex flex-wrap items-center gap-3 text-xs"
                            >
                                <span>
                                    {{
                                        t('subtitles_view.tracks_count', {
                                            count: row.track_count,
                                        })
                                    }}
                                </span>
                                <template v-if="row.kind === 'series'">
                                    <span>
                                        AR {{ row.ar_covered }}/{{
                                            row.episodes_count ?? 0
                                        }}
                                    </span>
                                    <span>
                                        EN {{ row.en_covered }}/{{
                                            row.episodes_count ?? 0
                                        }}
                                    </span>
                                </template>
                                <template v-else>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-[11px] font-bold"
                                        :class="
                                            row.has_arabic
                                                ? 'bg-success-500/20 text-success-400'
                                                : 'bg-warning-500/20 text-warning-400'
                                        "
                                    >
                                        AR {{ row.has_arabic ? '✓' : '✕' }}
                                    </span>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-[11px] font-bold"
                                        :class="
                                            row.has_english
                                                ? 'bg-info-500/20 text-info-300'
                                                : 'bg-muted text-muted-foreground'
                                        "
                                    >
                                        EN {{ row.has_english ? '✓' : '✕' }}
                                    </span>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <Button
                            v-if="
                                row.kind === 'series' &&
                                (row.episodes_count ?? 0) > row.ar_covered
                            "
                            size="sm"
                            variant="outline"
                            @click.stop="emit('batch-acquire-series', row.id)"
                        >
                            <Download class="me-1.5 h-3.5 w-3.5" />
                            {{ t('subtitles_view.acquire_missing_ar') }}
                        </Button>
                        <Button
                            v-if="row.kind === 'movie'"
                            size="sm"
                            variant="secondary"
                            @click="inspectMovie(row)"
                        >
                            <Settings2 class="me-1.5 h-3.5 w-3.5" />
                            {{ t('subtitles_view.inspect_btn') }}
                        </Button>
                        <span
                            v-else
                            class="text-muted-foreground rounded-lg p-1.5"
                        >
                            <ChevronDown
                                v-if="expandedSeriesId === row.id"
                                class="h-4 w-4"
                            />
                            <ChevronRight v-else class="h-4 w-4" />
                        </span>
                    </div>
                </div>

                <!-- Expanded Series Seasons & Episodes -->
                <div
                    v-if="row.kind === 'series' && expandedSeriesId === row.id"
                    class="border-border/60 bg-background/40 space-y-3 border-t p-4"
                >
                    <div
                        v-if="loadingSeriesId === row.id"
                        class="space-y-2 py-2"
                    >
                        <TableRowSkeleton v-for="n in 3" :key="n" />
                    </div>
                    <template v-else-if="seriesDetailsCache[row.id]">
                        <div
                            v-for="season in seriesDetailsCache[row.id].seasons"
                            :key="season.id"
                            class="border-border/60 bg-card/50 space-y-2.5 rounded-xl border p-3"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="text-xs font-bold">
                                    {{
                                        t('subtitles_view.season_label', {
                                            num: season.season_number,
                                        })
                                    }}
                                    <span class="text-muted-foreground ms-2">
                                        (AR {{ season.ar_covered }}/{{
                                            season.episodes_count
                                        }}
                                        • EN {{ season.en_covered }}/{{
                                            season.episodes_count
                                        }})
                                    </span>
                                </div>
                                <Button
                                    v-if="
                                        season.episodes_count >
                                        season.ar_covered
                                    "
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        emit(
                                            'batch-acquire-series',
                                            row.id,
                                            season.season_number,
                                        )
                                    "
                                >
                                    <Download class="me-1 h-3 w-3" />
                                    {{ t('subtitles_view.acquire_season_ar') }}
                                </Button>
                            </div>

                            <div
                                class="grid grid-cols-1 gap-1.5 md:grid-cols-2"
                            >
                                <button
                                    v-for="ep in season.episodes"
                                    :key="ep.id"
                                    type="button"
                                    class="border-border/50 bg-background/60 hover:border-primary/50 flex items-center justify-between gap-2 rounded-xl border px-3 py-2 text-start text-xs transition"
                                    @click="inspectEpisode(ep)"
                                >
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate font-semibold">
                                            S{{
                                                String(
                                                    ep.season_number,
                                                ).padStart(2, '0')
                                            }}E{{
                                                String(
                                                    ep.episode_number,
                                                ).padStart(2, '0')
                                            }}
                                            · {{ ep.title }}
                                        </div>
                                        <div
                                            class="text-muted-foreground mt-0.5 flex flex-wrap items-center gap-1"
                                        >
                                            <span
                                                v-for="sub in ep.subtitles.slice(
                                                    0,
                                                    6,
                                                )"
                                                :key="sub.id"
                                                class="rounded bg-white/10 px-1 font-mono text-[10px] uppercase"
                                                :class="{
                                                    'text-destructive':
                                                        sub.has_issue,
                                                }"
                                            >
                                                {{ sub.language }}
                                            </span>
                                            <span
                                                v-if="ep.subtitles.length > 6"
                                                class="text-[10px]"
                                            >
                                                +{{ ep.subtitles.length - 6 }}
                                            </span>
                                        </div>
                                    </div>
                                    <div
                                        class="flex shrink-0 items-center gap-1.5"
                                    >
                                        <AlertTriangle
                                            v-if="ep.issue_count > 0"
                                            class="text-destructive h-3.5 w-3.5"
                                        />
                                        <span
                                            class="rounded px-1.5 py-0.5 text-[10px] font-bold"
                                            :class="
                                                ep.has_arabic
                                                    ? 'bg-success-500/20 text-success-400'
                                                    : 'bg-warning-500/20 text-warning-400'
                                            "
                                        >
                                            AR
                                        </span>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <ClientPagination
            v-if="totalItems > 0"
            v-model:current-page="currentPage"
            v-model:per-page="perPage"
            :total-items="totalItems"
            :per-page-options="[12, 24, 48]"
            scroll-to-top
        />
    </div>
</template>
