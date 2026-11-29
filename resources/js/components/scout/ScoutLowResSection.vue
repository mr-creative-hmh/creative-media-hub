<script setup lang="ts">
import { computed } from 'vue';
import {
    ArrowDownUp,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Compass,
    Film,
    Layers,
    RefreshCw,
    Tv,
} from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import {
    buildSeriesUpgradeTorrentPayload,
    buildUpgradeTorrentPayload,
    paginateList,
} from '@/components/scout/scoutHelpers';
import type {
    LowResData,
    LowResSeriesGroup,
    ScoutItem,
    ScoutMediaTypeFilter,
    ScoutTab,
    UpgradeCategory,
} from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';
import { formatBytes } from '@/lib/formatters';

const props = defineProps<{
    activeTab: ScoutTab;
    lowResData: LowResData;
    filteredLowResMovies: ScoutItem[];
    filteredLowResEpisodes: ScoutItem[];
    filteredLowResSeriesGroups: LowResSeriesGroup[];
    filteredPoorQualityItems: ScoutItem[];
    expandedLowResSeries: Record<string, boolean>;
    upgradesLoading: boolean;
}>();

const lowResMediaType = defineModel<ScoutMediaTypeFilter>('lowResMediaType', {
    required: true,
});
const lowResResolution = defineModel<string>('lowResResolution', {
    required: true,
});
const lowResEpisodeView = defineModel<'grouped' | 'individual'>(
    'lowResEpisodeView',
    { required: true },
);
const lowResMoviesPage = defineModel<number>('lowResMoviesPage', {
    required: true,
});
const lowResSeriesPage = defineModel<number>('lowResSeriesPage', {
    required: true,
});
const lowResEpisodesPage = defineModel<number>('lowResEpisodesPage', {
    required: true,
});

const emit = defineEmits<{
    (e: 'fetch-upgrades', forceRefresh: boolean): void;
    (e: 'toggle-series', id: string): void;
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t, isRTL } = useI18n();

const paginatedLowResMovies = computed(() =>
    paginateList(props.filteredLowResMovies, lowResMoviesPage.value, 18),
);
const paginatedLowResSeriesGroups = computed(() =>
    paginateList(props.filteredLowResSeriesGroups, lowResSeriesPage.value, 10),
);
const visibleLowResEpisodes = computed(() => {
    const start = (lowResEpisodesPage.value - 1) * 18;
    return props.filteredLowResEpisodes.slice(start, start + 18);
});

const formatBytesShort = (bytes: number): string => formatBytes(bytes);

const fetchUpgrades = (forceRefresh: boolean) =>
    emit('fetch-upgrades', forceRefresh);

const toggleLowResSeries = (id: string) => emit('toggle-series', id);

const openUpgradeTorrentModal = (item: ScoutItem, category: UpgradeCategory) =>
    emit('open-torrent', buildUpgradeTorrentPayload(item, category));

const openSeriesUpgradeTorrentModal = (group: ScoutItem) =>
    emit('open-torrent', buildSeriesUpgradeTorrentPayload(group));
</script>

