<script setup lang="ts">
import { computed } from 'vue';
import { Deferred, Head } from '@inertiajs/vue3';
import { useI18n } from '@/i18n/useI18n';
import PageBanner from '@/components/common/PageBanner.vue';
import DataTableCard from '@/components/common/DataTableCard.vue';
import SystemHealthPanel from '@/components/analytics/SystemHealthPanel.vue';
import type { SystemHealth } from '@/components/analytics/SystemHealthPanel.vue';
import {
    BarChart3,
    HardDrive,
    Clock,
    Film,
    Tv,
    Cpu,
    Video,
    Sparkles,
    Volume2,
    TrendingUp,
    Layers,
    Zap,
    PieChart,
    Disc3,
} from '@lucide/vue';

interface HostDrive {
    drive: string;
    total_formatted: string;
    free_formatted: string;
    used_formatted: string;
    total_bytes: number;
    free_bytes: number;
    used_bytes: number;
    used_percent: number;
    status: 'normal' | 'warning' | 'critical';
}

interface BreakdownItem {
    label: string;
    badge?: string;
    bytes: number;
    count: number;
    formatted: string;
    percent: number;
}

interface HeavyweightItem {
    id: number;
    title: string;
    title_ar?: string;
    type: 'movie' | 'episode';
    size_bytes: number;
    size_formatted: string;
    resolution: string;
    video_codec: string;
    audio_codec: string;
}

const props = defineProps<{
    stats: {
        total_movies: number;
        total_series: number;
        total_episodes: number;
        total_storage_bytes: number;
        total_storage_formatted: string;
        movie_storage_bytes: number;
        movie_storage_formatted: string;
        movie_storage_percent: number;
        episode_storage_bytes: number;
        episode_storage_formatted: string;
        episode_storage_percent: number;
        avg_movie_formatted: string;
        avg_episode_formatted: string;
        avg_series_formatted: string;
        total_watch_hours: number;
        host_drives: HostDrive[];
        resolutions: Record<string, BreakdownItem>;
        codecs: Record<string, BreakdownItem>;
        modern_adoption_percent: number;
        potential_savings_formatted: string;
        audio: {
            surround_count: number;
            stereo_count: number;
            total_audio_tracks: number;
        };
        heavyweights: HeavyweightItem[];
        recent_inflow: {
            days_7_formatted: string;
            days_30_formatted: string;
        };
        top_genres: {
            name_en: string;
            name_ar?: string | null;
            count: number;
        }[];
    };
    health?: SystemHealth;
}>();

const { t, isRTL } = useI18n();

const surroundPercent = computed(() => {
    const total = props.stats.audio?.total_audio_tracks || 1;
    return Math.round(((props.stats.audio?.surround_count || 0) / total) * 100);
});

/**
 * Display values shared by the heavyweights table (sm and up) and its
 * stacked-card view on phones, so both render the same row.
 */
const heavyweightRows = computed(() =>
    (props.stats.heavyweights || []).map((item, index) => ({
        item,
        key: `${item.id}-${item.type}`,
        rank: index + 1,
        title: isRTL.value ? item.title_ar || item.title : item.title,
        typeLabel:
            item.type === 'movie'
                ? t('analytics.movie')
                : t('analytics.episode'),
        typeClass:
            item.type === 'movie'
                ? 'bg-primary/15 text-primary'
                : 'bg-accent-500/15 text-accent-400',
    })),
);
</script>

