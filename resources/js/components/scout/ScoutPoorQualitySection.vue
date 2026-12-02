<script setup lang="ts">
import { computed } from 'vue';
import {
    AlertCircle,
    Eye,
    Film,
    RefreshCw,
    ShieldAlert,
    ShieldCheck,
    Subtitles,
    Tv,
    Volume2,
} from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import {
    buildUpgradeTorrentPayload,
    paginateList,
} from '@/components/scout/scoutHelpers';
import type {
    PoorQualityData,
    ScoutItem,
    ScoutMediaTypeFilter,
    ScoutTab,
    UpgradeCategory,
} from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    activeTab: ScoutTab;
    poorQualityData: PoorQualityData;
    filteredPoorQualityItems: ScoutItem[];
    upgradesLoading: boolean;
}>();

const poorQualityCategory = defineModel<string>('poorQualityCategory', {
    required: true,
});
const poorQualityMediaType = defineModel<ScoutMediaTypeFilter>(
    'poorQualityMediaType',
    { required: true },
);
const poorQualityPage = defineModel<number>('poorQualityPage', {
    required: true,
});

const emit = defineEmits<{
    (e: 'fetch-upgrades', forceRefresh: boolean): void;
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t, isRTL } = useI18n();

const paginatedPoorQualityItems = computed(() =>
    paginateList(props.filteredPoorQualityItems, poorQualityPage.value, 18),
);

const fetchUpgrades = (forceRefresh: boolean) =>
    emit('fetch-upgrades', forceRefresh);

const openUpgradeTorrentModal = (item: ScoutItem, category: UpgradeCategory) =>
    emit('open-torrent', buildUpgradeTorrentPayload(item, category));
</script>