<template>
    <div class="space-y-6">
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
                        <div class="flex flex-wrap items-center gap-2">
                            <h2
                                class="text-xl font-black tracking-tight text-white"
                            >
                                {{ t('scout.low_resolution_upgrades_720p') }}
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
                    <span class="text-muted-foreground text-xs font-semibold">{{
                        t('scout.filter_res')
                    }}</span>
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
                        {{ r === 'all' ? t('scout.all_sub_720p') : r }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Movies Grid -->
        <div
            v-if="
                (lowResMediaType === 'all' || lowResMediaType === 'movie') &&
                filteredLowResMovies.length > 0
            "
            class="space-y-3"
        >
            <h3
                class="text-warning-400 flex items-center gap-2 text-sm font-black tracking-wider uppercase"
            >
                <Film class="h-4 w-4" />
                <span>{{ t('scout.library_movies_below_720p') }}</span>
                <span
                    class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-full border px-2 py-0.5 text-[10px]"
                    >{{ filteredLowResMovies.length }}</span
                >
            </h3>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="m in paginatedLowResMovies"
                    :key="`lrm_${m.id}`"
                    class="glass-panel group border-warning-500/20 hover:border-warning-500/50 hover:shadow-warning-500/5 flex items-center justify-between gap-4 rounded-2xl border bg-slate-900/50 p-4 transition hover:shadow-lg"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3.5">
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
                                {{ isRTL && m.title_ar ? m.title_ar : m.title }}
                            </h4>
                            <div
                                class="text-muted-foreground flex flex-wrap items-center gap-2 text-xs"
                            >
                                <span v-if="m.release_year">{{
                                    m.release_year
                                }}</span>
                                <span v-if="m.release_year">•</span>
                                <span class="text-warning-300 font-semibold">{{
                                    m.file_size_human
                                }}</span>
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
                            <div class="flex items-center gap-1.5 pt-0.5">
                                <span
                                    class="border-accent-500/30 bg-accent-500/15 text-accent-300 rounded border px-1.5 py-0.5 text-[10px] font-bold"
                                >
                                    {{ t('scout.target_1080p_bluray') }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <button
                        @click="openUpgradeTorrentModal(m, 'low_resolution')"
                        class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3.5 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                        :title="t('scout.search_1080p_4k_upgrade_torrents')"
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
                (lowResMediaType === 'all' || lowResMediaType === 'episode') &&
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
                    <span>{{ t('scout.tv_episodes_below_720p') }}</span>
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
                        <span>{{ t('scout.individual_episodes') }}</span>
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
                    <div class="flex items-center justify-between gap-4 p-4">
                        <div class="flex min-w-0 flex-1 items-center gap-3.5">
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
                                            ).style.display = 'none')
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
                                            formatBytesShort(group.total_size)
                                        }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <button
                                @click="openSeriesUpgradeTorrentModal(group)"
                                class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                                :title="t('scout.search_1080p_4k_season_pack')"
                            >
                                <Compass class="h-3.5 w-3.5" />
                                <span>{{ t('scout.upgrade_pack') }}</span>
                            </button>

                            <button
                                @click="toggleLowResSeries(group.id)"
                                class="cursor-pointer rounded-xl border border-white/10 bg-white/5 p-2 text-slate-300 transition hover:bg-white/10"
                                :title="t('scout.toggle_episodes')"
                            >
                                <ChevronUp
                                    v-if="expandedLowResSeries[group.id]"
                                    class="h-4 w-4"
                                />
                                <ChevronDown v-else class="h-4 w-4" />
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
                                                ep.video_codec !== 'Unknown'
                                            "
                                            >• {{ ep.video_codec }}</span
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
                        <div class="flex min-w-0 flex-1 items-center gap-3.5">
                            <div class="relative shrink-0">
                                <img
                                    v-if="ep.poster_path || ep.still_path"
                                    :src="ep.still_path || ep.poster_path"
                                    :alt="ep.title"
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
                                    <Tv class="h-6 w-6" />
                                </div>
                                <span
                                    class="py-0.2 bg-warning-500 absolute -end-1.5 -bottom-1.5 rounded px-1.5 text-[9px] font-black text-slate-950 shadow"
                                >
                                    {{ ep.current_resolution }}
                                </span>
                            </div>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex items-center gap-1.5">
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
                                        >{{ ep.file_size_human }}</span
                                    >
                                    <span
                                        v-if="
                                            ep.video_codec &&
                                            ep.video_codec !== 'Unknown'
                                        "
                                        >•</span
                                    >
                                    <span
                                        v-if="
                                            ep.video_codec &&
                                            ep.video_codec !== 'Unknown'
                                        "
                                        class="font-mono text-[10px]"
                                        >{{ ep.video_codec }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <button
                            @click="
                                openUpgradeTorrentModal(ep, 'low_resolution')
                            "
                            class="from-warning-500 to-warning-400 shadow-warning-500/20 hover:from-warning-400 hover:to-warning-300 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r px-3.5 py-2 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
                            :title="t('scout.search_1080p_upgrade_episode')"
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
                    @update:current-page="lowResEpisodesPage = $event"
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
            <CheckCircle2 class="text-success-400 mx-auto h-12 w-12" />
            <h3 class="text-lg font-black text-white">
                {{
                    activeTab === 'all_upgrades'
                        ? t('scout.library_audit_clean_no_upgrades_needed')
                        : t('scout.all_media_meets_hd_quality_standard')
                }}
            </h3>
            <p class="text-muted-foreground mx-auto max-w-md text-xs">
                {{ t('scout.every_movie_and_episode_in_your_library') }}
            </p>
        </div>
    </div>
</template>
