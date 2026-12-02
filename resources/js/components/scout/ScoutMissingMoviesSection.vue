<script setup lang="ts">
import { computed } from 'vue';
import { Award, Compass, Film } from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import { paginateList } from '@/components/scout/scoutHelpers';
import type { ScoutItem } from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    flatMovies: ScoutItem[];
}>();

const moviesPage = defineModel<number>('moviesPage', { required: true });

const emit = defineEmits<{
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t } = useI18n();

const paginatedMovies = computed(() =>
    paginateList(props.flatMovies, moviesPage.value, 18),
);

const openTorrentModal = (item: ScoutItem) => emit('open-torrent', item);
</script>

<template>
    <div class="space-y-4">
        <h2
            class="flex items-center gap-2 text-xl font-black tracking-tight text-white"
        >
            <Award class="h-5 w-5 text-accent-400" />
            <span>{{ t('scout.all_missing_franchise_movies') }}</span>
        </h2>

        <div
            v-if="flatMovies.length > 0"
            class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="m in paginatedMovies"
                :key="m.id"
                class="glass-panel flex items-center justify-between gap-4 rounded-2xl border border-white/5 bg-surface-raised/40 p-4 transition hover:border-accent-500/30"
            >
                <div class="flex min-w-0 items-center gap-3.5">
                    <img
                        v-if="m.poster_path || m.collection_poster"
                        :src="m.poster_path || m.collection_poster"
                        :alt="m.movie_title"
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
                        <Film class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <span
                            class="inline-block max-w-[200px] truncate rounded-md border border-accent-500/30 bg-accent-500/20 px-2 py-0.5 text-[10px] font-black text-accent-300"
                        >
                            {{ m.collection_name }}
                        </span>
                        <h4 class="truncate text-sm font-bold text-white">
                            {{ m.movie_title }}
                        </h4>
                        <span class="text-muted-foreground block text-[11px]">
                            {{ m.release_year }}
                        </span>
                    </div>
                </div>

                <button
                    @click="
                        openTorrentModal({
                            ...m,
                            type: 'collection_movie',
                        })
                    "
                    class="bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold text-surface shadow-md transition active:scale-95"
                >
                    <Compass class="h-3.5 w-3.5" />
                    <span>{{ t('scout.torrents') }}</span>
                </button>
            </div>
        </div>

        <ClientPagination
            v-if="flatMovies.length > 0"
            :current-page="moviesPage"
            :total-items="flatMovies.length"
            :per-page="18"
            :scroll-to-top="true"
            @update:current-page="moviesPage = $event"
        />
    </div>
</template>