<template>
    <div class="space-y-6">
        <!-- Forensic CAM / HC Header Card -->
        <div
            class="glass-panel border-danger-500/30 from-danger-950/40 space-y-4 rounded-3xl border bg-gradient-to-r via-surface-raised/60 to-surface-raised/80 p-6"
        >
            <div
                class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center"
            >
                <div class="flex items-start gap-4">
                    <div
                        class="border-danger-500/30 bg-danger-500/20 text-danger-400 shrink-0 rounded-2xl border p-3.5"
                    >
                        <ShieldAlert class="h-6 w-6" />
                    </div>
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2
                                class="text-xl font-black tracking-tight text-white"
                            >
                                {{
                                    t(
                                        'scout.forensic_alerts_cam_hardcoded_subs_hc',
                                    )
                                }}
                            </h2>
                            <span
                                class="border-danger-500/30 bg-danger-500/20 text-danger-300 rounded-full border px-2.5 py-0.5 text-xs font-black"
                            >
                                {{ filteredPoorQualityItems.length }}
                                {{ t('scout.flagged_releases') }}
                            </span>
                        </div>
                        <p
                            class="max-w-3xl text-xs leading-relaxed text-ink-soft"
                        >
                            {{
                                t('scout.multi_layer_forensic_engine_detecting')
                            }}
                        </p>
                    </div>
                </div>

                <button
                    @click="fetchUpgrades(true)"
                    :disabled="upgradesLoading"
                    class="border-danger-500/40 bg-danger-500/20 text-danger-300 hover:bg-danger-500/30 flex shrink-0 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 text-xs font-bold disabled:opacity-50"
                >
                    <RefreshCw
                        class="h-3.5 w-3.5"
                        :class="{ 'animate-spin': upgradesLoading }"
                    />
                    <span>{{ t('scout.re_run_forensics') }}</span>
                </button>
            </div>

            <!-- Filter Sub-bar -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-3"
            >
                <!-- Issue Category Filter -->
                <div
                    class="flex flex-wrap items-center gap-1 rounded-xl border border-white/10 bg-black/40 p-1"
                >
                    <button
                        @click="poorQualityCategory = 'all'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityCategory === 'all'
                                ? 'bg-danger-500 font-black text-white shadow'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        {{ t('scout.all_issues') }} ({{
                            poorQualityData.total_count || 0
                        }})
                    </button>
                    <button
                        @click="poorQualityCategory = 'hardcoded_subs'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityCategory === 'hardcoded_subs'
                                ? 'bg-danger-500 font-black text-white shadow'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        <Subtitles class="me-1 inline h-3.5 w-3.5" />
                        {{ t('scout.hardcoded_subs_hc') }}
                        ({{ poorQualityData.by_category?.hardcoded_subs || 0 }})
                    </button>
                    <button
                        @click="poorQualityCategory = 'cam_recorded'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityCategory === 'cam_recorded'
                                ? 'bg-danger-500 font-black text-white shadow'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        🎥
                        {{ t('scout.cam_recordings') }}
                        ({{ poorQualityData.by_category?.cam_recorded || 0 }})
                    </button>
                    <button
                        @click="
                            poorQualityCategory = 'watermarked_or_low_audio'
                        "
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityCategory === 'watermarked_or_low_audio'
                                ? 'bg-danger-500 font-black text-white shadow'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        <Volume2 class="me-1 inline h-3.5 w-3.5" />
                        {{ t('scout.watermark_bitrate_mono') }}
                        ({{
                            poorQualityData.by_category
                                ?.watermarked_or_low_audio || 0
                        }})
                    </button>
                </div>

                <!-- Media Type Filter -->
                <div
                    class="flex items-center gap-1 rounded-xl border border-white/10 bg-black/40 p-1"
                >
                    <button
                        @click="poorQualityMediaType = 'all'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityMediaType === 'all'
                                ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        {{ t('scout.all') }}
                    </button>
                    <button
                        @click="poorQualityMediaType = 'movie'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityMediaType === 'movie'
                                ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        🎬 {{ t('scout.movies') }}
                    </button>
                    <button
                        @click="poorQualityMediaType = 'episode'"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1 text-xs font-bold transition',
                            poorQualityMediaType === 'episode'
                                ? 'border-danger-500/40 bg-danger-500/30 text-danger-300 border font-bold'
                                : 'text-muted-foreground hover:text-white',
                        ]"
                    >
                        📺 {{ t('scout.series_2') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Forensic Items Grid -->
        <div
            v-if="filteredPoorQualityItems.length > 0"
            class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="it in paginatedPoorQualityItems"
                :key="`pq_${it.type}_${it.id}`"
                class="glass-panel group border-danger-500/25 hover:border-danger-500/60 hover:shadow-danger-500/10 flex flex-col justify-between gap-4 rounded-3xl border bg-surface-raised/60 p-5 transition hover:shadow-xl"
            >
                <div class="space-y-3">
                    <!-- Top Row: Issue Badges -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[10px] font-black tracking-wider uppercase"
                            :class="
                                it.flag_category === 'cam_recorded'
                                    ? 'border-red-500/30 bg-red-500/20 text-red-300'
                                    : it.flag_category === 'hardcoded_subs'
                                      ? 'border-warning-500/30 bg-warning-500/20 text-warning-300'
                                      : 'border-danger-500/30 bg-danger-500/20 text-danger-300'
                            "
                        >
                            <AlertCircle class="h-3 w-3" />
                            <span>{{
                                isRTL && it.badge_ar ? it.badge_ar : it.badge_en
                            }}</span>
                        </span>

                        <span
                            class="rounded-md px-2 py-0.5 text-[9px] font-black uppercase"
                            :class="
                                it.severity === 'high'
                                    ? 'border border-red-500/30 bg-red-500/20 text-red-400'
                                    : 'border-warning-500/30 bg-warning-500/20 text-warning-400 border'
                            "
                        >
                            {{ it.severity }}
                            {{ t('scout.priority') }}
                        </span>
                    </div>

                    <!-- Media Info Row -->
                    <div class="flex items-start gap-3.5">
                        <div class="relative shrink-0">
                            <img
                                v-if="it.poster_path"
                                :src="it.poster_path"
                                :alt="it.title"
                                class="h-20 w-14 rounded-xl border border-white/10 object-cover shadow-md"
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
                                class="flex h-20 w-14 items-center justify-center rounded-xl border border-white/10 bg-surface text-ink-faint"
                            >
                                <Film
                                    v-if="it.type === 'movie'"
                                    class="h-6 w-6"
                                />
                                <Tv v-else class="h-6 w-6" />
                            </div>
                            <span
                                v-if="it.current_resolution"
                                class="py-0.2 bg-danger-600 absolute -end-1.5 -bottom-1.5 rounded border border-white/10 px-1.5 text-[9px] font-black text-white shadow"
                            >
                                {{ it.current_resolution }}
                            </span>
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h4
                                class="truncate text-sm font-black text-white"
                                :title="it.title"
                            >
                                {{ it.title }}
                            </h4>
                            <p
                                v-if="it.series_title && it.type === 'episode'"
                                class="truncate text-xs font-semibold text-accent-300"
                            >
                                {{ it.series_title }}
                            </p>
                            <div
                                class="text-muted-foreground flex flex-wrap items-center gap-1.5 text-[11px]"
                            >
                                <span v-if="it.release_year">{{
                                    it.release_year
                                }}</span>
                                <span v-if="it.release_year">•</span>
                                <span class="text-danger-300 font-semibold">{{
                                    it.current_resolution
                                }}</span>
                                <span v-if="it.file_size_human">•</span>
                                <span v-if="it.file_size_human">{{
                                    it.file_size_human
                                }}</span>
                                <span
                                    v-if="
                                        it.video_codec &&
                                        it.video_codec !== 'Unknown'
                                    "
                                    class="py-0.2 rounded border border-white/10 bg-white/5 px-1.5 font-mono text-[10px] text-ink-soft"
                                >
                                    {{ it.video_codec }}
                                </span>
                            </div>
                            <p
                                v-if="it.file_path"
                                class="truncate font-mono text-[10px] text-ink-muted"
                                :title="it.file_path"
                            >
                                {{ it.file_path }}
                            </p>
                        </div>
                    </div>

                    <!-- Forensic Evidence Box -->
                    <div
                        class="space-y-1 rounded-xl border border-white/10 bg-black/50 p-2.5 font-mono text-[11px]"
                    >
                        <div
                            class="text-muted-foreground flex items-center gap-1 text-[10px] font-bold tracking-wider uppercase"
                        >
                            <Eye class="text-danger-400 h-3 w-3" />
                            <span>{{ t('scout.forensic_evidence') }}</span>
                        </div>
                        <p
                            class="text-xs leading-snug break-words text-ink"
                        >
                            {{ it.evidence }}
                        </p>
                    </div>
                </div>

                <!-- Action Button -->
                <button
                    @click="openUpgradeTorrentModal(it, 'poor_quality')"
                    class="from-danger-500 shadow-danger-500/20 hover:from-danger-400 mt-1 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r to-red-600 py-2.5 text-xs font-black text-white shadow-lg transition hover:to-red-500 active:scale-95"
                    :title="t('scout.find_clean_1080p_4k_web_dl_or_bluray')"
                >
                    <ShieldCheck class="h-4 w-4 text-white" />
                    <span>{{ t('scout.find_clean_replacement') }}</span>
                </button>
            </div>
        </div>

        <ClientPagination
            v-if="filteredPoorQualityItems.length > 0"
            :current-page="poorQualityPage"
            :total-items="filteredPoorQualityItems.length"
            :per-page="18"
            :scroll-to-top="true"
            @update:current-page="poorQualityPage = $event"
        />

        <!-- Empty State (Only in dedicated poor_quality tab or when all_upgrades has nothing) -->
        <div
            v-else-if="activeTab === 'poor_quality'"
            class="glass-panel border-success-500/20 bg-success-950/10 space-y-3 rounded-3xl border px-4 py-16 text-center"
        >
            <ShieldCheck class="text-success-400 mx-auto h-12 w-12" />
            <h3 class="text-lg font-black text-white">
                {{ t('scout.pristine_library_no_cam_or_hardcoded') }}
            </h3>
            <p class="text-muted-foreground mx-auto max-w-md text-xs">
                {{ t('scout.all_audited_files_in_your_organized') }}
            </p>
        </div>
    </div>
</template>
