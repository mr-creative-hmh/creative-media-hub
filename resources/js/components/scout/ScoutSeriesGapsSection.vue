<script setup lang="ts">
import { computed } from 'vue';
import { CheckCircle2, ChevronDown, ChevronUp, Compass, Tv } from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { paginateList } from '@/components/scout/scoutHelpers';
import type { ScoutItem } from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    seriesGaps: ScoutItem[];
    expandedSeries: Record<number, boolean>;
}>();

const seriesGapsPage = defineModel<number>('seriesGapsPage', {
    required: true,
});

const emit = defineEmits<{
    (e: 'toggle-series', seriesId: number): void;
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t, isRTL } = useI18n();

const paginatedSeriesGaps = computed(() =>
    paginateList(props.seriesGaps, seriesGapsPage.value, 10),
);

const toggleSeriesAccordion = (seriesId: number) =>
    emit('toggle-series', seriesId);

const openTorrentModal = (item: ScoutItem) => emit('open-torrent', item);
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <Tv class="text-accent-400 h-5 w-5" />
                <h2 class="text-xl font-black tracking-tight text-white">
                    {{ t('scout.tv_series_with_missing_content') }}
                </h2>
            </div>
            <span class="text-muted-foreground text-xs font-bold">
                {{ seriesGaps.length }}
                {{ t('scout.series_2') }}
            </span>
        </div>

        <!-- Series Cards Grid -->
        <div
            v-if="seriesGaps.length > 0"
            class="grid grid-cols-1 gap-6 lg:grid-cols-2"
        >
            <div
                v-for="sg in paginatedSeriesGaps"
                :key="sg.series_id"
                class="glass-panel hover:border-accent-500/30 flex flex-col justify-between space-y-5 overflow-hidden rounded-3xl border border-white/10 bg-slate-900/40 p-6 transition"
            >
                <!-- Show Header -->
                <div class="flex items-start gap-4">
                    <img
                        v-if="sg.poster_path"
                        :src="sg.poster_path"
                        :alt="sg.series_title"
                        class="h-28 w-20 shrink-0 rounded-2xl border border-white/10 object-cover shadow-lg"
                        loading="lazy"
                        @error="
                            (e: Event) =>
                                ((e.target as HTMLElement).style.display =
                                    'none')
                        "
                    />
                    <div
                        v-else
                        class="flex h-28 w-20 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-slate-950 text-slate-600"
                    >
                        <Tv class="h-8 w-8" />
                    </div>

                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="truncate text-lg font-black text-white">
                                {{ sg.series_title }}
                            </h3>
                            <span
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 shrink-0 rounded-full border px-2.5 py-0.5 text-xs font-black"
                            >
                                {{ sg.completion_percent }}%
                            </span>
                        </div>
                        <p
                            v-if="sg.series_title_ar"
                            class="text-muted-foreground truncate text-xs"
                        >
                            {{ sg.series_title_ar }}
                        </p>

                        <!-- Completion Bar -->
                        <div class="space-y-1 pt-1">
                            <div
                                class="h-2 w-full overflow-hidden rounded-full border border-white/5 bg-slate-950"
                            >
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="
                                        sg.completion_percent >= 90
                                            ? 'from-accent-500 to-success-400 bg-gradient-to-r'
                                            : 'from-warning-500 to-accent-400 bg-gradient-to-r'
                                    "
                                    :style="{
                                        width: `${sg.completion_percent}%`,
                                    }"
                                ></div>
                            </div>
                            <div
                                class="text-muted-foreground flex items-center justify-between text-[11px] font-semibold"
                            >
                                <span
                                    >{{ sg.local_episodes_count }}
                                    {{ t('scout.episodes_owned') }}</span
                                >
                                <span class="text-warning-400 font-bold">
                                    {{ sg.missing_episodes_count }}
                                    {{ t('scout.missing') }}
                                    <span v-if="sg.missing_seasons_count > 0">
                                        +
                                        {{ sg.missing_seasons_count }}
                                        {{ t('common.seasons') }}
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Missing Content Breakdown -->
                <div class="space-y-2.5 border-t border-white/5 pt-2">
                    <div
                        class="flex items-center justify-between text-xs font-bold text-slate-300"
                    >
                        <span>{{ t('scout.available_missing_content') }}</span>
                        <button
                            v-if="sg.missing_episodes.length > 2"
                            @click="toggleSeriesAccordion(sg.series_id)"
                            class="text-accent-400 hover:text-accent-300 flex cursor-pointer items-center gap-1 text-[11px]"
                        >
                            <span>{{
                                expandedSeries[sg.series_id]
                                    ? t('scout.show_less')
                                    : t('scout.show_all_count', {
                                          count: sg.missing_episodes.length,
                                      })
                            }}</span>
                            <component
                                :is="
                                    expandedSeries[sg.series_id]
                                        ? ChevronUp
                                        : ChevronDown
                                "
                                class="h-3.5 w-3.5"
                            />
                        </button>
                    </div>

                    <!-- Missing Entire Seasons (Distinct Season Pack) -->
                    <div
                        v-for="sGap in sg.missing_seasons"
                        :key="sGap.id"
                        class="flex items-center justify-between gap-3 rounded-2xl border border-purple-500/30 bg-black/40 p-3"
                    >
                        <div class="space-y-0.5">
                            <div class="flex items-center gap-2">
                                <span
                                    class="rounded-md border border-purple-500/30 bg-purple-500/20 px-2 py-0.5 text-[10px] font-black text-purple-300"
                                >
                                    {{ sGap.season_name }}
                                </span>
                                <span class="text-xs font-bold text-white">
                                    {{
                                        t('scout.entire_season_eps', {
                                            count: sGap.episode_count,
                                        })
                                    }}
                                </span>
                            </div>
                            <div class="text-muted-foreground text-[11px]">
                                {{ t('scout.aired') }}
                                {{ sGap.air_date }}
                            </div>
                        </div>

                        <button
                            @click="
                                openTorrentModal({
                                    ...sGap,
                                    type: 'season',
                                })
                            "
                            class="flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-purple-500 px-3.5 py-1.5 text-xs font-black text-white shadow-md shadow-purple-500/20 transition hover:bg-purple-400 active:scale-95"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            <span>{{ t('scout.find_season_pack') }}</span>
                        </button>
                    </div>

                    <!-- Missing Specific Episodes -->
                    <div
                        v-for="ep in expandedSeries[sg.series_id]
                            ? sg.missing_episodes
                            : sg.missing_episodes.slice(0, 2)"
                        :key="ep.id"
                        class="hover:border-accent-500/30 flex items-center justify-between gap-3 rounded-2xl border border-white/5 bg-black/40 p-3 transition"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-2">
                                <span
                                    class="border-warning-500/30 bg-warning-500/20 text-warning-300 shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-black"
                                >
                                    {{ ep.episode_code }}
                                </span>
                                <span
                                    class="truncate text-xs font-bold text-white"
                                >
                                    {{
                                        isRTL && ep.episode_title_ar
                                            ? ep.episode_title_ar
                                            : ep.episode_title
                                    }}
                                </span>
                            </div>
                            <div
                                class="text-muted-foreground flex items-center gap-3 text-[11px]"
                            >
                                <span
                                    >{{ t('scout.aired') }}
                                    {{ ep.air_date }}</span
                                >
                                <span
                                    v-if="ep.rating"
                                    class="text-warning-400 flex items-center gap-0.5 font-bold"
                                >
                                    ★ {{ ep.rating }}
                                </span>
                            </div>
                        </div>

                        <button
                            @click="
                                openTorrentModal({
                                    ...ep,
                                    type: 'episode',
                                })
                            "
                            class="tap-area-y bg-warning-500 shadow-warning-500/20 hover:bg-warning-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            <span>{{ t('scout.find_episode') }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <ClientPagination
                :current-page="seriesGapsPage"
                :total-items="seriesGaps.length"
                :per-page="10"
                :scroll-to-top="true"
                @update:current-page="seriesGapsPage = $event"
            />
        </div>

        <!-- Series Empty State -->
        <div
            v-else
            class="glass-panel space-y-2 rounded-3xl border border-white/10 px-4 py-12 text-center"
        >
            <CheckCircle2 class="text-success-400 mx-auto h-10 w-10" />
            <h3 class="text-base font-bold text-white">
                {{ t('scout.all_tv_series_are_100_complete') }}
            </h3>
            <p class="text-muted-foreground text-xs">
                {{ t('scout.no_missing_released_episodes_detected') }}
            </p>
        </div>
    </div>
</template>
