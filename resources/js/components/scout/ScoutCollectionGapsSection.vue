<script setup lang="ts">
import { computed } from 'vue';
import { CheckCircle2, Compass, Film, XCircle } from '@lucide/vue';
import ClientPagination from '@/components/common/ClientPagination.vue';
import ScoutFranchiseSkeleton from '@/components/common/skeletons/ScoutFranchiseSkeleton.vue';
import { paginateList } from '@/components/scout/scoutHelpers';
import type { ScoutItem } from '@/components/scout/types';
import { useI18n } from '@/i18n/useI18n';

const props = defineProps<{
    collectionGaps: ScoutItem[];
    loading: boolean;
}>();

const collectionGapsPage = defineModel<number>('collectionGapsPage', {
    required: true,
});

const emit = defineEmits<{
    (e: 'open-torrent', item: ScoutItem): void;
}>();

const { t } = useI18n();

const paginatedCollectionGaps = computed(() =>
    paginateList(props.collectionGaps, collectionGapsPage.value, 10),
);

const openTorrentModal = (item: ScoutItem) => emit('open-torrent', item);
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <Film class="h-5 w-5 text-purple-400" />
                <h2 class="text-xl font-black tracking-tight text-white">
                    {{ t('scout.incomplete_movie_franchises') }}
                </h2>
            </div>
            <span class="text-muted-foreground text-xs font-bold">
                {{ collectionGaps.length }}
                {{ t('scout.franchises') }}
            </span>
        </div>

        <!-- Collections Skeletons State -->
        <div v-if="loading">
            <ScoutFranchiseSkeleton :count="2" />
        </div>

        <!-- Collections Grid -->
        <div
            v-else-if="collectionGaps.length > 0"
            class="grid grid-cols-1 gap-6 lg:grid-cols-2"
        >
            <div
                v-for="cg in paginatedCollectionGaps"
                :key="cg.collection_id"
                class="glass-panel flex flex-col justify-between space-y-5 overflow-hidden rounded-3xl border border-white/10 bg-slate-900/40 p-6 transition hover:border-purple-500/30"
            >
                <!-- Collection Header -->
                <div class="flex items-start gap-4">
                    <img
                        v-if="cg.poster_path"
                        :src="cg.poster_path"
                        :alt="cg.collection_name"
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
                        <Film class="h-8 w-8" />
                    </div>

                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="truncate text-lg font-black text-white">
                                {{ cg.collection_name }}
                            </h3>
                            <span
                                class="shrink-0 rounded-full border border-purple-500/30 bg-purple-500/20 px-2.5 py-0.5 text-xs font-black text-purple-300"
                            >
                                {{ cg.completion_percent }}%
                            </span>
                        </div>

                        <!-- Completion Bar -->
                        <div class="space-y-1 pt-1">
                            <div
                                class="h-2 w-full overflow-hidden rounded-full border border-white/5 bg-slate-950"
                            >
                                <div
                                    class="to-accent-400 h-full rounded-full bg-gradient-to-r from-purple-500 transition-all duration-500"
                                    :style="{
                                        width: `${cg.completion_percent}%`,
                                    }"
                                ></div>
                            </div>
                            <div
                                class="text-muted-foreground flex items-center justify-between text-[11px] font-semibold"
                            >
                                <span
                                    >{{ cg.owned_count }}
                                    {{ t('scout.films_owned') }}</span
                                >
                                <span class="text-warning-400 font-bold">
                                    {{ cg.missing_count }}
                                    {{ t('scout.missing_parts') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Saga Breakdown (Parts with In Library vs Missing Badges) -->
                <div class="space-y-2.5 border-t border-white/5 pt-2">
                    <div class="text-xs font-bold text-slate-300">
                        {{ t('scout.franchise_films_owned_vs_missing') }}
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="part in cg.parts"
                            :key="part.id"
                            class="flex items-center justify-between gap-3 rounded-2xl p-3 transition"
                            :class="
                                part.in_library
                                    ? 'border border-white/5 bg-white/[0.02]'
                                    : 'border-warning-500/30 bg-warning-500/5 border shadow-inner'
                            "
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <img
                                    v-if="part.poster_path"
                                    :src="part.poster_path"
                                    :alt="part.movie_title"
                                    class="h-12 w-8 shrink-0 rounded-lg border border-white/10 object-cover"
                                    loading="lazy"
                                    @error="
                                        (e: Event) =>
                                            ((
                                                e.target as HTMLElement
                                            ).style.display = 'none')
                                    "
                                />
                                <div class="min-w-0 space-y-0.5">
                                    <div class="flex items-center gap-2">
                                        <h4
                                            class="max-w-xs truncate text-xs font-bold text-white"
                                        >
                                            {{ part.movie_title }}
                                        </h4>
                                        <span
                                            v-if="part.release_year"
                                            class="text-muted-foreground text-[10px] font-semibold"
                                        >
                                            ({{ part.release_year }})
                                        </span>
                                    </div>

                                    <!-- Status Chip -->
                                    <div class="flex items-center gap-2">
                                        <span
                                            v-if="part.in_library"
                                            class="border-success-500/20 bg-success-500/10 text-success-400 inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                        >
                                            <CheckCircle2
                                                class="text-success-400 h-3 w-3"
                                            />
                                            <span>{{
                                                t('scout.in_library')
                                            }}</span>
                                        </span>
                                        <span
                                            v-else
                                            class="border-warning-500/30 bg-warning-500/10 text-warning-400 inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                        >
                                            <XCircle
                                                class="text-warning-400 h-3 w-3"
                                            />
                                            <span>{{
                                                t('scout.missing')
                                            }}</span>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Action if missing -->
                            <button
                                v-if="!part.in_library"
                                @click="
                                    openTorrentModal({
                                        ...part,
                                        type: 'collection_movie',
                                    })
                                "
                                class="tap-area-y bg-accent-500 shadow-accent-500/20 hover:bg-accent-400 flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-950 shadow-md transition active:scale-95"
                            >
                                <Compass class="h-3.5 w-3.5" />
                                <span>{{ t('scout.find_torrents') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <ClientPagination
                :current-page="collectionGapsPage"
                :total-items="collectionGaps.length"
                :per-page="10"
                :scroll-to-top="true"
                @update:current-page="collectionGapsPage = $event"
            />
        </div>

        <!-- Collections Empty State -->
        <div
            v-else
            class="glass-panel space-y-2 rounded-3xl border border-white/10 px-4 py-12 text-center"
        >
            <CheckCircle2 class="text-success-400 mx-auto h-10 w-10" />
            <h3 class="text-base font-bold text-white">
                {{ t('scout.all_movie_franchises_are_100_complete') }}
            </h3>
            <p class="text-muted-foreground text-xs">
                {{ t('scout.all_parts_of_your_movie_sagas_are') }}
            </p>
        </div>
    </div>
</template>