<template>
    <div>
        <Head :title="t('analytics.library_analytics_storage_intelligence')" />

        <!-- Header -->
        <PageBanner
            :icon="BarChart3"
            :title="t('analytics.storage_analytics_intelligence')"
            :badge="stats.total_storage_formatted"
            :description="t('analytics.deep_operational_insights_on_physical')"
            class="mb-8"
        />

        <!-- 0. System health (deferred: checks every file on disk) -->
        <section class="mb-8" :aria-label="t('analytics.health_title')">
            <h2
                class="text-muted-foreground mb-3 text-sm font-bold tracking-wider uppercase"
            >
                {{ t('analytics.health_title') }}
            </h2>
            <Deferred data="health">
                <template #fallback>
                    <div
                        class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6"
                    >
                        <div
                            v-for="n in 6"
                            :key="n"
                            class="bg-muted/40 h-20 animate-pulse rounded-2xl"
                        />
                    </div>
                </template>
                <SystemHealthPanel v-if="health" :health="health" />
            </Deferred>
        </section>

        <!-- 1. Physical Host Storage Drives Monitor -->
        <div
            v-if="stats.host_drives && stats.host_drives.length > 0"
            class="mb-8"
        >
            <div class="mb-3 flex items-center justify-between">
                <h2
                    class="text-muted-foreground flex items-center gap-2 text-sm font-bold tracking-wider uppercase"
                >
                    <HardDrive class="text-primary size-4" />
                    <span>{{
                        t('analytics.physical_host_drives_capacity')
                    }}</span>
                </h2>
                <span
                    class="text-muted-foreground font-mono text-xs tabular-nums"
                    >{{ stats.host_drives.length }}
                    {{ t('analytics.drives_detected') }}</span
                >
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="drive in stats.host_drives"
                    :key="drive.drive"
                    class="cf-glass border-border/80 hover:border-primary/45 group relative overflow-hidden rounded-3xl border p-5 shadow-sm transition"
                >
                    <div class="mb-3 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div
                                class="border-border/80 bg-card/70 text-primary flex size-10 items-center justify-center rounded-xl border font-mono text-sm font-black"
                            >
                                {{ drive.drive }}
                            </div>
                            <div>
                                <div
                                    class="text-foreground flex items-center gap-1.5 text-sm font-bold"
                                >
                                    <span>{{
                                        t('analytics.storage_volume', {
                                            drive: drive.drive,
                                        })
                                    }}</span>
                                </div>
                                <div
                                    class="text-muted-foreground text-xs tabular-nums"
                                >
                                    {{ drive.free_formatted }}
                                    {{ t('analytics.free') }} /
                                    {{ drive.total_formatted }}
                                    {{ t('analytics.total') }}
                                </div>
                            </div>
                        </div>
                        <span
                            class="text-2xs rounded-full border px-2 py-0.5 font-mono font-bold tracking-wider uppercase tabular-nums"
                            :class="{
                                'border-success-500/30 bg-success-500/15 text-success-400':
                                    drive.status === 'normal',
                                'border-warning-500/30 bg-warning-500/15 text-warning-400':
                                    drive.status === 'warning',
                                'border-destructive/30 bg-destructive/15 text-destructive animate-pulse':
                                    drive.status === 'critical',
                            }"
                        >
                            {{ drive.used_percent }}%
                            {{ t('analytics.used') }}
                        </span>
                    </div>

                    <!-- Progress Bar -->
                    <div class="space-y-1">
                        <div
                            class="bg-muted/60 h-2.5 overflow-hidden rounded-full p-0.5"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :class="{
                                    'bg-primary': drive.status === 'normal',
                                    'from-warning-500 bg-gradient-to-r to-orange-500':
                                        drive.status === 'warning',
                                    'bg-destructive':
                                        drive.status === 'critical',
                                }"
                                :style="{
                                    width: `${Math.min(100, drive.used_percent)}%`,
                                }"
                            ></div>
                        </div>
                        <div
                            class="text-muted-foreground text-2xs flex justify-between font-mono tabular-nums"
                        >
                            <span
                                >{{ drive.used_formatted }}
                                {{ t('analytics.used_2') }}</span
                            >
                            <span
                                >{{ drive.free_formatted }}
                                {{ t('analytics.remaining') }}</span
                            >
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Core Metrics Bento Grid -->
        <div
            class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-4"
        >
            <!-- Total Movies -->
            <div
                class="cf-glass border-border/80 hover:border-primary/45 flex flex-col justify-between rounded-3xl border p-6 shadow-sm transition"
            >
                <div class="mb-4 flex items-center justify-between">
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                        >{{ t('analytics_view.total_movies') }}</span
                    >
                    <Film class="text-primary size-5" />
                </div>
                <div>
                    <div
                        class="text-foreground text-3xl font-black tabular-nums sm:text-4xl"
                    >
                        {{ stats.total_movies }}
                    </div>
                    <div
                        class="text-muted-foreground mt-1 flex items-center justify-between text-xs tabular-nums"
                    >
                        <span>{{ stats.movie_storage_formatted }}</span>
                        <span class="text-primary font-mono font-bold"
                            >{{ stats.avg_movie_formatted }} /
                            {{ t('analytics.film') }}</span
                        >
                    </div>
                </div>
            </div>

            <!-- TV Series & Episodes -->
            <div
                class="cf-glass border-border/80 hover:border-primary/45 flex flex-col justify-between rounded-3xl border p-6 shadow-sm transition"
            >
                <div class="mb-4 flex items-center justify-between">
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                        >{{ t('analytics.tv_series_episodes') }}</span
                    >
                    <Tv class="text-primary size-5" />
                </div>
                <div>
                    <div
                        class="text-foreground text-3xl font-black tabular-nums sm:text-4xl"
                    >
                        {{ stats.total_series }}
                        <span class="text-muted-foreground text-sm font-normal"
                            >({{ stats.total_episodes }}
                            {{ t('analytics.eps') }})</span
                        >
                    </div>
                    <div
                        class="text-muted-foreground mt-1 flex items-center justify-between text-xs tabular-nums"
                    >
                        <span>{{ stats.episode_storage_formatted }}</span>
                        <span class="text-primary font-mono font-bold"
                            >{{ stats.avg_episode_formatted }} /
                            {{ t('analytics.ep') }}</span
                        >
                    </div>
                </div>
            </div>

            <!-- Modern Codec Efficiency -->
            <div
                class="cf-glass border-border/80 hover:border-primary/45 flex flex-col justify-between rounded-3xl border p-6 shadow-sm transition"
            >
                <div class="mb-4 flex items-center justify-between">
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                        >{{ t('analytics.modern_codec_adoption') }}</span
                    >
                    <Sparkles class="text-success-400 size-5" />
                </div>
                <div>
                    <div
                        class="text-foreground text-3xl font-black tabular-nums sm:text-4xl"
                    >
                        {{ stats.modern_adoption_percent }}%
                    </div>
                    <div
                        class="text-muted-foreground mt-1 flex items-center justify-between text-xs"
                    >
                        <span>HEVC + AV1</span>
                        <span class="text-success-400 font-mono font-bold">{{
                            t('analytics.high_efficiency')
                        }}</span>
                    </div>
                </div>
            </div>

            <!-- Watch Time & Activity -->
            <div
                class="cf-glass border-border/80 hover:border-primary/45 flex flex-col justify-between rounded-3xl border p-6 shadow-sm transition"
            >
                <div class="mb-4 flex items-center justify-between">
                    <span
                        class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                        >{{ t('analytics.hours_watched') }}</span
                    >
                    <Clock class="text-warning-400 size-5" />
                </div>
                <div>
                    <div
                        class="text-foreground text-3xl font-black tabular-nums sm:text-4xl"
                    >
                        {{ stats.total_watch_hours || 0 }}
                        <span class="text-muted-foreground text-sm font-normal"
                            >h</span
                        >
                    </div>
                    <div class="text-muted-foreground mt-1 text-xs">
                        {{ t('analytics.continuous_history_tracking') }}
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Movies vs Series Storage Allocation Bar -->
        <div
            class="cf-glass border-border/80 mb-8 space-y-4 rounded-3xl border p-6 shadow-sm"
        >
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <PieChart class="text-primary size-4" />
                    <h3 class="text-foreground text-sm font-bold">
                        {{
                            t('analytics.library_storage_allocation_movies_vs')
                        }}
                    </h3>
                </div>
                <div
                    class="text-muted-foreground font-mono text-xs font-bold tabular-nums"
                >
                    {{ t('analytics.total_2') }}
                    {{ stats.total_storage_formatted }}
                </div>
            </div>

            <!-- Segmented Bar -->
            <div
                class="bg-muted/60 flex h-4 gap-0.5 overflow-hidden rounded-full p-0.5"
            >
                <div
                    class="bg-primary relative h-full rounded-s-full transition-all duration-500"
                    :style="{ width: `${stats.movie_storage_percent}%` }"
                    :title="`Movies: ${stats.movie_storage_formatted} (${stats.movie_storage_percent}%)`"
                ></div>
                <div
                    class="bg-accent-500 relative h-full rounded-e-full transition-all duration-500"
                    :style="{ width: `${stats.episode_storage_percent}%` }"
                    :title="`Series: ${stats.episode_storage_formatted} (${stats.episode_storage_percent}%)`"
                ></div>
            </div>

            <div class="grid grid-cols-2 gap-4 text-xs tabular-nums">
                <div class="flex items-center gap-2">
                    <div class="bg-primary size-3 rounded-md"></div>
                    <span class="text-foreground/85 font-semibold"
                        >{{ t('analytics.movies') }}:</span
                    >
                    <span class="text-primary font-mono font-bold"
                        >{{ stats.movie_storage_formatted }} ({{
                            stats.movie_storage_percent
                        }}%)</span
                    >
                </div>
                <div class="flex items-center justify-end gap-2">
                    <div class="bg-accent-500 size-3 rounded-md"></div>
                    <span class="text-foreground/85 font-semibold"
                        >{{ t('analytics.tv_series') }}:</span
                    >
                    <span class="text-accent-400 font-mono font-bold"
                        >{{ stats.episode_storage_formatted }} ({{
                            stats.episode_storage_percent
                        }}%)</span
                    >
                </div>
            </div>
        </div>

        <!-- 4. Quality & Codec Distribution Grid -->
        <div class="mb-8 grid grid-cols-1 gap-6 md:grid-cols-2">
            <!-- Resolutions Storage Footprint -->
            <div
                class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 shadow-sm sm:p-7"
            >
                <div
                    class="border-border/70 flex items-center justify-between border-b pb-3"
                >
                    <div class="flex items-center gap-2.5">
                        <Video class="text-primary size-5" />
                        <h3 class="text-foreground text-base font-bold">
                            {{ t('analytics.storage_by_video_resolution') }}
                        </h3>
                    </div>
                    <span class="text-muted-foreground font-mono text-xs">{{
                        t('analytics.gb_count')
                    }}</span>
                </div>

                <div class="space-y-4">
                    <div
                        v-for="(item, key) in stats.resolutions"
                        :key="key"
                        class="space-y-1.5"
                    >
                        <div
                            class="text-foreground/90 flex items-center justify-between text-xs font-bold tabular-nums"
                        >
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="size-2 rounded-full"
                                    :class="{
                                        'bg-primary': key === '4k',
                                        'bg-info-500': key === '1080p',
                                        'bg-accent-500': key === '720p',
                                        'bg-muted-foreground': key === 'sd',
                                    }"
                                ></span>
                                <span>{{ item.label }}</span>
                                <span
                                    class="text-muted-foreground text-2xs font-mono font-normal"
                                    >({{ item.count }}
                                    {{ t('common.files') }})</span
                                >
                            </span>
                            <span class="text-primary font-mono"
                                >{{ item.formatted }} ({{
                                    item.percent
                                }}%)</span
                            >
                        </div>
                        <div
                            class="bg-muted/60 h-2 overflow-hidden rounded-full"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :class="{
                                    'bg-primary': key === '4k',
                                    'bg-info-500': key === '1080p',
                                    'bg-accent-500': key === '720p',
                                    'bg-muted-foreground': key === 'sd',
                                }"
                                :style="{ width: `${item.percent}%` }"
                            ></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Codecs & Efficiency Breakdown -->
            <div
                class="cf-glass border-border/80 space-y-4 rounded-3xl border p-6 shadow-sm sm:p-7"
            >
                <div
                    class="border-border/70 flex items-center justify-between border-b pb-3"
                >
                    <div class="flex items-center gap-2.5">
                        <Cpu class="text-primary size-5" />
                        <h3 class="text-foreground text-base font-bold">
                            {{ t('analytics.video_codec_footprint') }}
                        </h3>
                    </div>
                    <span
                        class="text-success-400 font-mono text-xs font-bold tabular-nums"
                    >
                        {{ stats.modern_adoption_percent }}%
                        {{ t('analytics.modern') }}
                    </span>
                </div>

                <div class="space-y-4">
                    <div
                        v-for="(item, key) in stats.codecs"
                        :key="key"
                        class="space-y-1.5"
                    >
                        <div
                            class="text-foreground/90 flex items-center justify-between text-xs font-bold tabular-nums"
                        >
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="size-2 rounded-full"
                                    :class="{
                                        'bg-success-400': key === 'hevc',
                                        'bg-warning-500': key === 'h264',
                                        'bg-accent-400': key === 'av1',
                                        'bg-muted-foreground': key === 'other',
                                    }"
                                ></span>
                                <span>{{ item.label }}</span>
                                <span
                                    class="text-muted-foreground text-2xs font-mono font-normal"
                                    >({{ item.count }}
                                    {{ t('common.files') }})</span
                                >
                            </span>
                            <span class="text-foreground font-mono"
                                >{{ item.formatted }} ({{
                                    item.percent
                                }}%)</span
                            >
                        </div>
                        <div
                            class="bg-muted/60 h-2 overflow-hidden rounded-full"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :class="{
                                    'bg-success-400': key === 'hevc',
                                    'bg-warning-500': key === 'h264',
                                    'bg-accent-400': key === 'av1',
                                    'bg-muted-foreground': key === 'other',
                                }"
                                :style="{ width: `${item.percent}%` }"
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Potential Savings Note -->
                <div
                    v-if="
                        stats.potential_savings_formatted &&
                        stats.potential_savings_formatted !== '0 GB'
                    "
                    class="border-border/70 mt-4 flex items-center justify-between border-t pt-3 text-xs tabular-nums"
                >
                    <span
                        class="text-muted-foreground flex items-center gap-1.5"
                    >
                        <Zap class="text-warning-400 size-3.5" />
                        <span>{{
                            t('analytics.potential_reclaimable_space_via_hevc')
                        }}</span>
                    </span>
                    <span class="text-success-400 font-mono font-bold"
                        >~{{ stats.potential_savings_formatted }}</span
                    >
                </div>
            </div>
        </div>

        <!-- 5. Sound Systems & Surround Sound Distribution -->
        <div class="mb-8 grid grid-cols-1 gap-6 md:grid-cols-3">
            <!-- Surround vs Stereo -->
            <div
                class="cf-glass border-border/80 flex flex-col justify-between rounded-3xl border p-6 shadow-sm"
            >
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <span
                            class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                            >{{ t('analytics.audio_soundstage') }}</span
                        >
                        <Volume2 class="text-primary size-4" />
                    </div>
                    <div
                        class="text-foreground mb-2 text-2xl font-black tabular-nums"
                    >
                        {{ surroundPercent }}%
                        <span
                            class="text-muted-foreground text-xs font-normal"
                            >{{ t('analytics.5_1_7_1_surround') }}</span
                        >
                    </div>
                    <div
                        class="bg-muted/60 mb-3 h-2 overflow-hidden rounded-full"
                    >
                        <div
                            class="bg-primary h-full rounded-full"
                            :style="{ width: `${surroundPercent}%` }"
                        ></div>
                    </div>
                </div>
                <div
                    class="border-border/70 text-muted-foreground flex items-center justify-between border-t pt-2 text-xs tabular-nums"
                >
                    <span
                        >{{ stats.audio?.surround_count || 0 }}
                        {{ t('analytics.surround') }}</span
                    >
                    <span
                        >{{ stats.audio?.stereo_count || 0 }}
                        {{ t('analytics.stereo') }}</span
                    >
                </div>
            </div>

            <!-- Recent Additions Inflow -->
            <div
                class="cf-glass border-border/80 flex flex-col justify-between rounded-3xl border p-6 shadow-sm"
            >
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <span
                            class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                            >{{ t('analytics.recent_storage_inflow') }}</span
                        >
                        <TrendingUp class="text-success-400 size-4" />
                    </div>
                    <div
                        class="text-foreground mb-1 text-2xl font-black tabular-nums"
                    >
                        {{ stats.recent_inflow?.days_7_formatted || '0 GB' }}
                    </div>
                    <p class="text-muted-foreground text-xs">
                        {{ t('analytics.added_during_the_last_7_days') }}
                    </p>
                </div>
                <div
                    class="border-border/70 text-muted-foreground flex items-center justify-between border-t pt-2 text-xs tabular-nums"
                >
                    <span>{{ t('analytics.last_30_days') }}</span>
                    <span class="text-success-400 font-mono font-bold">{{
                        stats.recent_inflow?.days_30_formatted || '0 GB'
                    }}</span>
                </div>
            </div>

            <!-- Top Genres Overview -->
            <div
                class="cf-glass border-border/80 flex flex-col justify-between rounded-3xl border p-6 shadow-sm"
            >
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <span
                            class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                            >{{ t('analytics.top_library_genres') }}</span
                        >
                        <Layers class="text-primary size-4" />
                    </div>
                    <div
                        class="flex max-h-24 flex-wrap gap-1.5 overflow-y-auto"
                    >
                        <span
                            v-for="genre in (stats.top_genres || []).slice(
                                0,
                                6,
                            )"
                            :key="genre.name_en"
                            class="border-border/80 bg-card/70 text-foreground/90 rounded-xl border px-2.5 py-1 text-xs font-semibold tabular-nums"
                        >
                            {{
                                isRTL
                                    ? genre.name_ar || genre.name_en
                                    : genre.name_en
                            }}
                            <span
                                class="text-primary text-2xs font-mono font-bold"
                                >({{ genre.count }})</span
                            >
                        </span>
                    </div>
                </div>
                <div
                    class="border-border/70 text-muted-foreground border-t pt-2 text-xs"
                >
                    {{ t('analytics.ranked_by_title_abundance') }}
                </div>
            </div>
        </div>

        <!-- 6. Storage Heavyweights (Top 10 Largest Items on Disk) -->
        <div
            v-if="stats.heavyweights && stats.heavyweights.length > 0"
            class="cf-glass border-border/80 mb-8 space-y-4 rounded-3xl border p-6 shadow-sm sm:p-8"
        >
            <div
                class="border-border/70 flex items-center justify-between border-b pb-3"
            >
                <div class="flex items-center gap-2.5">
                    <Disc3 class="text-primary size-5" />
                    <div>
                        <h3 class="text-foreground text-base font-bold">
                            {{
                                t(
                                    'analytics.storage_heavyweights_largest_files_on',
                                )
                            }}
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            {{
                                t(
                                    'analytics.the_individual_media_titles_taking_up',
                                )
                            }}
                        </p>
                    </div>
                </div>
                <span
                    class="text-primary font-mono text-xs font-bold tabular-nums"
                    >Top 10</span
                >
            </div>

            <!-- Table of Heavyweights (sm and up) -->
            <div class="cf-table-wrapper hidden sm:block">
                <table class="cf-table w-full text-start text-xs">
                    <thead>
                        <tr
                            class="border-border/70 text-muted-foreground text-2xs border-b font-mono uppercase"
                        >
                            <th class="w-full px-4 py-3 text-start">
                                {{ t('analytics.title') }}
                            </th>
                            <th
                                class="w-px px-4 py-3 text-center whitespace-nowrap"
                            >
                                {{ t('analytics.type') }}
                            </th>
                            <th
                                class="w-px px-4 py-3 text-center whitespace-nowrap"
                            >
                                {{ t('common.resolution') }}
                            </th>
                            <th
                                class="w-px px-4 py-3 text-center whitespace-nowrap"
                            >
                                {{ t('common.codec') }}
                            </th>
                            <th
                                class="w-px px-4 py-3 text-end whitespace-nowrap"
                            >
                                {{ t('analytics.file_size') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-border/40 divide-y tabular-nums">
                        <tr
                            v-for="row in heavyweightRows"
                            :key="row.key"
                            class="hover:bg-muted/35 transition-colors"
                        >
                            <td
                                class="text-foreground max-w-0 px-4 py-3 text-start font-semibold"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="bg-primary/15 text-primary text-2xs flex size-5 shrink-0 items-center justify-center rounded-full font-mono font-bold"
                                    >
                                        {{ row.rank }}
                                    </span>
                                    <span
                                        class="truncate"
                                        dir="auto"
                                        :title="row.title"
                                    >
                                        {{ row.title }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span
                                    class="text-2xs rounded-full px-2 py-0.5 font-mono font-bold uppercase"
                                    :class="row.typeClass"
                                >
                                    {{ row.typeLabel }}
                                </span>
                            </td>
                            <td
                                class="text-foreground/85 px-4 py-3 text-center font-mono whitespace-nowrap"
                            >
                                {{ row.item.resolution }}
                            </td>
                            <td
                                class="text-muted-foreground px-4 py-3 text-center font-mono whitespace-nowrap"
                            >
                                {{ row.item.video_codec }}
                            </td>
                            <td
                                class="text-primary px-4 py-3 text-end font-mono font-bold whitespace-nowrap"
                            >
                                {{ row.item.size_formatted }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Stacked cards of Heavyweights (phones) -->
            <ul class="space-y-3 sm:hidden">
                <li v-for="row in heavyweightRows" :key="row.key">
                    <DataTableCard class="gap-2.5 p-4">
                        <template #header>
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="bg-primary/15 text-primary text-2xs flex size-5 shrink-0 items-center justify-center rounded-full font-mono font-bold tabular-nums"
                                >
                                    {{ row.rank }}
                                </span>
                                <h3
                                    class="text-foreground truncate text-sm font-semibold"
                                >
                                    {{ row.title }}
                                </h3>
                            </div>
                        </template>
                        <template #badge>
                            <span
                                class="text-2xs rounded-full px-2 py-0.5 font-mono font-bold uppercase"
                                :class="row.typeClass"
                            >
                                {{ row.typeLabel }}
                            </span>
                        </template>
                        <dl class="grid grid-cols-3 gap-2 text-xs">
                            <div class="min-w-0">
                                <dt
                                    class="text-muted-foreground text-2xs font-mono uppercase"
                                >
                                    {{ t('common.resolution') }}
                                </dt>
                                <dd
                                    class="text-foreground/85 truncate font-mono"
                                >
                                    {{ row.item.resolution }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt
                                    class="text-muted-foreground text-2xs font-mono uppercase"
                                >
                                    {{ t('common.codec') }}
                                </dt>
                                <dd
                                    class="text-muted-foreground truncate font-mono"
                                >
                                    {{ row.item.video_codec }}
                                </dd>
                            </div>
                            <div class="min-w-0 text-end">
                                <dt
                                    class="text-muted-foreground text-2xs font-mono uppercase"
                                >
                                    {{ t('analytics.file_size') }}
                                </dt>
                                <dd
                                    class="text-primary font-mono font-bold tabular-nums"
                                >
                                    {{ row.item.size_formatted }}
                                </dd>
                            </div>
                        </dl>
                    </DataTableCard>
                </li>
            </ul>
        </div>
    </div>
</template>
