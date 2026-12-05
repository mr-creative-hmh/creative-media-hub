<script setup lang="ts">
import { CheckCircle2, Compass, X } from '@lucide/vue';
import { buildDiscoverTorrentPayload } from '@/components/scout/scoutHelpers';
import type { ScoutItem } from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

defineProps<{
    inspectingSeries: ScoutItem | null;
    inspectingSeasons: ScoutItem[];
    inspectingLoading: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t, isRTL } = useI18n();

const openDiscoverTorrentModal = (item: ScoutItem, seasonNum?: number) =>
    emit('open-torrent', buildDiscoverTorrentPayload(item, seasonNum));
</script>

<template>
    <div
        class="animate-fade-in fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4 backdrop-blur-md"
        :dir="isRTL ? 'rtl' : 'ltr'"
    >
        <div
            class="glass-panel border-accent-500/20 bg-surface-raised/95 relative flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-3xl border shadow-2xl"
        >
            <!-- Inspector Header -->
            <div
                class="flex items-start justify-between gap-4 border-b border-white/10 p-6"
            >
                <div class="flex items-center gap-3">
                    <img
                        v-if="inspectingSeries?.poster_path"
                        :src="inspectingSeries.poster_path"
                        :alt="inspectingSeries.title"
                        class="h-20 w-14 rounded-xl border border-white/10 object-cover shadow"
                    />
                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="border-accent-500/30 bg-accent-500/20 text-accent-300 rounded-md border px-2 py-0.5 text-[11px] font-black"
                            >
                                {{ t('scout.series_seasons') }}
                            </span>
                            <span class="text-muted-foreground text-xs">{{
                                inspectingSeries?.year
                            }}</span>
                        </div>
                        <h3 class="mt-1 text-lg font-black text-white">
                            {{ inspectingSeries?.title }}
                        </h3>
                    </div>
                </div>

                <button
                    :aria-label="t('common.close')"
                    @click="emit('close')"
                    class="text-muted-foreground rounded-xl p-2 hover:bg-white/10 hover:text-white"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Inspector Seasons List -->
            <div class="flex-1 space-y-3 overflow-y-auto p-6">
                <!-- Season Row Skeletons (4 items) -->
                <div v-if="inspectingLoading" class="space-y-3">
                    <div
                        v-for="s in 4"
                        :key="s"
                        class="bg-surface/40 flex animate-pulse items-center justify-between gap-4 rounded-2xl border border-white/5 p-4"
                    >
                        <div class="flex items-center gap-3">
                            <div class="h-10 w-10 rounded-xl bg-white/10"></div>
                            <div class="space-y-2">
                                <div
                                    class="h-3.5 w-32 rounded bg-white/10"
                                ></div>
                                <div
                                    class="h-2.5 w-20 rounded bg-white/5"
                                ></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="h-7 w-20 rounded-xl bg-white/10"></div>
                        </div>
                    </div>
                </div>

                <div
                    v-else
                    v-for="s in inspectingSeasons"
                    :key="s.season_number"
                    class="glass-panel hover:border-accent-500/30 bg-surface/40 flex items-center justify-between gap-4 rounded-2xl border border-white/5 p-4"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="border-accent-500/30 bg-accent-500/20 text-accent-300 flex h-10 w-10 items-center justify-center rounded-xl border text-sm font-black"
                        >
                            S{{ s.season_number }}
                        </span>
                        <div>
                            <h4 class="text-xs font-black text-white">
                                {{ s.name }}
                            </h4>
                            <div
                                class="text-muted-foreground mt-0.5 flex items-center gap-2 text-xs"
                            >
                                <span
                                    >{{ s.episode_count }}
                                    {{ t('scout.episodes_2') }}</span
                                >
                                <span>•</span>
                                <span>{{ s.air_date }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <span
                            v-if="s.in_library"
                            class="border-success-500/20 bg-success-500/10 text-success-400 flex items-center gap-1 rounded-xl border px-2.5 py-1 text-[11px] font-black"
                        >
                            <CheckCircle2 class="h-3 w-3" />
                            <span>{{ t('scout.owned') }}</span>
                        </span>
                        <button
                            @click="
                                inspectingSeries &&
                                openDiscoverTorrentModal(
                                    inspectingSeries,
                                    s.season_number,
                                )
                            "
                            class="bg-accent-500 hover:bg-accent-400 text-surface flex cursor-pointer items-center gap-1 rounded-xl px-3 py-1.5 text-xs font-bold shadow-md"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            <span>{{ t('scout.find_torrents') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
