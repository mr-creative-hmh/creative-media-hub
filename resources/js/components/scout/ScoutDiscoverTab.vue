<script setup lang="ts">
import { computed } from 'vue';
import {
    CheckCircle2,
    Compass,
    Eye,
    Film,
    Loader2,
    Search,
    Sparkles,
    Star,
    Tv,
} from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import {
    buildDiscoverTorrentPayload,
    paginateList,
} from '@/components/scout/scoutHelpers';
import type {
    DiscoverMediaType,
    DiscoverStyle,
    ScoutItem,
} from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    discoverResults: ScoutItem[];
    discoverLoading: boolean;
    isTrendingLoading: boolean;
}>();

const discoverQuery = defineModel<string>('discoverQuery', { required: true });
const discoverType = defineModel<DiscoverMediaType>('discoverType', {
    required: true,
});
const discoverStyle = defineModel<DiscoverStyle>('discoverStyle', {
    required: true,
});
const discoverPage = defineModel<number>('discoverPage', { required: true });

const emit = defineEmits<{
    (e: 'inspect', item: ScoutItem): void;
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t } = useI18n();

const filteredDiscoverResults = computed(() => {
    let items = props.discoverResults;
    if (discoverStyle.value === 'animated') {
        items = items.filter((it: ScoutItem) => it.is_animated === true);
    } else if (discoverStyle.value === 'live_action') {
        items = items.filter((it: ScoutItem) => it.is_animated === false);
    }
    return items;
});

const paginatedDiscoverResults = computed(() =>
    paginateList(filteredDiscoverResults.value, discoverPage.value, 18),
);

const openSeriesInspector = (item: ScoutItem) => emit('inspect', item);

const openDiscoverTorrentModal = (item: ScoutItem) =>
    emit('open-torrent', buildDiscoverTorrentPayload(item));
</script>

<template>
    <div class="space-y-6">
        <!-- Discover Control Bar -->
        <div class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6">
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
                            t('scout.search_any_new_movie_or_tv_series_on')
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
                    <div class="cf-shimmer bg-muted/60 h-4 w-4/5 rounded"></div>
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
                                ((e.target as HTMLElement).style.display =
                                    'none')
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
                                    item.owned_episodes_count !== undefined &&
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
                            <span>{{ t('scout.inspect_seasons') }}</span>
                        </button>

                        <!-- Direct Find Torrents Button -->
                        <button
                            @click="openDiscoverTorrentModal(item)"
                            class="tap-area-y bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl py-1.5 text-xs font-black text-slate-950 shadow-md transition active:scale-95"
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
                        ? t('scout.no_items_match_the_selected_style_filter')
                        : t('scout.try_searching_by_english_or_arabic_title')
                }}
            </p>
        </div>
    </div>
</template>
