<script setup lang="ts">
import {
    AlertTriangle,
    ArrowDownUp,
    Award,
    Film,
    Layers,
    Tv,
} from '@lucide/vue';
import type {
    LowResData,
    MetricData,
    PoorQualityData,
    ScoutTab,
    UpgradeMetrics,
} from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    metrics: MetricData;
    lowResData: LowResData;
    poorQualityData: PoorQualityData;
    upgradeMetrics: UpgradeMetrics;
    loadingGaps?: boolean;
    loadingUpgrades?: boolean;
}>();

const activeTab = defineModel<ScoutTab>('activeTab', { required: true });

const { t } = useI18n();
</script>

<template>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:gap-4 2xl:grid-cols-6">
        <!-- Series Completion -->
        <button
            type="button"
            @click="activeTab = 'series'"
            class="cf-glass border-border/80 hover:border-primary/45 group focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_tv_series_gaps')"
        >
            <div
                class="border-success-500/30 bg-success-500/15 text-success-400 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <Tv class="size-5" />
            </div>
            <div class="min-w-0">
                <div
                    class="text-success-400 text-2xl font-black tracking-tight"
                >
                    <span
                        v-if="loadingGaps"
                        class="bg-muted/60 inline-block h-7 w-14 animate-pulse rounded-md align-middle"
                    />
                    <template v-else
                        >{{ metrics.series_completion_rate || 100 }}%</template
                    >
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.series_completion') }}
                </div>
            </div>
        </button>

        <!-- Franchise Completion -->
        <button
            type="button"
            @click="activeTab = 'collections'"
            class="cf-glass border-border/80 hover:border-primary/45 group focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_movie_franchise_gaps')"
        >
            <div
                class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <Film class="size-5" />
            </div>
            <div class="min-w-0">
                <div class="text-primary text-2xl font-black tracking-tight">
                    <span
                        v-if="loadingGaps"
                        class="bg-muted/60 inline-block h-7 w-14 animate-pulse rounded-md align-middle"
                    />
                    <template v-else
                        >{{
                            metrics.collections_completion_rate || 100
                        }}%</template
                    >
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.collections_completion') }}
                </div>
            </div>
        </button>

        <!-- Missing Episodes -->
        <button
            type="button"
            @click="activeTab = 'episodes'"
            class="cf-glass border-border/80 hover:border-primary/45 group focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_all_missing_episodes')"
        >
            <div
                class="border-warning-500/30 bg-warning-500/15 text-warning-400 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <Layers class="size-5" />
            </div>
            <div class="min-w-0">
                <div
                    class="text-warning-400 text-2xl font-black tracking-tight"
                >
                    <span
                        v-if="loadingGaps"
                        class="bg-muted/60 inline-block h-7 w-12 animate-pulse rounded-md align-middle"
                    />
                    <template v-else>{{
                        metrics.missing_episodes_count || 0
                    }}</template>
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.tab_episodes') }}
                </div>
            </div>
        </button>

        <!-- Missing Franchise Movies -->
        <button
            type="button"
            @click="activeTab = 'movies'"
            class="cf-glass border-border/80 hover:border-primary/45 group focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_all_missing_franchise_movies')"
        >
            <div
                class="border-primary/30 bg-primary/15 text-primary shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <Award class="size-5" />
            </div>
            <div class="min-w-0">
                <div class="text-foreground text-2xl font-black tracking-tight">
                    <span
                        v-if="loadingGaps"
                        class="bg-muted/60 inline-block h-7 w-12 animate-pulse rounded-md align-middle"
                    />
                    <template v-else>{{
                        metrics.missing_movies_count || 0
                    }}</template>
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.missing_movies') }}
                </div>
            </div>
        </button>

        <!-- Low Resolution Upgrades Card (<720p) -->
        <button
            type="button"
            @click="activeTab = 'low_resolution'"
            class="cf-glass group border-warning-500/30 bg-warning-500/[0.06] hover:border-warning-400/60 hover:bg-warning-500/10 focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_all_files_below_720p_for_instant')"
        >
            <div
                class="border-warning-500/40 bg-warning-500/20 text-warning-300 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <ArrowDownUp class="size-5" />
            </div>
            <div class="min-w-0">
                <div
                    class="text-warning-400 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-2xl font-black tracking-tight"
                >
                    <span
                        v-if="loadingUpgrades"
                        class="bg-muted/60 inline-block h-7 w-12 animate-pulse rounded-md align-middle"
                    />
                    <span v-else>{{
                        lowResData.total_count ||
                        upgradeMetrics.total_low_res ||
                        0
                    }}</span>
                    <span
                        class="border-warning-500/30 bg-warning-500/20 text-warning-300 text-2xs shrink-0 rounded border px-1.5 py-0.5 font-bold whitespace-nowrap"
                        >&lt;720p</span
                    >
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.low_resolution_2') }}
                </div>
            </div>
        </button>

        <!-- CAM & Hardcoded Subs Card -->
        <button
            type="button"
            @click="activeTab = 'poor_quality'"
            class="cf-glass group border-danger-500/30 bg-danger-500/[0.06] hover:border-danger-400/60 hover:bg-danger-500/10 focus-ring flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-start tabular-nums transition active:scale-95"
            :title="t('scout.view_forensically_detected_cam_hardcoded')"
        >
            <div
                class="border-danger-500/40 bg-danger-500/20 text-danger-300 shrink-0 rounded-xl border p-3 transition-transform group-hover:scale-105"
            >
                <AlertTriangle class="size-5" />
            </div>
            <div class="min-w-0">
                <div
                    class="text-danger-400 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-2xl font-black tracking-tight"
                >
                    <span
                        v-if="loadingUpgrades"
                        class="bg-muted/60 inline-block h-7 w-12 animate-pulse rounded-md align-middle"
                    />
                    <span v-else>{{
                        poorQualityData.total_count ||
                        upgradeMetrics.total_poor_quality ||
                        0
                    }}</span>
                    <span
                        class="border-danger-500/30 bg-danger-500/20 text-danger-300 text-2xs shrink-0 rounded border px-1.5 py-0.5 font-bold whitespace-nowrap"
                        >{{ t('scout.cam_hc') }}</span
                    >
                </div>
                <div
                    class="text-muted-foreground line-clamp-2 text-xs font-semibold uppercase"
                >
                    {{ t('scout.cam_hc_subs_2') }}
                </div>
            </div>
        </button>
    </div>
</template>
