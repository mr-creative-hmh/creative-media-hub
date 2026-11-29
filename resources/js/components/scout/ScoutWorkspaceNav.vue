<script setup lang="ts">
import {
    AlertTriangle,
    ArrowDownUp,
    Award,
    Clock,
    Compass,
    Film,
    Flame,
    Search,
    Sparkles,
    Tv,
} from '@lucide/vue';
import type {
    LowResData,
    MetricData,
    PoorQualityData,
    ScoutItem,
    ScoutNavMode,
    ScoutTab,
} from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    metrics: MetricData;
    seriesGaps: ScoutItem[];
    collectionGaps: ScoutItem[];
    lowResData: LowResData;
    poorQualityData: PoorQualityData;
}>();

const activeTab = defineModel<ScoutTab>('activeTab', { required: true });
const navMode = defineModel<ScoutNavMode>('navMode', { required: true });
const searchQuery = defineModel<string>('searchQuery', { required: true });

const { t } = useI18n();
</script>

<template>
    <div class="space-y-4">
        <!-- Top Workspace Segmented Bar & Search Input -->
        <div
            class="cf-glass border-border/80 flex flex-col items-stretch justify-between gap-4 rounded-2xl border p-2 shadow-xl lg:flex-row lg:items-center"
        >
            <!-- Primary Workspace Segments -->
            <div
                class="border-border/80 bg-card/70 flex shrink-0 scrollbar-none items-center gap-1.5 overflow-x-auto rounded-xl border p-1"
            >
                <!-- Segment 1: Library Gaps Radar -->
                <button
                    type="button"
                    @click="navMode = 'gaps'"
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                        navMode === 'gaps'
                            ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    <Compass class="size-4" />
                    <span>{{ t('scout.library_gaps_radar') }}</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-black tabular-nums"
                        :class="
                            navMode === 'gaps'
                                ? 'bg-primary-foreground/20 text-primary-foreground'
                                : 'bg-primary/15 text-primary'
                        "
                    >
                        {{
                            (metrics.missing_episodes_count || 0) +
                            (metrics.missing_movies_count || 0)
                        }}
                    </span>
                </button>

                <!-- Segment 2: Quality Upgrades (<720p & CAM/HC) -->
                <button
                    type="button"
                    @click="navMode = 'upgrades'"
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                        navMode === 'upgrades'
                            ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    <ArrowDownUp class="size-4" />
                    <span>{{ t('scout.quality_upgrades') }}</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-black tabular-nums"
                        :class="
                            navMode === 'upgrades'
                                ? 'bg-primary-foreground/20 text-primary-foreground'
                                : 'bg-warning-500/20 text-warning-300'
                        "
                    >
                        {{
                            (lowResData.total_count || 0) +
                            (poorQualityData.total_count || 0)
                        }}
                    </span>
                </button>

                <!-- Segment 3: Discover New Media (TMDb) -->
                <button
                    type="button"
                    @click="navMode = 'discover'"
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                        navMode === 'discover'
                            ? 'bg-primary text-primary-foreground shadow-primary/25 font-black shadow-md'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                >
                    <Sparkles class="size-4" />
                    <span>{{ t('scout.discover_new_media') }}</span>
                </button>
            </div>

            <!-- Filter Search Input -->
            <div
                v-if="navMode !== 'discover'"
                class="relative min-w-[260px] lg:w-80"
            >
                <Search
                    class="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2"
                />
                <input
                    type="text"
                    v-model="searchQuery"
                    :placeholder="
                        navMode === 'upgrades'
                            ? t('scout.filter_upgrade_titles')
                            : t('scout.filter_gap_titles')
                    "
                    class="cf-field w-full rounded-xl py-2 ps-10 pe-4 text-xs"
                />
            </div>
        </div>

        <!-- Contextual Sub-Tabs (Clean, non-cramped second tier) -->
        <!-- A. Library Gaps Sub-Tabs -->
        <div
            v-if="navMode === 'gaps'"
            class="flex scrollbar-none items-center gap-2 overflow-x-auto pb-1"
        >
            <button
                @click="activeTab = 'all'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'all'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                        : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                ]"
            >
                <Compass class="h-3.5 w-3.5" />
                <span>{{ t('scout.all_gaps') }}</span>
            </button>

            <button
                @click="activeTab = 'series'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'series'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                        : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                ]"
            >
                <Tv class="h-3.5 w-3.5" />
                <span>{{ t('scout.tab_series') }}</span>
                <span
                    class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                >
                    {{ seriesGaps.length }}
                </span>
            </button>

            <button
                @click="activeTab = 'collections'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'collections'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                        : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                ]"
            >
                <Film class="h-3.5 w-3.5" />
                <span>{{ t('scout.tab_collections') }}</span>
                <span
                    class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                >
                    {{ collectionGaps.length }}
                </span>
            </button>

            <button
                @click="activeTab = 'episodes'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'episodes'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                        : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                ]"
            >
                <Clock class="h-3.5 w-3.5" />
                <span>{{ t('scout.tab_episodes') }}</span>
                <span
                    class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                >
                    {{ metrics.missing_episodes_count || 0 }}
                </span>
            </button>

            <button
                @click="activeTab = 'movies'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'movies'
                        ? 'border-accent-500/40 bg-accent-500/20 text-accent-300 shadow-sm'
                        : 'text-muted-foreground border-transparent hover:bg-white/5 hover:text-white',
                ]"
            >
                <Award class="h-3.5 w-3.5" />
                <span>{{ t('scout.missing_movies') }}</span>
                <span
                    class="bg-accent-500/20 text-accent-300 rounded-full px-1.5 py-0.5 text-[10px] font-black"
                >
                    {{ metrics.missing_movies_count || 0 }}
                </span>
            </button>
        </div>

        <!-- B. Quality Upgrades Sub-Tabs -->
        <div
            v-if="navMode === 'upgrades'"
            class="flex scrollbar-none items-center gap-2 overflow-x-auto pb-1"
        >
            <button
                @click="activeTab = 'all_upgrades'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'all_upgrades'
                        ? 'border-warning-400/60 from-danger-500 to-warning-500 shadow-warning-500/20 bg-gradient-to-r font-black text-white shadow-md'
                        : 'border-white/10 bg-white/5 text-slate-300 hover:bg-white/10 hover:text-white',
                ]"
            >
                <Flame class="h-3.5 w-3.5" />
                <span>{{ t('scout.all_quality_upgrades') }}</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px] font-black"
                    :class="
                        activeTab === 'all_upgrades'
                            ? 'bg-black/30 text-white'
                            : 'bg-white/10 text-slate-300'
                    "
                >
                    {{
                        (poorQualityData.total_count || 0) +
                        (lowResData.total_count || 0)
                    }}
                </span>
            </button>

            <button
                @click="activeTab = 'poor_quality'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'poor_quality'
                        ? 'border-danger-400 bg-danger-500 shadow-danger-500/20 font-black text-white shadow-md'
                        : 'border-danger-500/30 bg-danger-500/10 text-danger-400 hover:bg-danger-500/20 hover:text-white',
                ]"
            >
                <AlertTriangle class="h-3.5 w-3.5" />
                <span>{{ t('scout.cam_hc_forensic_rips') }}</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px] font-black"
                    :class="
                        activeTab === 'poor_quality'
                            ? 'bg-black/30 text-white'
                            : 'bg-danger-500/20 text-danger-300'
                    "
                >
                    {{ poorQualityData.total_count || 0 }}
                </span>
            </button>

            <button
                @click="activeTab = 'low_resolution'"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold whitespace-nowrap transition',
                    activeTab === 'low_resolution'
                        ? 'border-warning-400 bg-warning-500 shadow-warning-500/20 font-black text-slate-950 shadow-md'
                        : 'border-warning-500/30 bg-warning-500/10 text-warning-400 hover:bg-warning-500/20 hover:text-white',
                ]"
            >
                <ArrowDownUp class="h-3.5 w-3.5" />
                <span>{{ t('scout.low_resolution') }}</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px] font-black"
                    :class="
                        activeTab === 'low_resolution'
                            ? 'bg-black/20 text-slate-950'
                            : 'bg-warning-500/20 text-warning-300'
                    "
                >
                    {{ lowResData.total_count || 0 }}
                </span>
            </button>
        </div>
    </div>
</template>
