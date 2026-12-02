<script setup lang="ts">
import { computed } from 'vue';
import { Clock, Compass, Tv } from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { paginateList } from '@/components/scout/scoutHelpers';
import type { ScoutItem } from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    flatEpisodes: ScoutItem[];
}>();

const episodesPage = defineModel<number>('episodesPage', { required: true });

const emit = defineEmits<{
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t, isRTL } = useI18n();

const paginatedEpisodes = computed(() =>
    paginateList(props.flatEpisodes, episodesPage.value, 18),
);

const openTorrentModal = (item: ScoutItem) => emit('open-torrent', item);
</script>

<template>
    <div class="space-y-4">
        <h2
            class="flex items-center gap-2 text-xl font-black tracking-tight text-white"
        >
            <Clock class="text-warning-400 h-5 w-5" />
            <span>{{ t('scout.all_missing_episodes') }}</span>
        </h2>

        <div
            v-if="flatEpisodes.length > 0"
            class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="ep in paginatedEpisodes"
                :key="ep.id"
                class="glass-panel hover:border-accent-500/30 flex items-center justify-between gap-4 rounded-2xl border border-white/5 bg-surface-raised/40 p-4 transition"
            >
                <div class="flex min-w-0 items-center gap-3.5">
                    <img
                        v-if="ep.series_poster || ep.still_path"
                        :src="ep.series_poster || ep.still_path"
                        :alt="ep.series_title"
                        class="h-16 w-11 shrink-0 rounded-xl border border-white/10 object-cover shadow-md"
                        loading="lazy"
                        @error="
                            (e: Event) =>
                                ((e.target as HTMLElement).style.display =
                                    'none')
                        "
                    />
                    <div
                        v-else
                        class="flex h-16 w-11 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-surface text-ink-faint"
                    >
                        <Tv class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <span
                            class="border-warning-500/30 bg-warning-500/20 text-warning-300 rounded-md border px-2 py-0.5 text-[10px] font-black"
                        >
                            {{ ep.episode_code }}
                        </span>
                        <h4 class="truncate text-sm font-bold text-white">
                            {{ ep.series_title }}
                        </h4>
                        <p class="text-muted-foreground truncate text-xs">
                            {{
                                isRTL && ep.episode_title_ar
                                    ? ep.episode_title_ar
                                    : ep.episode_title
                            }}
                        </p>
                        <span class="block text-[11px] text-ink-muted">
                            {{ t('scout.aired_2') }}
                            {{ ep.air_date }}
                        </span>
                    </div>
                </div>

                <button
                    @click="openTorrentModal({ ...ep, type: 'episode' })"
                    class="bg-warning-500 shadow-warning-500/20 hover:bg-warning-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-surface shadow-md transition active:scale-95"
                >
                    <Compass class="h-3.5 w-3.5" />
                    <span>{{ t('scout.torrents') }}</span>
                </button>
            </div>
        </div>

        <ClientPagination
            v-if="flatEpisodes.length > 0"
            :current-page="episodesPage"
            :total-items="flatEpisodes.length"
            :per-page="18"
            :scroll-to-top="true"
            @update:current-page="episodesPage = $event"
        />
    </div>
</template>
